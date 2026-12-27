#!/bin/sh
# Creates the three application roles. Runs once on first container start.
#   app_migrator : schema owner, runs migrations
#   app_runtime  : Laravel runtime, NOBYPASSRLS
#   ai_runtime   : FastAPI, limited to the "ai" schema
set -e

psql -v ON_ERROR_STOP=1 \
  --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" \
  -v db="$POSTGRES_DB" \
  -v migrator="$DB_MIGRATOR_USER" -v migrator_pw="$DB_MIGRATOR_PASSWORD" \
  -v runtime="$DB_RUNTIME_USER"   -v runtime_pw="$DB_RUNTIME_PASSWORD" \
  -v ai="$DB_AI_USER"             -v ai_pw="$DB_AI_PASSWORD" <<'EOSQL'

CREATE ROLE :"migrator" LOGIN PASSWORD :'migrator_pw' NOSUPERUSER NOCREATEROLE NOBYPASSRLS;
CREATE ROLE :"runtime"  LOGIN PASSWORD :'runtime_pw'  NOSUPERUSER NOCREATEROLE NOCREATEDB NOBYPASSRLS;
CREATE ROLE :"ai"       LOGIN PASSWORD :'ai_pw'       NOSUPERUSER NOCREATEROLE NOCREATEDB NOBYPASSRLS;

-- Database-level
REVOKE ALL ON DATABASE :"db" FROM PUBLIC;
GRANT CONNECT, TEMPORARY ON DATABASE :"db" TO :"migrator", :"runtime", :"ai";
GRANT CREATE ON DATABASE :"db" TO :"migrator";

-- Shared extensions live in their own schema so PUBLIC needs no access to "public".
CREATE SCHEMA IF NOT EXISTS extensions;
GRANT USAGE ON SCHEMA extensions TO PUBLIC;
ALTER DATABASE :"db" SET search_path TO public, extensions;
ALTER ROLE :"ai" SET search_path TO ai, extensions;

-- public schema: owned by migrator, runtime gets DML only
REVOKE ALL ON SCHEMA public FROM PUBLIC;
ALTER SCHEMA public OWNER TO :"migrator";
GRANT USAGE ON SCHEMA public TO :"runtime";

ALTER DEFAULT PRIVILEGES FOR ROLE :"migrator" IN SCHEMA public
  GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO :"runtime";
ALTER DEFAULT PRIVILEGES FOR ROLE :"migrator" IN SCHEMA public
  GRANT USAGE, SELECT ON SEQUENCES TO :"runtime";
-- NOTE: append-only tables (audit_logs, journal_entries, journal_lines) must
-- additionally REVOKE UPDATE, DELETE from the runtime role in their migration
-- and attach the app.forbid_mutation() trigger (see 03-rls-helpers.sql).

-- ai schema: owned by migrator, ai_runtime gets DML only inside it
CREATE SCHEMA IF NOT EXISTS ai AUTHORIZATION :"migrator";
GRANT USAGE ON SCHEMA ai TO :"ai";
ALTER DEFAULT PRIVILEGES FOR ROLE :"migrator" IN SCHEMA ai
  GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO :"ai";
ALTER DEFAULT PRIVILEGES FOR ROLE :"migrator" IN SCHEMA ai
  GRANT USAGE, SELECT ON SEQUENCES TO :"ai";

-- ai_runtime must never touch business tables
REVOKE ALL ON SCHEMA public FROM :"ai";
EOSQL
