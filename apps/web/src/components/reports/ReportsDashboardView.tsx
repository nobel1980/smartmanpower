"use client";

import { useQuery } from "@tanstack/react-query";
import { useTranslations } from "next-intl";
import Link from "next/link";
import { useState } from "react";

import { AppShell, useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import {
  getApiClient,
  type DemandFillRateReportData,
  type DocumentExpiryReportData,
  type PipelineFunnelReportData,
  type RecruiterPerformanceReportData,
} from "@/lib/api";

type ReportTab = "funnel" | "demands" | "expiry" | "recruiters";

function ReportsDashboardContent() {
  const me = useMe();
  const t = useTranslations("Reports");
  const tDocs = useTranslations("Documents");
  const tDemands = useTranslations("Demands");
  const tCommon = useTranslations("Common");

  const canView = me.capabilities.includes("reports.view");
  const canViewDocs = me.capabilities.includes("documents.view");

  const [tab, setTab] = useState<ReportTab>("funnel");
  const [selectedPipelineId, setSelectedPipelineId] = useState("");
  const [demandStatusFilter, setDemandStatusFilter] = useState("");
  const [expiryBucket, setExpiryBucket] = useState("");
  const [staffSearch, setStaffSearch] = useState("");

  const funnelQuery = useQuery({
    queryKey: ["report-funnel", selectedPipelineId],
    enabled: canView && tab === "funnel",
    queryFn: async (): Promise<PipelineFunnelReportData> => {
      const result = await getApiClient().GET("/v1/reports/pipeline-funnel", {
        params: {
          query: { pipeline_definition_id: selectedPipelineId || undefined } as never,
        },
      });
      if (!result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return (result.data as unknown as { data: PipelineFunnelReportData }).data;
    },
  });

  const demandsQuery = useQuery({
    queryKey: ["report-demands", demandStatusFilter],
    enabled: canView && tab === "demands",
    queryFn: async (): Promise<DemandFillRateReportData> => {
      const result = await getApiClient().GET("/v1/reports/demand-fill-rate", {
        params: {
          query: { status: demandStatusFilter || undefined } as never,
        },
      });
      if (!result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return (result.data as unknown as { data: DemandFillRateReportData }).data;
    },
  });

  const expiryQuery = useQuery({
    queryKey: ["report-expiry", expiryBucket],
    enabled: canView && tab === "expiry",
    queryFn: async (): Promise<DocumentExpiryReportData> => {
      const result = await getApiClient().GET("/v1/reports/document-expiry", {
        params: {
          query: { bucket: expiryBucket || undefined } as never,
        },
      });
      if (!result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return (result.data as unknown as { data: DocumentExpiryReportData }).data;
    },
  });

  const recruitersQuery = useQuery({
    queryKey: ["report-recruiters", staffSearch],
    enabled: canView && tab === "recruiters",
    queryFn: async (): Promise<RecruiterPerformanceReportData> => {
      const result = await getApiClient().GET("/v1/reports/recruiter-performance", {
        params: {
          query: { search: staffSearch.trim() || undefined } as never,
        },
      });
      if (!result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return (result.data as unknown as { data: RecruiterPerformanceReportData }).data;
    },
  });

  if (!canView) {
    return <Alert variant="danger">{t("noPermission")}</Alert>;
  }

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-2xl font-semibold text-foreground">{t("title")}</h1>
        <p className="text-sm text-slate-500">{t("subtitle")}</p>
      </div>

      <div className="flex flex-wrap gap-2 border-b border-border pb-3">
        {(["funnel", "demands", "expiry", "recruiters"] as const).map((key) => (
          <Button
            key={key}
            size="sm"
            variant={tab === key ? "primary" : "secondary"}
            onClick={() => setTab(key)}
          >
            {t(`tabs.${key}`)}
          </Button>
        ))}
      </div>

      {tab === "funnel" && (
        <Card>
          <CardHeader className="flex flex-wrap flex-row items-center justify-between gap-3 space-y-0">
            <CardTitle className="text-base">{t("tabs.funnel")}</CardTitle>
            {funnelQuery.data && funnelQuery.data.pipelines.length > 1 && (
              <select
                value={selectedPipelineId || funnelQuery.data.pipeline?.id || ""}
                onChange={(e) => setSelectedPipelineId(e.target.value)}
                className="h-9 rounded-lg border border-border bg-card px-3 text-sm"
              >
                {funnelQuery.data.pipelines.map((p) => (
                  <option key={p.id} value={p.id}>
                    {p.name}
                  </option>
                ))}
              </select>
            )}
          </CardHeader>
          <CardContent>
            {funnelQuery.isLoading ? (
              <p className="text-sm text-slate-500">{tCommon("loading")}</p>
            ) : funnelQuery.error ? (
              <Alert variant="danger">{tCommon("error")}</Alert>
            ) : !funnelQuery.data || funnelQuery.data.stages.length === 0 ? (
              <p className="text-sm text-slate-500">{t("funnel.empty")}</p>
            ) : (
              <div className="space-y-3">
                {funnelQuery.data.stages.map((stage) => {
                  const pct = Math.min(100, Math.max(0, Number(stage.conversion_rate_pct)));
                  return (
                    <div key={stage.stage_id} className="space-y-1">
                      <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <div className="flex items-center gap-2">
                          <span className="font-medium text-foreground">{stage.stage_name}</span>
                          <Badge variant={stage.is_rejection ? "danger" : stage.is_terminal ? "success" : "neutral"}>
                            {stage.active_applications_count}
                          </Badge>
                        </div>
                        <div className="flex items-center gap-4 text-xs text-slate-500">
                          <span>{t("funnel.entered")}: {stage.total_entered_count}</span>
                          <span>{t("funnel.conversion")}: {stage.conversion_rate_pct}%</span>
                          <span>{t("funnel.avgDays")}: {stage.avg_days_in_stage}</span>
                        </div>
                      </div>
                      <div className="h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                        <div
                          className={`h-full rounded-full ${stage.is_rejection ? "bg-rose-500" : stage.is_terminal ? "bg-emerald-500" : "bg-brand"}`}
                          style={{ width: `${pct}%` }}
                        />
                      </div>
                    </div>
                  );
                })}
              </div>
            )}
          </CardContent>
        </Card>
      )}

      {tab === "demands" && (
        <div className="space-y-4">
          {demandsQuery.data && (
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
              <Card>
                <CardContent className="pt-5">
                  <p className="text-xs text-slate-500">{t("demands.totalDemands")}</p>
                  <p className="text-2xl font-semibold">{demandsQuery.data.summary.demands_count}</p>
                </CardContent>
              </Card>
              <Card>
                <CardContent className="pt-5">
                  <p className="text-xs text-slate-500">{t("demands.totalSlots")}</p>
                  <p className="text-2xl font-semibold">{demandsQuery.data.summary.total_quantity}</p>
                </CardContent>
              </Card>
              <Card>
                <CardContent className="pt-5">
                  <p className="text-xs text-slate-500">{t("demands.filledSlots")}</p>
                  <p className="text-2xl font-semibold">{demandsQuery.data.summary.filled_quantity}</p>
                </CardContent>
              </Card>
              <Card>
                <CardContent className="pt-5">
                  <p className="text-xs text-slate-500">{t("demands.fillRate")}</p>
                  <p className="text-2xl font-semibold">{demandsQuery.data.summary.overall_fill_rate_pct}%</p>
                </CardContent>
              </Card>
              <Card>
                <CardContent className="pt-5">
                  <p className="text-xs text-slate-500">{t("demands.activeApps")}</p>
                  <p className="text-2xl font-semibold">{demandsQuery.data.summary.active_applications_count}</p>
                </CardContent>
              </Card>
            </div>
          )}

          <Card>
            <CardHeader className="flex flex-row items-center justify-between space-y-0">
              <CardTitle className="text-base">{t("tabs.demands")}</CardTitle>
              <select
                value={demandStatusFilter}
                onChange={(e) => setDemandStatusFilter(e.target.value)}
                className="h-9 rounded-lg border border-border bg-card px-3 text-sm"
              >
                <option value="">{t("demands.allStatuses")}</option>
                {(["draft", "open", "on_hold", "filled", "closed", "cancelled"] as const).map((s) => (
                  <option key={s} value={s}>
                    {tDemands(`statuses.${s}`)}
                  </option>
                ))}
              </select>
            </CardHeader>
            <CardContent>
              {demandsQuery.isLoading ? (
                <p className="text-sm text-slate-500">{tCommon("loading")}</p>
              ) : demandsQuery.error ? (
                <Alert variant="danger">{tCommon("error")}</Alert>
              ) : !demandsQuery.data || demandsQuery.data.items.length === 0 ? (
                <p className="text-sm text-slate-500">{t("demands.empty")}</p>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <thead>
                      <tr className="border-b border-border text-xs uppercase text-slate-500">
                        <th className="py-2 pr-4">{t("demands.demand")}</th>
                        <th className="py-2 pr-4">{t("demands.employer")}</th>
                        <th className="py-2 pr-4">{t("demands.country")}</th>
                        <th className="py-2 pr-4">{t("demands.filled")}</th>
                        <th className="py-2 pr-4">{t("demands.rate")}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {demandsQuery.data.items.map((item) => (
                        <tr key={item.demand_id} className="border-b border-border/60 last:border-0">
                          <td className="py-3 pr-4">
                            <Link href={`/demands/${item.demand_id}`} className="font-medium text-brand hover:underline">
                              {item.demand_title}
                            </Link>
                            <p className="font-mono text-xs text-slate-500">{item.demand_code}</p>
                          </td>
                          <td className="py-3 pr-4">{item.employer_name}</td>
                          <td className="py-3 pr-4">{item.destination_country}</td>
                          <td className="py-3 pr-4 font-mono">
                            {item.filled_quantity} / {item.total_quantity}
                          </td>
                          <td className="py-3 pr-4">
                            <div className="flex items-center gap-2">
                              <div className="h-2 w-24 overflow-hidden rounded-full bg-slate-100">
                                <div
                                  className="h-full rounded-full bg-emerald-500"
                                  style={{ width: `${Math.min(100, Number(item.fill_rate_pct))}%` }}
                                />
                              </div>
                              <span className="font-mono text-xs">{item.fill_rate_pct}%</span>
                            </div>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </CardContent>
          </Card>
        </div>
      )}

      {tab === "expiry" && (
        <div className="space-y-4">
          {expiryQuery.data && (
            <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
              <Card><CardContent className="pt-5"><p className="text-xs text-rose-600">{t("expiry.expired")}</p><p className="text-2xl font-semibold text-rose-600">{expiryQuery.data.summary.expired}</p></CardContent></Card>
              <Card><CardContent className="pt-5"><p className="text-xs text-amber-600">{t("expiry.within7")}</p><p className="text-2xl font-semibold text-amber-600">{expiryQuery.data.summary.expiring_7_days}</p></CardContent></Card>
              <Card><CardContent className="pt-5"><p className="text-xs text-slate-500">{t("expiry.within30")}</p><p className="text-2xl font-semibold">{expiryQuery.data.summary.expiring_30_days}</p></CardContent></Card>
              <Card><CardContent className="pt-5"><p className="text-xs text-slate-500">{t("expiry.within60")}</p><p className="text-2xl font-semibold">{expiryQuery.data.summary.expiring_60_days}</p></CardContent></Card>
              <Card><CardContent className="pt-5"><p className="text-xs text-emerald-600">{t("expiry.valid")}</p><p className="text-2xl font-semibold text-emerald-600">{expiryQuery.data.summary.valid}</p></CardContent></Card>
              <Card><CardContent className="pt-5"><p className="text-xs text-slate-500">{t("expiry.noExpiry")}</p><p className="text-2xl font-semibold">{expiryQuery.data.summary.no_expiry}</p></CardContent></Card>
            </div>
          )}

          <div className="grid gap-4 lg:grid-cols-3">
            <Card>
              <CardHeader>
                <CardTitle className="text-base">{t("expiry.byType")}</CardTitle>
              </CardHeader>
              <CardContent>
                {expiryQuery.isLoading ? (
                  <p className="text-sm text-slate-500">{tCommon("loading")}</p>
                ) : !expiryQuery.data || expiryQuery.data.by_type.length === 0 ? (
                  <p className="text-sm text-slate-500">{t("expiry.empty")}</p>
                ) : (
                  <table className="w-full text-left text-sm">
                    <thead>
                      <tr className="border-b border-border text-xs uppercase text-slate-500">
                        <th className="py-2 pr-2">{t("expiry.docType")}</th>
                        <th className="py-2 pr-2 text-right">{t("expiry.expired")}</th>
                        <th className="py-2 text-right">{t("expiry.total")}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {expiryQuery.data.by_type.map((row) => (
                        <tr key={row.document_type} className="border-b border-border/60 last:border-0">
                          <td className="py-2 pr-2">{row.document_type}</td>
                          <td className="py-2 pr-2 text-right font-mono text-rose-600">{row.expired}</td>
                          <td className="py-2 text-right font-mono">{row.total}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                )}
              </CardContent>
            </Card>

            <Card className="lg:col-span-2">
              <CardHeader className="flex flex-wrap flex-row items-center justify-between gap-2 space-y-0">
                <CardTitle className="text-base">{t("expiry.urgentList")}</CardTitle>
                <div className="flex items-center gap-2">
                  {canViewDocs && (
                    <select
                      value={expiryBucket}
                      onChange={(e) => setExpiryBucket(e.target.value)}
                      className="h-9 rounded-lg border border-border bg-card px-2 text-xs"
                    >
                      <option value="">{t("expiry.allBuckets")}</option>
                      <option value="expired">{t("expiry.expired")}</option>
                      <option value="0_7_days">{t("expiry.within7")}</option>
                      <option value="8_30_days">{t("expiry.within30")}</option>
                      <option value="31_60_days">{t("expiry.within60")}</option>
                      <option value="valid">{t("expiry.valid")}</option>
                    </select>
                  )}
                  {canViewDocs && (
                    <Link href="/documents/expiring" className="text-xs font-medium text-brand hover:underline">
                      {t("expiry.viewAll")}
                    </Link>
                  )}
                </div>
              </CardHeader>
              <CardContent>
                {!canViewDocs ? (
                  <p className="text-sm text-slate-500">{t("expiry.summaryOnly")}</p>
                ) : expiryQuery.isLoading ? (
                  <p className="text-sm text-slate-500">{tCommon("loading")}</p>
                ) : !expiryQuery.data || expiryQuery.data.items.length === 0 ? (
                  <p className="text-sm text-slate-500">{t("expiry.empty")}</p>
                ) : (
                  <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                      <thead>
                        <tr className="border-b border-border text-xs uppercase text-slate-500">
                          <th className="py-2 pr-4">{t("expiry.candidate")}</th>
                          <th className="py-2 pr-4">{t("expiry.docType")}</th>
                          <th className="py-2 pr-4">{t("expiry.expiresAt")}</th>
                          <th className="py-2 text-right">{t("expiry.daysLeft")}</th>
                        </tr>
                      </thead>
                      <tbody>
                        {expiryQuery.data.items.map((item) => (
                          <tr key={item.document_id} className="border-b border-border/60 last:border-0">
                            <td className="py-2.5 pr-4">
                              <Link href={`/candidates/${item.candidate_id}`} className="font-medium text-brand hover:underline">
                                {item.candidate_name}
                              </Link>
                              <p className="font-mono text-xs text-slate-500">{item.candidate_code}</p>
                            </td>
                            <td className="py-2.5 pr-4">{tDocs(`types.${item.document_type}` as never)}</td>
                            <td className="py-2.5 pr-4 font-mono text-xs">{item.expires_at ?? "—"}</td>
                            <td className="py-2.5 text-right font-mono text-xs">
                              {item.days_remaining === null ? (
                                "—"
                              ) : item.days_remaining < 0 ? (
                                <Badge variant="danger">{item.days_remaining}</Badge>
                              ) : item.days_remaining <= 30 ? (
                                <Badge variant="brand">{item.days_remaining}</Badge>
                              ) : (
                                item.days_remaining
                              )}
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
              </CardContent>
            </Card>
          </div>
        </div>
      )}

      {tab === "recruiters" && (
        <Card>
          <CardHeader className="flex flex-wrap flex-row items-center justify-between gap-2 space-y-0">
            <CardTitle className="text-base">{t("tabs.recruiters")}</CardTitle>
            <Input
              className="max-w-xs"
              placeholder={t("recruiters.searchPlaceholder")}
              value={staffSearch}
              onChange={(e) => setStaffSearch(e.target.value)}
            />
          </CardHeader>
          <CardContent>
            {recruitersQuery.isLoading ? (
              <p className="text-sm text-slate-500">{tCommon("loading")}</p>
            ) : recruitersQuery.error ? (
              <Alert variant="danger">{tCommon("error")}</Alert>
            ) : !recruitersQuery.data || recruitersQuery.data.items.length === 0 ? (
              <p className="text-sm text-slate-500">{t("recruiters.empty")}</p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead>
                    <tr className="border-b border-border text-xs uppercase text-slate-500">
                      <th className="py-2 pr-4">{t("recruiters.staff")}</th>
                      <th className="py-2 pr-3 text-right">{t("recruiters.candidates")}</th>
                      <th className="py-2 pr-3 text-right">{t("recruiters.applications")}</th>
                      <th className="py-2 pr-3 text-right">{t("recruiters.transitions")}</th>
                      <th className="py-2 pr-3 text-right">{t("recruiters.deployments")}</th>
                      <th className="py-2 pr-3 text-right">{t("recruiters.openTasks")}</th>
                      <th className="py-2 text-right">{t("recruiters.completedTasks")}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {recruitersQuery.data.items.map((row) => (
                      <tr key={row.user_id} className="border-b border-border/60 last:border-0">
                        <td className="py-3 pr-4">
                          <p className="font-medium text-foreground">{row.user_name}</p>
                          <p className="text-xs text-slate-500">{row.user_email}</p>
                        </td>
                        <td className="py-3 pr-3 text-right font-mono">{row.candidates_added}</td>
                        <td className="py-3 pr-3 text-right font-mono">{row.applications_created}</td>
                        <td className="py-3 pr-3 text-right font-mono">{row.transitions_performed}</td>
                        <td className="py-3 pr-3 text-right font-mono font-semibold text-emerald-700">{row.deployments_count}</td>
                        <td className="py-3 pr-3 text-right font-mono">{row.open_tasks_count}</td>
                        <td className="py-3 text-right font-mono">{row.completed_tasks_count}</td>
                      </tr>
                    ))}
                  </tbody>
                  <tfoot>
                    <tr className="border-t-2 border-border font-semibold">
                      <td className="py-3 pr-4">{t("recruiters.totals")}</td>
                      <td className="py-3 pr-3 text-right font-mono">{recruitersQuery.data.totals.candidates_added}</td>
                      <td className="py-3 pr-3 text-right font-mono">{recruitersQuery.data.totals.applications_created}</td>
                      <td className="py-3 pr-3 text-right font-mono">{recruitersQuery.data.totals.transitions_performed}</td>
                      <td className="py-3 pr-3 text-right font-mono">{recruitersQuery.data.totals.deployments_count}</td>
                      <td className="py-3 pr-3 text-right font-mono">{recruitersQuery.data.totals.open_tasks_count}</td>
                      <td className="py-3 text-right font-mono">{recruitersQuery.data.totals.completed_tasks_count}</td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            )}
          </CardContent>
        </Card>
      )}
    </div>
  );
}

export function ReportsDashboardView() {
  return (
    <AppShell>
      <ReportsDashboardContent />
    </AppShell>
  );
}
