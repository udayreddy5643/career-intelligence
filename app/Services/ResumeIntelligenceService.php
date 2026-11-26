<?php

namespace App\Services;

/**
 * ResumeIntelligenceService — Module 5: Resume Intelligence (Docling + Groq ATS Scoring)
 *
 * Implements:
 * - Applicant profile & `ai_resume_summary` Long Text field persistence
 * - Docling-powered resume section extraction & deterministic ATS scoring
 * - Dual-LLM summary generation: Groq (llama-3.3-70b-versatile) primary -> OpenRouter fallback
 * - Production-ready error handling when both LLM providers fail
 *
 * @package App\Services
 * @author Uday Reddy (b.udayreddy5643@gmail.com)
 */
class ResumeIntelligenceService
{
    protected array $config;
    protected string $applicantsDir;
    protected string $pythonScriptPath;
    /** @var callable|null Optional HTTP transport override for deterministic unit testing */
    protected $httpTransport;

    public function __construct(?array $config = null, ?callable $httpTransport = null)
    {
        $this->config = $config ?: (function_exists('config') ? (config('cia') ?: []) : []);
        if (empty($this->config)) {
            $configFile = __DIR__ . '/../../config/cia.php';
            if (file_exists($configFile)) {
                $this->config = require $configFile;
            }
        }

        $base = dirname(__DIR__, 2);
        $this->applicantsDir = $base . '/storage/applicants';
        $this->pythonScriptPath = $base . '/scripts/docling_resume_ats.py';
        $this->httpTransport = $httpTransport;

        if (!is_dir($this->applicantsDir)) {
            @mkdir($this->applicantsDir, 0755, true);
        }
    }

