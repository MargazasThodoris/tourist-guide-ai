# 🌍 Tourist Guide RAG Agent
### PHP · Claude AI · OpenSearch

A production-ready **Retrieval-Augmented Generation (RAG)** system for a tourist agent, built with:
- **PHP 8.1+** — clean, typed, PSR-4 architecture
- **Anthropic Claude** — `claude-sonnet-4-20250514` for response generation
- **OpenSearch** — vector + BM25 hybrid search for document retrieval

---

## Architecture Overview

```
User Question
      │
      ▼
┌─────────────────────┐
│   TouristAgent      │  ← Orchestrator (RAG pipeline)
└────────┬────────────┘
         │ 1. Retrieve
         ▼
┌─────────────────────┐      ┌──────────────────────┐
│     Retriever       │─────▶│  EmbeddingService    │
│ (Hybrid Search)     │      │ (OpenAI / TF-IDF)    │
└────────┬────────────┘      └──────────────────────┘
         │                            │
         │                  ┌─────────▼────────────┐
         │                  │   OpenSearch          │
         │                  │  (kNN + BM25 index)   │
         │                  └──────────────────────┘
         │ 2. Augment
         ▼
┌─────────────────────┐
│  Prompt Builder     │  ← Injects retrieved context
└────────┬────────────┘
         │ 3. Generate
         ▼
┌─────────────────────┐
│   ClaudeClient      │  ← Anthropic Messages API
└────────┬────────────┘
         │
         ▼
   Grounded Answer
```

---

## Step-by-Step Setup

### Prerequisites

- PHP 8.1+ with `ext-curl`, `ext-json`
- Composer
- Docker & Docker Compose (recommended) **or** a running OpenSearch instance

---

### Step 1 — Clone & Install Dependencies

```bash
git clone <your-repo-url> tourist-rag
cd tourist-rag
composer install
```

---

### Step 2 — Configure Environment

```bash
cp .env.example .env
```

Edit `.env` and fill in:

```dotenv
# Required
ANTHROPIC_API_KEY=sk-ant-...

# OpenSearch (defaults work with Docker Compose)
OPENSEARCH_HOST=localhost
OPENSEARCH_PORT=9200
OPENSEARCH_INDEX=tourist_documents

# Embedding provider: simple_tfidf (free, local) | openai (better quality)
EMBEDDING_PROVIDER=simple_tfidf

# If using OpenAI embeddings:
# EMBEDDING_PROVIDER=openai
# OPENAI_API_KEY=sk-...
```

> **Embedding providers:**
> | Provider | Quality | Cost | Requires |
> |---|---|---|---|
> | `simple_tfidf` | Good for demos | Free | Nothing |
> | `openai` | Production-grade | ~$0.02/1K docs | OpenAI API key |

---

### Step 3 — Start OpenSearch

**Option A: Docker Compose (recommended)**
```bash
docker compose up -d opensearch

# Wait for it to be healthy (~30s)
docker compose ps
```

**Option B: Manual**
```bash
# Download OpenSearch from https://opensearch.org/downloads.html
# Start with kNN plugin enabled
./bin/opensearch -Eplugins.knn.enabled=true
```

---

### Step 4 — Create the Index

```bash
php scripts/setup_index.php

# To drop and recreate:
php scripts/setup_index.php --recreate
```

Expected output:
```
🔍 Checking OpenSearch health...
   Cluster status: yellow

📦 Creating index 'tourist_documents'...
✅ Index created successfully!
```

---

### Step 5 — Ingest Documents

```bash
php scripts/ingest_documents.php
```

This will:
1. Load `data/sample_documents.php` (7 tourist guides for Paris, Barcelona, Tokyo, NYC)
2. Chunk each document into overlapping 800-char segments
3. Generate embeddings for each chunk
4. Index everything into OpenSearch

Expected output:
```
🚀 Ingesting 7 documents...

  [1/7] ✅ 'Eiffel Tower – Paris, France' → 3 chunk(s)
  [2/7] ✅ 'The Louvre Museum – Paris, France' → 3 chunk(s)
  ...

📊 Summary
   Documents processed : 7
   Total chunks indexed: 21
   Errors              : 0

✅ All documents ingested successfully!
```

> **Add your own documents** by editing `data/sample_documents.php` or passing `--file=path/to/docs.php`

---

### Step 6 — Chat with the Agent

```bash
# Basic chat
php scripts/chat.php

# Debug mode (shows retrieved chunks)
php scripts/chat.php --debug

# Filter by country
php scripts/chat.php --country=Japan
```

