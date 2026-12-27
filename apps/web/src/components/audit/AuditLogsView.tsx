"use client";

import { useQuery } from "@tanstack/react-query";
import { useTranslations } from "next-intl";
import { useState } from "react";

import { AppShell, useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Select } from "@/components/ui/select";
import { getApiClient, type AuditLogItem, type PaginationMeta } from "@/lib/api";

interface AuditLogListResponse {
  data: AuditLogItem[];
  meta?: PaginationMeta;
}

const EVENT_OPTIONS = ["created", "updated", "deleted", "viewed"] as const;

function AuditLogsContent() {
  const me = useMe();
  const t = useTranslations("AuditLogs");
  const tCommon = useTranslations("Common");

  const [eventFilter, setEventFilter] = useState("");
  const [page, setPage] = useState(1);

  const canView = me.capabilities.includes("audit_logs.view");

  const { data, isLoading, error } = useQuery({
    queryKey: ["audit-logs", eventFilter, page],
    enabled: canView,
    queryFn: async (): Promise<AuditLogListResponse> => {
      const query: Record<string, string | number> = { page, per_page: 20 };
      if (eventFilter !== "") {
        query.event = eventFilter;
      }

      const result = await getApiClient().GET("/v1/audit-logs", {
        params: { query: query as Record<string, never> },
      });
      if (result.error !== undefined || !result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return result.data as unknown as AuditLogListResponse;
    },
  });

  if (!canView) {
    return <Alert variant="warning">{t("noPermission")}</Alert>;
  }

  const items = data?.data ?? [];
  const meta = data?.meta;

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-foreground">{t("title")}</h1>
          <p className="text-sm text-slate-500">{t("subtitle")}</p>
        </div>
        <div className="w-full sm:w-56">
          <Select
            aria-label={t("filterEvent")}
            value={eventFilter}
            onChange={(e) => {
              setEventFilter(e.target.value);
              setPage(1);
            }}
          >
            <option value="">{t("allEvents")}</option>
            {EVENT_OPTIONS.map((ev) => (
              <option key={ev} value={ev}>
                {ev}
              </option>
            ))}
          </Select>
        </div>
      </div>

      {error && <Alert variant="danger">{tCommon("error")}</Alert>}

      <Card>
        <CardHeader className="pb-3">
          <CardTitle className="text-base">{t("title")}</CardTitle>
        </CardHeader>
        <CardContent>
          {isLoading ? (
            <p className="py-6 text-sm text-slate-500">{tCommon("loading")}</p>
          ) : items.length === 0 ? (
            <p className="py-6 text-sm text-slate-500">{t("empty")}</p>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead className="border-b border-border text-xs uppercase text-slate-500">
                  <tr>
                    <th className="pb-3 pr-4 font-medium">{t("event")}</th>
                    <th className="pb-3 pr-4 font-medium">{t("entity")}</th>
                    <th className="pb-3 pr-4 font-medium">{t("actor")}</th>
                    <th className="pb-3 pr-4 font-medium">{t("requestId")}</th>
                    <th className="pb-3 font-medium">{t("timestamp")}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {items.map((row) => (
                    <tr key={row.id}>
                      <td className="py-3 pr-4">
                        <Badge variant="brand">{row.event}</Badge>
                      </td>
                      <td className="py-3 pr-4 font-mono text-xs text-slate-600">
                        {row.auditable_type ? row.auditable_type.split("\\").pop() : "—"}
                      </td>
                      <td className="py-3 pr-4 font-mono text-xs text-slate-600">
                        {row.actor_id ? row.actor_id.slice(0, 8) : "—"}
                      </td>
                      <td className="py-3 pr-4 font-mono text-xs text-slate-500">
                        {row.request_id ? row.request_id.slice(0, 12) : "—"}
                      </td>
                      <td className="py-3 text-xs text-slate-500">
                        {row.created_at ? new Date(row.created_at).toLocaleString() : "—"}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {meta && meta.last_page > 1 && (
            <div className="mt-4 flex items-center justify-between border-t border-border pt-4 text-sm">
              <span className="text-slate-500">
                {tCommon("pageOf", { page: meta.current_page, lastPage: meta.last_page })}
              </span>
              <div className="flex gap-2">
                <Button
                  variant="secondary"
                  size="sm"
                  disabled={meta.current_page <= 1}
                  onClick={() => setPage((p) => Math.max(1, p - 1))}
                >
                  {tCommon("previous")}
                </Button>
                <Button
                  variant="secondary"
                  size="sm"
                  disabled={meta.current_page >= meta.last_page}
                  onClick={() => setPage((p) => p + 1)}
                >
                  {tCommon("next")}
                </Button>
              </div>
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  );
}

export function AuditLogsView() {
  return (
    <AppShell>
      <AuditLogsContent />
    </AppShell>
  );
}
