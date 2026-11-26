<?php

/**
 * Cynaris Career Intelligence (CIA) — Production Front Controller
 * Serves the Candidate CIA Portal UI and all Week 7 + Week 8 API endpoints.
 */

$rootDir = dirname(__DIR__);

// Load environment variables from .env if present (never overwriting real platform env vars)
$envFile = $rootDir . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        if (getenv($k) === false) {
            putenv("{$k}={$v}");
        }
    }
}

if (!function_exists('env')) {
    function env(string $key, $default = null) {
        $val = getenv($key);
        return ($val !== false && $val !== null && $val !== '') ? $val : $default;
    }
}

if (!function_exists('view')) {
    function view(string $template, array $data = []): string {
        $rootDir = dirname(__DIR__);
        $bladePath = $rootDir . '/resources/views/' . str_replace('.', '/', $template) . '.blade.php';
        if (!file_exists($bladePath)) {
            return '<h1>View Not Found</h1>';
        }
        $raw = file_get_contents($bladePath);
        $compiled = preg_replace(
            '/\{\{\s*(.+?)\s*\}\}/',
            '<?= htmlspecialchars((string) ($1), ENT_QUOTES, "UTF-8") ?>',
            $raw
        );
        extract($data, EXTR_SKIP);
        ob_start();
        eval('?>' . $compiled);
        return (string) ob_get_clean();
    }
}

require_once $rootDir . '/app/Services/CiaService.php';
require_once $rootDir . '/app/Services/SkillGapRagService.php';
require_once $rootDir . '/app/Services/CareerAdvisorCrewService.php';
require_once $rootDir . '/app/Services/InternshipMatchingService.php';
require_once $rootDir . '/app/Services/LearningPathService.php';
require_once $rootDir . '/app/Services/ResumeIntelligenceService.php';
require_once $rootDir . '/app/Services/ReadinessScoringService.php';
require_once $rootDir . '/app/Services/CareerReportService.php';
require_once $rootDir . '/app/Services/InternMemoryService.php';
require_once $rootDir . '/app/Http/Controllers/Web/CiaController.php';

use App\Http\Controllers\Web\CiaController;

$controller = new CiaController();
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

$jsonHeaders = function (int $code = 200) {
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
    }
};

$dispatchJson = function (array $payload) use ($jsonHeaders) {
    $code = (int) ($payload['code'] ?? (($payload['status'] ?? '') === 'error' ? 400 : 200));
    $jsonHeaders($code);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
};

// Handle routing
if ($uriPath === '/' && $method === 'GET') {
    if (!headers_sent()) {
        header('Location: /candidate/cia', true, 302);
    }
    exit;
}

if ($uriPath === '/candidate/cia' && $method === 'GET') {
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
    }
    echo $controller->index();
    exit;
}

$jsonRoutes = [
    'POST /api/cia/chat' => fn() => $controller->chat(),
    'GET /api/cia/status' => fn() => $controller->status(),
    'POST /candidate/cia/career/skill-gap' => fn() => $controller->careerSkillGap(),
    'POST /api/cia/skill-gap' => fn() => $controller->careerSkillGap(),
    'POST /candidate/cia/career/recommend' => fn() => $controller->recommendCareer(),
    'POST /api/cia/recommend' => fn() => $controller->recommendCareer(),
    'POST /candidate/cia/career/match-internships' => fn() => $controller->matchInternships(),
    'POST /api/cia/match-internships' => fn() => $controller->matchInternships(),
    'POST /candidate/cia/career/learning-path' => fn() => $controller->learningPath(),
    'POST /api/cia/learning-path' => fn() => $controller->learningPath(),
    'POST /candidate/cia/career/resume-summary' => fn() => $controller->resumeSummary(),
    'POST /api/cia/resume-summary' => fn() => $controller->resumeSummary(),
    'POST /candidate/cia/career/readiness' => fn() => $controller->readinessScore(),
    'POST /api/cia/readiness' => fn() => $controller->readinessScore(),
    'GET /candidate/cia/readiness/roster' => fn() => $controller->readinessRoster(),
    'GET /api/cia/readiness/roster' => fn() => $controller->readinessRoster(),
    'POST /candidate/cia/career/report' => fn() => $controller->careerReport(),
    'POST /api/cia/report' => fn() => $controller->careerReport(),
    'POST /candidate/cia/memory/upsert' => fn() => $controller->memoryUpsert(),
    'POST /api/cia/memory/upsert' => fn() => $controller->memoryUpsert(),
    'POST /candidate/cia/memory/query' => fn() => $controller->memoryQuery(),
    'POST /api/cia/memory/query' => fn() => $controller->memoryQuery(),
    'GET /candidate/cia/memory/profile' => fn() => $controller->memoryProfile($_GET),
    'GET /api/cia/memory/profile' => fn() => $controller->memoryProfile($_GET),
];

$routeKey = "{$method} {$uriPath}";
if (isset($jsonRoutes[$routeKey])) {
    $dispatchJson($jsonRoutes[$routeKey]());
    exit;
}

if (in_array($routeKey, ['GET /candidate/cia/readiness/export-csv', 'GET /api/cia/readiness/export-csv'], true)) {
    $csv = $controller->exportReadinessCsv();
    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="intern_readiness_scores.csv"');
    }
    echo $csv;
    exit;
}

if (in_array($routeKey, ['GET /candidate/cia/career/report/pdf', 'GET /api/cia/report/pdf'], true)) {
    $pdf = $controller->exportCareerReportPdf($_GET);
    if (!headers_sent()) {
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="career_intelligence_report.pdf"');
    }
    echo $pdf;
    exit;
}

$jsonHeaders(404);
echo json_encode(['status' => 'error', 'code' => 404, 'error' => "Route not found: {$routeKey}"]);
