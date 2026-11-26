<?php

namespace App\Services;

/**
 * CareerReportService — Week 8 Day 3: Career Intelligence Report (Archetype Map + Employability Score + PDF)
 *
 * Features:
 * - 6 Career Archetypes (Builder, Analyst, Leader, Innovator, Specialist, Generalist),
 *   each defined by a 10-attribute trait profile (0-10 scale).
 * - Cosine similarity archetype matching from intern skill scores, learning style, and project performance.
 * - Employability Score, AI Readiness Score, and Placement Readiness Score computation.
 * - Structured Career Intelligence Report narrative via Groq (primary) -> OpenRouter (fallback) -> Local KB.
 * - Persistence in `candidate_reports` store (storage/reports/candidate_reports.json).
 * - PDF export via Dompdf (when installed) with pure-PHP PDF 1.4 fallback.
 *
 * @package App\Services
 * @author Uday Reddy (b.udayreddy5643@gmail.com)
 */
class CareerReportService
{
    protected CiaService $ciaService;
    protected ReadinessScoringService $readinessService;
    protected string $reportsDir;
    protected string $reportsTableFile;

    public const TRAIT_ATTRIBUTES = [
        'systems_architecture',
        'coding_execution',
        'analytical_depth',
        'leadership_ownership',
        'ai_innovation',
        'domain_specialization',
        'cross_stack_versatility',
        'documentation_rigor',
        'debugging_resilience',
        'demo_communication',
    ];

    public const ARCHETYPES = [
        'Builder' => [
            'description' => 'Ships production full-stack systems end-to-end with strong execution and architecture.',
            'traits' => [
                'systems_architecture' => 9, 'coding_execution' => 10, 'analytical_depth' => 7,
                'leadership_ownership' => 7, 'ai_innovation' => 7, 'domain_specialization' => 7,
                'cross_stack_versatility' => 9, 'documentation_rigor' => 7, 'debugging_resilience' => 9,
                'demo_communication' => 7,
            ],
        ],
        'Analyst' => [
            'description' => 'Excels at data modeling, query profiling, metrics, and evidence-driven debugging.',
            'traits' => [
                'systems_architecture' => 7, 'coding_execution' => 7, 'analytical_depth' => 10,
                'leadership_ownership' => 6, 'ai_innovation' => 7, 'domain_specialization' => 8,
                'cross_stack_versatility' => 6, 'documentation_rigor' => 9, 'debugging_resilience' => 9,
                'demo_communication' => 7,
            ],
        ],
        'Leader' => [
            'description' => 'Drives team alignment, code reviews, clear demos, and end-to-end delivery ownership.',
            'traits' => [
                'systems_architecture' => 8, 'coding_execution' => 7, 'analytical_depth' => 7,
                'leadership_ownership' => 10, 'ai_innovation' => 7, 'domain_specialization' => 6,
                'cross_stack_versatility' => 8, 'documentation_rigor' => 8, 'debugging_resilience' => 7,
                'demo_communication' => 10,
            ],
        ],
        'Innovator' => [
            'description' => 'Pioneers AI pipelines, RAG, multi-agent workflows, and rapid prototyping.',
            'traits' => [
                'systems_architecture' => 8, 'coding_execution' => 8, 'analytical_depth' => 8,
                'leadership_ownership' => 7, 'ai_innovation' => 10, 'domain_specialization' => 8,
                'cross_stack_versatility' => 8, 'documentation_rigor' => 7, 'debugging_resilience' => 8,
                'demo_communication' => 8,
            ],
        ],
        'Specialist' => [
            'description' => 'Deep mastery in a targeted domain (e.g., Backend Optimization, Vector DBs, or Security).',
            'traits' => [
                'systems_architecture' => 9, 'coding_execution' => 9, 'analytical_depth' => 9,
                'leadership_ownership' => 6, 'ai_innovation' => 8, 'domain_specialization' => 10,
                'cross_stack_versatility' => 5, 'documentation_rigor' => 8, 'debugging_resilience' => 9,
                'demo_communication' => 6,
            ],
        ],
        'Generalist' => [
            'description' => 'Adaptable across frontend, backend, DevOps, and AI integration with balanced agility.',
            'traits' => [
                'systems_architecture' => 8, 'coding_execution' => 8, 'analytical_depth' => 7,
                'leadership_ownership' => 8, 'ai_innovation' => 8, 'domain_specialization' => 6,
                'cross_stack_versatility' => 10, 'documentation_rigor' => 8, 'debugging_resilience' => 8,
                'demo_communication' => 8,
            ],
        ],
    ];