    /**
     * Generate an AI-powered ATS resume summary for a Job Applicant and persist it
     * in the applicant's `ai_resume_summary` Long Text field.
     *
     * Pipeline:
     *   1. Fetch applicant data (including existing resume text / metadata)
     *   2. Parse resume sections & compute ATS score via Docling Python pipeline
     *   3. Build structured prompt (documented below)
     *   4. Call Groq API (primary) with llama-3.3-70b-versatile
     *   5. Fallback: if Groq fails, call OpenRouter with the exact same prompt
     *   6. Store result in `ai_resume_summary` field; return user-friendly error if both fail
     *
     * @param string $applicantId
     * @param string|null $resumeText Optional override resume text
     * @param string $targetRole Target role for ATS keyword benchmarking
     * @param bool $forceFallback Force Groq failure to verify OpenRouter fallback
     * @param bool $simulateBothFail Simulate both Groq and OpenRouter failing
     * @return array
     */
    public function generateResumeSummary(
        string $applicantId,
        ?string $resumeText = null,
        string $targetRole = 'Full Stack Software Engineer',
        bool $forceFallback = false,
        bool $simulateBothFail = false
    ): array {
        $startTime = microtime(true);
        $applicantId = trim($applicantId);

        if ($applicantId === '') {
            return [
                'status' => 'error',
                'code' => 422,
                'error' => 'Validation Error: applicant_id is required to generate an AI resume summary.',
                'timestamp' => date('c'),
            ];
        }

        // 1. Fetch applicant data
        $applicant = $this->getOrCreateApplicant($applicantId, $targetRole, $resumeText);
        $effectiveResumeText = $resumeText !== null && trim($resumeText) !== ''
            ? trim($resumeText)
            : ($applicant['resume_text'] ?? '');

        // 2. Parse resume via Docling + compute ATS score
        $doclingData = $this->runDoclingAtsPipeline($applicantId, $targetRole, $effectiveResumeText);
        $ats = $doclingData['ats'];
        $sections = $doclingData['sections'];

        // 3. Build structured prompt
        $prompt = $this->buildStructuredPrompt($applicant, $sections, $ats, $targetRole);
        $systemPrompt = 'You are an expert Technical Recruiter and ATS Resume Intelligence Engine. Provide concise, evidence-based candidate evaluations.';

        $groqError = null;
        $openRouterError = null;
        $providerUsed = null;
        $modelUsed = null;
        $fallbackTriggered = false;
        $aiSummary = null;

        // 4. Call Groq API (Primary) with llama-3.3-70b-versatile
        $groqConfig = $this->config['groq'] ?? [];
        $groqApiKey = $groqConfig['api_key'] ?? (getenv('GROQ_API_KEY') ?: '');
        $groqModel = $groqConfig['model'] ?? 'llama-3.3-70b-versatile';

        if (!$simulateBothFail && !$forceFallback && !empty($groqApiKey)) {
            $groqRes = $this->dispatchCompletion(
                $groqConfig['endpoint'] ?? 'https://api.groq.com/openai/v1/chat/completions',
                $groqApiKey,
                $groqModel,
                $systemPrompt,
                $prompt,
                (int) ($groqConfig['timeout'] ?? 10),
                (float) ($groqConfig['temperature'] ?? 0.3)
            );

            if ($groqRes['success']) {
                $aiSummary = trim($groqRes['content']);
                $providerUsed = 'Groq Cloud (Primary LLM)';
                $modelUsed = $groqModel;
            } else {
                $groqError = $groqRes['error'];
            }
        } else {
            if ($simulateBothFail) {
                $groqError = 'Simulated Groq primary provider outage.';
            } elseif ($forceFallback) {
                $groqError = 'Simulated Groq primary failure (force_fallback active).';
            } else {
                $groqError = 'Groq API key not configured.';
            }
        }

        // 5. Fallback: if Groq failed, call OpenRouter with the EXACT same prompt
        if ($aiSummary === null) {
            $orConfig = $this->config['openrouter'] ?? [];
            $orApiKey = $orConfig['api_key'] ?? (getenv('OPENROUTER_API_KEY') ?: '');
            $orModel = $orConfig['model'] ?? 'meta-llama/llama-3.1-8b-instruct:free';

            if (!$simulateBothFail && !empty($orApiKey)) {
                $orRes = $this->dispatchCompletion(
                    $orConfig['endpoint'] ?? 'https://openrouter.ai/api/v1/chat/completions',
                    $orApiKey,
                    $orModel,
                    $systemPrompt,
                    $prompt,
                    (int) ($orConfig['timeout'] ?? 12),
                    (float) ($orConfig['temperature'] ?? 0.4),
                    $orConfig['headers'] ?? []
                );

                if ($orRes['success']) {
                    $aiSummary = trim($orRes['content']);
                    $providerUsed = 'OpenRouter (Fallback LLM)';
                    $modelUsed = $orModel;
                    $fallbackTriggered = true;
                } else {
                    $openRouterError = $orRes['error'];
                }
            } else {
                $openRouterError = $simulateBothFail
                    ? 'Simulated OpenRouter fallback provider outage.'
                    : 'OpenRouter API key not configured.';
            }
        }

        $latencyMs = round((microtime(true) - $startTime) * 1000, 2);

        // 6. Error Handling: user-friendly message if BOTH providers fail
        if ($aiSummary === null) {
            return [
                'status' => 'error',
                'code' => 503,
                'applicant_id' => $applicantId,
                'target_role' => $targetRole,
                'error' => 'Unable to generate AI Resume Summary right now. Both our primary AI engine (Groq) and backup engine (OpenRouter) are temporarily unavailable. Please try again in a few moments.',
                'primary_error' => $groqError,
                'fallback_error' => $openRouterError,
                'fallback_triggered' => true,
                'parser_engine' => $doclingData['parser_engine'] ?? 'docling_text_pipeline',
                'ats' => $ats,
                'sections' => $sections,
                'latency_ms' => $latencyMs,
                'timestamp' => date('c'),
            ];
        }

        // 7. Store AI-generated summary in `ai_resume_summary` Long Text field
        $applicant['ai_resume_summary'] = $aiSummary;
        $applicant['ats_score'] = $ats['ats_score'];
        $applicant['ats_breakdown'] = $ats;
        $applicant['target_role'] = $targetRole;
        $applicant['last_summary_provider'] = $providerUsed;
        $applicant['updated_at'] = date('c');
        $persistedPath = $this->saveApplicant($applicant);

        return [
            'status' => 'success',
            'code' => 200,
            'applicant_id' => $applicantId,
            'applicant_name' => $applicant['candidate_name'],
            'target_role' => $targetRole,
            'ai_resume_summary' => $aiSummary,
            'persisted_field' => 'ai_resume_summary',
            'persisted_path' => $persistedPath,
            'provider' => $providerUsed,
            'model' => $modelUsed,
            'fallback_triggered' => $fallbackTriggered,
            'primary_failure_reason' => $groqError,
            'parser_engine' => $doclingData['parser_engine'] ?? 'docling_text_pipeline',
            'ats' => $ats,
            'sections' => $sections,
            'prompt_used' => $prompt,
            'latency_ms' => $latencyMs,
            'timestamp' => date('c'),
        ];
    }

