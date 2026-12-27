-- CI guard: fail if any table with a tenant_id column lacks ENABLE + FORCE RLS
-- or has no policy. Run with: make rls-check
DO $$
DECLARE
  -- Platform-level tables that carry tenant_id but are intentionally NOT RLS-scoped
  -- (accessed only via the platform-admin guard). Keep this list short and reviewed.
  exempt  text[] := ARRAY[
    'public.subscriptions',
    'public.feature_flags',
    'public.platform_invoices',
    'public.usage_meters',
    'public.usage_events',
    'public.ai_quota_policies'
  ]::text[];
  missing text;
BEGIN
  SELECT string_agg(format('%I.%I', n.nspname, c.relname), ', ' ORDER BY 1)
    INTO missing
  FROM pg_class c
  JOIN pg_namespace n ON n.oid = c.relnamespace
  JOIN pg_attribute a ON a.attrelid = c.oid
                     AND a.attname = 'tenant_id'
                     AND NOT a.attisdropped
  WHERE c.relkind IN ('r', 'p')
    AND n.nspname NOT IN ('pg_catalog', 'information_schema')
    AND format('%s.%s', n.nspname, c.relname) <> ALL (exempt)
    AND (
      NOT c.relrowsecurity
      OR NOT c.relforcerowsecurity
      OR NOT EXISTS (SELECT 1 FROM pg_policy p WHERE p.polrelid = c.oid)
    );

  IF missing IS NOT NULL THEN
    RAISE EXCEPTION 'Tables with tenant_id lacking FORCE RLS or policy: %', missing;
  END IF;

  RAISE NOTICE 'RLS coverage OK';
END
$$;
