-- Extensions (created by the superuser in the dedicated "extensions" schema)
CREATE EXTENSION IF NOT EXISTS vector WITH SCHEMA extensions;     -- pgvector: embeddings / matching
CREATE EXTENSION IF NOT EXISTS pgcrypto WITH SCHEMA extensions;   -- gen_random_uuid(), digest/hmac
CREATE EXTENSION IF NOT EXISTS citext WITH SCHEMA extensions;     -- case-insensitive emails
CREATE EXTENSION IF NOT EXISTS pg_trgm WITH SCHEMA extensions;    -- fuzzy name search