Example session:
```
You: What should I do in Barcelona for 2 days?

Agent: Barcelona is fantastic for a 2-day visit! Here's a plan:

**Day 1 – Architecture & Culture**
- Start at **Sagrada Família** (open 9 AM) – book tickets online to skip queues...
  ...

  📚 Sources: Sagrada Família – Barcelona | Barcelona Food & Dining Guide
```

---

## REST API Usage

Start the API server:
```bash
# With Docker Compose
docker compose up -d app

# Or manually
php -S localhost:8080 -t public/
```

### Endpoints

#### `GET /health`
```bash
curl http://localhost:8080/health
```
```json
{ "success": true, "status": "ok", "opensearch": "green" }
```

#### `POST /ask` – Single question
```bash
curl -X POST http://localhost:8080/ask \
  -H "Content-Type: application/json" \
  -d '{
    "question": "What are the must-see attractions in Paris?",
    "filters": { "country": "France" }
  }'
```
```json
{
  "success": true,
  "question": "What are the must-see attractions in Paris?",
  "answer": "Paris has some of the world'\''s most iconic attractions...",
  "sources": ["Eiffel Tower – Paris, France", "The Louvre Museum – Paris, France"],
  "chunks": [
    { "title": "Eiffel Tower – Paris, France", "score": 0.8421, "location": "Paris", "country": "France" }
  ]
}
```

#### `POST /chat` – Multi-turn conversation
```bash
# First message
curl -X POST http://localhost:8080/chat \
  -H "Content-Type: application/json" \
  -d '{ "session_id": "user-123", "message": "Tell me about Tokyo temples" }'

# Follow-up (same session_id)
curl -X POST http://localhost:8080/chat \
  -H "Content-Type: application/json" \
  -d '{ "session_id": "user-123", "message": "What are the opening hours?" }'
```

---

## Project Structure

```
tourist-rag/
├── src/
│   ├── OpenSearch/
│   │   └── OpenSearchClient.php     # OpenSearch HTTP client
│   ├── RAG/
│   │   ├── EmbeddingService.php     # OpenAI / TF-IDF embeddings
│   │   ├── DocumentIngester.php     # Chunking + indexing pipeline
│   │   ├── Retriever.php            # Hybrid search (BM25 + kNN)
│   │   └── RetrievedChunk.php       # Value object for search hits
│   ├── Claude/
│   │   └── ClaudeClient.php         # Anthropic Messages API client
│   ├── Tourist/
│   │   ├── TouristAgent.php         # Main RAG orchestrator
│   │   └── AgentResponse.php        # Response value object
│   └── ServiceContainer.php         # Dependency injection / factory
├── scripts/
│   ├── setup_index.php              # STEP 1: Create OpenSearch index
│   ├── ingest_documents.php         # STEP 2: Chunk, embed & index docs
│   └── chat.php                     # STEP 3: Interactive CLI chat
├── public/
│   └── index.php                    # REST API entry point
├── data/
│   └── sample_documents.php         # Sample tourist knowledge base
├── docker-compose.yml
├── composer.json
└── .env.example
```

---

## Adding Your Own Knowledge Base

Replace or extend `data/sample_documents.php`:

```php
return [
    [
        'id'       => 'unique-doc-id',           // required, unique
        'title'    => 'Colosseum – Rome, Italy',  // required
        'content'  => 'Full guide text here...',  // required
        'category' => 'attraction',               // optional
        'location' => 'Rome',                     // optional (filterable)
        'country'  => 'Italy',                    // optional (filterable)
        'tags'     => ['history', 'ancient'],     // optional (filterable)
        'source'   => 'my-travel-blog',           // optional
        'metadata' => ['rating' => 4.8],          // optional, freeform
    ],
    // ...
];
```

Then re-run: `php scripts/ingest_documents.php --file=data/my_docs.php`

---

## Upgrading to Production Embeddings

Switch from `simple_tfidf` to OpenAI for significantly better retrieval quality:

1. Set `EMBEDDING_PROVIDER=openai` in `.env`
2. Set `OPENAI_API_KEY=sk-...` in `.env`
3. **Recreate** the index and re-ingest all documents:
   ```bash
   php scripts/setup_index.php --recreate
   php scripts/ingest_documents.php
   ```

---

## Troubleshooting

| Issue | Solution |
|---|---|
| `Cannot connect to OpenSearch` | Check `docker compose ps`; wait for health check to pass |
| `ANTHROPIC_API_KEY is not set` | Copy `.env.example` → `.env` and add your key |
| Empty answers | Run `--debug` flag; check if chunks are being retrieved |
| kNN errors | Your OpenSearch build may not have the kNN plugin; the system auto-falls back to BM25 |
| Slow ingestion | Use `simple_tfidf` provider (no API calls) or batch via `ingestBatch()` |
