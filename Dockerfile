FROM php:8.2-cli

# Install Python 3 for Docling, CrewAI, LangGraph, and ChromaDB helper scripts
RUN apt-get update && apt-get install -y --no-install-recommends \
    python3 \
    python3-pip \
    libcurl4-openssl-dev \
    && ln -sf /usr/bin/python3 /usr/bin/python \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY . /app

RUN mkdir -p storage/applicants storage/chromadb storage/readiness storage/reports \
    && chmod -R 775 storage

EXPOSE 8000

CMD ["sh", "-c", "php -S 0.0.0.0:${PORT:-8000} -t public public/index.php"]
