"use client";

import { useQuery } from "@tanstack/react-query";
import { Plus } from "lucide-react";
import { useTranslations } from "next-intl";
import Link from "next/link";
import { useState } from "react";

import { AppShell, useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { getApiClient, type DemandItem, type DemandStatus, type PaginationMeta } from "@/lib/api";

const DEMAND_STATUSES: readonly DemandStatus[] = [
  "draft",
  "open",
  "on_hold",
  "filled",
  "closed",
  "cancelled",
];

function statusVariant(status: DemandStatus): "brand" | "success" | "danger" | "neutral" {
  switch (status) {
    case "open":
      return "brand";
    case "filled":
      return "success";
    case "cancelled":
      return "danger";
    default:
      return "neutral";
  }
}

function DemandsListContent() {
  const me = useMe();
  const t = useTranslations("Demands");
  const tCommon = useTranslations("Common");

  const canView = me.capabilities.includes("demands.view");
  const canManage = me.capabilities.includes("demands.manage");

  const [search, setSearch] = useState("");
  const [status, setStatus] = useState<string>("");
  const [page, setPage] = useState(1);

  const { data, isLoading, error } = useQuery({
    queryKey: ["demands", search, status, page],
    enabled: canView,
    queryFn: async (): Promise<{ data: DemandItem[]; meta: PaginationMeta }> => {
      const result = await getApiClient().GET("/v1/demands", {
        params: {
          query: {
            search: search.trim() || undefined,
            status: status || undefined,
            per_page: 20,
            page,
          } as never,
        },
      });
      if (result.error !== undefined || !result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return result.data as unknown as { data: DemandItem[]; meta: PaginationMeta };
    },
  });

  if (!canView) {
    return <Alert variant="danger">{t("noPermission")}</Alert>;
  }

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-foreground">{t("title")}</h1>
          <p className="text-sm text-slate-500">{t("subtitle")}</p>
        </div>
        {canManage && (
          <Link href="/demands/new">
            <Button>
              <Plus className="h-4 w-4" />
              <span>{t("addDemand")}</span>
            </Button>
          </Link>
        )}
      </div>

      <Card>
        <CardContent className="flex flex-wrap gap-3 pt-6">
          <Input
            className="max-w-sm"
            placeholder={t("searchPlaceholder")}
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
          />
          <select
            value={status}
            onChange={(e) => {
              setStatus(e.target.value);
              setPage(1);
            }}
            className="h-10 rounded-lg border border-border bg-card px-3 text-sm"
          >
            <option value="">{t("allStatuses")}</option>
            {DEMAND_STATUSES.map((s) => (
              <option key={s} value={s}>
                {t(`statuses.${s}`)}
              </option>
            ))}
          </select>
        </CardContent>
      </Card>

      <Card>
        <CardContent className="pt-6">
          {isLoading ? (
            <p className="text-sm text-slate-500">{tCommon("loading")}</p>
          ) : error ? (
            <Alert variant="danger">{tCommon("error")}</Alert>
          ) : !data || data.data.length === 0 ? (
            <p className="text-sm text-slate-500">{t("empty")}</p>
          ) : (
            <div className="space-y-4">
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead>
                    <tr className="border-b border-border text-xs uppercase text-slate-500">
                      <th className="py-2 pr-4">{t("demandTitle")}</th>
                      <th className="py-2 pr-4">{t("employer")}</th>
                      <th className="py-2 pr-4">{t("destinationCountry")}</th>
                      <th className="py-2 pr-4">{t("headcount")}</th>
                      <th className="py-2 pr-4">{t("deadline")}</th>
                      <th className="py-2 pr-4">{t("status")}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.data.map((demand) => (
                      <tr key={demand.id} className="border-b border-border/60 last:border-0">
                        <td className="py-3 pr-4">
                          <Link
                            href={`/demands/${demand.id}`}
                            className="font-medium text-brand hover:underline"
                          >
                            {demand.title}
                          </Link>
                          <p className="font-mono text-xs text-slate-500">{demand.demand_code}</p>
                        </td>
                        <td className="py-3 pr-4">{demand.employer?.company_name ?? "—"}</td>
                        <td className="py-3 pr-4">{demand.destination_country}</td>
                        <td className="py-3 pr-4 font-mono">
                          {demand.filled_quantity} / {demand.total_quantity}
                        </td>
                        <td className="py-3 pr-4 font-mono text-xs">{demand.deadline ?? "—"}</td>
                        <td className="py-3 pr-4">
                          <Badge variant={statusVariant(demand.status)}>
                            {t(`statuses.${demand.status}`)}
                          </Badge>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              {data.meta.last_page > 1 && (
                <div className="flex items-center justify-between">
                  <span className="text-xs text-slate-500">
                    {tCommon("pageOf", { page: data.meta.current_page, lastPage: data.meta.last_page })}
                  </span>
                  <div className="flex gap-2">
                    <Button
                      variant="secondary"
                      size="sm"
                      disabled={data.meta.current_page <= 1}
                      onClick={() => setPage((p) => Math.max(1, p - 1))}
                    >
                      {tCommon("previous")}
                    </Button>
                    <Button
                      variant="secondary"
                      size="sm"
                      disabled={data.meta.current_page >= data.meta.last_page}
                      onClick={() => setPage((p) => p + 1)}
                    >
                      {tCommon("next")}
                    </Button>
                  </div>
                </div>
              )}
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  );
}

export function DemandsListView() {
  return (
    <AppShell>
      <DemandsListContent />
    </AppShell>
  );
}
