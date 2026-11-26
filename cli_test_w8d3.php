<?php

/**
 * Cynaris Career Intelligence (CIA) — CLI Test Suite & Verification Runner
 * Week 8 Day 3: Career Intelligence Report — Archetype Map + Employability Score + PDF
 *
 * @package CareerIntelligence
 * @author Uday Reddy (b.udayreddy5643@gmail.com)
 */

define('CLI_RUNNER', true);

if (!function_exists('env')) {
    function env(string $key, $default = null) {
        $val = getenv($key);
        return ($val !== false && $val !== null && $val !== '') ? $val : $default;
    }
}

require_once __DIR__ . '/app/Services/CiaService.php';
require_once __DIR__ . '/app/Services/SkillGapRagService.php';
require_once __DIR__ . '/app/Services/CareerAdvisorCrewService.php';
require_once __DIR__ . '/app/Services/InternshipMatchingService.php';
require_once __DIR__ . '/app/Services/LearningPathService.php';
require_once __DIR__ . '/app/Services/ResumeIntelligenceService.php';
require_once __DIR__ . '/app/Services/ReadinessScoringService.php';
require_once __DIR__ . '/app/Services/CareerReportService.php';
require_once __DIR__ . '/app/Http/Controllers/Web/CiaController.php';

use App\Services\CiaService;
use App\Services\CareerReportService;
use App\Http\Controllers\Web\CiaController;

echo "====================================================================\n";
echo "🧭 CYNARIS CIA CAREER REPORT & ARCHETYPE MAP — TEST SUITE (W8D3)\n";
echo "Features: 6 Archetypes (10 Traits) + Core Scores + PDF Export\n";
echo "====================================================================\n\n";

$ciaService = new CiaService();
$service = new CareerReportService($ciaService);
$controller = new CiaController($ciaService, null, null, null, null, null, null, $service);

$passedTests = 0;
$totalTests = 6;

// TEST 1: 6 Career Archetypes with 10 Attributes (0-10) Each
echo "[TEST 1] 6 Career Archetypes & 10-Attribute Trait Profile Verification\n";
$archetypes = CareerReportService::ARCHETYPES;
$validProfiles = count($archetypes) === 6;
foreach ($archetypes as $name => $def) {
    if (count($def['traits'] ?? []) !== 10) {
        $validProfiles = false;
        break;
    }
    foreach ($def['traits'] as $val) {
        if ($val < 0 || $val > 10) {
            $validProfiles = false;
            break 2;
        }
    }
}
if ($validProfiles) {
    echo "  • Archetypes Verified: " . implode(', ', array_keys($archetypes)) . "\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 2: Archetype Cosine Scoring Algorithm
echo "[TEST 2] Archetype Cosine Similarity Matching Algorithm\n";
$archResult = $service->scoreArchetypes([
    'skill_completeness' => 92,
    'project_quality' => 94,
    'assessment_scores' => 90,
    'ai_tasks_completed' => 95,
    'learning_style' => 'hands-on',
]);
if (
    !empty($archResult['primary_archetype'])
    && !empty($archResult['secondary_archetype'])
    && count($archResult['archetype_scores'] ?? []) === 6
    && $archResult['archetype_scores'][0]['match_score'] >= $archResult['archetype_scores'][5]['match_score']
) {
    echo "  • Primary: {$archResult['primary_archetype']} ({$archResult['archetype_scores'][0]['match_score']}%)\n";
    echo "  • Secondary: {$archResult['secondary_archetype']} ({$archResult['archetype_scores'][1]['match_score']}%)\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 3: Employability, AI Readiness & Placement Readiness Scores
echo "[TEST 3] Employability, AI Readiness & Placement Readiness Scores\n";
$scores = $service->calculateCoreScores([
    'skill_completeness' => 90,
    'project_quality' => 92,
    'assessment_scores' => 91,
    'ai_tasks_completed' => 95,
    'ai_tools_count' => 6,
]);
if (
    $scores['employability_score'] > 0 && $scores['employability_score'] <= 100
    && $scores['ai_readiness_score'] > 0 && $scores['ai_readiness_score'] <= 100
    && $scores['placement_readiness_score'] > 0 && $scores['placement_readiness_score'] <= 100
) {
    echo "  • Employability: {$scores['employability_score']} | AI Readiness: {$scores['ai_readiness_score']} | Placement: {$scores['placement_readiness_score']} ({$scores['placement_grade']})\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 4: Full Report Generation + `candidate_reports` Persistence + Fallback
echo "[TEST 4] Report Generation & `candidate_reports` Table Persistence\n";
$report = $controller->careerReport([
    'candidate_id' => 'CYN-2026-FS-0129',
    'target_role' => 'Full Stack Software Engineer',
    'force_fallback' => true,
]);
if (
    ($report['status'] ?? '') === 'success'
    && ($report['table'] ?? '') === 'candidate_reports'
    && file_exists($report['persisted_path'] ?? '')
    && !empty($report['narrative'])
) {
    echo "  • Report ID: {$report['report_id']} | Table: {$report['table']} | Fallback: YES\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 5: PDF Export Verification (Dompdf / PDF 1.4 Header)
echo "[TEST 5] Career Intelligence Report PDF Export\n";
$pdfBytes = $controller->exportCareerReportPdf(['candidate_id' => 'CYN-2026-FS-0129']);
if (is_string($pdfBytes) && str_starts_with($pdfBytes, '%PDF-1.') && str_contains($pdfBytes, '%%EOF')) {
    echo "  • PDF Bytes Generated: " . strlen($pdfBytes) . " bytes | Header: %PDF-1.4\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 6: Input Validation (Empty candidate_id Rejection)
echo "[TEST 6] Input Validation (Empty candidate_id Rejection)\n";
$invalid = $controller->careerReport(['candidate_id' => '']);
if (($invalid['status'] ?? '') === 'error' && ($invalid['code'] ?? 0) === 422) {
    echo "  • Validation Response: {$invalid['error']}\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

echo "====================================================================\n";
echo "🏆 TEST SUITE RESULT: {$passedTests} / {$totalTests} PASSED\n";
echo "====================================================================\n";
exit($passedTests === $totalTests ? 0 : 1);