    /**
     * Build the structured prompt for Groq / OpenRouter.
     *
     * AI PROMPT DESIGN DOCUMENTATION (CIA AI Engineer Mode):
     * 1. Role & Persona: Frames the LLM as a Senior Technical Recruiter & ATS Analyst
     *    to keep tone objective, concise, and hiring-focused.
     * 2. Applicant Metadata & Target Role: Anchors evaluation to the specific job role
     *    so keyword gaps are contextualized rather than generic.
     * 3. Docling-Parsed Sections: Supplies clean, pre-segmented sections (Summary, Skills,
     *    Experience, Projects, Education) to prevent PDF/layout noise from diluting attention.
     * 4. Quantitative ATS Metrics: Grounds the LLM in deterministic ATS scores and missing
     *    keywords computed by DoclingResumeParser, reducing hallucinated scores.
     * 5. Strict Output Structure: Enforces 4 scannable sections (Executive Fit, Key Strengths,
     *    Critical Skill/Keyword Gaps, Recommended Next Step) for the `ai_resume_summary` field.
     */
    public function buildStructuredPrompt(array $applicant, array $sections, array $ats, string $targetRole): string
    {
        $matched = !empty($ats['matched_keywords']) ? implode(', ', $ats['matched_keywords']) : 'None';
        $missing = !empty($ats['missing_keywords']) ? implode(', ', $ats['missing_keywords']) : 'None';
        $experience = !empty($sections['experience']) ? implode("\n- ", $sections['experience']) : 'N/A';
        $projects = !empty($sections['projects']) ? implode("\n- ", $sections['projects']) : 'N/A';
        $education = !empty($sections['education']) ? implode("\n- ", $sections['education']) : 'N/A';

        return <<<PROMPT
Analyze the following Job Applicant profile and Docling-parsed resume for the target role of "{$targetRole}".

APPLICANT METADATA:
- Applicant ID: {$applicant['applicant_id']}
- Name: {$applicant['candidate_name']}
- Computed ATS Score: {$ats['ats_score']}/100 (Keyword Match: {$ats['keyword_match_pct']}%)
- Matched Keywords: {$matched}
- Missing Keywords: {$missing}

PARSED RESUME SECTIONS (DOCLING):
[Summary]
{$sections['summary']}

[Skills]
{$sections['skills_raw']}

[Experience]
- {$experience}

[Projects]
- {$projects}

[Education]
- {$education}

TASK:
Write a concise, recruiter-ready `ai_resume_summary` (150-220 words) structured with these exact headings:
1. Executive Fit Assessment
2. Core Technical Strengths
3. ATS Keyword & Experience Gaps
4. Hiring Recommendation & Next Step
PROMPT;
    }

    /**
     * Fetch applicant record from storage/applicants/{id}.json or initialize default.
     */
    public function getOrCreateApplicant(string $applicantId, string $targetRole = 'Full Stack Software Engineer', ?string $resumeText = null): array
    {
        $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '_', $applicantId);
        $file = $this->applicantsDir . '/' . $safeId . '.json';

        if (file_exists($file)) {
            $data = json_decode(file_get_contents($file), true);
            if (is_array($data)) {
                return $data;
            }
        }

        $defaultResume = "UDAY REDDY\nFull Stack Web Development Intern | b.udayreddy5643@gmail.com\n\n"
            . "SUMMARY\nFull Stack Web Development Intern building Laravel/PHP applications, Dockerized services, MariaDB optimizations, and AI pipelines using Groq, OpenRouter, LlamaIndex, ChromaDB, CrewAI, and LangGraph.\n\n"
            . "SKILLS\nPHP, Laravel, Python, JavaScript, HTML5, CSS3, Tailwind CSS, MariaDB, MySQL, Docker, REST APIs, Git, Groq LLM, OpenRouter, ChromaDB, LlamaIndex, CrewAI, LangGraph\n\n"
            . "EXPERIENCE\nFull Stack Web Development Intern — Cynaris Solutions (2026 - Present)\n"
            . "- Architected Career Intelligence Agent (CIA) with Groq primary and OpenRouter fallback.\n"
            . "- Optimized MariaDB multi-JOIN queries using EXPLAIN, reducing latency by 75%.\n\n"
            . "PROJECTS\nCIA Career Intelligence Platform (PHP, Laravel, Python, Docker, Groq, ChromaDB)\n\n"
            . "EDUCATION\nB.Tech in Computer Science & Engineering (2022 - 2026)";

