#!/bin/sh
# Grants migration-only helper functions to the migrator role.
set -e

psql -v ON_ERROR_STOP=1 \
  --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" \
  -v migrator="$DB_MIGRATOR_USER" <<'EOSQL'
GRANT EXECUTE ON FUNCTION app.enable_tenant_rls(regclass) TO :"migrator";
GRANT EXECUTE ON FUNCTION app.make_append_only(regclass)  TO :"migrator";
EOSQL
