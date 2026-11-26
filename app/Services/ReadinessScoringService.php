<?php

namespace App\Services;

/**
 * ReadinessScoringService — Module 6 & 7: Placement Readiness + Interview Readiness Score
 *
 * Formulas:
 * - Placement Readiness Score (0-100):
 *     40% Project Completion %
 *   + 30% Assessment Scores
 *   + 10% CIA Usage Hours (normalized against 20-hour benchmark = 100%)
 *   + 20% Documentation Quality
 *
 * - Interview Readiness Score (0-100):
 *     40% Viva Scores
 *   + 30% Code Review Scores
 *   + 20% Communication Clarity in Demos
 *   + 10% Git Workflow Quality
 *
 * Letter Grades: A (85-100), B (70-84.99), C (55-69.99), D (<55)
 *
 * @package App\Services
 * @author Uday Reddy (b.udayreddy5643@gmail.com)
 */
class ReadinessScoringService
{
    protected CiaService $ciaService;
    protected string $storageDir;

    public function __construct(?CiaService $ciaService = null)
    {
        $this->ciaService = $ciaService ?: new CiaService();
        $this->storageDir = dirname(__DIR__, 2) . '/storage/readiness';

        if (!is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0755, true);
        }
    }

    /**
     * Clamp a numeric metric to [0, 100].
     */
    protected function clampScore($value): float
    {
        return max(0.0, min(100.0, (float) $value));
    }

    /**
     * Map 0-100 score to letter grade A/B/C/D.
     */
    public function computeLetterGrade(float $score): string
    {
        if ($score >= 85.0) {
            return 'A';
        }
        if ($score >= 70.0) {
            return 'B';
        }
        if ($score >= 55.0) {
            return 'C';
        }
        return 'D';
    }

    /**
     * Calculate Placement Readiness Score (0-100) + grade + component breakdown.
     */
    public function calculatePlacementReadiness(array $metrics): array
    {
        $projectCompletion = $this->clampScore($metrics['project_completion'] ?? 90);
        $assessmentScore = $this->clampScore($metrics['assessment_score'] ?? 92);
        $ciaUsageHours = max(0.0, (float) ($metrics['cia_usage_hours'] ?? 18.0));
        // Normalize CIA usage hours against 20-hour internship target = 100%
        $ciaUsageNormalized = $this->clampScore(($ciaUsageHours / 20.0) * 100.0);
        $documentationQuality = $this->clampScore($metrics['documentation_quality'] ?? 94);

        $score = round(
            ($projectCompletion * 0.40)
            + ($assessmentScore * 0.30)
            + ($ciaUsageNormalized * 0.10)
            + ($documentationQuality * 0.20),
            1
        );

        return [
            'score' => $score,
            'grade' => $this->computeLetterGrade($score),
            'breakdown' => [
                'project_completion' => ['value' => $projectCompletion, 'weight' => '40%', 'weighted' => round($projectCompletion * 0.40, 2)],
                'assessment_score' => ['value' => $assessmentScore, 'weight' => '30%', 'weighted' => round($assessmentScore * 0.30, 2)],
                'cia_usage_hours' => ['hours' => $ciaUsageHours, 'normalized' => round($ciaUsageNormalized, 1), 'weight' => '10%', 'weighted' => round($ciaUsageNormalized * 0.10, 2)],
                'documentation_quality' => ['value' => $documentationQuality, 'weight' => '20%', 'weighted' => round($documentationQuality * 0.20, 2)],
            ],
        ];
    }

    /**
     * Calculate Interview Readiness Score (0-100) + grade + component breakdown.
     */
    public function calculateInterviewReadiness(array $metrics): array
    {
        $vivaScore = $this->clampScore($metrics['viva_score'] ?? 88);
        $codeReviewScore = $this->clampScore($metrics['code_review_score'] ?? 91);
        $communicationClarity = $this->clampScore($metrics['communication_clarity'] ?? 86);
        $gitWorkflowQuality = $this->clampScore($metrics['git_workflow_quality'] ?? 95);

        $score = round(
            ($vivaScore * 0.40)
            + ($codeReviewScore * 0.30)
            + ($communicationClarity * 0.20)
            + ($gitWorkflowQuality * 0.10),
            1
        );

        return [
            'score' => $score,
            'grade' => $this->computeLetterGrade($score),
            'breakdown' => [
                'viva_score' => ['value' => $vivaScore, 'weight' => '40%', 'weighted' => round($vivaScore * 0.40, 2)],
                'code_review_score' => ['value' => $codeReviewScore, 'weight' => '30%', 'weighted' => round($codeReviewScore * 0.30, 2)],
                'communication_clarity' => ['value' => $communicationClarity, 'weight' => '20%', 'weighted' => round($communicationClarity * 0.20, 2)],
                'git_workflow_quality' => ['value' => $gitWorkflowQuality, 'weight' => '10%', 'weighted' => round($gitWorkflowQuality * 0.10, 2)],
            ],
        ];
    }

    /**
     * Compute both scores, generate Top 3 AI Improvement Actions via CiaService,
     * and persist the record to storage/readiness/{candidate_id}.json.
     */
    public function scoreCandidate(string $candidateId, array $input = [], bool $forceFallback = false): array
    {
        $startTime = microtime(true);
        $candidateId = trim($candidateId);

        if ($candidateId === '') {
            return [
                'status' => 'error',
                'code' => 422,
                'error' => 'Validation Error: candidate_id is required.',
                'timestamp' => date('c'),
            ];
        }

        $candidateName = $input['candidate_name'] ?? ($candidateId === 'CYN-2026-FS-0129' ? 'Uday Reddy' : "Intern {$candidateId}");
        $track = $input['track'] ?? 'Full Stack Web Development';

        $placement = $this->calculatePlacementReadiness($input);
        $interview = $this->calculateInterviewReadiness($input);

        $recommendations = $this->generateTop3Actions($candidateName, $placement, $interview, $forceFallback);

        $record = [
            'candidate_id' => $candidateId,
            'candidate_name' => $candidateName,
            'track' => $track,
            'placement_readiness' => $placement,
            'interview_readiness' => $interview,
            'top_3_actions' => $recommendations['actions'],
            'provider' => $recommendations['provider'],
            'model' => $recommendations['model'],
            'fallback_triggered' => $recommendations['fallback_triggered'],
            'updated_at' => date('c'),
        ];

        $persistedPath = $this->persistRecord($record);
        $record['status'] = 'success';
        $record['code'] = 200;
        $record['persisted_path'] = $persistedPath;
        $record['latency_ms'] = round((microtime(true) - $startTime) * 1000, 2);

        return $record;
    }

    /**
     * Generate Top 3 AI Improvement Actions using CiaService (Groq -> OpenRouter -> Local KB).
     */
    protected function generateTop3Actions(string $name, array $placement, array $interview, bool $forceFallback): array
    {
        $prompt = sprintf(
            "Candidate: %s. Placement Readiness: %.1f/100 (Grade %s). Interview Readiness: %.1f/100 (Grade %s). "
            . "Lowest placement factors: project=%.1f, assessment=%.1f, cia_hours=%.1f, docs=%.1f. "
            . "Lowest interview factors: viva=%.1f, code_review=%.1f, demo_clarity=%.1f, git=%.1f. "
            . "Provide exactly 3 concise, actionable improvement steps as a numbered list.",
            $name,
            $placement['score'],
            $placement['grade'],
            $interview['score'],
            $interview['grade'],
            $placement['breakdown']['project_completion']['value'],
            $placement['breakdown']['assessment_score']['value'],
            $placement['breakdown']['cia_usage_hours']['normalized'],
            $placement['breakdown']['documentation_quality']['value'],
            $interview['breakdown']['viva_score']['value'],
            $interview['breakdown']['code_review_score']['value'],
            $interview['breakdown']['communication_clarity']['value'],
            $interview['breakdown']['git_workflow_quality']['value']
        );

        $res = $this->ciaService->ask($prompt, 'career', 'Placement & Interview Readiness Improvement Actions', $forceFallback);
        $actions = $this->extractTop3Lines($res['response'] ?? '');

        if (count($actions) < 3) {
            $actions = $this->buildDeterministicActions($placement, $interview);
        }

        return [
            'actions' => array_slice($actions, 0, 3),
            'provider' => $res['provider'] ?? 'Cynaris Deterministic Engine',
            'model' => $res['model'] ?? 'cynaris-cia-v1.0',
            'fallback_triggered' => $res['fallback_triggered'] ?? false,
        ];
    }

    protected function extractTop3Lines(string $text): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($text));
        $actions = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if (preg_match('/^(?:[1-3][\.\)]|\-|\*)\s+(.+)$/', $line, $m)) {
                $clean = trim(strip_tags($m[1]));
                if (strlen($clean) > 12) {
                    $actions[] = $clean;
                }
            }
        }
        return $actions;
    }

    protected function buildDeterministicActions(array $placement, array $interview): array
    {
        $actions = [];
        if ($placement['breakdown']['cia_usage_hours']['hours'] < 20) {
            $actions[] = 'Log 2+ additional hours in CIA Code & Mentor Modes to reach the 20-hour internship benchmark (10% Placement weight).';
        }
        if ($interview['breakdown']['communication_clarity']['value'] < 90) {
            $actions[] = 'Practice 3-minute architecture walkthroughs for demo clarity to raise your Interview Readiness communication score.';
        }
        if ($interview['breakdown']['viva_score']['value'] < 92) {
            $actions[] = 'Rehearse Viva Voce answers covering LLM failover, MariaDB EXPLAIN indexing, and Docling ATS prompt grounding.';
        }
        $defaults = [
            'Complete remaining Week 8 deployment & report deliverables with full test evidence to push project completion toward 100%.',
            'Maintain atomic conventional commits and PR self-review checklists across all feature branches.',
            'Document edge-case handling and API contracts in Markdown with clear architecture diagrams.',
        ];
        foreach ($defaults as $d) {
            if (count($actions) >= 3) break;
            $actions[] = $d;
        }
        return array_slice($actions, 0, 3);
    }

    protected function persistRecord(array $record): string
    {
        $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '_', $record['candidate_id']);
        $file = $this->storageDir . '/' . $safeId . '.json';
        file_put_contents($file, json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        return $file;
    }

    /**
     * Return all interns for the Admin View table (merges persisted records with cohort roster).
     */
    public function getAllInternReadiness(): array
    {
        $cohort = [
            [
                'candidate_id' => 'CYN-2026-FS-0129',
                'candidate_name' => 'Uday Reddy',
                'track' => 'Full Stack Web Development',
                'project_completion' => 92, 'assessment_score' => 94, 'cia_usage_hours' => 18, 'documentation_quality' => 95,
                'viva_score' => 90, 'code_review_score' => 92, 'communication_clarity' => 88, 'git_workflow_quality' => 96,
            ],
            [
                'candidate_id' => 'CYN-2026-FS-0134',
                'candidate_name' => 'Ananya Sharma',
                'track' => 'Full Stack Web Development',
                'project_completion' => 88, 'assessment_score' => 86, 'cia_usage_hours' => 16, 'documentation_quality' => 89,
                'viva_score' => 84, 'code_review_score' => 87, 'communication_clarity' => 91, 'git_workflow_quality' => 88,
            ],
            [
                'candidate_id' => 'CYN-2026-AI-0142',
                'candidate_name' => 'Rohan Verma',
                'track' => 'AI Systems Engineering',
                'project_completion' => 76, 'assessment_score' => 79, 'cia_usage_hours' => 14, 'documentation_quality' => 74,
                'viva_score' => 78, 'code_review_score' => 75, 'communication_clarity' => 72, 'git_workflow_quality' => 80,
            ],
            [
                'candidate_id' => 'CYN-2026-FS-0151',
                'candidate_name' => 'Priya Nair',
                'track' => 'Backend & Cloud Engineering',
                'project_completion' => 62, 'assessment_score' => 65, 'cia_usage_hours' => 10, 'documentation_quality' => 60,
                'viva_score' => 64, 'code_review_score' => 68, 'communication_clarity' => 66, 'git_workflow_quality' => 70,
            ],
        ];

        $roster = [];
        foreach ($cohort as $intern) {
            $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '_', $intern['candidate_id']);
            $persistedFile = $this->storageDir . '/' . $safeId . '.json';
            if (file_exists($persistedFile)) {
                $saved = json_decode(file_get_contents($persistedFile), true);
                if (is_array($saved) && isset($saved['placement_readiness'], $saved['interview_readiness'])) {
                    $roster[] = $saved;
                    continue;
                }
            }

            $roster[] = [
                'candidate_id' => $intern['candidate_id'],
                'candidate_name' => $intern['candidate_name'],
                'track' => $intern['track'],
                'placement_readiness' => $this->calculatePlacementReadiness($intern),
                'interview_readiness' => $this->calculateInterviewReadiness($intern),
                'updated_at' => date('c'),
            ];
        }

        return $roster;
    }

    /**
     * Export Admin table of all interns with both scores and grades as CSV.
     */
    public function exportCsv(): string
    {
        $roster = $this->getAllInternReadiness();
        $lines = [];
        $lines[] = 'Candidate ID,Candidate Name,Track,Placement Score,Placement Grade,Interview Score,Interview Grade,Updated At';

        foreach ($roster as $row) {
            $cells = [
                $row['candidate_id'],
                $row['candidate_name'],
                $row['track'],
                $row['placement_readiness']['score'],
                $row['placement_readiness']['grade'],
                $row['interview_readiness']['score'],
                $row['interview_readiness']['grade'],
                $row['updated_at'] ?? date('c'),
            ];
            $escaped = array_map(function ($cell) {
                $val = (string) $cell;
                // Guard against CSV formula injection
                if ($val !== '' && in_array($val[0], ['=', '+', '-', '@'], true)) {
                    $val = "'" . $val;
                }
                return '"' . str_replace('"', '""', $val) . '"';
            }, $cells);
            $lines[] = implode(',', $escaped);
        }

        return implode("\n", $lines) . "\n";
    }
}
