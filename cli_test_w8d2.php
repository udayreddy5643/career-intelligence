<?php

/**
 * Cynaris Career Intelligence (CIA) — CLI Test Suite & Verification Runner
 * Week 8 Day 2: Module 6 & 7: Placement Readiness Score + Interview Readiness Score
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
require_once __DIR__ . '/app/Http/Controllers/Web/CiaController.php';

use App\Services\CiaService;
use App\Services\ReadinessScoringService;
use App\Http\Controllers\Web\CiaController;

echo "====================================================================\n";
echo "🏆 CYNARIS CIA READINESS SCORING — TEST SUITE (WEEK 8 DAY 2)\n";
echo "Modules: Placement Readiness (6) + Interview Readiness (7)\n";
echo "====================================================================\n\n";

$ciaService = new CiaService();
$service = new ReadinessScoringService($ciaService);
$controller = new CiaController($ciaService, null, null, null, null, null, $service);

$passedTests = 0;
$totalTests = 6;

// TEST 1: Placement Readiness Formula (40% + 30% + 10% + 20%)
echo "[TEST 1] Placement Readiness Weighted Formula Verification\n";
$placement = $service->calculatePlacementReadiness([
    'project_completion' => 100,    // 40.0
    'assessment_score' => 80,       // 24.0
    'cia_usage_hours' => 10,        // 50% of 20h -> 5.0
    'documentation_quality' => 90,  // 18.0 -> Total = 87.0 (Grade A)
]);
if (abs($placement['score'] - 87.0) < 0.01 && $placement['grade'] === 'A') {
    echo "  • Score: {$placement['score']}/100 | Grade: {$placement['grade']}\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL] Expected 87.0 (A), got {$placement['score']} ({$placement['grade']})\n\n";
}

// TEST 2: Interview Readiness Formula (40% + 30% + 20% + 10%)
echo "[TEST 2] Interview Readiness Weighted Formula Verification\n";
$interview = $service->calculateInterviewReadiness([
    'viva_score' => 75,             // 30.0
    'code_review_score' => 80,      // 24.0
    'communication_clarity' => 70,  // 14.0
    'git_workflow_quality' => 90,   // 9.0 -> Total = 77.0 (Grade B)
]);
if (abs($interview['score'] - 77.0) < 0.01 && $interview['grade'] === 'B') {
    echo "  • Score: {$interview['score']}/100 | Grade: {$interview['grade']}\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL] Expected 77.0 (B), got {$interview['score']} ({$interview['grade']})\n\n";
}

// TEST 3: Letter Grade Boundaries (A/B/C/D) & Score Clamping [0, 100]
echo "[TEST 3] Letter Grade Thresholds & Boundary Clamping\n";
$clamped = $service->calculatePlacementReadiness([
    'project_completion' => 150,
    'assessment_score' => -20,
    'cia_usage_hours' => 40,
    'documentation_quality' => 50,
]);
$gradesOk = $service->computeLetterGrade(85.0) === 'A'
    && $service->computeLetterGrade(70.0) === 'B'
    && $service->computeLetterGrade(55.0) === 'C'
    && $service->computeLetterGrade(54.9) === 'D'
    && $clamped['score'] >= 0.0 && $clamped['score'] <= 100.0;

if ($gradesOk) {
    echo "  • Clamped Score: {$clamped['score']}/100 | Boundaries A/B/C/D verified.\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 4: Candidate Scoring Persistence + Top 3 AI Improvement Actions
echo "[TEST 4] Student Score Persistence & Top 3 AI Improvement Actions\n";
$scored = $service->scoreCandidate('CYN-2026-FS-0129', [
    'project_completion' => 92,
    'assessment_score' => 94,
    'cia_usage_hours' => 18,
    'documentation_quality' => 95,
    'viva_score' => 90,
    'code_review_score' => 92,
    'communication_clarity' => 88,
    'git_workflow_quality' => 96,
]);
if (
    ($scored['status'] ?? '') === 'success'
    && !empty($scored['persisted_path'])
    && file_exists($scored['persisted_path'])
    && count($scored['top_3_actions'] ?? []) === 3
) {
    echo "  • Persisted: {$scored['persisted_path']}\n";
    echo "  • Top 3 Actions Generated: " . count($scored['top_3_actions']) . "\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 5: Admin Roster & CSV Export Contract
echo "[TEST 5] Admin Cohort Roster & CSV Export Verification\n";
$roster = $controller->readinessRoster();
$csv = $controller->exportReadinessCsv();
$csvLines = array_filter(explode("\n", trim((string) $csv)));

if (
    ($roster['status'] ?? '') === 'success'
    && count($roster['interns'] ?? []) >= 4
    && str_starts_with($csvLines[0] ?? '', 'Candidate ID,Candidate Name,Track,Placement Score')
    && count($csvLines) >= 5
) {
    echo "  • Interns in Admin Table: " . count($roster['interns']) . " | CSV Rows: " . (count($csvLines) - 1) . "\n";
    echo "  [PASS]\n\n";
    $passedTests++;
} else {
    echo "  [FAIL]\n\n";
}

// TEST 6: Input Validation (Empty candidate_id Rejection)
echo "[TEST 6] Input Validation (Empty candidate_id Rejection)\n";
$invalid = $controller->readinessScore(['candidate_id' => '']);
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
