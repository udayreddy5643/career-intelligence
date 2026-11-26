<?php

/**
 * Cynaris Career Intelligence (CIA) — CLI Test Suite & Verification Runner
 * Week 8 Day 1: Module 5: Resume Intelligence — Docling + Groq ATS Scoring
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
require_once __DIR__ . '/app/Http/Controllers/Web/CiaController.php';

use App\Services\ResumeIntelligenceService;
use App\Http\Controllers\Web\CiaController;

echo "====================================================================\n";
echo "📄 CYNARIS CIA RESUME INTELLIGENCE — TEST SUITE (WEEK 8 DAY 1)\n";
echo "Architecture: Docling Parser -> Groq (llama-3.3-70b) -> OpenRouter\n";
echo "====================================================================\n\n";

$passedTests = 0;
$totalTests = 6;

$testConfig = [
    'groq' => [
        'api_key' => 'test-groq-key',
        'endpoint' => 'https://api.groq.com/openai/v1/chat/completions',
        'model' => 'llama-3.3-70b-versatile',
        'timeout' => 10,
        'temperature' => 0.3,
    ],
    'openrouter' => [
        'api_key' => 'test-openrouter-key',
        'endpoint' => 'https://openrouter.ai/api/v1/chat/completions',
        'model' => 'meta-llama/llama-3.1-8b-instruct:free',
        'timeout' => 12,
        'temperature' => 0.4,
        'headers' => [],
    ],
];

$capturedPrompts = [];
$mockTransport = function ($endpoint, $apiKey, $model, $systemPrompt, $userPrompt) use (&$capturedPrompts) {
    $capturedPrompts[] = ['endpoint' => $endpoint, 'model' => $model, 'prompt' => $userPrompt];
    if (str_contains($endpoint, 'groq.com')) {
        return [
            'success' => true,
            'content' => "1. Executive Fit Assessment\nStrong Full Stack Software Engineer candidate (ATS 90/100).\n2. Core Technical Strengths\nPHP, Laravel, Docker, MariaDB, Groq, ChromaDB.\n3. ATS Keyword & Experience Gaps\nAdd Redis, CI/CD, and System Design.\n4. Hiring Recommendation & Next Step\nProceed to technical interview.",
        ];
    }
    return [
        'success' => true,
        'content' => "1. Executive Fit Assessment\nOpenRouter fallback evaluation: Strong Full Stack candidate.\n2. Core Technical Strengths\nLaravel, Docker, MariaDB, AI pipelines.\n3. ATS Keyword & Experience Gaps\nRedis, CI/CD.\n4. Hiring Recommendation & Next Step\nShortlist for interview.",
    ];
};

$service = new ResumeIntelligenceService($testConfig, $mockTransport);

// TEST 1: Primary Groq Execution + Docling ATS + Field Persistence
echo "[TEST 1] Groq Primary (llama-3.3-70b-versatile) & `ai_resume_summary` Persistence\n";
$res1 = $service->generateResumeSummary('CYN-2026-FS-0129', null, 'Full Stack Software Engineer', false, false);
$persistedExists = !empty($res1['persisted_path']) && file_exists($res1['persisted_path']);
$persistedData = $persistedExists ? json_decode(file_get_contents($res1['persisted_path']), true) : [];

if (
    ($res1['status'] ?? '') === 'success'
    && str_contains($res1['provider'] ?? '', 'Groq')
    && ($res1['model'] ?? '') === 'llama-3.3-70b-versatile'
    && ($res1['fallback_triggered'] ?? true) === false
    && ($res1['ats']['ats_score'] ?? 0) >= 70
    && !empty($persistedData['ai_resume_summary'])
) {
    echo "  • Provider: {$res1['provider']} ({$res1['model']})\n";
    echo "  • ATS Score: {$res1['ats']['ats_score']}/100 | Persisted: {$res1['persisted_path']}\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 2: Groq Failure -> OpenRouter Fallback with Same Prompt
echo "[TEST 2] Groq Failure -> OpenRouter Fallback (Identical Prompt Verification)\n";
$res2 = $service->generateResumeSummary('CYN-2026-FS-0129', null, 'Full Stack Software Engineer', true, false);
$samePromptUsed = count($capturedPrompts) >= 2 && $capturedPrompts[0]['prompt'] === $capturedPrompts[1]['prompt'];

if (
    ($res2['status'] ?? '') === 'success'
    && str_contains($res2['provider'] ?? '', 'OpenRouter')
    && ($res2['fallback_triggered'] ?? false) === true
    && $samePromptUsed
) {
    echo "  • Fallback Provider: {$res2['provider']} ({$res2['model']})\n";
    echo "  • Identical Prompt Verified: YES\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 3: Both Providers Fail -> User-Friendly Error Handling (HTTP 503)
echo "[TEST 3] Both Providers Fail -> User-Friendly Error Message\n";
$res3 = $service->generateResumeSummary('CYN-2026-FS-0129', null, 'Full Stack Software Engineer', false, true);

if (
    ($res3['status'] ?? '') === 'error'
    && ($res3['code'] ?? 0) === 503
    && !empty($res3['error'])
    && !str_contains($res3['error'], 'Stack trace')
) {
    echo "  • Error Message: {$res3['error']}\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 4: Input Validation (Empty applicant_id)
echo "[TEST 4] Input Validation (Empty applicant_id Rejection)\n";
$res4 = $service->generateResumeSummary('', null, 'Full Stack Software Engineer');
if (($res4['status'] ?? '') === 'error' && ($res4['code'] ?? 0) === 422) {
    echo "  • Validation Response: {$res4['error']}\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 5: Docling Section Extraction & ATS Breakdown
echo "[TEST 5] Docling Resume Section Extraction & ATS Breakdown\n";
$ats = $res1['ats'] ?? [];
$sections = $res1['sections'] ?? [];
if (
    isset($ats['matched_keywords'], $ats['missing_keywords'], $ats['breakdown'])
    && !empty($sections['skills_raw'])
    && !empty($sections['experience'])
) {
    echo "  • Sections Detected: {$ats['sections_detected']}/5 | Keyword Match: {$ats['keyword_match_pct']}%\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 6: CiaController::resumeSummary() API Contract
echo "[TEST 6] CiaController::resumeSummary() Endpoint Contract\n";
$controller = new CiaController(null, null, null, null, null, $service);
$res6 = $controller->resumeSummary([
    'applicant_id' => 'CYN-2026-FS-0129',
    'target_role' => 'Full Stack Software Engineer',
]);
if (($res6['status'] ?? '') === 'success' && !empty($res6['ai_resume_summary'])) {
    echo "  • Controller Status: {$res6['status']} | Field: {$res6['persisted_field']}\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

echo "====================================================================\n";
echo "🏆 TEST SUITE RESULT: {$passedTests} / {$totalTests} PASSED\n";
echo "====================================================================\n";
exit($passedTests === $totalTests ? 0 : 1);
