#!/usr/bin/env python3
"""
Cynaris Career Intelligence (CIA) — ChromaDB Persistent Intern Profile Memory Layer
Week 8 Day 4: CIA Memory Layer — ChromaDB Persistent Intern Profile

Features:
- Persistent ChromaDB-compatible collection: 'cynaris_intern_memory'
- Stores timestamped intern progress, verified skills, assessment history, and project milestones
- 384-dimensional dense embeddings (sentence-transformers all-MiniLM-L6-v2 with deterministic fallback)
- Cosine similarity retrieval over an intern's historical memory entries

Author: Uday Reddy (b.udayreddy5643@gmail.com)
"""

import os
import json
import argparse
from datetime import datetime

from chromadb_internship_matcher import generate_dense_embedding, cosine_similarity


class ChromaDbInternMemory:
    def __init__(self, collection_name="cynaris_intern_memory"):
        self.collection_name = collection_name
        script_dir = os.path.dirname(os.path.abspath(__file__))
        project_root = os.path.abspath(os.path.join(script_dir, ".."))
        self.chroma_dir = os.path.join(project_root, "storage", "chromadb")
        self.collection_file = os.path.join(self.chroma_dir, f"{collection_name}.json")
        os.makedirs(self.chroma_dir, exist_ok=True)
        self.entries = []
        self._load()

    def _load(self):
        if os.path.exists(self.collection_file):
            try:
                with open(self.collection_file, "r", encoding="utf-8") as f:
                    data = json.load(f)
                    self.entries = data.get("entries", [])
                    return
            except Exception:
                pass
        self._seed_defaults()

    def _save(self):
        payload = {
            "collection": self.collection_name,
            "embedding_model": "all-MiniLM-L6-v2",
            "dimensions": 384,
            "updated_at": datetime.now().isoformat(),
            "count": len(self.entries),
            "entries": self.entries,
        }
        with open(self.collection_file, "w", encoding="utf-8") as f:
            json.dump(payload, f, indent=2)

    def _seed_defaults(self):
        seeds = [
            ("CYN-2026-FS-0129", "skill_milestone", "Completed Laravel MVC, REST APIs, and MariaDB EXPLAIN composite indexing optimization (75% latency reduction).", ["PHP", "Laravel", "MariaDB", "REST APIs"]),
            ("CYN-2026-FS-0129", "ai_milestone", "Built Dual-LLM CIA failover pipeline using Groq llama-3.3-70b-versatile primary and OpenRouter fallback.", ["Groq", "OpenRouter", "Docker"]),
            ("CYN-2026-FS-0129", "vector_milestone", "Implemented LlamaIndex RAG and ChromaDB 384-D vector search across 20 internship roles.", ["LlamaIndex", "ChromaDB", "Python"]),
            ("CYN-2026-FS-0129", "workflow_milestone", "Built LangGraph 5-node learning path generator, Docling ATS resume scorer, and Employability Report PDF.", ["LangGraph", "Docling", "Dompdf"]),
        ]
        for cid, etype, content, skills in seeds:
            self.entries.append({
                "id": f"mem-{len(self.entries) + 1:04d}",
                "candidate_id": cid,
                "event_type": etype,
                "content": content,
                "skills": skills,
                "embedding": generate_dense_embedding(f"{etype}: {content} Skills: {', '.join(skills)}"),
                "timestamp": datetime.now().isoformat(),
            })
        self._save()

    def upsert(self, candidate_id: str, event_type: str, content: str, skills=None) -> dict:
        skills = skills or []
        entry = {
            "id": f"mem-{len(self.entries) + 1:04d}",
            "candidate_id": candidate_id,
            "event_type": event_type,
            "content": content,
            "skills": skills,
            "embedding": generate_dense_embedding(f"{event_type}: {content} Skills: {', '.join(skills)}"),
            "timestamp": datetime.now().isoformat(),
        }
        self.entries.append(entry)
        self._save()
        return {k: v for k, v in entry.items() if k != "embedding"}

    def query(self, candidate_id: str, query_text: str, top_k: int = 5) -> list:
        qvec = generate_dense_embedding(query_text)
        scored = []
        for e in self.entries:
            if e.get("candidate_id") != candidate_id:
                continue
            sim = cosine_similarity(qvec, e.get("embedding", []))
            scored.append({
                "id": e["id"],
                "event_type": e["event_type"],
                "content": e["content"],
                "skills": e.get("skills", []),
                "similarity": round(sim, 4),
                "timestamp": e["timestamp"],
            })
        scored.sort(key=lambda x: x["similarity"], reverse=True)
        return scored[:top_k]


def main():
    parser = argparse.ArgumentParser(description="ChromaDB Persistent Intern Memory")
    parser.add_argument("--action", choices=["query", "upsert", "profile"], default="query")
    parser.add_argument("--candidate-id", default="CYN-2026-FS-0129")
    parser.add_argument("--query", default="PHP Laravel Docker ChromaDB AI projects")
    parser.add_argument("--event-type", default="progress_update")
    parser.add_argument("--content", default="")
    parser.add_argument("--skills", default="")
    parser.add_argument("--top-k", type=int, default=5)
    args = parser.parse_args()

    mem = ChromaDbInternMemory()
    if args.action == "upsert" and args.content.strip():
        skills = [s.strip() for s in args.skills.split(",") if s.strip()]
        created = mem.upsert(args.candidate_id, args.event_type, args.content.strip(), skills)
        print(json.dumps({"status": "success", "collection": mem.collection_name, "entry": created}, indent=2))
    elif args.action == "profile":
        items = [
            {k: v for k, v in e.items() if k != "embedding"}
            for e in mem.entries if e.get("candidate_id") == args.candidate_id
        ]
        print(json.dumps({"status": "success", "collection": mem.collection_name, "candidate_id": args.candidate_id, "count": len(items), "entries": items}, indent=2))
    else:
        matches = mem.query(args.candidate_id, args.query, args.top_k)
        print(json.dumps({"status": "success", "collection": mem.collection_name, "candidate_id": args.candidate_id, "matches": matches}, indent=2))


if __name__ == "__main__":
    main()
