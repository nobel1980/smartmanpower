-- RLS helpers used by migrations (run as app_migrator, the table owner).
-- The Laravel helper enableTenantRls($table) adds tenant_id + index, then calls
-- SELECT app.enable_tenant_rls('<table>');

CREATE SCHEMA IF NOT EXISTS app;
GRANT USAGE ON SCHEMA app TO PUBLIC;

-- Current tenant for this transaction (set via SET LOCAL app.current_tenant = '<uuid>').
-- Returns NULL when unset, so policies match zero rows (fail closed).
CREATE OR REPLACE FUNCTION app.current_tenant_id()
RETURNS uuid
LANGUAGE sql
STABLE
AS $$
  SELECT NULLIF(current_setting('app.current_tenant', true), '')::uuid
$$;

-- Enable + FORCE RLS and (re)create the tenant isolation policy.
-- Assumes the table already has "tenant_id uuid NOT NULL" and an index starting with it.
CREATE OR REPLACE FUNCTION app.enable_tenant_rls(tbl regclass)
RETURNS void
LANGUAGE plpgsql
AS $$
BEGIN
  EXECUTE format('ALTER TABLE %s ENABLE ROW LEVEL SECURITY', tbl);
  EXECUTE format('ALTER TABLE %s FORCE ROW LEVEL SECURITY', tbl);
  EXECUTE format('DROP POLICY IF EXISTS tenant_isolation ON %s', tbl);
  EXECUTE format(
    'CREATE POLICY tenant_isolation ON %s
       USING (tenant_id = app.current_tenant_id())
       WITH CHECK (tenant_id = app.current_tenant_id())',
    tbl
  );
END
$$;

-- Trigger function for append-only tables (audit_logs, journal_entries, journal_lines).
CREATE OR REPLACE FUNCTION app.forbid_mutation()
RETURNS trigger
LANGUAGE plpgsql
AS $$
BEGIN
  RAISE EXCEPTION '% on %.% is forbidden (append-only table)',
    TG_OP, TG_TABLE_SCHEMA, TG_TABLE_NAME;
END
$$;

-- Attach the append-only trigger to a table.
CREATE OR REPLACE FUNCTION app.make_append_only(tbl regclass)
RETURNS void
LANGUAGE plpgsql
AS $$
BEGIN
  EXECUTE format('DROP TRIGGER IF EXISTS append_only ON %s', tbl);
  EXECUTE format(
    'CREATE TRIGGER append_only BEFORE UPDATE OR DELETE ON %s
       FOR EACH ROW EXECUTE FUNCTION app.forbid_mutation()',
    tbl
  );
END
$$;

-- Migration-only helpers must not be callable by runtime roles.
REVOKE EXECUTE ON FUNCTION app.enable_tenant_rls(regclass) FROM PUBLIC;
REVOKE EXECUTE ON FUNCTION app.make_append_only(regclass) FROM PUBLIC;
-- EXECUTE is granted to app_migrator in 04-grants.sh.