    public function __construct(?CiaService $ciaService = null, ?ReadinessScoringService $readinessService = null)
    {
        $this->ciaService = $ciaService ?: new CiaService();
        $this->readinessService = $readinessService ?: new ReadinessScoringService($this->ciaService);
        $this->reportsDir = dirname(__DIR__, 2) . '/storage/reports';
        $this->reportsTableFile = $this->reportsDir . '/candidate_reports.json';

        if (!is_dir($this->reportsDir)) {
            @mkdir($this->reportsDir, 0755, true);
        }
    }

    /**
     * Map intern's skill scores, learning style, and project performance to a 10-attribute vector
     * and compute cosine similarity match scores (0-100%) against all 6 Career Archetypes.
     */
    public function scoreArchetypes(array $input = []): array
    {
        $skillScore = $this->clamp(($input['skill_completeness'] ?? 90) / 10.0, 0.0, 10.0);
        $projectPerf = $this->clamp(($input['project_quality'] ?? 92) / 10.0, 0.0, 10.0);
        $assessment = $this->clamp(($input['assessment_scores'] ?? 91) / 10.0, 0.0, 10.0);
        $aiScore = $this->clamp(($input['ai_tasks_completed'] ?? 94) / 10.0, 0.0, 10.0);
        $learningStyle = strtolower((string) ($input['learning_style'] ?? 'hands-on'));

        $styleBoost = [
            'systems_architecture' => str_contains($learningStyle, 'architect') ? 1.0 : 0.3,
            'coding_execution' => str_contains($learningStyle, 'hands-on') ? 1.0 : 0.4,
            'analytical_depth' => str_contains($learningStyle, 'research') ? 1.0 : 0.2,
            'ai_innovation' => str_contains($learningStyle, 'ai') || str_contains($learningStyle, 'hands-on') ? 0.8 : 0.3,
            'demo_communication' => str_contains($learningStyle, 'collab') ? 1.0 : 0.2,
        ];

        $candidateVector = [
            'systems_architecture' => $this->clamp($projectPerf + ($styleBoost['systems_architecture'] ?? 0.3), 0.0, 10.0),
            'coding_execution' => $this->clamp($skillScore + ($styleBoost['coding_execution'] ?? 0.5), 0.0, 10.0),
            'analytical_depth' => $this->clamp($assessment + ($styleBoost['analytical_depth'] ?? 0.2), 0.0, 10.0),
            'leadership_ownership' => $this->clamp(($projectPerf * 0.6) + ($assessment * 0.3), 0.0, 10.0),
            'ai_innovation' => $this->clamp($aiScore + ($styleBoost['ai_innovation'] ?? 0.4), 0.0, 10.0),
            'domain_specialization' => $this->clamp(($skillScore * 0.5) + ($aiScore * 0.4), 0.0, 10.0),
            'cross_stack_versatility' => $this->clamp(($skillScore * 0.6) + ($projectPerf * 0.35), 0.0, 10.0),
            'documentation_rigor' => $this->clamp(($input['documentation_quality'] ?? 92) / 10.0, 0.0, 10.0),
            'debugging_resilience' => $this->clamp(($assessment * 0.5) + ($projectPerf * 0.45), 0.0, 10.0),
            'demo_communication' => $this->clamp((($input['communication_clarity'] ?? 88) / 10.0) + ($styleBoost['demo_communication'] ?? 0.2), 0.0, 10.0),
        ];

        $matches = [];
        foreach (self::ARCHETYPES as $name => $definition) {
            $similarity = $this->cosineSimilarity($candidateVector, $definition['traits']);
            $matches[] = [
                'archetype' => $name,
                'match_score' => round($similarity * 100, 1),
                'description' => $definition['description'],
                'trait_profile' => $definition['traits'],
            ];
        }

        usort($matches, fn($a, $b) => $b['match_score'] <=> $a['match_score']);

        return [
            'candidate_vector' => $candidateVector,
            'primary_archetype' => $matches[0]['archetype'],
            'secondary_archetype' => $matches[1]['archetype'],
            'archetype_scores' => $matches,
        ];
    }

