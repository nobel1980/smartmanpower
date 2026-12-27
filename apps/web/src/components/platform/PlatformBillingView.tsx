"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { ChevronDown, ChevronRight, Plus, Settings2, X } from "lucide-react";
import { useTranslations } from "next-intl";
import { useState, type FormEvent } from "react";

import { PlatformShell } from "@/components/platform/PlatformShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import {
  getApiClient,
  type PlanItem,
  type PlatformInvoiceItem,
  type PlatformTenantItem,
  type PlatformUsagePayload,
  type UsageMeterSummaryItem,
} from "@/lib/api";

const METER_KEYS = ["ai.ocr", "ai.matching", "whatsapp.messages", "whatsapp.agent"] as const;
const SUB_STATUSES = ["active", "trialing", "past_due", "canceled"] as const;

function invVariant(status: string): "success" | "danger" | "brand" | "neutral" {
  if (status === "paid" || status === "active") {
    return "success";
  }
  if (status === "void" || status === "past_due" || status === "canceled") {
    return "danger";
  }
  if (status === "issued" || status === "trialing") {
    return "brand";
  }
  return "neutral";
}

function PlatformBillingContent() {
  const t = useTranslations("PlatformBilling");
  const tCommon = useTranslations("Common");
  const queryClient = useQueryClient();

  const [tab, setTab] = useState<"invoices" | "usage" | "subscriptions">("invoices");
  const [feedback, setFeedback] = useState<{ kind: "success" | "danger"; message: string } | null>(null);
  const [month, setMonth] = useState(() => new Date().toISOString().slice(0, 7));
  const [expandedInvId, setExpandedInvId] = useState<string | null>(null);

  // Generate invoice form
  const [genTenantId, setGenTenantId] = useState("");
  const [genMonth, setGenMonth] = useState(() => new Date().toISOString().slice(0, 7));

  // Mark paid modal
  const [payTarget, setPayTarget] = useState<PlatformInvoiceItem | null>(null);
  const [payMethod, setPayMethod] = useState("bank_transfer");
  const [payRef, setPayRef] = useState("");

  // Quota policy modal
  const [policyTarget, setPolicyTarget] = useState<{ tenantId: string; tenantName: string; meter: UsageMeterSummaryItem } | null>(null);
  const [polLimit, setPolLimit] = useState("");
  const [polHardCap, setPolHardCap] = useState(true);
  const [polPrice, setPolPrice] = useState("0.0000");
  const [polWarn, setPolWarn] = useState("80");

  // Record usage modal
  const [showUsageModal, setShowUsageModal] = useState(false);
  const [recTenantId, setRecTenantId] = useState("");
  const [recMeter, setRecMeter] = useState<(typeof METER_KEYS)[number]>("ai.ocr");
  const [recUnits, setRecUnits] = useState("1");
  const [recIdem, setRecIdem] = useState("");

  // Subscription modal
  const [subTarget, setSubTarget] = useState<PlatformTenantItem | null>(null);
  const [subPlanCode, setSubPlanCode] = useState("growth");
  const [subStatus, setSubStatus] = useState<(typeof SUB_STATUSES)[number]>("active");

  const { data: tenants = [] } = useQuery({
    queryKey: ["platform-tenants"],
    queryFn: async (): Promise<PlatformTenantItem[]> => {
      const res = await getApiClient().GET("/v1/platform/tenants");
      if (res.error !== undefined || !res.response.ok) {
        return [];
      }
      return (res.data as unknown as { data: PlatformTenantItem[] }).data ?? [];
    },
  });

  const { data: plans = [] } = useQuery({
    queryKey: ["platform-plans"],
    queryFn: async (): Promise<PlanItem[]> => {
      const res = await getApiClient().GET("/v1/platform/plans");
      if (res.error !== undefined || !res.response.ok) {
        return [];
      }
      return (res.data as unknown as { data: PlanItem[] }).data ?? [];
    },
  });

  const { data: invoices = [], isLoading: loadingInv } = useQuery({
    queryKey: ["platform-invoices"],
    enabled: tab === "invoices",
    queryFn: async (): Promise<PlatformInvoiceItem[]> => {
      const res = await getApiClient().GET("/v1/platform/invoices");
      if (res.error !== undefined || !res.response.ok) {
        throw new Error("Failed to load platform invoices");
      }
      return (res.data as unknown as { data: PlatformInvoiceItem[] }).data ?? [];
    },
  });

  const { data: usageData, isLoading: loadingUsage } = useQuery({
    queryKey: ["platform-usage", month],
    enabled: tab === "usage",
    queryFn: async (): Promise<PlatformUsagePayload> => {
      const res = await getApiClient().GET("/v1/platform/usage", {
        params: { query: { period_month: month } } as unknown as undefined,
      });
      if (res.error !== undefined || !res.response.ok) {
        throw new Error("Failed to load usage");
      }
      return (res.data as unknown as { data: PlatformUsagePayload }).data;
    },
  });

  const extractErr = (err: unknown): string => {
    if (err && typeof err === "object" && "message" in err && typeof (err as { message?: unknown }).message === "string") {
      return (err as { message: string }).message;
    }
    return tCommon("error");
  };

  const refresh = async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ["platform-invoices"] }),
      queryClient.invalidateQueries({ queryKey: ["platform-usage"] }),
      queryClient.invalidateQueries({ queryKey: ["platform-tenants"] }),
    ]);
  };

  const handleGenerate = async (e: FormEvent) => {
    e.preventDefault();
    setFeedback(null);
    const tenantId = genTenantId || tenants[0]?.id || "";
    const res = await getApiClient().POST("/v1/platform/invoices/generate", {
      body: { tenant_id: tenantId, period_month: genMonth },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("invoices.generatedSuccess") });
    await refresh();
  };

  const handleIssue = async (inv: PlatformInvoiceItem) => {
    setFeedback(null);
    const res = await getApiClient().POST("/v1/platform/invoices/{invoice}/issue", {
      params: { path: { invoice: inv.id } },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("invoices.issuedSuccess") });
    await refresh();
  };

  const handleMarkPaid = async (e: FormEvent) => {
    e.preventDefault();
    if (!payTarget) {
      return;
    }
    setFeedback(null);
    const res = await getApiClient().POST("/v1/platform/invoices/{invoice}/pay", {
      params: { path: { invoice: payTarget.id } },
      body: {
        payment_method: payMethod.trim(),
        ...(payRef.trim() !== "" ? { payment_reference: payRef.trim() } : {}),
      },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("invoices.paidSuccess") });
    setPayTarget(null);
    setPayRef("");
    await refresh();
  };

  const handleVoid = async (inv: PlatformInvoiceItem) => {
    setFeedback(null);
    const res = await getApiClient().POST("/v1/platform/invoices/{invoice}/void", {
      params: { path: { invoice: inv.id } },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("invoices.voidedSuccess") });
    await refresh();
  };

  const handleSavePolicy = async (e: FormEvent) => {
    e.preventDefault();
    if (!policyTarget) {
      return;
    }
    setFeedback(null);
    const res = await getApiClient().PUT("/v1/platform/tenants/{tenant}/quota-policies", {
      params: { path: { tenant: policyTarget.tenantId } },
      body: {
        meter_key: policyTarget.meter.meter_key as (typeof METER_KEYS)[number],
        monthly_limit: polLimit.trim() !== "" ? Number.parseInt(polLimit, 10) : null,
        hard_cap: polHardCap,
        overage_unit_price: polPrice.trim() || "0.0000",
        warn_threshold_pct: Number.parseInt(polWarn, 10) || 80,
      },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("usage.policySaved") });
    setPolicyTarget(null);
    await refresh();
  };

  const handleRecordUsage = async (e: FormEvent) => {
    e.preventDefault();
    setFeedback(null);
    const res = await getApiClient().POST("/v1/platform/usage/record", {
      body: {
        tenant_id: recTenantId || tenants[0]?.id || "",
        meter_key: recMeter,
        units: Number.parseInt(recUnits, 10) || 1,
        period_month: month,
        ...(recIdem.trim() !== "" ? { idempotency_key: recIdem.trim() } : {}),
      },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("usage.usageRecorded") });
    setShowUsageModal(false);
    setRecIdem("");
    await refresh();
  };

  const handleUpdateSub = async (e: FormEvent) => {
    e.preventDefault();
    if (!subTarget) {
      return;
    }
    setFeedback(null);
    const res = await getApiClient().PATCH("/v1/platform/tenants/{tenant}/subscription", {
      params: { path: { tenant: subTarget.id } },
      body: { plan_code: subPlanCode, status: subStatus },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("subs.updatedSuccess") });
    setSubTarget(null);
    await refresh();
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-semibold tracking-tight text-foreground">{t("title")}</h1>
        <p className="mt-1 text-sm text-slate-600">{t("subtitle")}</p>
      </div>

      {feedback && (
        <Alert variant={feedback.kind}>
          <div className="flex items-center justify-between gap-2">
            <span>{feedback.message}</span>
            <button type="button" onClick={() => setFeedback(null)} aria-label={tCommon("close")}>
              <X className="h-4 w-4" />
            </button>
          </div>
        </Alert>
      )}

      <div className="flex flex-wrap gap-2 border-b border-border pb-2">
        {(["invoices", "usage", "subscriptions"] as const).map((key) => (
          <Button key={key} variant={tab === key ? "primary" : "ghost"} size="sm" onClick={() => setTab(key)}>
            {t(`tabs.${key}`)}
          </Button>
        ))}
      </div>

      {tab === "invoices" && (
        <div className="space-y-4">
          <Card>
            <CardHeader><CardTitle>{t("invoices.generate")}</CardTitle></CardHeader>
            <CardContent>
              <form onSubmit={handleGenerate} className="grid gap-3 sm:grid-cols-3">
                <select className="h-10 rounded-lg border border-border bg-card px-3 text-sm" value={genTenantId} onChange={(e) => setGenTenantId(e.target.value)}>
                  {tenants.map((tn) => (<option key={tn.id} value={tn.id}>{tn.name}</option>))}
                </select>
                <Input required type="month" value={genMonth} onChange={(e) => setGenMonth(e.target.value)} />
                <Button type="submit">{t("invoices.generate")}</Button>
              </form>
            </CardContent>
          </Card>

          <Card>
            <CardHeader><CardTitle>{t("tabs.invoices")}</CardTitle></CardHeader>
            <CardContent>
              {loadingInv ? (
                <p className="py-6 text-center text-sm text-slate-500">{tCommon("loading")}</p>
              ) : invoices.length === 0 ? (
                <p className="py-6 text-center text-sm text-slate-500">{t("invoices.empty")}</p>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <thead>
                      <tr className="border-b border-border text-xs uppercase text-slate-500">
                        <th className="py-2 pr-3">{t("invoices.invoiceNo")}</th>
                        <th className="py-2 pr-3">{t("invoices.tenant")}</th>
                        <th className="py-2 pr-3">{t("invoices.period")}</th>
                        <th className="py-2 pr-3 text-right">{t("invoices.total")}</th>
                        <th className="py-2 pr-3">{t("invoices.status")}</th>
                        <th className="py-2 text-right">{t("invoices.actions")}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {invoices.map((inv) => {
                        const expanded = expandedInvId === inv.id;
                        return (
                          <InvoiceRow
                            key={inv.id}
                            inv={inv}
                            expanded={expanded}
                            t={t}
                            onToggle={() => setExpandedInvId((p) => (p === inv.id ? null : inv.id))}
                            onIssue={() => handleIssue(inv)}
                            onPay={() => setPayTarget(inv)}
                            onVoid={() => handleVoid(inv)}
                          />
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              )}
            </CardContent>
          </Card>
        </div>
      )}

      {tab === "usage" && (
        <div className="space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <Input type="month" className="w-48" value={month} onChange={(e) => setMonth(e.target.value)} />
            <Button size="sm" onClick={() => { setRecTenantId(tenants[0]?.id ?? ""); setShowUsageModal(true); }}>
              <Plus className="h-4 w-4" />
              <span>{t("usage.recordUsage")}</span>
            </Button>
          </div>
          {loadingUsage ? (
            <p className="py-6 text-center text-sm text-slate-500">{tCommon("loading")}</p>
          ) : (
            (usageData?.tenants ?? []).map((tn) => (
              <Card key={tn.tenant_id}>
                <CardHeader className="flex flex-row items-center justify-between">
                  <div>
                    <CardTitle>{tn.tenant_name}</CardTitle>
                    <p className="text-xs text-slate-500">{tn.plan_name ?? "—"}</p>
                  </div>
                  <Badge variant={invVariant(tn.tenant_status)}>{tn.tenant_status}</Badge>
                </CardHeader>
                <CardContent className="grid gap-3 sm:grid-cols-2">
                  {tn.meters.map((m) => (
                    <div key={m.meter_key} className="rounded-lg border border-border p-3 text-xs">
                      <div className="flex items-center justify-between gap-2">
                        <span className="font-semibold text-foreground">{m.label}</span>
                        <Button
                          size="sm"
                          variant="ghost"
                          onClick={() => {
                            setPolicyTarget({ tenantId: tn.tenant_id, tenantName: tn.tenant_name, meter: m });
                            setPolLimit(m.quota_limit !== null ? String(m.quota_limit) : "");
                            setPolHardCap(m.hard_cap);
                            setPolPrice(m.overage_unit_price);
                            setPolWarn(String(m.warn_threshold_pct));
                          }}
                        >
                          <Settings2 className="h-3.5 w-3.5" />
                          <span>{t("usage.configure")}</span>
                        </Button>
                      </div>
                      <p className="mt-1 font-mono text-slate-600">
                        {m.enabled
                          ? `${m.used_units} / ${m.quota_limit !== null ? m.quota_limit : t("usage.unlimited")}`
                          : t("usage.disabledByPlan")}
                      </p>
                      <div className="mt-2 flex flex-wrap gap-1.5">
                        <Badge variant={m.hard_cap ? "neutral" : "brand"}>
                          {m.hard_cap ? t("usage.hardCap") : t("usage.softCap")}
                        </Badge>
                        {m.overage_units > 0 && (
                          <Badge variant="danger">{t("usage.overage")}: {m.overage_units}</Badge>
                        )}
                      </div>
                    </div>
                  ))}
                </CardContent>
              </Card>
            ))
          )}
        </div>
      )}

      {tab === "subscriptions" && (
        <Card>
          <CardHeader><CardTitle>{t("tabs.subscriptions")}</CardTitle></CardHeader>
          <CardContent>
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b border-border text-xs uppercase text-slate-500">
                  <th className="py-2 pr-3">{t("invoices.tenant")}</th>
                  <th className="py-2 pr-3">{t("subs.plan")}</th>
                  <th className="py-2 pr-3">{t("subs.status")}</th>
                  <th className="py-2 text-right">{t("invoices.actions")}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {tenants.map((tn) => (
                  <tr key={tn.id}>
                    <td className="py-2.5 pr-3 font-medium">{tn.name}</td>
                    <td className="py-2.5 pr-3">{tn.subscription?.plan?.name ?? "—"}</td>
                    <td className="py-2.5 pr-3">
                      <Badge variant={invVariant(tn.subscription?.status ?? "canceled")}>
                        {tn.subscription?.status ?? "none"}
                      </Badge>
                    </td>
                    <td className="py-2.5 text-right">
                      <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => {
                          setSubTarget(tn);
                          setSubPlanCode(tn.subscription?.plan?.code ?? plans[0]?.code ?? "starter");
                          setSubStatus((tn.subscription?.status as (typeof SUB_STATUSES)[number]) ?? "active");
                        }}
                      >
                        {t("subs.update")}
                      </Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </CardContent>
        </Card>
      )}

      {payTarget && (
        <Modal title={`${t("invoices.markPaid")} — ${payTarget.invoice_no}`} onClose={() => setPayTarget(null)}>
          <form onSubmit={handleMarkPaid} className="space-y-3">
            <Input required placeholder={t("invoices.paymentMethod")} value={payMethod} onChange={(e) => setPayMethod(e.target.value)} />
            <Input placeholder={t("invoices.paymentRef")} value={payRef} onChange={(e) => setPayRef(e.target.value)} />
            <div className="flex justify-end gap-2">
              <Button type="button" variant="ghost" onClick={() => setPayTarget(null)}>{tCommon("cancel")}</Button>
              <Button type="submit">{tCommon("save")}</Button>
            </div>
          </form>
        </Modal>
      )}

      {policyTarget && (
        <Modal title={`${t("usage.configure")} — ${policyTarget.tenantName} (${policyTarget.meter.meter_key})`} onClose={() => setPolicyTarget(null)}>
          <form onSubmit={handleSavePolicy} className="space-y-3">
            <Input type="number" min={0} placeholder={t("usage.limit")} value={polLimit} onChange={(e) => setPolLimit(e.target.value)} />
            <Input placeholder={t("usage.overagePrice")} value={polPrice} onChange={(e) => setPolPrice(e.target.value)} />
            <Input type="number" min={1} max={100} placeholder={t("usage.warnPct")} value={polWarn} onChange={(e) => setPolWarn(e.target.value)} />
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={polHardCap} onChange={(e) => setPolHardCap(e.target.checked)} />
              <span>{t("usage.hardCap")}</span>
            </label>
            <div className="flex justify-end gap-2">
              <Button type="button" variant="ghost" onClick={() => setPolicyTarget(null)}>{tCommon("cancel")}</Button>
              <Button type="submit">{tCommon("save")}</Button>
            </div>
          </form>
        </Modal>
      )}

      {showUsageModal && (
        <Modal title={t("usage.recordUsage")} onClose={() => setShowUsageModal(false)}>
          <form onSubmit={handleRecordUsage} className="space-y-3">
            <select className="h-10 w-full rounded-lg border border-border bg-card px-3 text-sm" value={recTenantId} onChange={(e) => setRecTenantId(e.target.value)}>
              {tenants.map((tn) => (<option key={tn.id} value={tn.id}>{tn.name}</option>))}
            </select>
            <select className="h-10 w-full rounded-lg border border-border bg-card px-3 text-sm" value={recMeter} onChange={(e) => setRecMeter(e.target.value as (typeof METER_KEYS)[number])}>
              {METER_KEYS.map((mk) => (<option key={mk} value={mk}>{mk}</option>))}
            </select>
            <Input type="number" min={1} required placeholder={t("usage.units")} value={recUnits} onChange={(e) => setRecUnits(e.target.value)} />
            <Input placeholder={t("usage.idempotencyKey")} value={recIdem} onChange={(e) => setRecIdem(e.target.value)} />
            <div className="flex justify-end gap-2">
              <Button type="button" variant="ghost" onClick={() => setShowUsageModal(false)}>{tCommon("cancel")}</Button>
              <Button type="submit">{tCommon("save")}</Button>
            </div>
          </form>
        </Modal>
      )}

      {subTarget && (
        <Modal title={`${t("subs.update")} — ${subTarget.name}`} onClose={() => setSubTarget(null)}>
          <form onSubmit={handleUpdateSub} className="space-y-3">
            <select className="h-10 w-full rounded-lg border border-border bg-card px-3 text-sm" value={subPlanCode} onChange={(e) => setSubPlanCode(e.target.value)}>
              {plans.map((pl) => (<option key={pl.id} value={pl.code}>{pl.name}</option>))}
            </select>
            <select className="h-10 w-full rounded-lg border border-border bg-card px-3 text-sm" value={subStatus} onChange={(e) => setSubStatus(e.target.value as (typeof SUB_STATUSES)[number])}>
              {SUB_STATUSES.map((st) => (<option key={st} value={st}>{t(`subs.statuses.${st}`)}</option>))}
            </select>
            <div className="flex justify-end gap-2">
              <Button type="button" variant="ghost" onClick={() => setSubTarget(null)}>{tCommon("cancel")}</Button>
              <Button type="submit">{tCommon("save")}</Button>
            </div>
          </form>
        </Modal>
      )}
    </div>
  );
}

function InvoiceRow({
  inv,
  expanded,
  t,
  onToggle,
  onIssue,
  onPay,
  onVoid,
}: {
  inv: PlatformInvoiceItem;
  expanded: boolean;
  t: ReturnType<typeof useTranslations<"PlatformBilling">>;
  onToggle: () => void;
  onIssue: () => void;
  onPay: () => void;
  onVoid: () => void;
}) {
  return (
    <>
      <tr>
        <td className="py-2.5 pr-3 font-mono text-xs font-semibold">
          <button type="button" onClick={onToggle} className="inline-flex items-center gap-1 hover:text-brand">
            {expanded ? <ChevronDown className="h-3.5 w-3.5" /> : <ChevronRight className="h-3.5 w-3.5" />}
            <span>{inv.invoice_no}</span>
          </button>
        </td>
        <td className="py-2.5 pr-3">{inv.tenant?.name ?? "—"}</td>
        <td className="py-2.5 pr-3 font-mono text-xs">{inv.billing_period_start} → {inv.billing_period_end}</td>
        <td className="py-2.5 pr-3 text-right font-mono text-xs">{inv.currency} {inv.total_amount}</td>
        <td className="py-2.5 pr-3"><Badge variant={invVariant(inv.status)}>{t(`invoices.statuses.${inv.status}`)}</Badge></td>
        <td className="py-2.5 text-right">
          <div className="inline-flex gap-1">
            {inv.status === "draft" && <Button size="sm" variant="ghost" onClick={onIssue}>{t("invoices.issue")}</Button>}
            {(inv.status === "issued" || inv.status === "past_due") && <Button size="sm" onClick={onPay}>{t("invoices.markPaid")}</Button>}
            {inv.status !== "paid" && inv.status !== "void" && <Button size="sm" variant="ghost" onClick={onVoid}>{t("invoices.void")}</Button>}
          </div>
        </td>
      </tr>
      {expanded && (inv.lines ?? []).length > 0 && (
        <tr className="bg-slate-50">
          <td colSpan={6} className="px-6 py-2 text-xs">
            {(inv.lines ?? []).map((l) => (
              <div key={l.id} className="flex justify-between py-1 font-mono">
                <span>{l.description}</span>
                <span>{l.quantity} × {l.unit_price} = {inv.currency} {l.amount}</span>
              </div>
            ))}
          </td>
        </tr>
      )}
    </>
  );
}

function Modal({ title, onClose, children }: { title: string; onClose: () => void; children: React.ReactNode }) {
  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
      <div className="w-full max-w-md rounded-xl border border-border bg-card p-6 shadow-xl">
        <div className="mb-4 flex items-center justify-between">
          <h2 className="text-lg font-semibold text-foreground">{title}</h2>
          <Button variant="ghost" size="icon" onClick={onClose}><X className="h-4 w-4" /></Button>
        </div>
        {children}
      </div>
    </div>
  );
}

export function PlatformBillingView() {
  return (
    <PlatformShell>
      <PlatformBillingContent />
    </PlatformShell>
  );
}
