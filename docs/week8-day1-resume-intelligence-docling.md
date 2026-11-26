# Week 8 Day 1 — Module 5: Resume Intelligence (Docling + Groq ATS Scoring)

**Branch**: `feat/cynaris-w8d1-uday-b`  
**Candidate**: Uday Reddy (`udayreddy5643` / `b.udayreddy5643@gmail.com`)  
**Module**: Project 4: CIA Career Intelligence — Report & Deployment (Day 1)

---

## 1. Architecture Overview

Module 5 integrates **Docling-style structured resume parsing**, **deterministic ATS scoring**, and a **resilient dual-LLM summary pipeline** (**Groq `llama-3.3-70b-versatile` primary** → **OpenRouter fallback**) into the CIA Career Intelligence portal.

```
[ Candidate / Recruiter UI: "Generate AI Summary" ]
                       │
                       ▼  POST /candidate/cia/career/resume-summary
       [ CiaController::resumeSummary() ]
                       │
                       ▼
     [ ResumeIntelligenceService::generateResumeSummary($applicantId) ]
       ├── 1. Fetch Applicant Profile (storage/applicants/{id}.json)
       ├── 2. Run Docling ATS Parser (scripts/docling_resume_ats.py)
       │      └── Extracts sections + computes ATS Score (0–100)
       ├── 3. Build Structured Prompt
       ├── 4. Call Groq API (llama-3.3-70b-versatile) [Primary]
       ├── 5. Fallback: Call OpenRouter with SAME prompt if Groq fails
       ├── 6. Error Handling: Return user-friendly HTTP 503 message if both fail
       └── 7. Persist `ai_resume_summary` Long Text field to applicant record
```

---

## 2. Files Added / Modified

- [scripts/docling_resume_ats.py](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/scripts/docling_resume_ats.py) — `DoclingResumeParser` (PDF via `docling`/`pypdf` or text/Markdown) + deterministic ATS scorer.
- [app/Services/ResumeIntelligenceService.php](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/app/Services/ResumeIntelligenceService.php) — `generateResumeSummary()`, structured prompt builder, Groq primary + OpenRouter fallback, `ai_resume_summary` persistence, and 503 error handling.
- [app/Http/Controllers/Web/CiaController.php](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/app/Http/Controllers/Web/CiaController.php) — `resumeSummary()` endpoint handler.
- [routes/web.php](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/routes/web.php) — `/candidate/cia/career/resume-summary` and `/api/cia/resume-summary`.
- [resources/views/candidate/cia.blade.php](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/resources/views/candidate/cia.blade.php) — Module 5 UI card with **Generate AI Summary** button, ATS breakdown cards, `ai_resume_summary` display, and error alert banner.
- [cli_test_w8d1.php](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/cli_test_w8d1.php) — 6-test CLI verification suite.

---

## 3. CIA Interactions Log

### Interaction 1: CIA → AI Engineer Mode (Prompt Design)
- **Goal**: Design a deterministic, low-hallucination prompt for ATS resume summarization.
- **Design Decisions**:
  1. **Role Anchoring**: Senior Technical Recruiter & ATS Analyst persona.
  2. **Pre-computed Grounding**: Injects Docling-parsed sections and exact ATS score / matched & missing keywords so the LLM does not invent scores.
  3. **Strict 4-Part Output Schema**: Executive Fit Assessment, Core Technical Strengths, ATS Keyword & Experience Gaps, Hiring Recommendation & Next Step.

### Interaction 2: CIA → Code Mode (Error Handling & Resilience Review)
- **Checks Verified**:
  - Empty `applicant_id` rejected with HTTP 422 validation error.
  - Groq failure (timeout, HTTP 429/5xx, or `force_fallback`) seamlessly retries OpenRouter using the **exact same prompt**.
  - When both Groq and OpenRouter fail (`simulate_both_fail` or dual outage), returns HTTP 503 with a clean, user-friendly message without exposing raw stack traces or API keys.
  - Zero hardcoded secrets; all keys read from environment/config (`GROQ_API_KEY`, `OPENROUTER_API_KEY`).

---

## 4. Self-Review Checklist

- [x] `ai_resume_summary` Long Text field added to applicant record and persisted on generation
- [x] `generateResumeSummary($applicantId)` / `generate_resume_summary(applicant_id)` implemented
- [x] Groq `llama-3.3-70b-versatile` primary + OpenRouter fallback with identical prompt
- [x] User-friendly error handling when both providers fail
- [x] **Generate AI Summary** button & UI panel added to `cia.blade.php`
- [x] AI prompt documented in code comments
- [x] No hardcoded secrets, API keys, or passwords in code

---

## 5. Viva Voce Questions & Answers

1. **Explain the prompt you wrote. Why did you structure it that way?**  
   The prompt separates *Applicant Metadata & Quantitative ATS Metrics*, *Docling-Parsed Resume Sections*, and a *4-Heading Output Contract*. Grounding the LLM in pre-computed ATS scores and keyword diffs prevents score hallucination, while pre-segmented Docling sections keep the LLM focused on skills and measurable impact rather than raw PDF formatting noise.

2. **How does your fallback mechanism work? Demonstrate it by disabling Groq.**  
   `ResumeIntelligenceService::generateResumeSummary()` attempts Groq (`llama-3.3-70b-versatile`) first. If Groq returns an error, times out, or `force_fallback=true` is passed (or `GROQ_API_KEY` is disabled), it logs the failure reason and dispatches the **exact same prompt** to OpenRouter. If OpenRouter also fails, it returns a 503 response with a user-friendly banner in the UI.

3. **What are the risks of relying on an LLM API in a production application?**  
   - **Availability & Rate Limits (HTTP 429 / 5xx)**: Mitigated with dual-provider failover (Groq → OpenRouter) and timeouts.
   - **Latency & Cost Spikes**: Mitigated with `max_tokens` caps, caching persisted `ai_resume_summary` results, and async queues for batch resumes.
   - **Hallucination / Prompt Injection**: Mitigated by grounding with deterministic Docling ATS metrics and structured output headings.
   - **PII / Data Privacy**: Resumes contain PII; production deployments must avoid logging raw resume text or API keys.
