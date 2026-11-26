# Week 8 Day 4 — CIA Memory Layer: ChromaDB Persistent Intern Profile

**Branch**: `feat/cynaris-w8d4-uday-b`  
**Candidate**: Uday Reddy (`udayreddy5643` / `b.udayreddy5643@gmail.com`)  
**Module**: Project 4: CIA Career Intelligence — Report & Deployment (Day 4)

---

## 1. Architecture Overview

The **CIA Memory Layer** adds persistent semantic memory over intern progress, skills, and milestones using two ChromaDB-compatible 384-D vector collections (`all-MiniLM-L6-v2`):
1. **`cynaris_intern_memory`**: Stores timestamped intern progress events, verified skills, and dense embeddings in `storage/chromadb/cynaris_intern_memory.json`.
2. **`cynaris_internship_roles`**: Stores 20 seeded internship role profiles (`role`, `required_skills`, `nice_to_have`, `description`) and powers `POST /candidate/cia/career/match-internships` for top-5 cosine similarity role matching with match % and missing skills.

---

## 2. Files Added / Modified

- [scripts/chromadb_intern_memory.py](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/scripts/chromadb_intern_memory.py) — Python `ChromaDbInternMemory` manager (`upsert`, `query`, `profile`) reusing 384-D `all-MiniLM-L6-v2` embeddings.
- [app/Services/InternMemoryService.php](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/app/Services/InternMemoryService.php) — `upsertMemory()`, `queryMemory()` (cosine retrieval + `CiaService` reasoning), and `getProfileHistory()`.
- [app/Http/Controllers/Web/CiaController.php](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/app/Http/Controllers/Web/CiaController.php) — `memoryUpsert()`, `memoryQuery()`, `memoryProfile()`, alongside `matchInternships()`.
- [routes/web.php](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/routes/web.php) — `/candidate/cia/memory/*` and `/api/cia/memory/*` routes.
- [resources/views/candidate/cia.blade.php](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/resources/views/candidate/cia.blade.php) — CIA Memory Layer UI card (store milestone + semantic query reasoning).
- [cli_test_w8d4.php](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/cli_test_w8d4.php) — 6-test verification suite.

---

## 3. CIA Interactions Log

- **Interaction 1 (CIA → Full Stack Mentor Mode)**: Reviewed cross-collection design separating `cynaris_intern_memory` (append-only intern timeline) from `cynaris_internship_roles` (seeded 20-role catalog).
- **Interaction 2 (CIA → Code Mode)**: Checked input validation (`422` on empty `content`/`query`), unit-vector L2 normalization before dot-product cosine similarity, and stripping 384-float embeddings from API responses to keep JSON payloads lightweight.

---

## 4. Self-Review Checklist

- [x] `cynaris_internship_roles` seeded with 20 internship roles & `POST /candidate/cia/career/match-internships` returning top 5 with match % and missing skills
- [x] `cynaris_intern_memory` persistent ChromaDB intern profile implemented
- [x] 384-D `all-MiniLM-L6-v2` embeddings (with deterministic fallback)
- [x] CIA reasoning over retrieved persistent memory entries
- [x] No hardcoded secrets, API keys, or passwords in code
- [x] CIA used minimum twice and logged

---

## 5. Viva Voce Questions & Answers

1. **Walk me through your implementation — what did you build and why did you structure it that way?**  
   I implemented `InternMemoryService` and `scripts/chromadb_intern_memory.py` to persist timestamped intern milestones and skills as 384-D dense vectors in `cynaris_intern_memory`, separate from the 20-role `cynaris_internship_roles` catalog. On every query, top-k memories are retrieved via cosine similarity and passed as grounded context to `CiaService` (Groq → OpenRouter → Local KB).

2. **What was the most challenging part and how did you solve it?**  
   Keeping vector search deterministic and zero-dependency across both Python and PHP runtimes without inflating API payloads. I L2-normalized all 384-D embeddings at write time and stripped raw embedding arrays from JSON HTTP responses.

3. **If you had one more day, what would you improve?**  
   Add time-decay weighting to cosine similarity scores so recent milestones rank higher than older ones, and hook `InternshipMatchingService` directly to read `verified_skills` from `InternMemoryService`.
