# Week 8 Day 2 — Module 6 & 7: Placement Readiness Score + Interview Readiness Score

**Branch**: `feat/cynaris-w8d2-uday-b`  
**Candidate**: Uday Reddy (`udayreddy5643` / `b.udayreddy5643@gmail.com`)  
**Module**: Project 4: CIA Career Intelligence — Report & Deployment (Day 2)

---

## 1. Scoring Formulas & Grading

### Placement Readiness Score (0–100)
$$\text{Placement} = 0.40(\text{Project \%}) + 0.30(\text{Assessments}) + 0.10\left(\min\left(100, \frac{\text{CIA Hours}}{20}\times 100\right)\right) + 0.20(\text{Documentation})$$

### Interview Readiness Score (0–100)
$$\text{Interview} = 0.40(\text{Viva}) + 0.30(\text{Code Review}) + 0.20(\text{Demo Clarity}) + 0.10(\text{Git Workflow})$$

### Letter Grades
- **A**: `85.0 – 100.0`
- **B**: `70.0 – 84.9`
- **C**: `55.0 – 69.9`
- **D**: `< 55.0`

---

## 2. Files Added / Modified

- [app/Services/ReadinessScoringService.php](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/app/Services/ReadinessScoringService.php) — Weighted Placement & Interview scoring, `A/B/C/D` grading, DB/JSON persistence (`storage/readiness/{id}.json`), AI-generated Top 3 improvement actions via `CiaService`, Admin cohort roster, and CSV export with formula-injection protection.
- [app/Http/Controllers/Web/CiaController.php](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/app/Http/Controllers/Web/CiaController.php) — `readinessScore()`, `readinessRoster()`, `exportReadinessCsv()`.
- [routes/web.php](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/routes/web.php) — Student scoring, Admin roster, and CSV export endpoints.
- [resources/views/candidate/cia.blade.php](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/resources/views/candidate/cia.blade.php) — Student View (score cards + Top 3 AI actions) and Admin View (all-intern table + Export as CSV).
- [cli_test_w8d2.php](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/cli_test_w8d2.php) — 6-test automated verification suite.

---

## 3. CIA Interactions Log

### Interaction 1: CIA → Full Stack Mentor Mode (Code Review)
- **Focus**: Separation of concerns between `ReadinessScoringService`, `CiaController`, and Blade UI.
- **Outcome**: Confirmed deterministic weighted math lives in `ReadinessScoringService`, controller handles request parsing/CSV headers, and persisted scores merge seamlessly into the Admin roster.

### Interaction 2: CIA → Code Mode (Edge Cases)
- **Edge Cases Identified & Handled**:
  - Out-of-bounds inputs (`>100` or `<0`) clamped to `[0, 100]` via `clampScore()`.
  - CIA usage hours exceeding the 20-hour benchmark capped at `100%` so extra hours don't distort total score past 100.
  - CSV formula injection (`=`, `+`, `-`, `@` prefixes) neutralized in `exportCsv()`.
  - Empty `candidate_id` rejected with HTTP `422`.

---

## 4. Self-Review Checklist

- [x] Placement Readiness weighted formula (40% / 30% / 10% / 20%) implemented and persisted
- [x] Interview Readiness weighted formula (40% / 30% / 20% / 10%) implemented
- [x] Letter grades (`A/B/C/D`) and AI-generated Top 3 improvement actions
- [x] Admin View table of all interns + CSV export
- [x] Student View personal score card with breakdown + Top 3 AI actions
- [x] No hardcoded secrets, API keys, or passwords in code
- [x] CIA used minimum twice and logged

---

## 5. Viva Voce Questions & Answers

1. **Walk me through your implementation — what did you build and why did you structure it that way?**  
   I isolated all scoring math, clamping, letter-grade mapping, persistence, and CSV serialization inside `ReadinessScoringService`. `CiaController` exposes clean REST endpoints for Student scoring, Admin roster retrieval, and CSV download, while `cia.blade.php` toggles between Student and Admin views without page reloads.

2. **What was the most challenging part and how did you solve it?**  
   Normalizing heterogeneous metrics (e.g., `cia_usage_hours` in raw hours vs percentage metrics) and keeping CSV exports safe from spreadsheet formula injection. I normalized CIA hours against a 20-hour benchmark clamped to `[0, 100]` and escaped leading `=`, `+`, `-`, `@` characters in `exportCsv()`.

3. **If you had one more day, what would you improve?**  
   Add historical score snapshots to plot week-over-week readiness trendlines and role-based middleware separating Student vs Admin routes.