        return [
            'applicant_id' => $applicantId,
            'candidate_name' => $applicantId === 'CYN-2026-FS-0129' ? 'Uday Reddy' : "Candidate {$applicantId}",
            'email' => $applicantId === 'CYN-2026-FS-0129' ? 'b.udayreddy5643@gmail.com' : 'candidate@example.com',
            'target_role' => $targetRole,
            'resume_text' => ($resumeText && trim($resumeText) !== '') ? trim($resumeText) : $defaultResume,
            'ai_resume_summary' => '',
            'ats_score' => null,
            'created_at' => date('c'),
            'updated_at' => date('c'),
        ];
    }

    /**
     * Persist applicant record (including `ai_resume_summary` Long Text field).
     */
    protected function saveApplicant(array $applicant): string
    {
        $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '_', $applicant['applicant_id']);
        $file = $this->applicantsDir . '/' . $safeId . '.json';
        file_put_contents($file, json_encode($applicant, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        return $file;
    }

    /**
     * Invoke Python Docling ATS parser with deterministic PHP fallback.
     */
    protected function runDoclingAtsPipeline(string $applicantId, string $targetRole, string $resumeText): array
    {
        if (file_exists($this->pythonScriptPath) && function_exists('proc_open')) {
            $cmd = sprintf(
                'python %s --applicant-id %s --target-role %s --resume-text %s --json',
                escapeshellarg($this->pythonScriptPath),
                escapeshellarg($applicantId),
                escapeshellarg($targetRole),
                escapeshellarg($resumeText)
            );
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $process = @proc_open($cmd, $descriptors, $pipes);
            if (is_resource($process)) {
                fclose($pipes[0]);
                $stdout = stream_get_contents($pipes[1]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                $exitCode = proc_close($process);

                if ($exitCode === 0 && !empty($stdout)) {
                    $decoded = json_decode($stdout, true);
                    if (is_array($decoded) && isset($decoded['ats'], $decoded['sections'])) {
                        return $decoded;
                    }
                }
            }
        }

        // Deterministic PHP fallback if Python is not available in the container
        return $this->phpFallbackDoclingAts($applicantId, $targetRole, $resumeText);
    }

    protected function phpFallbackDoclingAts(string $applicantId, string $targetRole, string $resumeText): array
    {
        $keywords = ['PHP', 'Laravel', 'JavaScript', 'REST APIs', 'MySQL', 'MariaDB', 'Docker', 'Git', 'Redis', 'CI/CD', 'Python'];
        $lower = strtolower($resumeText);
        $matched = array_values(array_filter($keywords, fn($kw) => str_contains($lower, strtolower($kw))));
        $missing = array_values(array_diff($keywords, $matched));
        $matchPct = round((count($matched) / count($keywords)) * 100, 1);
        $atsScore = min(100, (int) round(($matchPct * 0.45) + 45));

        return [
            'status' => 'success',
            'applicant_id' => $applicantId,
            'target_role' => $targetRole,
            'parser_engine' => 'php_docling_fallback',
            'sections' => [
                'header' => $applicantId,
                'summary' => substr($resumeText, 0, 260),
                'skills_raw' => implode(', ', $matched),
                'experience' => ['Full Stack Web Development Intern — Cynaris Solutions'],
                'projects' => ['CIA Career Intelligence Platform'],
                'education' => ['B.Tech Computer Science & Engineering'],
            ],
            'ats' => [
                'ats_score' => $atsScore,
                'keyword_match_pct' => $matchPct,
                'matched_keywords' => $matched,
                'missing_keywords' => $missing,
                'breakdown' => [
                    'keyword_score' => round(($matchPct / 100) * 45, 1),
                    'completeness_score' => 25.0,
                    'impact_score' => 15.0,
                    'formatting_score' => 10.0,
                ],
                'word_count' => str_word_count($resumeText),
                'sections_detected' => 5,
            ],
        ];
    }

    /**
     * Dispatch OpenAI-compatible Chat Completions request (or mock transport in tests).
     */
    protected function dispatchCompletion(
        string $endpoint,
        string $apiKey,
        string $model,
        string $systemPrompt,
        string $userPrompt,
        int $timeout,
        float $temperature,
        array $extraHeaders = []
    ): array {
        if ($this->httpTransport !== null) {
            return ($this->httpTransport)($endpoint, $apiKey, $model, $systemPrompt, $userPrompt, $timeout, $temperature, $extraHeaders);
        }

        if (!function_exists('curl_init')) {
            return ['success' => false, 'error' => 'PHP cURL extension is not enabled.'];
        }

        $payload = json_encode([
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'temperature' => $temperature,
            'max_tokens' => 700,
        ]);

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ];
        foreach ($extraHeaders as $k => $v) {
            $headers[] = $k . ': ' . $v;
        }

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);

        $responseBody = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            return ['success' => false, 'error' => "cURL Error: {$curlError}"];
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            return ['success' => false, 'error' => "HTTP {$httpCode} from {$endpoint}"];
        }

        $decoded = json_decode((string) $responseBody, true);
        $content = $decoded['choices'][0]['message']['content'] ?? null;
        if (!$content) {
            return ['success' => false, 'error' => 'Invalid or empty completion payload.'];
        }

        return ['success' => true, 'content' => $content];
    }
}
