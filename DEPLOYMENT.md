# Deployment Guide — CIA Career Intelligence

**Candidate**: Uday Reddy (`udayreddy5643` / `b.udayreddy5643@gmail.com`)  
**Branch**: `feat/cynaris-w8d5-uday-b`  
**Platform Chosen**: **Render** (Docker Web Service via `render.yaml`) — with equivalent **Railway** support via `railway.toml`.

---

## 1. Why Render / Railway (Docker Runtime)

The Career Intelligence platform combines a **PHP 8.2** web/API layer (`public/index.php`, `app/Services/*`, `CiaController`) with **Python 3** AI/vector scripts (`scripts/docling_resume_ats.py`, `scripts/chromadb_intern_memory.py`, `scripts/langgraph_learning_path.py`, etc.). Using a single Docker image (`Dockerfile`) guarantees both PHP 8.2 and Python 3 runtimes are available together in production.

---

## 2. Deployment Steps (Render)

1. **Connect GitHub Fork**: Push `main` (or `feat/cynaris-w8d5-uday-b`) to `udayreddy5643/career-intelligence`.
2. **Create Render Blueprint / Web Service**:
   - In Render Dashboard → **New +** → **Blueprint** (auto-detects [render.yaml](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/render.yaml)) or **Web Service** → **Docker**.
   - Branch: `main` (or `production`).
   - Health Check Path: `/api/cia/status`.
3. **Configure Environment Variables in Platform Dashboard** (never commit secrets to Git).
4. **Deploy & Verify**:
   - Confirm `GET /api/cia/status` returns HTTP `200` with `{"status":"healthy"}`.
   - Open `/candidate/cia` and verify Modules 1–7, Resume Intelligence, Career Report PDF export, and ChromaDB Memory Layer load with zero console errors.
   - Record your assigned `<service>.onrender.com` URL in [README.md](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/README.md).

### Alternative: Railway
1. Connect `udayreddy5643/career-intelligence` in Railway → **Deploy from GitHub repo**.
2. Railway automatically uses [railway.toml](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/railway.toml) and [Dockerfile](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/Dockerfile).
3. Add the required environment variables in Railway **Variables** tab and generate a public domain.

### Local Production Container Verification
```bash
docker build -t cia-career-intelligence .
docker run --rm -p 8000:8000 -e APP_ENV=production cia-career-intelligence
# Visit http://localhost:8000/candidate/cia and http://localhost:8000/api/cia/status
```

---

## 3. Required Environment Variables (Names Only)

Configure these in the Render / Railway dashboard (see [.env.example](file:///c:/Users/Uday%20Reddy/Documents/Codex/2026-10-14/referenced-chatgpt-conversation-this-is-an/work/career-intelligence/.env.example) for template structure):

| Variable Name | Purpose |
| :--- | :--- |
| `APP_NAME` | Application display title |
| `APP_ENV` | Set to `production` in live deployment |
| `APP_KEY` | Application encryption key |
| `APP_DEBUG` | Set to `false` in production |
| `APP_URL` | Public HTTPS URL assigned by Render/Railway |
| `GROQ_API_KEY` | Primary LLM API key (Groq Cloud) — **secret** |
| `GROQ_ENDPOINT` | Groq OpenAI-compatible completions URL |
| `GROQ_MODEL` | Primary model (`llama-3.3-70b-versatile`) |
| `GROQ_TIMEOUT` | HTTP timeout in seconds (default `10`) |
| `OPENROUTER_API_KEY` | Fallback LLM API key (OpenRouter) — **secret** |
| `OPENROUTER_ENDPOINT` | OpenRouter completions URL |
| `OPENROUTER_MODEL` | Fallback model (`meta-llama/llama-3.1-8b-instruct:free`) |
| `OPENROUTER_TIMEOUT` | HTTP timeout in seconds (default `12`) |
| `CHROMADB_HOST` | ChromaDB service host (optional external vector server) |
| `CHROMADB_PORT` | ChromaDB port |
| `CHROMADB_COLLECTION` | Default ChromaDB collection name |
| `PORT` | Injected automatically by Render/Railway |

---

## 4. Known Issues & Mitigations

1. **Ephemeral Container Filesystem on Free Tiers**: Render free instances reset local `storage/` files on redeploy/sleep. Mitigation: mount a persistent disk at `/app/storage` or back `candidate_reports` / `applicants` with managed MariaDB/PostgreSQL and an external ChromaDB server.
2. **Cold-Start / Free-Tier Spin-Down**: First request after inactivity may take ~30s on free plans; `/api/cia/status` is configured as the health check endpoint.
3. **LLM Rate Limits (HTTP 429)**: Mitigated by automatic Groq → OpenRouter failover (`CiaService`, `ResumeIntelligenceService`) and user-friendly `503` error handling if both providers are unavailable.
4. **Optional Heavy Python Packages (`docling`, `sentence-transformers`)**: To keep Docker image size fast on free tiers, `scripts/docling_resume_ats.py` and `scripts/chromadb_intern_memory.py` automatically use lightweight deterministic fallbacks when optional ML wheels are not installed.
