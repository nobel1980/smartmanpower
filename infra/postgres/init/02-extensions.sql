-- Extensions (created by the superuser in the application database)
CREATE EXTENSION IF NOT EXISTS vector;     -- pgvector: embeddings / matching
CREATE EXTENSION IF NOT EXISTS pgcrypto;   -- gen_random_uuid(), digest/hmac
CREATE EXTENSION IF NOT EXISTS citext;     -- case-insensitive emails
CREATE EXTENSION IF NOT EXISTS pg_trgm;    -- fuzzy name search
