<?php

/**
 * Cynaris Career Intelligence (CIA) — CLI Test Suite & Verification Runner
 * Week 8 Day 5: Production Deployment, CI/CD, Technical Docs & End-to-End Smoke Test
 *
 * @package CareerIntelligence
 * @author Uday Reddy (b.udayreddy5643@gmail.com)
 */

define('CLI_RUNNER', true);

$rootDir = __DIR__;
$passedTests = 0;
$totalTests = 6;

echo "====================================================================\n";
echo "🚀 CYNARIS CIA DEPLOYMENT & E2E SMOKE TEST SUITE (WEEK 8 DAY 5)\n";
echo "Targets: Dockerfile, Render/Railway, CI/CD, Front Controller, Security\n";
echo "====================================================================\n\n";

// TEST 1: Deployment & CI/PR Artifacts Present
echo "[TEST 1] Production Deployment & CI/CD Artifacts Verification\n";
$requiredFiles = [
    'Dockerfile',
    'render.yaml',
    'railway.toml',
    'DEPLOYMENT.md',
    'public/index.php',
    '.github/workflows/ci.yml',
    '.github/pull_request_template.md',
];
$missing = array_filter($requiredFiles, fn($f) => !file_exists($rootDir . '/' . $f));
if (empty($missing)) {
    echo "  • All 7 deployment/CI/PR files present.\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL] Missing: " . implode(', ', $missing) . "\n\n";
}

// TEST 2: Front Controller Renders Candidate Portal HTML Cleanly (No Raw Blade Tags)
echo "[TEST 2] Front Controller (`public/index.php`) Renders `/candidate/cia`\n";
$htmlCmd = 'php -r ' . escapeshellarg(
    '$_SERVER["REQUEST_METHOD"]="GET"; $_SERVER["REQUEST_URI"]="/candidate/cia"; require "public/index.php";'
);
$htmlOut = shell_exec($htmlCmd) ?? '';
if (
    str_contains($htmlOut, 'CIA Career Intelligence')
    && str_contains($htmlOut, 'Module 5: Resume Intelligence')
    && str_contains($htmlOut, 'Placement &amp; Interview Readiness')
    && str_contains($htmlOut, 'Career Intelligence Report')
    && str_contains($htmlOut, 'CIA Memory Layer')
    && !str_contains($htmlOut, '{{')
) {
    echo "  • Rendered HTML bytes: " . strlen($htmlOut) . " | Zero uncompiled Blade tags.\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL] Front controller HTML check failed.\n\n";
}

// TEST 3: Health Check Endpoint (`GET /api/cia/status`) via Front Controller
echo "[TEST 3] Production Health Check Endpoint (`GET /api/cia/status`)\n";
$statusCmd = 'php -r ' . escapeshellarg(
    '$_SERVER["REQUEST_METHOD"]="GET"; $_SERVER["REQUEST_URI"]="/api/cia/status"; require "public/index.php";'
);
$statusJson = json_decode((string) shell_exec($statusCmd), true);
if (($statusJson['status'] ?? '') === 'healthy' && isset($statusJson['providers'])) {
    echo "  • Health Status: {$statusJson['status']} | Version: {$statusJson['version']}\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 4: Secret-Leak Security Scan Across Codebase & Docs
echo "[TEST 4] Secret-Leak Security Scan (No Hardcoded API Keys)\n";
$scanDirs = ['app', 'config', 'public', 'scripts', 'routes'];
$leaksFound = [];
$secretPatterns = ['/\bgsk_[A-Za-z0-9]{16,}/', '/\bsk-or-v1-[A-Za-z0-9]{16,}/', '/\bsk-[A-Za-z0-9]{24,}/'];
foreach ($scanDirs as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootDir . '/' . $dir));
    foreach ($it as $file) {
        if (!$file->isFile()) continue;
        $content = file_get_contents($file->getPathname());
        foreach ($secretPatterns as $pat) {
            if (preg_match($pat, $content)) {
                $leaksFound[] = $file->getPathname();
            }
        }
    }
}
if (empty($leaksFound)) {
    echo "  • Scanned app/, config/, public/, scripts/, routes/: 0 hardcoded secrets found.\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL] Potential secrets in: " . implode(', ', $leaksFound) . "\n\n";
}

// TEST 5: DEPLOYMENT.md Completeness Check
echo "[TEST 5] DEPLOYMENT.md Documentation Verification\n";
$depDoc = file_get_contents($rootDir . '/DEPLOYMENT.md');
$hasSections = str_contains($depDoc, 'Render')
    && str_contains($depDoc, 'GROQ_API_KEY')
    && str_contains($depDoc, 'OPENROUTER_API_KEY')
    && str_contains($depDoc, 'Known Issues');
if ($hasSections) {
    echo "  • Platform, steps, env var names, and known issues documented.\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 6: End-to-End Integration Across Week 8 Modules (w8d2 + w8d3 + w8d4)
echo "[TEST 6] End-to-End Week 8 Controller Smoke Test\n";
require_once $rootDir . '/app/Http/Controllers/Web/CiaController.php';
$ctrl = new \App\Http\Controllers\Web\CiaController();
$rReadiness = $ctrl->readinessScore(['candidate_id' => 'CYN-2026-FS-0129', 'force_fallback' => true]);
$rReport = $ctrl->careerReport(['candidate_id' => 'CYN-2026-FS-0129', 'force_fallback' => true]);
$rMemory = $ctrl->memoryQuery(['candidate_id' => 'CYN-2026-FS-0129', 'query' => 'Laravel Docker', 'force_fallback' => true]);

if (
    ($rReadiness['status'] ?? '') === 'success'
    && ($rReport['status'] ?? '') === 'success'
    && ($rMemory['status'] ?? '') === 'success'
) {
    echo "  • Readiness ({$rReadiness['placement_readiness']['score']}), Report ({$rReport['primary_archetype']}), Memory (" . count($rMemory['retrieved_memories']) . " matches): OK\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

echo "====================================================================\n";
echo "🏆 TEST SUITE RESULT: {$passedTests} / {$totalTests} PASSED\n";
echo "====================================================================\n";
exit($passedTests === $totalTests ? 0 : 1);