    /**
     * Calculate Employability Score, AI Readiness Score, and Placement Readiness Score.
     */
    public function calculateCoreScores(array $input = []): array
    {
        $skillCompleteness = $this->clamp((float) ($input['skill_completeness'] ?? 90), 0.0, 100.0);
        $projectQuality = $this->clamp((float) ($input['project_quality'] ?? 92), 0.0, 100.0);
        $assessmentScores = $this->clamp((float) ($input['assessment_scores'] ?? 91), 0.0, 100.0);

        $employability = round(
            ($skillCompleteness * 0.40) + ($projectQuality * 0.35) + ($assessmentScores * 0.25),
            1
        );

        $aiTasksCompleted = $this->clamp((float) ($input['ai_tasks_completed'] ?? 95), 0.0, 100.0);
        $aiToolsCount = (int) ($input['ai_tools_count'] ?? 6); // Groq, OpenRouter, LlamaIndex, ChromaDB, CrewAI, LangGraph, Docling
        $aiToolsNormalized = $this->clamp(($aiToolsCount / 6.0) * 100.0, 0.0, 100.0);
        $aiReadiness = round(($aiTasksCompleted * 0.60) + ($aiToolsNormalized * 0.40), 1);

        $placement = $this->readinessService->calculatePlacementReadiness([
            'project_completion' => $input['project_completion'] ?? $projectQuality,
            'assessment_score' => $input['assessment_score'] ?? $assessmentScores,
            'cia_usage_hours' => $input['cia_usage_hours'] ?? 18,
            'documentation_quality' => $input['documentation_quality'] ?? 94,
        ]);

        return [
            'employability_score' => $employability,
            'ai_readiness_score' => $aiReadiness,
            'placement_readiness_score' => $placement['score'],
            'placement_grade' => $placement['grade'],
        ];
    }

    /**
     * Generate full Career Intelligence Report via Groq (primary) -> OpenRouter (fallback) -> Local KB,
     * and persist in `candidate_reports` store.
     */
    public function generateReport(string $candidateId, array $input = [], bool $forceFallback = false): array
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

        $candidateName = $input['candidate_name'] ?? ($candidateId === 'CYN-2026-FS-0129' ? 'Uday Reddy' : "Candidate {$candidateId}");
        $targetRole = $input['target_role'] ?? 'Full Stack Software Engineer';

        $archetypeMap = $this->scoreArchetypes($input);
        $scores = $this->calculateCoreScores($input);

        $prompt = sprintf(
            "Generate a structured Career Intelligence Report for %s (%s) targeting '%s'. "
            . "Primary Archetype: %s (%.1f%%), Secondary: %s (%.1f%%). "
            . "Employability Score: %.1f/100, AI Readiness Score: %.1f/100, Placement Readiness Score: %.1f/100 (Grade %s). "
            . "Provide: 1) Executive Summary, 2) Archetype Alignment Rationale, 3) Top 3 Role Recommendations.",
            $candidateName,
            $candidateId,
            $targetRole,
            $archetypeMap['primary_archetype'],
            $archetypeMap['archetype_scores'][0]['match_score'],
            $archetypeMap['secondary_archetype'],
            $archetypeMap['archetype_scores'][1]['match_score'],
            $scores['employability_score'],
            $scores['ai_readiness_score'],
            $scores['placement_readiness_score'],
            $scores['placement_grade']
        );

        $llmRes = $this->ciaService->ask($prompt, 'career', 'Career Intelligence Report Generation', $forceFallback);
        $narrative = $llmRes['response'] ?? '';

        $report = [
            'report_id' => 'RPT-' . strtoupper(substr(md5($candidateId . date('YmdHis')), 0, 8)),
            'candidate_id' => $candidateId,
            'candidate_name' => $candidateName,
            'target_role' => $targetRole,
            'primary_archetype' => $archetypeMap['primary_archetype'],
            'secondary_archetype' => $archetypeMap['secondary_archetype'],
            'archetype_scores' => $archetypeMap['archetype_scores'],
            'candidate_vector' => $archetypeMap['candidate_vector'],
            'scores' => $scores,
            'narrative' => $narrative,
            'provider' => $llmRes['provider'] ?? 'Groq Cloud (Primary LLM)',
            'model' => $llmRes['model'] ?? 'llama-3.3-70b-versatile',
            'fallback_triggered' => $llmRes['fallback_triggered'] ?? false,
            'created_at' => date('c'),
        ];

        $this->persistToCandidateReports($report);

        $report['status'] = 'success';
        $report['code'] = 200;
        $report['table'] = 'candidate_reports';
        $report['persisted_path'] = $this->reportsTableFile;
        $report['latency_ms'] = round((microtime(true) - $startTime) * 1000, 2);

