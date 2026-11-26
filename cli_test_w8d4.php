<?php

/**
 * Cynaris Career Intelligence (CIA) — CLI Test Suite & Verification Runner
 * Week 8 Day 4: CIA Memory Layer — ChromaDB Persistent Intern Profile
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
require_once __DIR__ . '/app/Services/InternMemoryService.php';
require_once __DIR__ . '/app/Http/Controllers/Web/CiaController.php';

use App\Services\CiaService;
use App\Services\InternMemoryService;
use App\Http\Controllers\Web\CiaController;

echo "====================================================================\n";
echo "🧠 CYNARIS CIA CHROMADB MEMORY LAYER — TEST SUITE (WEEK 8 DAY 4)\n";
echo "Collections: cynaris_intern_memory + cynaris_internship_roles\n";
echo "====================================================================\n\n";

$ciaService = new CiaService();
$memoryService = new InternMemoryService($ciaService);
$controller = new CiaController($ciaService, null, null, null, null, null, null, null, $memoryService);

$passedTests = 0;
$totalTests = 6;

// TEST 1: Persistent Intern Memory Upsert & Cross-Instance Reload
echo "[TEST 1] Upsert Intern Progress into `cynaris_intern_memory` & Persistence\n";
$upserted = $controller->memoryUpsert([
    'candidate_id' => 'CYN-2026-FS-0129',
    'event_type' => 'deployment_milestone',
    'content' => 'Configured Redis caching and Prometheus telemetry dashboards for Week 8 readiness.',
    'skills' => ['Redis', 'Prometheus', 'Docker'],
]);
// Reload with a fresh service instance to verify disk persistence
$freshService = new InternMemoryService($ciaService);
$profile = $freshService->getProfileHistory('CYN-2026-FS-0129');

if (
    ($upserted['status'] ?? '') === 'success'
    && ($profile['collection'] ?? '') === 'cynaris_intern_memory'
    && ($profile['total_memories'] ?? 0) >= 5
    && in_array('Redis', $profile['verified_skills'] ?? [], true)
) {
    echo "  • Total Persistent Memories: {$profile['total_memories']} | Skills: " . count($profile['verified_skills']) . "\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 2: Semantic Vector Query & AI Reasoning Over History
echo "[TEST 2] Semantic Memory Search & AI Reasoning (Groq/Fallback)\n";
$qRes = $controller->memoryQuery([
    'candidate_id' => 'CYN-2026-FS-0129',
    'query' => 'Redis caching Prometheus telemetry Docker',
    'top_k' => 3,
    'force_fallback' => true,
]);
if (
    ($qRes['status'] ?? '') === 'success'
    && count($qRes['retrieved_memories'] ?? []) === 3
    && !empty($qRes['ai_reasoning'])
    && str_contains($qRes['retrieved_memories'][0]['content'] ?? '', 'Redis')
) {
    echo "  • Top Retrieved Match (sim={$qRes['retrieved_memories'][0]['similarity']}): {$qRes['retrieved_memories'][0]['event_type']}\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 3: `cynaris_internship_roles` (20 Roles) + Top 5 Ranked Matching
echo "[TEST 3] `cynaris_internship_roles` 20-Role Vector Search (`match-internships`)\n";
$matchRes = $controller->matchInternships([
    'candidate_id' => 'CYN-2026-FS-0129',
    'skills' => ['PHP', 'Laravel', 'MariaDB', 'Docker', 'Python', 'Groq', 'ChromaDB'],
    'limit' => 5,
]);
if (
    ($matchRes['status'] ?? '') === 'success'
    && ($matchRes['collection'] ?? '') === 'cynaris_internship_roles'
    && ($matchRes['total_roles_evaluated'] ?? 0) >= 20
    && count($matchRes['top_matches'] ?? []) === 5
    && isset($matchRes['top_matches'][0]['match_percentage'], $matchRes['top_matches'][0]['missing_skills'])
) {
    echo "  • Roles Evaluated: {$matchRes['total_roles_evaluated']} | Top Match: {$matchRes['top_matches'][0]['role']} ({$matchRes['top_matches'][0]['match_percentage']}%)\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 4: Memory Profile Endpoint (`GET /candidate/cia/memory/profile`)
echo "[TEST 4] Persistent Intern Profile Endpoint Verification\n";
$profRes = $controller->memoryProfile(['candidate_id' => 'CYN-2026-FS-0129']);
if (($profRes['status'] ?? '') === 'success' && !empty($profRes['memories']) && !empty($profRes['verified_skills'])) {
    echo "  • Profile Endpoint Verified: " . count($profRes['memories']) . " entries\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 5: Input Validation (Empty Upsert Content Rejection)
echo "[TEST 5] Input Validation (Empty Memory Content Rejection)\n";
$invalidUpsert = $controller->memoryUpsert(['candidate_id' => 'CYN-2026-FS-0129', 'content' => '']);
if (($invalidUpsert['status'] ?? '') === 'error' && ($invalidUpsert['code'] ?? 0) === 422) {
    echo "  • Validation Response: {$invalidUpsert['error']}\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 6: Input Validation (Empty Query Rejection)
echo "[TEST 6] Input Validation (Empty Memory Query Rejection)\n";
$invalidQuery = $controller->memoryQuery(['candidate_id' => 'CYN-2026-FS-0129', 'query' => '']);
if (($invalidQuery['status'] ?? '') === 'error' && ($invalidQuery['code'] ?? 0) === 422) {
    echo "  • Validation Response: {$invalidQuery['error']}\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

echo "====================================================================\n";
echo "🏆 TEST SUITE RESULT: {$passedTests} / {$totalTests} PASSED\n";
echo "====================================================================\n";
exit($passedTests === $totalTests ? 0 : 1);
