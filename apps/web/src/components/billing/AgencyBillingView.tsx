"use client";

import { useQuery } from "@tanstack/react-query";
import { ShieldAlert } from "lucide-react";
import { useTranslations } from "next-intl";

import { AppShell, useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { getApiClient, type TenantBillingSummaryPayload } from "@/lib/api";

function AgencyBillingContent() {
  const me = useMe();
  const t = useTranslations("AgencyBilling");
  const tPB = useTranslations("PlatformBilling");
  const tCommon = useTranslations("Common");

  const canView = me.capabilities.includes("settings.view");

  const { data, isLoading } = useQuery({
    queryKey: ["agency-billing-summary"],
    enabled: canView,
    queryFn: async (): Promise<TenantBillingSummaryPayload> => {
      const res = await getApiClient().GET("/v1/billing/summary");
      if (res.error !== undefined || !res.response.ok) {
        throw new Error("Failed to load billing summary");
      }
      return (res.data as unknown as { data: TenantBillingSummaryPayload }).data;
    },
  });

  if (!canView) {
    return (
      <Alert variant="danger">
        <div className="flex items-center gap-2">
          <ShieldAlert className="h-4 w-4" />
          <span>{t("noPermission")}</span>
        </div>
      </Alert>
    );
  }

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-semibold tracking-tight text-foreground">{t("title")}</h1>
        <p className="mt-1 text-sm text-slate-600">{t("subtitle")}</p>
      </div>

      {isLoading || !data ? (
        <p className="py-8 text-center text-sm text-slate-500">{tCommon("loading")}</p>
      ) : (
        <>
          <Card>
            <CardHeader className="flex flex-row items-center justify-between">
              <CardTitle>{t("activePlan")}</CardTitle>
              <Badge variant={data.subscription?.status === "active" ? "success" : "danger"}>
                {data.subscription?.status ?? "none"}
              </Badge>
            </CardHeader>
            <CardContent className="flex flex-wrap items-baseline justify-between gap-2">
              <p className="text-lg font-semibold text-foreground">{data.subscription?.plan?.name ?? "—"}</p>
              <p className="font-mono text-sm text-slate-600">
                {t("monthlyFee")}: {data.subscription?.plan?.currency ?? "BDT"}{" "}
                {data.subscription?.plan?.monthly_price ?? "0.0000"}
              </p>
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle>{t("usageTitle")} ({data.period_month})</CardTitle>
            </CardHeader>
            <CardContent className="grid gap-3 sm:grid-cols-2">
              {data.meters.map((m) => (
                <div key={m.meter_key} className="rounded-lg border border-border p-3 text-sm">
                  <div className="flex items-center justify-between gap-2">
                    <span className="font-medium text-foreground">{m.label}</span>
                    {!m.enabled && <Badge variant="neutral">{t("disabled")}</Badge>}
                    {m.enabled && m.overage_units > 0 && (
                      <Badge variant="danger">{t("overageLabel", { count: m.overage_units })}</Badge>
                    )}
                  </div>
                  <p className="mt-1 font-mono text-xs text-slate-600">
                    {m.quota_limit !== null
                      ? t("usedOf", { used: m.used_units, limit: m.quota_limit })
                      : `${m.used_units} (${t("unlimited")})`}
                  </p>
                  {m.enabled && m.quota_limit !== null && (
                    <div className="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-200">
                      <div
                        className={m.warning_reached ? "h-full bg-rose-500" : "h-full bg-brand"}
                        style={{ width: `${m.utilization_pct}%` }}
                      />
                    </div>
                  )}
                </div>
              ))}
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle>{t("invoicesTitle")}</CardTitle>
            </CardHeader>
            <CardContent>
              {data.invoices.length === 0 ? (
                <p className="py-6 text-center text-sm text-slate-500">{t("emptyInvoices")}</p>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <thead>
                      <tr className="border-b border-border text-xs uppercase text-slate-500">
                        <th className="py-2 pr-3">{tPB("invoices.invoiceNo")}</th>
                        <th className="py-2 pr-3">{tPB("invoices.period")}</th>
                        <th className="py-2 pr-3 text-right">{tPB("invoices.total")}</th>
                        <th className="py-2">{tPB("invoices.status")}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {data.invoices.map((inv) => (
                        <tr key={inv.id}>
                          <td className="py-2.5 pr-3 font-mono text-xs font-semibold">{inv.invoice_no}</td>
                          <td className="py-2.5 pr-3 font-mono text-xs">
                            {inv.billing_period_start} → {inv.billing_period_end}
                          </td>
                          <td className="py-2.5 pr-3 text-right font-mono text-xs">
                            {inv.currency} {inv.total_amount}
                          </td>
                          <td className="py-2.5">
                            <Badge variant={inv.status === "paid" ? "success" : inv.status === "void" ? "danger" : "brand"}>
                              {tPB(`invoices.statuses.${inv.status}`)}
                            </Badge>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </CardContent>
          </Card>
        </>
      )}
    </div>
  );
}

export function AgencyBillingView() {
  return (
    <AppShell>
      <AgencyBillingContent />
    </AppShell>
  );
}
