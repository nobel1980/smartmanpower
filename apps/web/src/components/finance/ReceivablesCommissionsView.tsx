"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import {
  CheckCircle2,
  ChevronDown,
  ChevronRight,
  Plus,
  RotateCcw,
  ShieldAlert,
  Trash2,
  X,
} from "lucide-react";
import { useTranslations } from "next-intl";
import { useMemo, useState, type FormEvent } from "react";

import { AppShell, useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import {
  getApiClient,
  type CandidateReceivableItem,
  type CandidateRefundItem,
  type CandidateSummaryItem,
  type CommissionItem,
  type CommissionPayoutItemData,
  type CommissionRuleItem,
  type ExchangeRateItem,
  type LedgerAccountItem,
  type SubAgentItem,
} from "@/lib/api";

const CURRENCIES = ["BDT", "SAR", "USD", "AED", "QAR", "OMR", "KWD", "MYR"] as const;
const PAYMENT_METHODS = ["cash", "bank", "mobile_banking", "cheque"] as const;
const REFUND_REASONS = ["visa_failed", "medical_unfit", "candidate_withdrew", "other"] as const;
const ZERO = BigInt(0);
const SCALE = BigInt(10000);

function parseMinor(raw: string): bigint | null {
  const trimmed = raw.trim();
  if (trimmed === "") {
    return ZERO;
  }
  const m = /^(\d+)(?:\.(\d{1,4}))?$/.exec(trimmed);
  if (!m) {
    return null;
  }
  return BigInt(m[1]) * SCALE + BigInt((m[2] ?? "").padEnd(4, "0"));
}

function fmtMinor(units: bigint): string {
  const neg = units < ZERO;
  const abs = neg ? -units : units;
  return `${neg ? "-" : ""}${(abs / SCALE).toString()}.${(abs % SCALE).toString().padStart(4, "0")}`;
}

function statusVariant(status: string): "success" | "danger" | "brand" | "neutral" {
  if (status === "paid" || status === "approved") {
    return "success";
  }
  if (status === "refunded" || status === "reversed" || status === "rejected" || status === "cancelled") {
    return "danger";
  }
  if (status === "partial" || status === "accrued") {
    return "brand";
  }
  return "neutral";
}

function ReceivablesCommissionsContent() {
  const me = useMe();
  const t = useTranslations("Receivables");
  const tCommon = useTranslations("Common");
  const queryClient = useQueryClient();

  const canView = me.capabilities.includes("finance.view");
  const canManage = me.capabilities.includes("finance.manage");

  const [tab, setTab] = useState<"receivables" | "refunds" | "commissions" | "rates">("receivables");
  const [feedback, setFeedback] = useState<{ kind: "success" | "danger"; message: string } | null>(
    null,
  );
  const [expandedRecvId, setExpandedRecvId] = useState<string | null>(null);

  // Create Receivable modal
  const [showRecvModal, setShowRecvModal] = useState(false);
  const [recvCandidateId, setRecvCandidateId] = useState("");
  const [recvIssueDate, setRecvIssueDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [recvCurrency, setRecvCurrency] = useState("BDT");
  const [recvTotal, setRecvTotal] = useState("");
  const [recvInstallments, setRecvInstallments] = useState<
    Array<{ label: string; due_date: string; amount: string }>
  >([{ label: "Installment 1", due_date: new Date().toISOString().slice(0, 10), amount: "" }]);

  // Record Receipt modal
  const [receiptTarget, setReceiptTarget] = useState<CandidateReceivableItem | null>(null);
  const [rcptDate, setRcptDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [rcptPaidAmount, setRcptPaidAmount] = useState("");
  const [rcptPaidCurrency, setRcptPaidCurrency] = useState("BDT");
  const [rcptMethod, setRcptMethod] = useState<(typeof PAYMENT_METHODS)[number]>("bank");
  const [rcptAccountId, setRcptAccountId] = useState("");
  const [rcptRef, setRcptRef] = useState("");

  // Refund modal
  const [showRefundModal, setShowRefundModal] = useState(false);
  const [refRecvId, setRefRecvId] = useState("");
  const [refDate, setRefDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [refAmount, setRefAmount] = useState("");
  const [refReasonType, setRefReasonType] = useState<(typeof REFUND_REASONS)[number]>("visa_failed");
  const [refReason, setRefReason] = useState("");
  const [refAccountId, setRefAccountId] = useState("");

  // Commission rule modal
  const [showRuleForm, setShowRuleForm] = useState(false);
  const [ruleName, setRuleName] = useState("");
  const [ruleAgentId, setRuleAgentId] = useState("");
  const [ruleCalcType, setRuleCalcType] = useState<"fixed" | "percent" | "per_stage">("per_stage");
  const [ruleFixed, setRuleFixed] = useState("");
  const [rulePercent, setRulePercent] = useState("");
  const [ruleCurrency, setRuleCurrency] = useState("BDT");
  const [ruleStage, setRuleStage] = useState("visa_stamping");

  // Accrue commission modal
  const [showAccrueModal, setShowAccrueModal] = useState(false);
  const [accAgentId, setAccAgentId] = useState("");
  const [accCandidateId, setAccCandidateId] = useState("");
  const [accRuleId, setAccRuleId] = useState("");
  const [accDate, setAccDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [accAmount, setAccAmount] = useState("");
  const [accCurrency, setAccCurrency] = useState("BDT");

  // Payout modal
  const [showPayoutModal, setShowPayoutModal] = useState(false);
  const [payAgentId, setPayAgentId] = useState("");
  const [payDate, setPayDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [payCurrency, setPayCurrency] = useState("");
  const [payAccountId, setPayAccountId] = useState("");
  const [payMethod, setPayMethod] = useState<(typeof PAYMENT_METHODS)[number]>("bank");
  const [paySelectedIds, setPaySelectedIds] = useState<string[]>([]);

  // Reverse commission modal
  const [reversingComm, setReversingComm] = useState<CommissionItem | null>(null);
  const [revDate, setRevDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [revReason, setRevReason] = useState("");

  // Exchange rate form
  const [rateBase, setRateBase] = useState("SAR");
  const [rateQuote, setRateQuote] = useState("BDT");
  const [rateValue, setRateValue] = useState("");
  const [rateDate, setRateDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [rateSource, setRateSource] = useState("manual");

  // Queries
  const { data: accounts = [] } = useQuery({
    queryKey: ["finance-accounts"],
    enabled: canView,
    queryFn: async (): Promise<LedgerAccountItem[]> => {
      const res = await getApiClient().GET("/v1/finance/accounts");
      if (res.error !== undefined || !res.response.ok) {
        throw new Error("Failed to load accounts");
      }
      return (res.data as unknown as { data: LedgerAccountItem[] }).data ?? [];
    },
  });

  const assetAccounts = useMemo(
    () => accounts.filter((a) => a.type === "asset" && a.is_active),
    [accounts],
  );

  const { data: candidates = [] } = useQuery({
    queryKey: ["candidates-lookup"],
    enabled: canView && me.capabilities.includes("candidates.view"),
    queryFn: async (): Promise<CandidateSummaryItem[]> => {
      const res = await getApiClient().GET("/v1/candidates", { params: { query: { per_page: 100 } } });
      if (res.error !== undefined || !res.response.ok) {
        return [];
      }
      return (res.data as unknown as { data: CandidateSummaryItem[] }).data ?? [];
    },
  });

  const { data: subAgents = [] } = useQuery({
    queryKey: ["sub-agents-lookup"],
    enabled: canView && me.capabilities.includes("candidates.view"),
    queryFn: async (): Promise<SubAgentItem[]> => {
      const res = await getApiClient().GET("/v1/sub-agents");
      if (res.error !== undefined || !res.response.ok) {
        return [];
      }
      return (res.data as unknown as { data: SubAgentItem[] }).data ?? [];
    },
  });

  const { data: receivables = [], isLoading: loadingRecv } = useQuery({
    queryKey: ["finance-receivables"],
    enabled: canView,
    queryFn: async (): Promise<CandidateReceivableItem[]> => {
      const res = await getApiClient().GET("/v1/finance/receivables");
      if (res.error !== undefined || !res.response.ok) {
        throw new Error("Failed to load receivables");
      }
      return (res.data as unknown as { data: CandidateReceivableItem[] }).data ?? [];
    },
  });

  const { data: refunds = [], isLoading: loadingRefunds } = useQuery({
    queryKey: ["finance-refunds"],
    enabled: canView && tab === "refunds",
    queryFn: async (): Promise<CandidateRefundItem[]> => {
      const res = await getApiClient().GET("/v1/finance/refunds");
      if (res.error !== undefined || !res.response.ok) {
        throw new Error("Failed to load refunds");
      }
      return (res.data as unknown as { data: CandidateRefundItem[] }).data ?? [];
    },
  });

  const { data: rules = [] } = useQuery({
    queryKey: ["finance-commission-rules"],
    enabled: canView && tab === "commissions",
    queryFn: async (): Promise<CommissionRuleItem[]> => {
      const res = await getApiClient().GET("/v1/finance/commission-rules");
      if (res.error !== undefined || !res.response.ok) {
        throw new Error("Failed to load commission rules");
      }
      return (res.data as unknown as { data: CommissionRuleItem[] }).data ?? [];
    },
  });

  const { data: commissions = [] } = useQuery({
    queryKey: ["finance-commissions"],
    enabled: canView && tab === "commissions",
    queryFn: async (): Promise<CommissionItem[]> => {
      const res = await getApiClient().GET("/v1/finance/commissions");
      if (res.error !== undefined || !res.response.ok) {
        throw new Error("Failed to load commissions");
      }
      return (res.data as unknown as { data: CommissionItem[] }).data ?? [];
    },
  });

  const { data: payouts = [] } = useQuery({
    queryKey: ["finance-payouts"],
    enabled: canView && tab === "commissions",
    queryFn: async (): Promise<CommissionPayoutItemData[]> => {
      const res = await getApiClient().GET("/v1/finance/payouts");
      if (res.error !== undefined || !res.response.ok) {
        throw new Error("Failed to load payouts");
      }
      return (res.data as unknown as { data: CommissionPayoutItemData[] }).data ?? [];
    },
  });

  const { data: rates = [], isLoading: loadingRates } = useQuery({
    queryKey: ["finance-exchange-rates"],
    enabled: canView && (tab === "rates" || receiptTarget !== null || showPayoutModal),
    queryFn: async (): Promise<ExchangeRateItem[]> => {
      const res = await getApiClient().GET("/v1/finance/exchange-rates");
      if (res.error !== undefined || !res.response.ok) {
        throw new Error("Failed to load exchange rates");
      }
      return (res.data as unknown as { data: ExchangeRateItem[] }).data ?? [];
    },
  });

  const installmentSum = useMemo(() => {
    let total = ZERO;
    let valid = true;
    for (const item of recvInstallments) {
      const parsed = parseMinor(item.amount);
      if (parsed === null || parsed <= ZERO) {
        valid = false;
      } else {
        total += parsed;
      }
    }
    const target = parseMinor(recvTotal) ?? ZERO;
    return { total, matches: valid && target > ZERO && total === target };
  }, [recvInstallments, recvTotal]);

  const payableCommissions = useMemo(
    () =>
      commissions.filter(
        (c) =>
          (c.status === "accrued" || c.status === "partial") &&
          (!payAgentId || c.sub_agent_id === payAgentId),
      ),
    [commissions, payAgentId],
  );

  const extractErr = (error: unknown): string => {
    if (error && typeof error === "object" && "message" in error) {
      const msg = (error as { message?: unknown }).message;
      if (typeof msg === "string" && msg.trim() !== "") {
        return msg;
      }
    }
    return tCommon("error");
  };

  const refreshAll = async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ["finance-receivables"] }),
      queryClient.invalidateQueries({ queryKey: ["finance-refunds"] }),
      queryClient.invalidateQueries({ queryKey: ["finance-commission-rules"] }),
      queryClient.invalidateQueries({ queryKey: ["finance-commissions"] }),
      queryClient.invalidateQueries({ queryKey: ["finance-payouts"] }),
      queryClient.invalidateQueries({ queryKey: ["finance-exchange-rates"] }),
      queryClient.invalidateQueries({ queryKey: ["finance-journal-entries"] }),
      queryClient.invalidateQueries({ queryKey: ["finance-trial-balance"] }),
    ]);
  };

  const handleCreateReceivable = async (e: FormEvent) => {
    e.preventDefault();
    setFeedback(null);
    const res = await getApiClient().POST("/v1/finance/receivables", {
      body: {
        candidate_id: recvCandidateId,
        issue_date: recvIssueDate,
        currency: recvCurrency,
        total_amount: fmtMinor(parseMinor(recvTotal) ?? ZERO),
        installments: recvInstallments.map((item) => ({
          label: item.label.trim(),
          due_date: item.due_date,
          amount: fmtMinor(parseMinor(item.amount) ?? ZERO),
        })),
      },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("recv.createdSuccess") });
    setShowRecvModal(false);
    setRecvTotal("");
    await refreshAll();
  };

  const handleRecordReceipt = async (e: FormEvent) => {
    e.preventDefault();
    if (!receiptTarget) {
      return;
    }
    setFeedback(null);
    const res = await getApiClient().POST("/v1/finance/receivables/{receivable}/receipts", {
      params: { path: { receivable: receiptTarget.id } },
      body: {
        receipt_date: rcptDate,
        paid_amount: fmtMinor(parseMinor(rcptPaidAmount) ?? ZERO),
        paid_currency: rcptPaidCurrency,
        payment_method: rcptMethod,
        deposit_account_id: rcptAccountId,
        ...(rcptRef.trim() !== "" ? { reference_no: rcptRef.trim() } : {}),
      },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("recv.receiptSuccess") });
    setReceiptTarget(null);
    setRcptPaidAmount("");
    setRcptRef("");
    await refreshAll();
  };

  const handleRecognize = async (recv: CandidateReceivableItem) => {
    setFeedback(null);
    const res = await getApiClient().POST("/v1/finance/receivables/{receivable}/recognize", {
      params: { path: { receivable: recv.id } },
      body: { recognition_date: new Date().toISOString().slice(0, 10) },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("recv.recognizedSuccess") });
    await refreshAll();
  };

  const handleCreateRefund = async (e: FormEvent) => {
    e.preventDefault();
    setFeedback(null);
    const res = await getApiClient().POST("/v1/finance/refunds", {
      body: {
        candidate_receivable_id: refRecvId,
        refund_date: refDate,
        amount: fmtMinor(parseMinor(refAmount) ?? ZERO),
        reason_type: refReasonType,
        reason: refReason.trim(),
        payout_account_id: refAccountId,
      },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("refunds.requestedSuccess") });
    setShowRefundModal(false);
    setRefAmount("");
    setRefReason("");
    await refreshAll();
  };

  const handleApproveRefund = async (refund: CandidateRefundItem) => {
    setFeedback(null);
    const res = await getApiClient().POST("/v1/finance/refunds/{refund}/approve", {
      params: { path: { refund: refund.id } },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("refunds.approvedSuccess") });
    await refreshAll();
  };

  const handlePayRefund = async (refund: CandidateRefundItem) => {
    setFeedback(null);
    const res = await getApiClient().POST("/v1/finance/refunds/{refund}/pay", {
      params: { path: { refund: refund.id } },
      body: { payout_date: new Date().toISOString().slice(0, 10) },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("refunds.paidSuccess") });
    await refreshAll();
  };

  const handleCreateRule = async (e: FormEvent) => {
    e.preventDefault();
    setFeedback(null);
    const res = await getApiClient().POST("/v1/finance/commission-rules", {
      body: {
        name: ruleName.trim(),
        ...(ruleAgentId ? { sub_agent_id: ruleAgentId } : {}),
        calculation_type: ruleCalcType,
        ...(ruleFixed.trim() !== "" ? { fixed_amount: fmtMinor(parseMinor(ruleFixed) ?? ZERO) } : {}),
        ...(rulePercent.trim() !== "" ? { percent_rate: rulePercent.trim() } : {}),
        currency: ruleCurrency,
        ...(ruleCalcType === "per_stage" ? { trigger_stage_code: ruleStage.trim() } : {}),
      },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("comm.ruleCreated") });
    setShowRuleForm(false);
    setRuleName("");
    setRuleFixed("");
    setRulePercent("");
    await refreshAll();
  };

  const handleAccrueCommission = async (e: FormEvent) => {
    e.preventDefault();
    setFeedback(null);
    const res = await getApiClient().POST("/v1/finance/commissions", {
      body: {
        sub_agent_id: accAgentId,
        candidate_id: accCandidateId,
        ...(accRuleId ? { commission_rule_id: accRuleId } : {}),
        entry_date: accDate,
        ...(accAmount.trim() !== "" ? { amount: fmtMinor(parseMinor(accAmount) ?? ZERO) } : {}),
        currency: accCurrency,
      },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("comm.accruedSuccess") });
    setShowAccrueModal(false);
    setAccAmount("");
    await refreshAll();
  };

  const handleReverseCommission = async (e: FormEvent) => {
    e.preventDefault();
    if (!reversingComm) {
      return;
    }
    setFeedback(null);
    const res = await getApiClient().POST("/v1/finance/commissions/{commission}/reverse", {
      params: { path: { commission: reversingComm.id } },
      body: { entry_date: revDate, reason: revReason.trim() },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("comm.reversedSuccess") });
    setReversingComm(null);
    setRevReason("");
    await refreshAll();
  };

  const handleCreatePayout = async (e: FormEvent) => {
    e.preventDefault();
    setFeedback(null);
    const items = payableCommissions
      .filter((c) => paySelectedIds.includes(c.id))
      .map((c) => ({ commission_id: c.id, amount: c.remaining_amount }));

    const res = await getApiClient().POST("/v1/finance/payouts", {
      body: {
        sub_agent_id: payAgentId,
        payout_date: payDate,
        payout_account_id: payAccountId,
        payment_method: payMethod,
        ...(payCurrency ? { paid_currency: payCurrency } : {}),
        items,
      },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("comm.payoutSuccess") });
    setShowPayoutModal(false);
    setPaySelectedIds([]);
    await refreshAll();
  };

  const handleSaveRate = async (e: FormEvent) => {
    e.preventDefault();
    setFeedback(null);
    const res = await getApiClient().POST("/v1/finance/exchange-rates", {
      body: {
        base_currency: rateBase,
        quote_currency: rateQuote,
        rate: rateValue.trim(),
        effective_date: rateDate,
        ...(rateSource.trim() !== "" ? { source: rateSource.trim() } : {}),
      },
    });
    if (res.error !== undefined || !res.response.ok) {
      setFeedback({ kind: "danger", message: extractErr(res.error) });
      return;
    }
    setFeedback({ kind: "success", message: t("rates.savedSuccess") });
    setRateValue("");
    await refreshAll();
  };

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
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight text-foreground">{t("title")}</h1>
          <p className="mt-1 text-sm text-slate-600">{t("subtitle")}</p>
        </div>
        {canManage && tab === "receivables" && (
          <Button onClick={() => setShowRecvModal(true)}>
            <Plus className="h-4 w-4" />
            <span>{t("recv.newReceivable")}</span>
          </Button>
        )}
        {canManage && tab === "refunds" && (
          <Button
            onClick={() => {
              setRefRecvId(receivables[0]?.id ?? "");
              setRefAccountId(assetAccounts[0]?.id ?? "");
              setShowRefundModal(true);
            }}
          >
            <Plus className="h-4 w-4" />
            <span>{t("refunds.requestRefund")}</span>
          </Button>
        )}
        {canManage && tab === "commissions" && (
          <div className="flex flex-wrap gap-2">
            <Button size="sm" variant="secondary" onClick={() => setShowAccrueModal(true)}>
              <Plus className="h-4 w-4" />
              <span>{t("comm.accrue")}</span>
            </Button>
            <Button
              size="sm"
              onClick={() => {
                setPayAgentId(subAgents[0]?.id ?? "");
                setPayAccountId(assetAccounts[0]?.id ?? "");
                setShowPayoutModal(true);
              }}
            >
              <span>{t("comm.recordPayout")}</span>
            </Button>
          </div>
        )}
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
        {(["receivables", "refunds", "commissions", "rates"] as const).map((key) => (
          <Button key={key} variant={tab === key ? "primary" : "ghost"} size="sm" onClick={() => setTab(key)}>
            {t(`tabs.${key}`)}
          </Button>
        ))}
      </div>

      {/* TAB 1: Receivables & Receipts */}
      {tab === "receivables" && (
        <Card>
          <CardHeader>
            <CardTitle>{t("tabs.receivables")}</CardTitle>
          </CardHeader>
          <CardContent>
            {loadingRecv ? (
              <p className="py-8 text-center text-sm text-slate-500">{tCommon("loading")}</p>
            ) : receivables.length === 0 ? (
              <p className="py-8 text-center text-sm text-slate-500">{t("common.empty")}</p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead>
                    <tr className="border-b border-border text-xs uppercase text-slate-500">
                      <th className="py-2 pr-3">{t("recv.code")}</th>
                      <th className="py-2 pr-3">{t("recv.candidate")}</th>
                      <th className="py-2 pr-3 text-right">{t("recv.total")}</th>
                      <th className="py-2 pr-3 text-right">{t("recv.paid")}</th>
                      <th className="py-2 pr-3 text-right">{t("recv.remaining")}</th>
                      <th className="py-2 pr-3">{t("common.status")}</th>
                      <th className="py-2 text-right">{t("common.actions")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {receivables.map((recv) => {
                      const expanded = expandedRecvId === recv.id;
                      return (
                        <ReceivableRow
                          key={recv.id}
                          recv={recv}
                          expanded={expanded}
                          canManage={canManage}
                          t={t}
                          onToggle={() => setExpandedRecvId((p) => (p === recv.id ? null : recv.id))}
                          onRecordReceipt={() => {
                            setReceiptTarget(recv);
                            setRcptPaidCurrency(recv.currency);
                            setRcptAccountId(assetAccounts[0]?.id ?? "");
                            setRcptPaidAmount(recv.remaining_amount);
                          }}
                          onRecognize={() => handleRecognize(recv)}
                        />
                      );
                    })}
                  </tbody>
                </table>
              </div>
            )}
          </CardContent>
        </Card>
      )}

      {/* TAB 2: Refunds */}
      {tab === "refunds" && (
        <Card>
          <CardHeader>
            <CardTitle>{t("tabs.refunds")}</CardTitle>
          </CardHeader>
          <CardContent>
            {loadingRefunds ? (
              <p className="py-8 text-center text-sm text-slate-500">{tCommon("loading")}</p>
            ) : refunds.length === 0 ? (
              <p className="py-8 text-center text-sm text-slate-500">{t("common.empty")}</p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead>
                    <tr className="border-b border-border text-xs uppercase text-slate-500">
                      <th className="py-2 pr-3">{t("refunds.refundNo")}</th>
                      <th className="py-2 pr-3">{t("refunds.receivable")}</th>
                      <th className="py-2 pr-3">{t("refunds.reasonType")}</th>
                      <th className="py-2 pr-3 text-right">{t("common.amount")}</th>
                      <th className="py-2 pr-3">{t("common.status")}</th>
                      <th className="py-2 text-right">{t("common.actions")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {refunds.map((ref) => (
                      <tr key={ref.id}>
                        <td className="py-2.5 pr-3 font-mono text-xs font-semibold">{ref.refund_no}</td>
                        <td className="py-2.5 pr-3">
                          <p className="font-mono text-xs">{ref.receivable?.receivable_code ?? "—"}</p>
                          <p className="text-xs text-slate-500">{ref.receivable?.candidate_name ?? ""}</p>
                        </td>
                        <td className="py-2.5 pr-3">
                          <p>{t(`refunds.reasons.${ref.reason_type}`)}</p>
                          <p className="text-xs text-slate-500">{ref.reason}</p>
                        </td>
                        <td className="py-2.5 pr-3 text-right font-mono text-xs">
                          {ref.currency} {ref.amount}
                        </td>
                        <td className="py-2.5 pr-3">
                          <Badge variant={statusVariant(ref.status)}>{t(`refunds.statuses.${ref.status}`)}</Badge>
                        </td>
                        <td className="py-2.5 text-right">
                          {canManage && ref.status === "pending" && (
                            <Button size="sm" variant="ghost" onClick={() => handleApproveRefund(ref)}>
                              <CheckCircle2 className="h-3.5 w-3.5" />
                              <span>{t("refunds.approve")}</span>
                            </Button>
                          )}
                          {canManage && ref.status === "approved" && (
                            <Button size="sm" onClick={() => handlePayRefund(ref)}>
                              {t("refunds.pay")}
                            </Button>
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
      )}

      {/* TAB 3: Commissions & Payouts */}
      {tab === "commissions" && (
        <div className="space-y-6">
          <Card>
            <CardHeader className="flex flex-row items-center justify-between">
              <CardTitle>{t("comm.rulesTitle")}</CardTitle>
              {canManage && (
                <Button size="sm" variant="ghost" onClick={() => setShowRuleForm((p) => !p)}>
                  <Plus className="h-4 w-4" />
                  <span>{t("comm.newRule")}</span>
                </Button>
              )}
            </CardHeader>
            <CardContent className="space-y-4">
              {showRuleForm && canManage && (
                <form onSubmit={handleCreateRule} className="grid gap-3 rounded-lg border border-border bg-slate-50 p-3 sm:grid-cols-3">
                  <Input required placeholder={t("comm.ruleName")} value={ruleName} onChange={(e) => setRuleName(e.target.value)} />
                  <select className="h-10 rounded-lg border border-border bg-card px-3 text-sm" value={ruleAgentId} onChange={(e) => setRuleAgentId(e.target.value)}>
                    <option value="">{t("comm.allAgents")}</option>
                    {subAgents.map((a) => (
                      <option key={a.id} value={a.id}>{a.code} — {a.name}</option>
                    ))}
                  </select>
                  <select className="h-10 rounded-lg border border-border bg-card px-3 text-sm" value={ruleCalcType} onChange={(e) => setRuleCalcType(e.target.value as "fixed" | "percent" | "per_stage")}>
                    <option value="per_stage">{t("comm.calcTypes.per_stage")}</option>
                    <option value="fixed">{t("comm.calcTypes.fixed")}</option>
                    <option value="percent">{t("comm.calcTypes.percent")}</option>
                  </select>
                  <Input placeholder={t("comm.fixedAmount")} value={ruleFixed} onChange={(e) => setRuleFixed(e.target.value)} />
                  <Input placeholder={t("comm.percentRate")} value={rulePercent} onChange={(e) => setRulePercent(e.target.value)} />
                  <select className="h-10 rounded-lg border border-border bg-card px-3 font-mono text-sm" value={ruleCurrency} onChange={(e) => setRuleCurrency(e.target.value)}>
                    {CURRENCIES.map((c) => (<option key={c} value={c}>{c}</option>))}
                  </select>
                  {ruleCalcType === "per_stage" && (
                    <Input placeholder={t("comm.triggerStage")} value={ruleStage} onChange={(e) => setRuleStage(e.target.value)} />
                  )}
                  <div className="flex items-center gap-2">
                    <Button type="submit" size="sm">{tCommon("save")}</Button>
                    <Button type="button" size="sm" variant="ghost" onClick={() => setShowRuleForm(false)}>{tCommon("cancel")}</Button>
                  </div>
                </form>
              )}
              {rules.length === 0 ? (
                <p className="py-4 text-center text-sm text-slate-500">{t("common.empty")}</p>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <thead>
                      <tr className="border-b border-border text-xs uppercase text-slate-500">
                        <th className="py-2 pr-3">{t("comm.ruleName")}</th>
                        <th className="py-2 pr-3">{t("comm.subAgent")}</th>
                        <th className="py-2 pr-3">{t("comm.calcType")}</th>
                        <th className="py-2 pr-3">{t("common.amount")}</th>
                        <th className="py-2">{t("comm.triggerStage")}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {rules.map((r) => (
                        <tr key={r.id}>
                          <td className="py-2 pr-3 font-medium">{r.name}</td>
                          <td className="py-2 pr-3 text-xs">{r.sub_agent?.name ?? t("comm.allAgents")}</td>
                          <td className="py-2 pr-3"><Badge variant="brand">{t(`comm.calcTypes.${r.calculation_type}`)}</Badge></td>
                          <td className="py-2 pr-3 font-mono text-xs">
                            {r.fixed_amount ? `${r.currency} ${r.fixed_amount}` : `${r.percent_rate ?? "0"}%`}
                          </td>
                          <td className="py-2 font-mono text-xs">{r.trigger_stage_code ?? "—"}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle>{t("comm.accrueTitle")}</CardTitle>
            </CardHeader>
            <CardContent>
              {commissions.length === 0 ? (
                <p className="py-4 text-center text-sm text-slate-500">{t("common.empty")}</p>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <thead>
                      <tr className="border-b border-border text-xs uppercase text-slate-500">
                        <th className="py-2 pr-3">{t("comm.subAgent")}</th>
                        <th className="py-2 pr-3">{t("recv.candidate")}</th>
                        <th className="py-2 pr-3 text-right">{t("common.amount")}</th>
                        <th className="py-2 pr-3 text-right">{t("recv.remaining")}</th>
                        <th className="py-2 pr-3">{t("common.status")}</th>
                        <th className="py-2 text-right">{t("common.actions")}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {commissions.map((c) => (
                        <tr key={c.id}>
                          <td className="py-2 pr-3">{c.sub_agent?.name ?? "—"}</td>
                          <td className="py-2 pr-3">
                            <p>{c.candidate?.full_name ?? "—"}</p>
                            {c.stage_code && <p className="font-mono text-xs text-slate-500">{c.stage_code}</p>}
                          </td>
                          <td className="py-2 pr-3 text-right font-mono text-xs">{c.currency} {c.amount}</td>
                          <td className="py-2 pr-3 text-right font-mono text-xs">{c.currency} {c.remaining_amount}</td>
                          <td className="py-2 pr-3"><Badge variant={statusVariant(c.status)}>{t(`comm.statuses.${c.status}`)}</Badge></td>
                          <td className="py-2 text-right">
                            {canManage && c.status === "accrued" && (
                              <Button size="sm" variant="ghost" onClick={() => setReversingComm(c)}>
                                <RotateCcw className="h-3.5 w-3.5" />
                                <span>{t("comm.reverse")}</span>
                              </Button>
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

          <Card>
            <CardHeader>
              <CardTitle>{t("comm.payoutTitle")}</CardTitle>
            </CardHeader>
            <CardContent>
              {payouts.length === 0 ? (
                <p className="py-4 text-center text-sm text-slate-500">{t("common.empty")}</p>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <thead>
                      <tr className="border-b border-border text-xs uppercase text-slate-500">
                        <th className="py-2 pr-3">{t("common.date")}</th>
                        <th className="py-2 pr-3">{t("comm.subAgent")}</th>
                        <th className="py-2 pr-3 text-right">{t("common.amount")}</th>
                        <th className="py-2 pr-3 text-right">{t("recv.paidAmount")}</th>
                        <th className="py-2">{t("common.method")}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {payouts.map((p) => (
                        <tr key={p.id}>
                          <td className="py-2 pr-3 font-mono text-xs">{p.payout_date}</td>
                          <td className="py-2 pr-3">{p.sub_agent?.name ?? "—"}</td>
                          <td className="py-2 pr-3 text-right font-mono text-xs">{p.currency} {p.total_amount}</td>
                          <td className="py-2 pr-3 text-right font-mono text-xs">{p.paid_currency} {p.paid_amount}</td>
                          <td className="py-2 text-xs">{t(`common.methods.${p.payment_method}`)}</td>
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

      {/* TAB 4: Exchange Rates */}
      {tab === "rates" && (
        <div className="space-y-4">
          {canManage && (
            <Card>
              <CardHeader><CardTitle>{t("rates.saveRate")}</CardTitle></CardHeader>
              <CardContent>
                <form onSubmit={handleSaveRate} className="grid gap-3 sm:grid-cols-5">
                  <select className="h-10 rounded-lg border border-border bg-card px-3 font-mono text-sm" value={rateBase} onChange={(e) => setRateBase(e.target.value)}>
                    {CURRENCIES.map((c) => (<option key={c} value={c}>{c}</option>))}
                  </select>
                  <select className="h-10 rounded-lg border border-border bg-card px-3 font-mono text-sm" value={rateQuote} onChange={(e) => setRateQuote(e.target.value)}>
                    {CURRENCIES.map((c) => (<option key={c} value={c}>{c}</option>))}
                  </select>
                  <Input required placeholder={t("rates.rate")} value={rateValue} onChange={(e) => setRateValue(e.target.value)} />
                  <Input required type="date" value={rateDate} onChange={(e) => setRateDate(e.target.value)} />
                  <Button type="submit">{tCommon("save")}</Button>
                  <div className="sm:col-span-2">
                    <Input placeholder={t("rates.source")} value={rateSource} onChange={(e) => setRateSource(e.target.value)} />
                  </div>
                </form>
              </CardContent>
            </Card>
          )}
          <Card>
            <CardHeader><CardTitle>{t("tabs.rates")}</CardTitle></CardHeader>
            <CardContent>
              {loadingRates ? (
                <p className="py-6 text-center text-sm text-slate-500">{tCommon("loading")}</p>
              ) : rates.length === 0 ? (
                <p className="py-6 text-center text-sm text-slate-500">{t("common.empty")}</p>
              ) : (
                <table className="w-full text-left text-sm">
                  <thead>
                    <tr className="border-b border-border text-xs uppercase text-slate-500">
                      <th className="py-2 pr-3">{t("rates.base")}</th>
                      <th className="py-2 pr-3">{t("rates.quote")}</th>
                      <th className="py-2 pr-3 text-right">{t("rates.rate")}</th>
                      <th className="py-2 pr-3">{t("rates.effectiveDate")}</th>
                      <th className="py-2">{t("rates.source")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {rates.map((r) => (
                      <tr key={r.id}>
                        <td className="py-2 pr-3 font-mono font-semibold">{r.base_currency}</td>
                        <td className="py-2 pr-3 font-mono font-semibold">{r.quote_currency}</td>
                        <td className="py-2 pr-3 text-right font-mono">{r.rate}</td>
                        <td className="py-2 pr-3 font-mono text-xs">{r.effective_date}</td>
                        <td className="py-2 text-xs text-slate-500">{r.source ?? "—"}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </CardContent>
          </Card>
        </div>
      )}

      {/* Modal: New Receivable */}
      {showRecvModal && (
        <ModalShell title={t("recv.newReceivable")} onClose={() => setShowRecvModal(false)}>
          <form onSubmit={handleCreateReceivable} className="space-y-3">
            <select required className="h-10 w-full rounded-lg border border-border bg-card px-3 text-sm" value={recvCandidateId} onChange={(e) => setRecvCandidateId(e.target.value)}>
              <option value="">{t("common.selectOption")}</option>
              {candidates.map((c) => (<option key={c.id} value={c.id}>{c.candidate_code} — {c.full_name}</option>))}
            </select>
            <div className="grid gap-3 sm:grid-cols-3">
              <Input required type="date" value={recvIssueDate} onChange={(e) => setRecvIssueDate(e.target.value)} />
              <select className="h-10 rounded-lg border border-border bg-card px-3 font-mono text-sm" value={recvCurrency} onChange={(e) => setRecvCurrency(e.target.value)}>
                {CURRENCIES.map((c) => (<option key={c} value={c}>{c}</option>))}
              </select>
              <Input required placeholder={t("recv.total")} value={recvTotal} onChange={(e) => setRecvTotal(e.target.value)} />
            </div>
            <div className="space-y-2">
              <div className="flex items-center justify-between">
                <p className="text-xs font-semibold uppercase text-slate-600">{t("recv.schedule")}</p>
                <Button type="button" size="sm" variant="ghost" onClick={() => setRecvInstallments((p) => [...p, { label: `Installment ${p.length + 1}`, due_date: recvIssueDate, amount: "" }])}>
                  <Plus className="h-3.5 w-3.5" />
                  <span>{t("recv.addInstallment")}</span>
                </Button>
              </div>
              {recvInstallments.map((item, idx) => (
                <div key={idx} className="grid gap-2 sm:grid-cols-12">
                  <Input className="sm:col-span-5" required placeholder={t("recv.installmentLabel")} value={item.label} onChange={(e) => setRecvInstallments((p) => p.map((x, i) => (i === idx ? { ...x, label: e.target.value } : x)))} />
                  <Input className="sm:col-span-3" required type="date" value={item.due_date} onChange={(e) => setRecvInstallments((p) => p.map((x, i) => (i === idx ? { ...x, due_date: e.target.value } : x)))} />
                  <Input className="sm:col-span-3 font-mono" required placeholder={t("common.amount")} value={item.amount} onChange={(e) => setRecvInstallments((p) => p.map((x, i) => (i === idx ? { ...x, amount: e.target.value } : x)))} />
                  {recvInstallments.length > 1 && (
                    <Button type="button" size="icon" variant="ghost" onClick={() => setRecvInstallments((p) => p.filter((_, i) => i !== idx))}>
                      <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                  )}
                </div>
              ))}
              <p className={`text-xs font-mono ${installmentSum.matches ? "text-emerald-700" : "text-rose-700"}`}>
                Sum: {recvCurrency} {fmtMinor(installmentSum.total)}
              </p>
            </div>
            <div className="flex justify-end gap-2">
              <Button type="button" variant="ghost" onClick={() => setShowRecvModal(false)}>{tCommon("cancel")}</Button>
              <Button type="submit" disabled={!installmentSum.matches}>{tCommon("save")}</Button>
            </div>
          </form>
        </ModalShell>
      )}

      {/* Modal: Record Receipt */}
      {receiptTarget && (
        <ModalShell title={`${t("recv.recordReceipt")} — ${receiptTarget.receivable_code}`} onClose={() => setReceiptTarget(null)}>
          <form onSubmit={handleRecordReceipt} className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-2">
              <Input required type="date" value={rcptDate} onChange={(e) => setRcptDate(e.target.value)} />
              <select className="h-10 rounded-lg border border-border bg-card px-3 text-sm" value={rcptMethod} onChange={(e) => setRcptMethod(e.target.value as (typeof PAYMENT_METHODS)[number])}>
                {PAYMENT_METHODS.map((m) => (<option key={m} value={m}>{t(`common.methods.${m}`)}</option>))}
              </select>
              <Input required className="font-mono" placeholder={t("recv.paidAmount")} value={rcptPaidAmount} onChange={(e) => setRcptPaidAmount(e.target.value)} />
              <select className="h-10 rounded-lg border border-border bg-card px-3 font-mono text-sm" value={rcptPaidCurrency} onChange={(e) => setRcptPaidCurrency(e.target.value)}>
                {CURRENCIES.map((c) => (<option key={c} value={c}>{c}</option>))}
              </select>
              <select required className="h-10 rounded-lg border border-border bg-card px-3 text-sm sm:col-span-2" value={rcptAccountId} onChange={(e) => setRcptAccountId(e.target.value)}>
                <option value="">{t("common.account")}</option>
                {assetAccounts.map((a) => (<option key={a.id} value={a.id}>{a.code} — {a.name}</option>))}
              </select>
              <Input className="sm:col-span-2" placeholder={t("common.reference")} value={rcptRef} onChange={(e) => setRcptRef(e.target.value)} />
            </div>
            <div className="flex justify-end gap-2">
              <Button type="button" variant="ghost" onClick={() => setReceiptTarget(null)}>{tCommon("cancel")}</Button>
              <Button type="submit">{tCommon("save")}</Button>
            </div>
          </form>
        </ModalShell>
      )}

      {/* Modal: Request Refund */}
      {showRefundModal && (
        <ModalShell title={t("refunds.requestRefund")} onClose={() => setShowRefundModal(false)}>
          <form onSubmit={handleCreateRefund} className="space-y-3">
            <select required className="h-10 w-full rounded-lg border border-border bg-card px-3 text-sm" value={refRecvId} onChange={(e) => setRefRecvId(e.target.value)}>
              <option value="">{t("common.selectOption")}</option>
              {receivables.map((r) => (<option key={r.id} value={r.id}>{r.receivable_code} — {r.candidate?.full_name} ({r.currency} {r.paid_amount})</option>))}
            </select>
            <div className="grid gap-3 sm:grid-cols-2">
              <Input required type="date" value={refDate} onChange={(e) => setRefDate(e.target.value)} />
              <Input required className="font-mono" placeholder={t("common.amount")} value={refAmount} onChange={(e) => setRefAmount(e.target.value)} />
              <select className="h-10 rounded-lg border border-border bg-card px-3 text-sm" value={refReasonType} onChange={(e) => setRefReasonType(e.target.value as (typeof REFUND_REASONS)[number])}>
                {REFUND_REASONS.map((rt) => (<option key={rt} value={rt}>{t(`refunds.reasons.${rt}`)}</option>))}
              </select>
              <select required className="h-10 rounded-lg border border-border bg-card px-3 text-sm" value={refAccountId} onChange={(e) => setRefAccountId(e.target.value)}>
                {assetAccounts.map((a) => (<option key={a.id} value={a.id}>{a.code} — {a.name}</option>))}
              </select>
            </div>
            <Input required placeholder={t("refunds.reason")} value={refReason} onChange={(e) => setRefReason(e.target.value)} />
            <div className="flex justify-end gap-2">
              <Button type="button" variant="ghost" onClick={() => setShowRefundModal(false)}>{tCommon("cancel")}</Button>
              <Button type="submit">{tCommon("save")}</Button>
            </div>
          </form>
        </ModalShell>
      )}

      {/* Modal: Accrue Commission */}
      {showAccrueModal && (
        <ModalShell title={t("comm.accrue")} onClose={() => setShowAccrueModal(false)}>
          <form onSubmit={handleAccrueCommission} className="space-y-3">
            <select required className="h-10 w-full rounded-lg border border-border bg-card px-3 text-sm" value={accAgentId} onChange={(e) => setAccAgentId(e.target.value)}>
              <option value="">{t("comm.subAgent")}</option>
              {subAgents.map((a) => (<option key={a.id} value={a.id}>{a.code} — {a.name}</option>))}
            </select>
            <select required className="h-10 w-full rounded-lg border border-border bg-card px-3 text-sm" value={accCandidateId} onChange={(e) => setAccCandidateId(e.target.value)}>
              <option value="">{t("recv.candidate")}</option>
              {candidates.map((c) => (<option key={c.id} value={c.id}>{c.candidate_code} — {c.full_name}</option>))}
            </select>
            <select className="h-10 w-full rounded-lg border border-border bg-card px-3 text-sm" value={accRuleId} onChange={(e) => setAccRuleId(e.target.value)}>
              <option value="">{t("comm.ruleName")} (optional)</option>
              {rules.map((r) => (<option key={r.id} value={r.id}>{r.name}</option>))}
            </select>
            <div className="grid gap-3 sm:grid-cols-3">
              <Input required type="date" value={accDate} onChange={(e) => setAccDate(e.target.value)} />
              <Input className="font-mono" placeholder={t("common.amount")} value={accAmount} onChange={(e) => setAccAmount(e.target.value)} />
              <select className="h-10 rounded-lg border border-border bg-card px-3 font-mono text-sm" value={accCurrency} onChange={(e) => setAccCurrency(e.target.value)}>
                {CURRENCIES.map((c) => (<option key={c} value={c}>{c}</option>))}
              </select>
            </div>
            <div className="flex justify-end gap-2">
              <Button type="button" variant="ghost" onClick={() => setShowAccrueModal(false)}>{tCommon("cancel")}</Button>
              <Button type="submit">{tCommon("save")}</Button>
            </div>
          </form>
        </ModalShell>
      )}

      {/* Modal: Record Payout */}
      {showPayoutModal && (
        <ModalShell title={t("comm.recordPayout")} onClose={() => setShowPayoutModal(false)}>
          <form onSubmit={handleCreatePayout} className="space-y-3">
            <select required className="h-10 w-full rounded-lg border border-border bg-card px-3 text-sm" value={payAgentId} onChange={(e) => { setPayAgentId(e.target.value); setPaySelectedIds([]); }}>
              <option value="">{t("comm.subAgent")}</option>
              {subAgents.map((a) => (<option key={a.id} value={a.id}>{a.code} — {a.name}</option>))}
            </select>
            <div className="max-h-40 space-y-1 overflow-y-auto rounded-lg border border-border p-2 text-xs">
              {payableCommissions.map((c) => (
                <label key={c.id} className="flex items-center justify-between gap-2 rounded p-1 hover:bg-slate-50">
                  <span className="flex items-center gap-2">
                    <input
                      type="checkbox"
                      checked={paySelectedIds.includes(c.id)}
                      onChange={(e) =>
                        setPaySelectedIds((prev) =>
                          e.target.checked ? [...prev, c.id] : prev.filter((id) => id !== c.id),
                        )
                      }
                    />
                    <span className="font-mono">{c.commission_code}</span>
                    <span>{c.candidate?.full_name}</span>
                  </span>
                  <span className="font-mono">{c.currency} {c.remaining_amount}</span>
                </label>
              ))}
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
              <Input required type="date" value={payDate} onChange={(e) => setPayDate(e.target.value)} />
              <select className="h-10 rounded-lg border border-border bg-card px-3 text-sm" value={payMethod} onChange={(e) => setPayMethod(e.target.value as (typeof PAYMENT_METHODS)[number])}>
                {PAYMENT_METHODS.map((m) => (<option key={m} value={m}>{t(`common.methods.${m}`)}</option>))}
              </select>
              <select required className="h-10 rounded-lg border border-border bg-card px-3 text-sm" value={payAccountId} onChange={(e) => setPayAccountId(e.target.value)}>
                {assetAccounts.map((a) => (<option key={a.id} value={a.id}>{a.code} — {a.name}</option>))}
              </select>
              <select className="h-10 rounded-lg border border-border bg-card px-3 font-mono text-sm" value={payCurrency} onChange={(e) => setPayCurrency(e.target.value)}>
                <option value="">{t("comm.payoutCurrency")}</option>
                {CURRENCIES.map((c) => (<option key={c} value={c}>{c}</option>))}
              </select>
            </div>
            <div className="flex justify-end gap-2">
              <Button type="button" variant="ghost" onClick={() => setShowPayoutModal(false)}>{tCommon("cancel")}</Button>
              <Button type="submit" disabled={paySelectedIds.length === 0}>{tCommon("save")}</Button>
            </div>
          </form>
        </ModalShell>
      )}

      {/* Modal: Reverse Commission */}
      {reversingComm && (
        <ModalShell title={`${t("comm.reverse")} — ${reversingComm.commission_code}`} onClose={() => setReversingComm(null)}>
          <form onSubmit={handleReverseCommission} className="space-y-3">
            <Input required type="date" value={revDate} onChange={(e) => setRevDate(e.target.value)} />
            <Input required placeholder={t("comm.reverseReason")} value={revReason} onChange={(e) => setRevReason(e.target.value)} />
            <div className="flex justify-end gap-2">
              <Button type="button" variant="ghost" onClick={() => setReversingComm(null)}>{tCommon("cancel")}</Button>
              <Button type="submit">{t("comm.reverse")}</Button>
            </div>
          </form>
        </ModalShell>
      )}
    </div>
  );
}

function ModalShell({ title, onClose, children }: { title: string; onClose: () => void; children: React.ReactNode }) {
  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
      <div className="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl border border-border bg-card p-6 shadow-xl">
        <div className="mb-4 flex items-center justify-between">
          <h2 className="text-lg font-semibold text-foreground">{title}</h2>
          <Button variant="ghost" size="icon" onClick={onClose}>
            <X className="h-4 w-4" />
          </Button>
        </div>
        {children}
      </div>
    </div>
  );
}

function ReceivableRow({
  recv,
  expanded,
  canManage,
  t,
  onToggle,
  onRecordReceipt,
  onRecognize,
}: {
  recv: CandidateReceivableItem;
  expanded: boolean;
  canManage: boolean;
  t: ReturnType<typeof useTranslations<"Receivables">>;
  onToggle: () => void;
  onRecordReceipt: () => void;
  onRecognize: () => void;
}) {
  return (
    <>
      <tr className="hover:bg-slate-50">
        <td className="py-2.5 pr-3 font-mono text-xs font-semibold">
          <button type="button" onClick={onToggle} className="inline-flex items-center gap-1 hover:text-brand">
            {expanded ? <ChevronDown className="h-3.5 w-3.5" /> : <ChevronRight className="h-3.5 w-3.5" />}
            <span>{recv.receivable_code}</span>
          </button>
        </td>
        <td className="py-2.5 pr-3">{recv.candidate?.full_name ?? "—"}</td>
        <td className="py-2.5 pr-3 text-right font-mono text-xs">{recv.currency} {recv.total_amount}</td>
        <td className="py-2.5 pr-3 text-right font-mono text-xs">{recv.currency} {recv.paid_amount}</td>
        <td className="py-2.5 pr-3 text-right font-mono text-xs">{recv.currency} {recv.remaining_amount}</td>
        <td className="py-2.5 pr-3">
          <div className="flex flex-wrap gap-1">
            <Badge variant={statusVariant(recv.status)}>{t(`recv.statuses.${recv.status}`)}</Badge>
            {recv.revenue_recognized_at && <Badge variant="success">{t("recv.recognized")}</Badge>}
          </div>
        </td>
        <td className="py-2.5 text-right">
          <div className="inline-flex gap-1">
            {canManage && recv.status !== "paid" && recv.status !== "refunded" && recv.status !== "cancelled" && (
              <Button size="sm" variant="ghost" onClick={onRecordReceipt}>{t("recv.recordReceipt")}</Button>
            )}
            {canManage && !recv.revenue_recognized_at && recv.status !== "refunded" && recv.status !== "cancelled" && parseMinor(recv.paid_amount)! > ZERO && (
              <Button size="sm" variant="ghost" onClick={onRecognize}>{t("recv.recognizeRevenue")}</Button>
            )}
          </div>
        </td>
      </tr>
      {expanded && (
        <tr className="bg-slate-50/70">
          <td colSpan={7} className="space-y-3 px-6 py-3 text-xs">
            <div>
              <p className="mb-1 font-semibold uppercase text-slate-600">{t("recv.schedule")}</p>
              <div className="grid gap-1 sm:grid-cols-2">
                {(recv.schedule_items ?? []).map((item) => (
                  <div key={item.id} className="flex items-center justify-between rounded border border-border bg-card px-2.5 py-1.5">
                    <span>#{item.installment_no} {item.label} ({item.due_date})</span>
                    <span className="flex items-center gap-2 font-mono">
                      <span>{item.paid_amount} / {item.amount}</span>
                      <Badge variant={statusVariant(item.status)}>{t(`recv.installmentStatuses.${item.status}`)}</Badge>
                    </span>
                  </div>
                ))}
              </div>
            </div>
            {(recv.receipts ?? []).length > 0 && (
              <div>
                <p className="mb-1 font-semibold uppercase text-slate-600">{t("recv.receipts")}</p>
                <div className="space-y-1">
                  {(recv.receipts ?? []).map((rcpt) => (
                    <div key={rcpt.id} className="flex flex-wrap items-center justify-between gap-2 rounded border border-border bg-card px-2.5 py-1.5 font-mono">
                      <span>{rcpt.receipt_no} · {rcpt.receipt_date} · {rcpt.deposit_account?.name ?? ""}</span>
                      <span>
                        {rcpt.paid_currency} {rcpt.paid_amount}
                        {rcpt.paid_currency !== rcpt.currency && ` → ${rcpt.currency} ${rcpt.amount} (@ ${rcpt.applied_rate})`}
                      </span>
                    </div>
                  ))}
                </div>
              </div>
            )}
          </td>
        </tr>
      )}
    </>
  );
}

export function ReceivablesCommissionsView() {
  return (
    <AppShell>
      <ReceivablesCommissionsContent />
    </AppShell>
  );
}
