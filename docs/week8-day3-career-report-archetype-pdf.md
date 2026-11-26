# Week 8 Day 3 — Career Intelligence Report: Archetype Map + Employability Score + PDF

**Branch**: `feat/cynaris-w8d3-uday-b`  
**Candidate**: Uday Reddy (`udayreddy5643` / `b.udayreddy5643@gmail.com`)  
**Module**: Project 4: CIA Career Intelligence — Report & Deployment (Day 3)

---

## 1. Architecture & Archetype Model

### 6 Career Archetypes (10 Attributes Scored 0–10)
`Builder`, `Analyst`, `Leader`, `Innovator`, `Specialist`, and `Generalist` — each defined across 10 attributes (`systems_architecture`, `coding_execution`, `analytical_depth`, `leadership_ownership`, `ai_innovation`, `domain_specialization`, `cross_stack_versatility`, `documentation_rigor`, `debugging_resilience`, `demo_communication`).

`CareerReportService::scoreArchetypes()` projects the intern's skill completeness, project quality, assessment scores, AI tasks completed, and learning style into a 10-D candidate vector and ranks all 6 archetypes via **cosine similarity**.

### Core Scores
- **Employability Score**: `40% Skill Completeness + 35% Project Quality + 25% Assessment Scores`
- **AI Readiness Score**: `60% AI Tasks Completed + 40% AI Tools Used`
- **Placement Readiness Score**: Delegated to `ReadinessScoringService`

### Persistence & PDF Export
- Reports stored in `candidate_reports` (`storage/reports/candidate_reports.json`).
- Exported via `Dompdf\Dompdf` when `dompdf/dompdf` is installed, with a pure-PHP `%PDF-1.4` generator fallback.

---

## 2. Business Process Map (Lead → Closure)

```
[1. Lead / Candidate Onboarding]
        │  Profile + Resume + Target Role captured
        ▼
[2. Skill Gap & Docling ATS Evaluation]
        │  LlamaIndex RAG + Docling parser compute gaps & ATS score
        ▼
[3. Readiness & Archetype Scoring]
        │  Placement, Interview, Employability, AI Readiness + 6-Archetype Map
        ▼
[4. AI Career Report Generation & PDF Export]
        │  Groq (primary) -> OpenRouter (fallback) narrative stored in candidate_reports
        ▼
[5. Closure / Placement Shortlisting]
           Admin CSV roster & PDF report shared with hiring panel
```

---

## 3. Notes on 2 Existing Automation Rules

1. **Dual-LLM Automatic Failover Rule (`CiaService::ask`)**: Automatically intercepts primary Groq (`llama-3.3-70b-versatile`) HTTP errors, timeouts, or rate limits (HTTP 429) and re-routes the identical prompt to OpenRouter (`llama-3.1-8b-instruct:free`), falling back to the local deterministic KB if both external APIs are unreachable.
2. **Candidate Report Persistence & Audit Logging Rule**: Every generated Career Intelligence Report is automatically appended to `candidate_reports` (`storage/reports/candidate_reports.json`) and logged in the UI CIA Interaction Audit Log with provider, model, latency, and fallback status.

---

## 4. CIA Interactions Log

- **Interaction 1 (CIA → Full Stack Mentor Mode)**: Reviewed separation of `CareerReportService` from `ReadinessScoringService` and `CiaController` to avoid duplicating placement score math.
- **Interaction 2 (CIA → Code Mode)**: Checked zero-norm division guard in `cosineSimilarity()` and `htmlspecialchars()` escaping in `buildHtmlForPdf()`.

---

## 5. Self-Review Checklist

- [x] 6 Career Archetypes defined with 10 attributes (0–10) each
- [x] Cosine similarity archetype scoring algorithm implemented
- [x] Employability, AI Readiness, and Placement Readiness scores computed
- [x] Groq primary + OpenRouter fallback narrative generation
- [x] PDF export (`Dompdf` + PDF 1.4 fallback) and `candidate_reports` persistence
- [x] No hardcoded secrets, API keys, or passwords in code
- [x] CIA used minimum twice and logged

---

## 6. Viva Voce Questions & Answers

1. **How does your skill gap analysis calculate the gap score?**  
   It computes a weighted average of Core Competencies (70%) and Elective Competencies (30%) against target role taxonomies retrieved via LlamaIndex RAG.
2. **Why did you choose ChromaDB for the vector store? What alternatives exist?**  
   ChromaDB offers lightweight local/client-server 384-D (`all-MiniLM-L6-v2`) HNSW indexing with zero setup friction. Alternatives include `pgvector`, `Pinecone`, `Qdrant`, and `Milvus`.
3. **How would this Career Intelligence module scale to 10,000 users?**  
   Offload LLM report & PDF generation to Redis/RabbitMQ async queue workers, cache frequent archetype/taxonomy embeddings in Redis, run stateless PHP-FPM/Nginx containers behind an ALB with autoscaling, and enforce Token Bucket rate limiting.
