<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $conn = DB::connection($this->getConnection());

        $conn->statement(<<<'SQL'
CREATE VIEW v_report_pipeline_funnel
WITH (security_invoker = true) AS
SELECT
    ps.tenant_id,
    ps.pipeline_definition_id,
    pd.name AS pipeline_name,
    ps.id AS stage_id,
    ps.name AS stage_name,
    ps.code AS stage_code,
    ps.position AS stage_position,
    ps.is_terminal,
    ps.is_rejection,
    ps.color,
    COALESCE(active_apps.active_applications_count, 0)::bigint AS active_applications_count,
    COALESCE(reached_apps.total_entered_count, 0)::bigint AS total_entered_count,
    COALESCE(active_apps.avg_days_in_stage, 0.00)::numeric(10, 2) AS avg_days_in_stage
FROM pipeline_stages ps
JOIN pipeline_definitions pd
    ON pd.tenant_id = ps.tenant_id
   AND pd.id = ps.pipeline_definition_id
LEFT JOIN (
    SELECT
        tenant_id,
        current_stage_id,
        COUNT(*)::bigint AS active_applications_count,
        ROUND(AVG(EXTRACT(EPOCH FROM (NOW() - stage_entered_at)) / 86400.0)::numeric, 2) AS avg_days_in_stage
    FROM applications
    WHERE deleted_at IS NULL
    GROUP BY tenant_id, current_stage_id
) active_apps
    ON active_apps.tenant_id = ps.tenant_id
   AND active_apps.current_stage_id = ps.id
LEFT JOIN (
    SELECT
        tenant_id,
        to_stage_id,
        COUNT(DISTINCT application_id)::bigint AS total_entered_count
    FROM application_stage_history
    GROUP BY tenant_id, to_stage_id
) reached_apps
    ON reached_apps.tenant_id = ps.tenant_id
   AND reached_apps.to_stage_id = ps.id
SQL);

        $conn->statement(<<<'SQL'
CREATE VIEW v_report_demand_fill_rate
WITH (security_invoker = true) AS
SELECT
    d.tenant_id,
    d.id AS demand_id,
    d.demand_code,
    d.title AS demand_title,
    d.employer_id,
    e.company_name AS employer_name,
    d.destination_country,
    d.status,
    d.deadline,
    COALESCE(pos_agg.positions_count, 0)::bigint AS positions_count,
    COALESCE(pos_agg.total_quantity, 0)::bigint AS total_quantity,
    COALESCE(pos_agg.filled_quantity, 0)::bigint AS filled_quantity,
    COALESCE(app_agg.active_applications_count, 0)::bigint AS active_applications_count,
    COALESCE(
        ROUND((COALESCE(pos_agg.filled_quantity, 0)::numeric * 100.0) / NULLIF(pos_agg.total_quantity, 0), 2),
        0.00
    )::numeric(5, 2) AS fill_rate_pct
FROM demands d
JOIN employers e
    ON e.tenant_id = d.tenant_id
   AND e.id = d.employer_id
LEFT JOIN (
    SELECT
        tenant_id,
        demand_id,
        COUNT(*)::bigint AS positions_count,
        COALESCE(SUM(quantity), 0)::bigint AS total_quantity,
        COALESCE(SUM(filled_quantity), 0)::bigint AS filled_quantity
    FROM demand_positions
    GROUP BY tenant_id, demand_id
) pos_agg
    ON pos_agg.tenant_id = d.tenant_id
   AND pos_agg.demand_id = d.id
LEFT JOIN (
    SELECT
        tenant_id,
        demand_id,
        COUNT(*)::bigint AS active_applications_count
    FROM applications
    WHERE deleted_at IS NULL
    GROUP BY tenant_id, demand_id
) app_agg
    ON app_agg.tenant_id = d.tenant_id
   AND app_agg.demand_id = d.id
WHERE d.deleted_at IS NULL
SQL);

        $conn->statement(<<<'SQL'
CREATE VIEW v_report_document_expiry
WITH (security_invoker = true) AS
SELECT
    cd.tenant_id,
    cd.id AS document_id,
    cd.candidate_id,
    c.candidate_code,
    c.full_name AS candidate_name,
    cd.document_type,
    cd.verification_status,
    cd.expires_at,
    CASE
        WHEN cd.expires_at IS NULL THEN NULL
        ELSE (cd.expires_at - CURRENT_DATE)::integer
    END AS days_remaining,
    CASE
        WHEN cd.expires_at IS NULL THEN 'no_expiry'
        WHEN cd.expires_at < CURRENT_DATE THEN 'expired'
        WHEN cd.expires_at <= (CURRENT_DATE + 7) THEN '0_7_days'
        WHEN cd.expires_at <= (CURRENT_DATE + 30) THEN '8_30_days'
        WHEN cd.expires_at <= (CURRENT_DATE + 60) THEN '31_60_days'
        ELSE 'valid'
    END AS expiry_bucket
FROM candidate_documents cd
JOIN candidates c
    ON c.tenant_id = cd.tenant_id
   AND c.id = cd.candidate_id
JOIN files f
    ON f.tenant_id = cd.tenant_id
   AND f.id = cd.file_id
WHERE cd.deleted_at IS NULL
  AND c.deleted_at IS NULL
  AND f.deleted_at IS NULL
  AND f.upload_status = 'uploaded'
  AND f.scan_status <> 'infected'
SQL);

        $conn->statement(<<<'SQL'
CREATE VIEW v_report_recruiter_performance
WITH (security_invoker = true) AS
SELECT
    u.tenant_id,
    u.id AS user_id,
    u.name AS user_name,
    u.email AS user_email,
    COALESCE(cand_agg.candidates_added, 0)::bigint AS candidates_added,
    COALESCE(app_agg.applications_created, 0)::bigint AS applications_created,
    COALESCE(hist_agg.transitions_performed, 0)::bigint AS transitions_performed,
    COALESCE(hist_agg.deployments_count, 0)::bigint AS deployments_count,
    COALESCE(task_agg.open_tasks_count, 0)::bigint AS open_tasks_count,
    COALESCE(task_agg.completed_tasks_count, 0)::bigint AS completed_tasks_count
FROM users u
LEFT JOIN (
    SELECT tenant_id, created_by AS user_id, COUNT(*)::bigint AS candidates_added
    FROM candidates
    WHERE deleted_at IS NULL AND created_by IS NOT NULL
    GROUP BY tenant_id, created_by
) cand_agg
    ON cand_agg.tenant_id = u.tenant_id
   AND cand_agg.user_id = u.id
LEFT JOIN (
    SELECT tenant_id, created_by AS user_id, COUNT(*)::bigint AS applications_created
    FROM applications
    WHERE deleted_at IS NULL AND created_by IS NOT NULL
    GROUP BY tenant_id, created_by
) app_agg
    ON app_agg.tenant_id = u.tenant_id
   AND app_agg.user_id = u.id
LEFT JOIN (
    SELECT
        h.tenant_id,
        h.moved_by AS user_id,
        COUNT(*)::bigint AS transitions_performed,
        COUNT(*) FILTER (WHERE ps.is_terminal = true AND ps.is_rejection = false)::bigint AS deployments_count
    FROM application_stage_history h
    JOIN pipeline_stages ps
        ON ps.tenant_id = h.tenant_id
       AND ps.id = h.to_stage_id
    WHERE h.moved_by IS NOT NULL AND h.from_stage_id IS NOT NULL
    GROUP BY h.tenant_id, h.moved_by
) hist_agg
    ON hist_agg.tenant_id = u.tenant_id
   AND hist_agg.user_id = u.id
LEFT JOIN (
    SELECT
        tenant_id,
        created_by AS user_id,
        COUNT(*) FILTER (WHERE status = 'open')::bigint AS open_tasks_count,
        COUNT(*) FILTER (WHERE status = 'completed')::bigint AS completed_tasks_count
    FROM application_tasks
    WHERE created_by IS NOT NULL
    GROUP BY tenant_id, created_by
) task_agg
    ON task_agg.tenant_id = u.tenant_id
   AND task_agg.user_id = u.id
SQL);
    }

    public function down(): void
    {
        $conn = DB::connection($this->getConnection());
        $conn->statement('DROP VIEW IF EXISTS v_report_recruiter_performance');
        $conn->statement('DROP VIEW IF EXISTS v_report_document_expiry');
        $conn->statement('DROP VIEW IF EXISTS v_report_demand_fill_rate');
        $conn->statement('DROP VIEW IF EXISTS v_report_pipeline_funnel');
    }
};
