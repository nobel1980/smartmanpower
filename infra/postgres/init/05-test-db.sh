#!/bin/sh
# Provisions a dedicated test database (smartmanpower_test) with the exact same
# roles, schemas, extensions, and RLS helpers as the main database.
set -e

TEST_DB="${POSTGRES_TEST_DB:-smartmanpower_test}"

exists=$(psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname postgres -tAc \
  "SELECT 1 FROM pg_database WHERE datname = '$TEST_DB'")

if [ "$exists" != "1" ]; then
  psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname postgres \
    -c "CREATE DATABASE \"$TEST_DB\";"
fi

psql -v ON_ERROR_STOP=1 \
  --username "$POSTGRES_USER" --dbname "$TEST_DB" \
  -v db="$TEST_DB" \
  -v migrator="$DB_MIGRATOR_USER" \
  -v runtime="$DB_RUNTIME_USER" \
  -v ai="$DB_AI_USER" <<'EOSQL'
-- Database-level
REVOKE ALL ON DATABASE :"db" FROM PUBLIC;
GRANT CONNECT, TEMPORARY ON DATABASE :"db" TO :"migrator", :"runtime", :"ai";
GRANT CREATE ON DATABASE :"db" TO :"migrator";

-- Shared extensions schema
CREATE SCHEMA IF NOT EXISTS extensions;
GRANT USAGE ON SCHEMA extensions TO PUBLIC;
ALTER DATABASE :"db" SET search_path TO public, extensions;

-- public schema: owned by migrator, runtime gets DML only
REVOKE ALL ON SCHEMA public FROM PUBLIC;
ALTER SCHEMA public OWNER TO :"migrator";
GRANT USAGE ON SCHEMA public TO :"runtime";

ALTER DEFAULT PRIVILEGES FOR ROLE :"migrator" IN SCHEMA public
  GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO :"runtime";
ALTER DEFAULT PRIVILEGES FOR ROLE :"migrator" IN SCHEMA public
  GRANT USAGE, SELECT ON SEQUENCES TO :"runtime";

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

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$TEST_DB" \
  -f /docker-entrypoint-initdb.d/02-extensions.sql

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$TEST_DB" \
  -f /docker-entrypoint-initdb.d/03-rls-helpers.sql

psql -v ON_ERROR_STOP=1 \
  --username "$POSTGRES_USER" --dbname "$TEST_DB" \
  -v migrator="$DB_MIGRATOR_USER" <<'EOSQL'
GRANT EXECUTE ON FUNCTION app.enable_tenant_rls(regclass) TO :"migrator";
GRANT EXECUTE ON FUNCTION app.make_append_only(regclass)  TO :"migrator";
EOSQL