        return $report;
    }

    /**
     * Render Career Intelligence Report as PDF using Dompdf (when installed) or pure-PHP PDF 1.4 fallback.
     */
    public function exportPdf(string $candidateId, array $input = []): string
    {
        $report = $this->getLatestReport($candidateId) ?: $this->generateReport($candidateId, $input);

        if (class_exists(\Dompdf\Dompdf::class)) {
            $dompdf = new \Dompdf\Dompdf();
            $dompdf->loadHtml($this->buildHtmlForPdf($report));
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();
            return $dompdf->output();
        }

        // Pure-PHP minimal valid PDF 1.4 fallback when vendor/dompdf is not installed
        $lines = [
            'CYNARIS CAREER INTELLIGENCE REPORT',
            "Report ID: {$report['report_id']} | Candidate: {$report['candidate_name']} ({$report['candidate_id']})",
            "Target Role: {$report['target_role']}",
            "Primary Archetype: {$report['primary_archetype']} | Secondary: {$report['secondary_archetype']}",
            "Employability Score: {$report['scores']['employability_score']}/100",
            "AI Readiness Score: {$report['scores']['ai_readiness_score']}/100",
            "Placement Readiness Score: {$report['scores']['placement_readiness_score']}/100 (Grade {$report['scores']['placement_grade']})",
            "Generated At: {$report['created_at']}",
        ];
        return $this->buildMinimalPdf($lines);
    }

    public function getLatestReport(string $candidateId): ?array
    {
        if (!file_exists($this->reportsTableFile)) {
            return null;
        }
        $rows = json_decode(file_get_contents($this->reportsTableFile), true);
        if (!is_array($rows)) {
            return null;
        }
        for ($i = count($rows) - 1; $i >= 0; $i--) {
            if (($rows[$i]['candidate_id'] ?? '') === $candidateId) {
                return $rows[$i];
            }
        }
        return null;
    }

    protected function persistToCandidateReports(array $report): void
    {
        $rows = [];
        if (file_exists($this->reportsTableFile)) {
            $decoded = json_decode(file_get_contents($this->reportsTableFile), true);
            if (is_array($decoded)) {
                $rows = $decoded;
            }
        }
        $rows[] = $report;
        file_put_contents($this->reportsTableFile, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    protected function buildHtmlForPdf(array $report): string
    {
        $name = htmlspecialchars($report['candidate_name'], ENT_QUOTES, 'UTF-8');
        $role = htmlspecialchars($report['target_role'], ENT_QUOTES, 'UTF-8');
        $narrative = nl2br(htmlspecialchars(substr($report['narrative'], 0, 2000), ENT_QUOTES, 'UTF-8'));
        return "<html><body style='font-family:sans-serif;'>"
            . "<h1>Cynaris Career Intelligence Report</h1>"
            . "<p><strong>Candidate:</strong> {$name} ({$report['candidate_id']}) | <strong>Target:</strong> {$role}</p>"
            . "<p><strong>Primary Archetype:</strong> {$report['primary_archetype']} | <strong>Employability:</strong> {$report['scores']['employability_score']}/100 | <strong>AI Readiness:</strong> {$report['scores']['ai_readiness_score']}/100 | <strong>Placement:</strong> {$report['scores']['placement_readiness_score']}/100 ({$report['scores']['placement_grade']})</p>"
            . "<hr><div>{$narrative}</div></body></html>";
    }

    protected function buildMinimalPdf(array $lines): string
    {
        $stream = "BT\n/F1 11 Tf\n50 760 Td\n16 TL\n";
        foreach ($lines as $idx => $line) {
            $safe = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
            $stream .= ($idx === 0 ? "({$safe}) Tj\n" : "T* ({$safe}) Tj\n");
        }
        $stream .= "ET";

        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n",
            "4 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream\nendobj\n",
            "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";
        return $pdf;
    }

    protected function cosineSimilarity(array $a, array $b): float
    {
        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        foreach (self::TRAIT_ATTRIBUTES as $attr) {
            $va = (float) ($a[$attr] ?? 0.0);
            $vb = (float) ($b[$attr] ?? 0.0);
            $dot += $va * $vb;
            $normA += $va * $va;
            $normB += $vb * $vb;
        }
        if ($normA <= 0.0 || $normB <= 0.0) {
            return 0.0;
        }
        return $dot / (sqrt($normA) * sqrt($normB));
    }

    protected function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }
}
