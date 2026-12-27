"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import {
  CheckCircle2,
  ChevronDown,
  ChevronRight,
  Lock,
  Plus,
  RotateCcw,
  ShieldAlert,
  Trash2,
  Unlock,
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
  type AccountStatementData,
  type AccountType,
  type FiscalPeriodItem,
  type JournalEntryItem,
  type LedgerAccountItem,
  type TrialBalanceData,
} from "@/lib/api";

const ACCOUNT_TYPES: readonly AccountType[] = [
  "asset",
  "liability",
  "equity",
  "revenue",
  "expense",
];

const COMMON_CURRENCIES = ["BDT", "SAR", "USD", "AED", "QAR", "OMR", "KWD", "MYR"] as const;

interface DraftLine {
  account_id: string;
  currency: string;
  debit: string;
  credit: string;
  memo: string;
}

/**
 * Parses a decimal string with up to 4 fractional digits into exact integer minor units (10^-4).
 * Returns null if the value is invalid or negative. Never uses floating-point arithmetic.
 */
const ZERO = BigInt(0);
const SCALE = BigInt(10000);

function parseMinorUnits(raw: string): bigint | null {
  const trimmed = raw.trim();
  if (trimmed === "") {
    return ZERO;
  }
  const match = /^(\d+)(?:\.(\d{1,4}))?$/.exec(trimmed);
  if (!match) {
    return null;
  }
  const whole = BigInt(match[1]);
  const frac = (match[2] ?? "").padEnd(4, "0");
  return whole * SCALE + BigInt(frac);
}

function formatMinorUnits(units: bigint): string {
  const negative = units < ZERO;
  const abs = negative ? -units : units;
  const whole = abs / SCALE;
  const frac = (abs % SCALE).toString().padStart(4, "0");
  return `${negative ? "-" : ""}${whole.toString()}.${frac}`;
}

function LedgerWorkspaceContent() {
  const me = useMe();
  const t = useTranslations("Finance");
  const tCommon = useTranslations("Common");
  const queryClient = useQueryClient();

  const canView = me.capabilities.includes("finance.view");
  const canManage = me.capabilities.includes("finance.manage");

  const [tab, setTab] = useState<"journal" | "accounts" | "trialBalance" | "statement">("journal");
  const [feedback, setFeedback] = useState<{ kind: "success" | "danger"; message: string } | null>(
    null,
  );

  // Journal tab state
  const [journalSearch, setJournalSearch] = useState("");
  const [expandedEntryId, setExpandedEntryId] = useState<string | null>(null);
  const [showEntryModal, setShowEntryModal] = useState(false);
  const [entryDate, setEntryDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [entryDesc, setEntryDesc] = useState("");
  const [idempotencyKey, setIdempotencyKey] = useState("");
  const [draftLines, setDraftLines] = useState<DraftLine[]>([
    { account_id: "", currency: "BDT", debit: "", credit: "", memo: "" },
    { account_id: "", currency: "BDT", debit: "", credit: "", memo: "" },
  ]);
  const [postingEntry, setPostingEntry] = useState(false);

  // Reversal modal state
  const [reversingEntry, setReversingEntry] = useState<JournalEntryItem | null>(null);
  const [reverseDate, setReverseDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [reverseReason, setReverseReason] = useState("");
  const [reversing, setReversing] = useState(false);

  // Chart of accounts state
  const [accountTypeFilter, setAccountTypeFilter] = useState("");
  const [showAccountForm, setShowAccountForm] = useState(false);
  const [accCode, setAccCode] = useState("");
  const [accName, setAccName] = useState("");
  const [accType, setAccType] = useState<AccountType>("asset");
  const [accCurrency, setAccCurrency] = useState("");
  const [accDescription, setAccDescription] = useState("");
  const [savingAccount, setSavingAccount] = useState(false);

  // Trial balance filters
  const [tbFromDate, setTbFromDate] = useState("");
  const [tbAsOfDate, setTbAsOfDate] = useState("");
  const [tbCurrency, setTbCurrency] = useState("");

  // Statement filters
  const [stmtAccountId, setStmtAccountId] = useState("");
  const [stmtFromDate, setStmtFromDate] = useState("");
  const [stmtToDate, setStmtToDate] = useState("");
  const [stmtCurrency, setStmtCurrency] = useState("");

  // Fiscal periods state
  const [showPeriodForm, setShowPeriodForm] = useState(false);
  const [periodName, setPeriodName] = useState("");
  const [periodStart, setPeriodStart] = useState("");
  const [periodEnd, setPeriodEnd] = useState("");
  const [savingPeriod, setSavingPeriod] = useState(false);

  const [periodAction, setPeriodAction] = useState<{
    mode: "lock" | "unlock";
    period: FiscalPeriodItem;
  } | null>(null);
  const [periodReason, setPeriodReason] = useState("");

  // Queries
  const { data: accounts = [], isLoading: loadingAccounts } = useQuery({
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

  const { data: entries = [], isLoading: loadingEntries } = useQuery({
    queryKey: ["finance-journal-entries", journalSearch],
    enabled: canView && tab === "journal",
    queryFn: async (): Promise<JournalEntryItem[]> => {
      const res = await getApiClient().GET("/v1/finance/journal-entries", {
        params: {
          query: {
            per_page: 50,
            ...(journalSearch.trim() !== "" ? { q: journalSearch.trim() } : {}),
          },
        },
      });
      if (res.error !== undefined || !res.response.ok) {
        throw new Error("Failed to load journal entries");
      }
      return (res.data as unknown as { data: JournalEntryItem[] }).data ?? [];
    },
  });

  const { data: trialBalance, isLoading: loadingTb } = useQuery({
    queryKey: ["finance-trial-balance", tbFromDate, tbAsOfDate, tbCurrency],
    enabled: canView && tab === "trialBalance",
    queryFn: async (): Promise<TrialBalanceData> => {
      const res = await getApiClient().GET("/v1/finance/trial-balance", {
        params: {
          query: {
            ...(tbFromDate ? { from_date: tbFromDate } : {}),
            ...(tbAsOfDate ? { as_of_date: tbAsOfDate } : {}),
            ...(tbCurrency ? { currency: tbCurrency } : {}),
          },
        },
      });
      if (res.error !== undefined || !res.response.ok) {
        throw new Error("Failed to load trial balance");
      }
      return (res.data as unknown as { data: TrialBalanceData }).data;
    },
  });

  const effectiveStmtAccountId = stmtAccountId || accounts[0]?.id || "";

  const { data: statement, isLoading: loadingStmt } = useQuery({
    queryKey: [
      "finance-account-statement",
      effectiveStmtAccountId,
      stmtFromDate,
      stmtToDate,
      stmtCurrency,
    ],
    enabled: canView && tab === "statement" && effectiveStmtAccountId !== "",
    queryFn: async (): Promise<AccountStatementData> => {
      const res = await getApiClient().GET("/v1/finance/accounts/{account}/statement", {
        params: {
          path: { account: effectiveStmtAccountId },
          query: {
            ...(stmtFromDate ? { from_date: stmtFromDate } : {}),
            ...(stmtToDate ? { to_date: stmtToDate } : {}),
            ...(stmtCurrency ? { currency: stmtCurrency } : {}),
          },
        },
      });
      if (res.error !== undefined || !res.response.ok) {
        throw new Error("Failed to load account statement");
      }
      return (res.data as unknown as { data: AccountStatementData }).data;
    },
  });

  const { data: periods = [], isLoading: loadingPeriods } = useQuery({
    queryKey: ["finance-periods"],
    enabled: canView && tab === "statement",
    queryFn: async (): Promise<FiscalPeriodItem[]> => {
      const res = await getApiClient().GET("/v1/finance/periods");
      if (res.error !== undefined || !res.response.ok) {
        throw new Error("Failed to load fiscal periods");
      }
      return (res.data as unknown as { data: FiscalPeriodItem[] }).data ?? [];
    },
  });

  // Live exact per-currency balance check for Draft Entry modal
  const liveBalance = useMemo(() => {
    const byCurrency = new Map<string, { debit: bigint; credit: bigint }>();
    let hasInvalid = false;

    for (const line of draftLines) {
      const ccy = line.currency.trim().toUpperCase();
      if (!/^[A-Z]{3}$/.test(ccy)) {
        hasInvalid = true;
        continue;
      }
      const d = parseMinorUnits(line.debit);
      const c = parseMinorUnits(line.credit);
      if (d === null || c === null) {
        hasInvalid = true;
        continue;
      }
      if ((d > ZERO && c > ZERO) || (d === ZERO && c === ZERO)) {
        hasInvalid = true;
      }
      const bucket = byCurrency.get(ccy) ?? { debit: ZERO, credit: ZERO };
      bucket.debit += d;
      bucket.credit += c;
      byCurrency.set(ccy, bucket);
    }

    const currencies = Array.from(byCurrency.entries()).map(([currency, sums]) => ({
      currency,
      debit: sums.debit,
      credit: sums.credit,
      diff: sums.debit - sums.credit,
      balanced: sums.debit === sums.credit && sums.debit > ZERO,
    }));

    const allBalanced =
      !hasInvalid &&
      draftLines.length >= 2 &&
      draftLines.every((l) => l.account_id !== "") &&
      currencies.length > 0 &&
      currencies.every((c) => c.balanced);

    return { currencies, allBalanced, hasInvalid };
  }, [draftLines]);

  const filteredAccounts = useMemo(() => {
    if (!accountTypeFilter) {
      return accounts;
    }
    return accounts.filter((a) => a.type === accountTypeFilter);
  }, [accounts, accountTypeFilter]);

  const invalidateLedger = async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ["finance-accounts"] }),
      queryClient.invalidateQueries({ queryKey: ["finance-journal-entries"] }),
      queryClient.invalidateQueries({ queryKey: ["finance-trial-balance"] }),
      queryClient.invalidateQueries({ queryKey: ["finance-account-statement"] }),
      queryClient.invalidateQueries({ queryKey: ["finance-periods"] }),
    ]);
  };

  const extractApiMessage = (error: unknown): string => {
    if (error && typeof error === "object" && "message" in error) {
      const msg = (error as { message?: unknown }).message;
      if (typeof msg === "string" && msg.trim() !== "") {
        return msg;
      }
    }
    return tCommon("error");
  };

  const handlePostEntry = async (e: FormEvent) => {
    e.preventDefault();
    if (!liveBalance.allBalanced) {
      return;
    }
    setPostingEntry(true);
    setFeedback(null);

    try {
      const payload = {
        entry_date: entryDate,
        description: entryDesc.trim(),
        ...(idempotencyKey.trim() !== "" ? { idempotency_key: idempotencyKey.trim() } : {}),
        lines: draftLines.map((line) => {
          const d = parseMinorUnits(line.debit) ?? ZERO;
          const c = parseMinorUnits(line.credit) ?? ZERO;
          return {
            account_id: line.account_id,
            currency: line.currency.trim().toUpperCase(),
            debit: formatMinorUnits(d),
            credit: formatMinorUnits(c),
            ...(line.memo.trim() !== "" ? { memo: line.memo.trim() } : {}),
          };
        }),
      };

      const res = await getApiClient().POST("/v1/finance/journal-entries", {
        body: payload,
      });

      if (res.error !== undefined || !res.response.ok) {
        setFeedback({ kind: "danger", message: extractApiMessage(res.error) });
        return;
      }

      setFeedback({ kind: "success", message: t("journal.postedSuccess") });
      setShowEntryModal(false);
      setEntryDesc("");
      setIdempotencyKey("");
      setDraftLines([
        { account_id: "", currency: "BDT", debit: "", credit: "", memo: "" },
        { account_id: "", currency: "BDT", debit: "", credit: "", memo: "" },
      ]);
      await invalidateLedger();
    } finally {
      setPostingEntry(false);
    }
  };

  const handleReverseEntry = async (e: FormEvent) => {
    e.preventDefault();
    if (!reversingEntry) {
      return;
    }
    setReversing(true);
    setFeedback(null);

    try {
      const res = await getApiClient().POST("/v1/finance/journal-entries/{journalEntry}/reverse", {
        params: { path: { journalEntry: reversingEntry.id } },
        body: {
          entry_date: reverseDate,
          reason: reverseReason.trim(),
        },
      });

      if (res.error !== undefined || !res.response.ok) {
        setFeedback({ kind: "danger", message: extractApiMessage(res.error) });
        return;
      }

      setFeedback({ kind: "success", message: t("journal.reversedSuccess") });
      setReversingEntry(null);
      setReverseReason("");
      await invalidateLedger();
    } finally {
      setReversing(false);
    }
  };

  const handleCreateAccount = async (e: FormEvent) => {
    e.preventDefault();
    setSavingAccount(true);
    setFeedback(null);

    try {
      const res = await getApiClient().POST("/v1/finance/accounts", {
        body: {
          code: accCode.trim().toUpperCase(),
          name: accName.trim(),
          type: accType,
          ...(accCurrency.trim() !== "" ? { currency: accCurrency.trim().toUpperCase() } : {}),
          ...(accDescription.trim() !== "" ? { description: accDescription.trim() } : {}),
        },
      });

      if (res.error !== undefined || !res.response.ok) {
        setFeedback({ kind: "danger", message: extractApiMessage(res.error) });
        return;
      }

      setFeedback({ kind: "success", message: t("accounts.createdSuccess") });
      setShowAccountForm(false);
      setAccCode("");
      setAccName("");
      setAccCurrency("");
      setAccDescription("");
      await invalidateLedger();
    } finally {
      setSavingAccount(false);
    }
  };

  const handleCreatePeriod = async (e: FormEvent) => {
    e.preventDefault();
    setSavingPeriod(true);
    setFeedback(null);

    try {
      const res = await getApiClient().POST("/v1/finance/periods", {
        body: {
          name: periodName.trim(),
          start_date: periodStart,
          end_date: periodEnd,
        },
      });

      if (res.error !== undefined || !res.response.ok) {
        setFeedback({ kind: "danger", message: extractApiMessage(res.error) });
        return;
      }

      setFeedback({ kind: "success", message: t("periods.createdSuccess") });
      setShowPeriodForm(false);
      setPeriodName("");
      setPeriodStart("");
      setPeriodEnd("");
      await invalidateLedger();
    } finally {
      setSavingPeriod(false);
    }
  };

  const handlePeriodAction = async (e: FormEvent) => {
    e.preventDefault();
    if (!periodAction) {
      return;
    }
    setFeedback(null);

    if (periodAction.mode === "lock") {
      const res = await getApiClient().POST("/v1/finance/periods/{period}/lock", {
        params: { path: { period: periodAction.period.id } },
        body: periodReason.trim() !== "" ? { reason: periodReason.trim() } : {},
      });
      if (res.error !== undefined || !res.response.ok) {
        setFeedback({ kind: "danger", message: extractApiMessage(res.error) });
        return;
      }
      setFeedback({ kind: "success", message: t("periods.lockedSuccess") });
    } else {
      const res = await getApiClient().POST("/v1/finance/periods/{period}/unlock", {
        params: { path: { period: periodAction.period.id } },
        body: { reason: periodReason.trim() },
      });
      if (res.error !== undefined || !res.response.ok) {
        setFeedback({ kind: "danger", message: extractApiMessage(res.error) });
        return;
      }
      setFeedback({ kind: "success", message: t("periods.unlockedSuccess") });
    }

    setPeriodAction(null);
    setPeriodReason("");
    await invalidateLedger();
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
        {canManage && tab === "journal" && (
          <Button onClick={() => setShowEntryModal(true)}>
            <Plus className="h-4 w-4" />
            <span>{t("journal.newEntry")}</span>
          </Button>
        )}
        {canManage && tab === "accounts" && (
          <Button onClick={() => setShowAccountForm((prev) => !prev)}>
            <Plus className="h-4 w-4" />
            <span>{t("accounts.newAccount")}</span>
          </Button>
        )}
      </div>

      {feedback && (
        <Alert variant={feedback.kind}>
          <div className="flex items-center justify-between gap-2">
            <span>{feedback.message}</span>
            <button
              type="button"
              onClick={() => setFeedback(null)}
              className="text-current opacity-70 hover:opacity-100"
              aria-label={tCommon("close")}
            >
              <X className="h-4 w-4" />
            </button>
          </div>
        </Alert>
      )}

      {/* Tabs */}
      <div className="flex flex-wrap gap-2 border-b border-border pb-2">
        {(["journal", "accounts", "trialBalance", "statement"] as const).map((key) => (
          <Button
            key={key}
            variant={tab === key ? "primary" : "ghost"}
            size="sm"
            onClick={() => setTab(key)}
          >
            {t(`tabs.${key}`)}
          </Button>
        ))}
      </div>

      {/* TAB 1: Journal Entries */}
      {tab === "journal" && (
        <Card>
          <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <CardTitle>{t("tabs.journal")}</CardTitle>
            <Input
              className="sm:w-72"
              placeholder={t("journal.searchPlaceholder")}
              value={journalSearch}
              onChange={(e) => setJournalSearch(e.target.value)}
            />
          </CardHeader>
          <CardContent>
            {loadingEntries ? (
              <p className="py-8 text-center text-sm text-slate-500">{tCommon("loading")}</p>
            ) : entries.length === 0 ? (
              <p className="py-8 text-center text-sm text-slate-500">{t("journal.empty")}</p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead>
                    <tr className="border-b border-border text-xs uppercase text-slate-500">
                      <th className="py-2 pr-3">{t("journal.entryNo")}</th>
                      <th className="py-2 pr-3">{t("journal.entryDate")}</th>
                      <th className="py-2 pr-3">{t("journal.description")}</th>
                      <th className="py-2 pr-3">{t("journal.totals")}</th>
                      <th className="py-2 pr-3">{t("journal.status")}</th>
                      <th className="py-2 text-right">{t("journal.actions")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {entries.map((entry) => {
                      const isExpanded = expandedEntryId === entry.id;
                      return (
                        <FragmentRow
                          key={entry.id}
                          entry={entry}
                          isExpanded={isExpanded}
                          canManage={canManage}
                          t={t}
                          onToggle={() =>
                            setExpandedEntryId((prev) => (prev === entry.id ? null : entry.id))
                          }
                          onReverse={() => {
                            setReversingEntry(entry);
                            setReverseDate(new Date().toISOString().slice(0, 10));
                            setReverseReason("");
                          }}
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

      {/* TAB 2: Chart of Accounts */}
      {tab === "accounts" && (
        <div className="space-y-4">
          {showAccountForm && canManage && (
            <Card>
              <CardHeader>
                <CardTitle>{t("accounts.newAccount")}</CardTitle>
              </CardHeader>
              <CardContent>
                <form onSubmit={handleCreateAccount} className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                  <div>
                    <label className="mb-1 block text-xs font-medium text-slate-600">
                      {t("accounts.code")}
                    </label>
                    <Input
                      required
                      value={accCode}
                      onChange={(e) => setAccCode(e.target.value)}
                      placeholder="1150"
                    />
                  </div>
                  <div>
                    <label className="mb-1 block text-xs font-medium text-slate-600">
                      {t("accounts.name")}
                    </label>
                    <Input
                      required
                      value={accName}
                      onChange={(e) => setAccName(e.target.value)}
                    />
                  </div>
                  <div>
                    <label className="mb-1 block text-xs font-medium text-slate-600">
                      {t("accounts.type")}
                    </label>
                    <select
                      className="h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                      value={accType}
                      onChange={(e) => setAccType(e.target.value as AccountType)}
                    >
                      {ACCOUNT_TYPES.map((typeKey) => (
                        <option key={typeKey} value={typeKey}>
                          {t(`accounts.types.${typeKey}`)}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div>
                    <label className="mb-1 block text-xs font-medium text-slate-600">
                      {t("accounts.currency")}
                    </label>
                    <select
                      className="h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                      value={accCurrency}
                      onChange={(e) => setAccCurrency(e.target.value)}
                    >
                      <option value="">{t("accounts.anyCurrency")}</option>
                      {COMMON_CURRENCIES.map((ccy) => (
                        <option key={ccy} value={ccy}>
                          {ccy}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div className="sm:col-span-2">
                    <label className="mb-1 block text-xs font-medium text-slate-600">
                      {t("accounts.description")}
                    </label>
                    <Input
                      value={accDescription}
                      onChange={(e) => setAccDescription(e.target.value)}
                    />
                  </div>
                  <div className="flex items-center gap-2 sm:col-span-2 lg:col-span-3">
                    <Button type="submit" disabled={savingAccount}>
                      {tCommon("save")}
                    </Button>
                    <Button
                      type="button"
                      variant="ghost"
                      onClick={() => setShowAccountForm(false)}
                    >
                      {tCommon("cancel")}
                    </Button>
                  </div>
                </form>
              </CardContent>
            </Card>
          )}

          <Card>
            <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <CardTitle>{t("tabs.accounts")}</CardTitle>
              <select
                className="h-9 rounded-lg border border-border bg-card px-3 text-sm"
                value={accountTypeFilter}
                onChange={(e) => setAccountTypeFilter(e.target.value)}
              >
                <option value="">{t("accounts.allTypes")}</option>
                {ACCOUNT_TYPES.map((typeKey) => (
                  <option key={typeKey} value={typeKey}>
                    {t(`accounts.types.${typeKey}`)}
                  </option>
                ))}
              </select>
            </CardHeader>
            <CardContent>
              {loadingAccounts ? (
                <p className="py-8 text-center text-sm text-slate-500">{tCommon("loading")}</p>
              ) : filteredAccounts.length === 0 ? (
                <p className="py-8 text-center text-sm text-slate-500">{t("accounts.empty")}</p>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <thead>
                      <tr className="border-b border-border text-xs uppercase text-slate-500">
                        <th className="py-2 pr-3">{t("accounts.code")}</th>
                        <th className="py-2 pr-3">{t("accounts.name")}</th>
                        <th className="py-2 pr-3">{t("accounts.type")}</th>
                        <th className="py-2 pr-3">{t("accounts.normalBalance")}</th>
                        <th className="py-2 pr-3">{t("accounts.currency")}</th>
                        <th className="py-2">{t("accounts.status")}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {filteredAccounts.map((acc) => (
                        <tr key={acc.id}>
                          <td className="py-2.5 pr-3 font-mono text-xs font-semibold">
                            {acc.code}
                          </td>
                          <td className="py-2.5 pr-3">
                            <p className="font-medium text-foreground">{acc.name}</p>
                            {acc.description && (
                              <p className="text-xs text-slate-500">{acc.description}</p>
                            )}
                          </td>
                          <td className="py-2.5 pr-3">{t(`accounts.types.${acc.type}`)}</td>
                          <td className="py-2.5 pr-3">
                            {t(`accounts.balances.${acc.normal_balance}`)}
                          </td>
                          <td className="py-2.5 pr-3 font-mono text-xs">
                            {acc.currency ?? t("accounts.anyCurrency")}
                          </td>
                          <td className="py-2.5">
                            <div className="flex items-center gap-1.5">
                              <Badge variant={acc.is_active ? "success" : "neutral"}>
                                {acc.is_active ? tCommon("active") : tCommon("inactive")}
                              </Badge>
                              <Badge variant={acc.is_system ? "brand" : "neutral"}>
                                {acc.is_system ? t("accounts.system") : t("accounts.custom")}
                              </Badge>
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

      {/* TAB 3: Trial Balance */}
      {tab === "trialBalance" && (
        <Card>
          <CardHeader className="space-y-3">
            <CardTitle>{t("tabs.trialBalance")}</CardTitle>
            <div className="grid gap-3 sm:grid-cols-3">
              <div>
                <label className="mb-1 block text-xs font-medium text-slate-600">
                  {t("trialBalance.fromDate")}
                </label>
                <Input
                  type="date"
                  value={tbFromDate}
                  onChange={(e) => setTbFromDate(e.target.value)}
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-slate-600">
                  {t("trialBalance.asOfDate")}
                </label>
                <Input
                  type="date"
                  value={tbAsOfDate}
                  onChange={(e) => setTbAsOfDate(e.target.value)}
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-slate-600">
                  {t("trialBalance.currency")}
                </label>
                <select
                  className="h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                  value={tbCurrency}
                  onChange={(e) => setTbCurrency(e.target.value)}
                >
                  <option value="">{t("trialBalance.allCurrencies")}</option>
                  {COMMON_CURRENCIES.map((ccy) => (
                    <option key={ccy} value={ccy}>
                      {ccy}
                    </option>
                  ))}
                </select>
              </div>
            </div>
          </CardHeader>
          <CardContent className="space-y-4">
            {loadingTb ? (
              <p className="py-8 text-center text-sm text-slate-500">{tCommon("loading")}</p>
            ) : !trialBalance || trialBalance.rows.length === 0 ? (
              <p className="py-8 text-center text-sm text-slate-500">{t("trialBalance.empty")}</p>
            ) : (
              <>
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <thead>
                      <tr className="border-b border-border text-xs uppercase text-slate-500">
                        <th className="py-2 pr-3">{t("trialBalance.account")}</th>
                        <th className="py-2 pr-3">{t("trialBalance.currency")}</th>
                        <th className="py-2 pr-3 text-right">{t("trialBalance.totalDebits")}</th>
                        <th className="py-2 pr-3 text-right">{t("trialBalance.totalCredits")}</th>
                        <th className="py-2 pr-3 text-right">{t("trialBalance.netDebit")}</th>
                        <th className="py-2 text-right">{t("trialBalance.netCredit")}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {trialBalance.rows.map((row) => (
                        <tr key={`${row.account_id}-${row.currency}`}>
                          <td className="py-2.5 pr-3">
                            <span className="mr-2 font-mono text-xs text-slate-500">
                              {row.account_code}
                            </span>
                            <span className="font-medium text-foreground">{row.account_name}</span>
                          </td>
                          <td className="py-2.5 pr-3 font-mono text-xs">{row.currency}</td>
                          <td className="py-2.5 pr-3 text-right font-mono text-xs">
                            {row.total_debits}
                          </td>
                          <td className="py-2.5 pr-3 text-right font-mono text-xs">
                            {row.total_credits}
                          </td>
                          <td className="py-2.5 pr-3 text-right font-mono text-xs">
                            {row.net_debit}
                          </td>
                          <td className="py-2.5 text-right font-mono text-xs">{row.net_credit}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>

                <div className="rounded-lg border border-border bg-slate-50 p-3">
                  <p className="mb-2 text-xs font-semibold uppercase text-slate-600">
                    {t("trialBalance.summaryTitle")}
                  </p>
                  <div className="flex flex-wrap gap-3">
                    {trialBalance.totals_by_currency.map((tot) => (
                      <div
                        key={tot.currency}
                        className="flex items-center gap-3 rounded-md border border-border bg-card px-3 py-2 text-xs"
                      >
                        <span className="font-mono font-semibold">{tot.currency}</span>
                        <span className="font-mono">
                          Dr {tot.total_debits} / Cr {tot.total_credits}
                        </span>
                        <Badge variant={tot.is_balanced ? "success" : "danger"}>
                          {tot.is_balanced
                            ? t("trialBalance.balanced")
                            : t("trialBalance.unbalanced")}
                        </Badge>
                      </div>
                    ))}
                  </div>
                </div>
              </>
            )}
          </CardContent>
        </Card>
      )}

      {/* TAB 4: Statements & Fiscal Periods */}
      {tab === "statement" && (
        <div className="space-y-6">
          <Card>
            <CardHeader className="space-y-3">
              <CardTitle>{t("statement.title")}</CardTitle>
              <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                  <label className="mb-1 block text-xs font-medium text-slate-600">
                    {t("statement.account")}
                  </label>
                  <select
                    className="h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                    value={effectiveStmtAccountId}
                    onChange={(e) => setStmtAccountId(e.target.value)}
                  >
                    {accounts.map((acc) => (
                      <option key={acc.id} value={acc.id}>
                        {acc.code} — {acc.name}
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="mb-1 block text-xs font-medium text-slate-600">
                    {t("statement.fromDate")}
                  </label>
                  <Input
                    type="date"
                    value={stmtFromDate}
                    onChange={(e) => setStmtFromDate(e.target.value)}
                  />
                </div>
                <div>
                  <label className="mb-1 block text-xs font-medium text-slate-600">
                    {t("statement.toDate")}
                  </label>
                  <Input
                    type="date"
                    value={stmtToDate}
                    onChange={(e) => setStmtToDate(e.target.value)}
                  />
                </div>
                <div>
                  <label className="mb-1 block text-xs font-medium text-slate-600">
                    {t("statement.currency")}
                  </label>
                  <select
                    className="h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                    value={stmtCurrency}
                    onChange={(e) => setStmtCurrency(e.target.value)}
                  >
                    <option value="">{t("statement.allCurrencies")}</option>
                    {COMMON_CURRENCIES.map((ccy) => (
                      <option key={ccy} value={ccy}>
                        {ccy}
                      </option>
                    ))}
                  </select>
                </div>
              </div>
            </CardHeader>
            <CardContent>
              {loadingStmt ? (
                <p className="py-6 text-center text-sm text-slate-500">{tCommon("loading")}</p>
              ) : !statement || statement.statements.length === 0 ? (
                <p className="py-6 text-center text-sm text-slate-500">{t("statement.empty")}</p>
              ) : (
                <div className="space-y-6">
                  {statement.statements.map((block) => (
                    <div key={block.currency} className="space-y-2">
                      <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2 text-xs">
                        <span className="font-mono font-semibold text-foreground">
                          {block.currency}
                        </span>
                        <div className="flex flex-wrap gap-4 font-mono">
                          <span>
                            {t("statement.openingBalance")}: {block.opening_balance}
                          </span>
                          <span className="font-semibold text-foreground">
                            {t("statement.closingBalance")}: {block.closing_balance}
                          </span>
                        </div>
                      </div>
                      <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                          <thead>
                            <tr className="border-b border-border text-xs uppercase text-slate-500">
                              <th className="py-2 pr-3">{t("statement.date")}</th>
                              <th className="py-2 pr-3">{t("statement.entryNo")}</th>
                              <th className="py-2 pr-3">{t("statement.description")}</th>
                              <th className="py-2 pr-3 text-right">{t("statement.debit")}</th>
                              <th className="py-2 pr-3 text-right">{t("statement.credit")}</th>
                              <th className="py-2 text-right">{t("statement.runningBalance")}</th>
                            </tr>
                          </thead>
                          <tbody className="divide-y divide-border">
                            {block.lines.map((line) => (
                              <tr key={line.line_id}>
                                <td className="py-2 pr-3 font-mono text-xs">{line.entry_date}</td>
                                <td className="py-2 pr-3 font-mono text-xs font-medium">
                                  {line.entry_no}
                                </td>
                                <td className="py-2 pr-3">
                                  <p>{line.description}</p>
                                  {line.memo && (
                                    <p className="text-xs text-slate-500">{line.memo}</p>
                                  )}
                                </td>
                                <td className="py-2 pr-3 text-right font-mono text-xs">
                                  {line.debit}
                                </td>
                                <td className="py-2 pr-3 text-right font-mono text-xs">
                                  {line.credit}
                                </td>
                                <td className="py-2 text-right font-mono text-xs font-semibold">
                                  {line.running_balance}
                                </td>
                              </tr>
                            ))}
                          </tbody>
                        </table>
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </CardContent>
          </Card>

          {/* Fiscal Periods */}
          <Card>
            <CardHeader className="flex flex-row items-center justify-between">
              <CardTitle>{t("periods.title")}</CardTitle>
              {canManage && (
                <Button size="sm" onClick={() => setShowPeriodForm((prev) => !prev)}>
                  <Plus className="h-4 w-4" />
                  <span>{t("periods.newPeriod")}</span>
                </Button>
              )}
            </CardHeader>
            <CardContent className="space-y-4">
              {showPeriodForm && canManage && (
                <form
                  onSubmit={handleCreatePeriod}
                  className="grid gap-3 rounded-lg border border-border bg-slate-50 p-3 sm:grid-cols-4"
                >
                  <div>
                    <label className="mb-1 block text-xs font-medium text-slate-600">
                      {t("periods.name")}
                    </label>
                    <Input
                      required
                      value={periodName}
                      onChange={(e) => setPeriodName(e.target.value)}
                      placeholder="2027-01"
                    />
                  </div>
                  <div>
                    <label className="mb-1 block text-xs font-medium text-slate-600">
                      {t("periods.startDate")}
                    </label>
                    <Input
                      required
                      type="date"
                      value={periodStart}
                      onChange={(e) => setPeriodStart(e.target.value)}
                    />
                  </div>
                  <div>
                    <label className="mb-1 block text-xs font-medium text-slate-600">
                      {t("periods.endDate")}
                    </label>
                    <Input
                      required
                      type="date"
                      value={periodEnd}
                      onChange={(e) => setPeriodEnd(e.target.value)}
                    />
                  </div>
                  <div className="flex items-end gap-2">
                    <Button type="submit" size="sm" disabled={savingPeriod}>
                      {tCommon("save")}
                    </Button>
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      onClick={() => setShowPeriodForm(false)}
                    >
                      {tCommon("cancel")}
                    </Button>
                  </div>
                </form>
              )}

              {loadingPeriods ? (
                <p className="py-6 text-center text-sm text-slate-500">{tCommon("loading")}</p>
              ) : periods.length === 0 ? (
                <p className="py-6 text-center text-sm text-slate-500">{t("periods.empty")}</p>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <thead>
                      <tr className="border-b border-border text-xs uppercase text-slate-500">
                        <th className="py-2 pr-3">{t("periods.name")}</th>
                        <th className="py-2 pr-3">{t("periods.startDate")}</th>
                        <th className="py-2 pr-3">{t("periods.endDate")}</th>
                        <th className="py-2 pr-3">{t("periods.status")}</th>
                        <th className="py-2 text-right">{t("journal.actions")}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {periods.map((period) => (
                        <tr key={period.id}>
                          <td className="py-2.5 pr-3 font-medium">{period.name}</td>
                          <td className="py-2.5 pr-3 font-mono text-xs">{period.start_date}</td>
                          <td className="py-2.5 pr-3 font-mono text-xs">{period.end_date}</td>
                          <td className="py-2.5 pr-3">
                            <Badge variant={period.status === "locked" ? "danger" : "success"}>
                              {period.status === "locked"
                                ? t("periods.locked")
                                : t("periods.open")}
                            </Badge>
                          </td>
                          <td className="py-2.5 text-right">
                            {canManage &&
                              (period.status === "open" ? (
                                <Button
                                  size="sm"
                                  variant="ghost"
                                  onClick={() => {
                                    setPeriodAction({ mode: "lock", period });
                                    setPeriodReason("");
                                  }}
                                >
                                  <Lock className="h-3.5 w-3.5" />
                                  <span>{t("periods.lock")}</span>
                                </Button>
                              ) : (
                                <Button
                                  size="sm"
                                  variant="ghost"
                                  onClick={() => {
                                    setPeriodAction({ mode: "unlock", period });
                                    setPeriodReason("");
                                  }}
                                >
                                  <Unlock className="h-3.5 w-3.5" />
                                  <span>{t("periods.unlock")}</span>
                                </Button>
                              ))}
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

      {/* Modal: Post Journal Entry */}
      {showEntryModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="max-h-[90vh] w-full max-w-4xl overflow-y-auto rounded-xl border border-border bg-card p-6 shadow-xl">
            <div className="mb-4 flex items-center justify-between">
              <h2 className="text-lg font-semibold text-foreground">{t("journal.newEntry")}</h2>
              <Button variant="ghost" size="icon" onClick={() => setShowEntryModal(false)}>
                <X className="h-4 w-4" />
              </Button>
            </div>
            <form onSubmit={handlePostEntry} className="space-y-4">
              <div className="grid gap-3 sm:grid-cols-3">
                <div>
                  <label className="mb-1 block text-xs font-medium text-slate-600">
                    {t("journal.entryDate")}
                  </label>
                  <Input
                    required
                    type="date"
                    value={entryDate}
                    onChange={(e) => setEntryDate(e.target.value)}
                  />
                </div>
                <div className="sm:col-span-2">
                  <label className="mb-1 block text-xs font-medium text-slate-600">
                    {t("journal.description")}
                  </label>
                  <Input
                    required
                    value={entryDesc}
                    onChange={(e) => setEntryDesc(e.target.value)}
                  />
                </div>
              </div>

              <div>
                <label className="mb-1 block text-xs font-medium text-slate-600">
                  {t("journal.idempotencyKey")}
                </label>
                <Input
                  value={idempotencyKey}
                  onChange={(e) => setIdempotencyKey(e.target.value)}
                />
              </div>

              <div className="space-y-2">
                <div className="flex items-center justify-between">
                  <p className="text-xs font-semibold uppercase text-slate-600">
                    {t("journal.lines")}
                  </p>
                  <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    onClick={() =>
                      setDraftLines((prev) => [
                        ...prev,
                        { account_id: "", currency: "BDT", debit: "", credit: "", memo: "" },
                      ])
                    }
                  >
                    <Plus className="h-3.5 w-3.5" />
                    <span>{t("journal.addLine")}</span>
                  </Button>
                </div>

                {draftLines.map((line, idx) => (
                  <div key={idx} className="grid gap-2 sm:grid-cols-12">
                    <select
                      required
                      className="h-10 rounded-lg border border-border bg-card px-2 text-xs sm:col-span-4"
                      value={line.account_id}
                      onChange={(e) =>
                        setDraftLines((prev) =>
                          prev.map((item, i) =>
                            i === idx ? { ...item, account_id: e.target.value } : item,
                          ),
                        )
                      }
                    >
                      <option value="">{t("journal.selectAccount")}</option>
                      {accounts
                        .filter((a) => a.is_active)
                        .map((acc) => (
                          <option key={acc.id} value={acc.id}>
                            {acc.code} — {acc.name}
                          </option>
                        ))}
                    </select>
                    <select
                      className="h-10 rounded-lg border border-border bg-card px-2 font-mono text-xs sm:col-span-2"
                      value={line.currency}
                      onChange={(e) =>
                        setDraftLines((prev) =>
                          prev.map((item, i) =>
                            i === idx ? { ...item, currency: e.target.value } : item,
                          ),
                        )
                      }
                    >
                      {COMMON_CURRENCIES.map((ccy) => (
                        <option key={ccy} value={ccy}>
                          {ccy}
                        </option>
                      ))}
                    </select>
                    <Input
                      className="font-mono text-xs sm:col-span-2"
                      placeholder={t("journal.debit")}
                      value={line.debit}
                      onChange={(e) =>
                        setDraftLines((prev) =>
                          prev.map((item, i) =>
                            i === idx ? { ...item, debit: e.target.value, credit: "" } : item,
                          ),
                        )
                      }
                    />
                    <Input
                      className="font-mono text-xs sm:col-span-2"
                      placeholder={t("journal.credit")}
                      value={line.credit}
                      onChange={(e) =>
                        setDraftLines((prev) =>
                          prev.map((item, i) =>
                            i === idx ? { ...item, credit: e.target.value, debit: "" } : item,
                          ),
                        )
                      }
                    />
                    <div className="flex items-center gap-1 sm:col-span-2">
                      <Input
                        className="text-xs"
                        placeholder={t("journal.memo")}
                        value={line.memo}
                        onChange={(e) =>
                          setDraftLines((prev) =>
                            prev.map((item, i) =>
                              i === idx ? { ...item, memo: e.target.value } : item,
                            ),
                          )
                        }
                      />
                      {draftLines.length > 2 && (
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon"
                          onClick={() =>
                            setDraftLines((prev) => prev.filter((_, i) => i !== idx))
                          }
                        >
                          <Trash2 className="h-3.5 w-3.5 text-slate-500" />
                        </Button>
                      )}
                    </div>
                  </div>
                ))}
              </div>

              {/* Live per-currency balance indicator */}
              <div className="flex flex-wrap items-center gap-2 rounded-lg border border-border bg-slate-50 p-3 text-xs">
                {liveBalance.currencies.map((c) => (
                  <div key={c.currency} className="flex items-center gap-2">
                    <span className="font-mono font-semibold">{c.currency}</span>
                    <span className="font-mono">
                      Dr {formatMinorUnits(c.debit)} / Cr {formatMinorUnits(c.credit)}
                    </span>
                    <Badge variant={c.balanced ? "success" : "danger"}>
                      {c.balanced ? (
                        <span className="inline-flex items-center gap-1">
                          <CheckCircle2 className="h-3 w-3" />
                          {t("journal.balanced")}
                        </span>
                      ) : (
                        t("journal.diffLabel", { amount: formatMinorUnits(c.diff) })
                      )}
                    </Badge>
                  </div>
                ))}
              </div>

              <div className="flex justify-end gap-2">
                <Button type="button" variant="ghost" onClick={() => setShowEntryModal(false)}>
                  {tCommon("cancel")}
                </Button>
                <Button type="submit" disabled={!liveBalance.allBalanced || postingEntry}>
                  {t("journal.submitEntry")}
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal: Reverse Entry */}
      {reversingEntry && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-md rounded-xl border border-border bg-card p-6 shadow-xl">
            <h2 className="mb-4 text-lg font-semibold text-foreground">
              {t("journal.reverseTitle", { entryNo: reversingEntry.entry_no })}
            </h2>
            <form onSubmit={handleReverseEntry} className="space-y-3">
              <div>
                <label className="mb-1 block text-xs font-medium text-slate-600">
                  {t("journal.reverseDate")}
                </label>
                <Input
                  required
                  type="date"
                  value={reverseDate}
                  onChange={(e) => setReverseDate(e.target.value)}
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-slate-600">
                  {t("journal.reverseReason")}
                </label>
                <Input
                  required
                  value={reverseReason}
                  onChange={(e) => setReverseReason(e.target.value)}
                />
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <Button type="button" variant="ghost" onClick={() => setReversingEntry(null)}>
                  {tCommon("cancel")}
                </Button>
                <Button type="submit" disabled={reversing}>
                  {t("journal.confirmReverse")}
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal: Lock / Unlock Fiscal Period */}
      {periodAction && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-md rounded-xl border border-border bg-card p-6 shadow-xl">
            <h2 className="mb-4 text-lg font-semibold text-foreground">
              {periodAction.mode === "lock" ? t("periods.lock") : t("periods.unlock")} —{" "}
              {periodAction.period.name}
            </h2>
            <form onSubmit={handlePeriodAction} className="space-y-3">
              <div>
                <label className="mb-1 block text-xs font-medium text-slate-600">
                  {periodAction.mode === "lock"
                    ? t("periods.lockReason")
                    : t("periods.unlockReason")}
                </label>
                <Input
                  required={periodAction.mode === "unlock"}
                  value={periodReason}
                  onChange={(e) => setPeriodReason(e.target.value)}
                />
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <Button type="button" variant="ghost" onClick={() => setPeriodAction(null)}>
                  {tCommon("cancel")}
                </Button>
                <Button type="submit">
                  {periodAction.mode === "lock" ? t("periods.lock") : t("periods.unlock")}
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}

function FragmentRow({
  entry,
  isExpanded,
  canManage,
  t,
  onToggle,
  onReverse,
}: {
  entry: JournalEntryItem;
  isExpanded: boolean;
  canManage: boolean;
  t: ReturnType<typeof useTranslations<"Finance">>;
  onToggle: () => void;
  onReverse: () => void;
}) {
  return (
    <>
      <tr className="hover:bg-slate-50">
        <td className="py-2.5 pr-3 font-mono text-xs font-semibold">
          <button
            type="button"
            onClick={onToggle}
            className="inline-flex items-center gap-1 hover:text-brand"
          >
            {isExpanded ? (
              <ChevronDown className="h-3.5 w-3.5" />
            ) : (
              <ChevronRight className="h-3.5 w-3.5" />
            )}
            <span>{entry.entry_no}</span>
          </button>
        </td>
        <td className="py-2.5 pr-3 font-mono text-xs">{entry.entry_date}</td>
        <td className="py-2.5 pr-3">
          <p className="text-foreground">{entry.description}</p>
          {entry.posted_by && (
            <p className="text-xs text-slate-500">
              {t("journal.postedBy")}: {entry.posted_by.name}
            </p>
          )}
        </td>
        <td className="py-2.5 pr-3 font-mono text-xs">
          <div className="flex flex-col gap-0.5">
            {entry.totals_by_currency.map((tot) => (
              <span key={tot.currency}>
                {tot.currency} {tot.total}
              </span>
            ))}
          </div>
        </td>
        <td className="py-2.5 pr-3">
          {entry.is_reversal ? (
            <Badge variant="brand">{t("journal.reversal")}</Badge>
          ) : entry.is_reversed ? (
            <Badge variant="danger">{t("journal.reversed")}</Badge>
          ) : (
            <Badge variant="success">{t("journal.posted")}</Badge>
          )}
        </td>
        <td className="py-2.5 text-right">
          {canManage && !entry.is_reversed && !entry.is_reversal && (
            <Button size="sm" variant="ghost" onClick={onReverse}>
              <RotateCcw className="h-3.5 w-3.5" />
              <span>{t("journal.reverse")}</span>
            </Button>
          )}
        </td>
      </tr>
      {isExpanded && entry.lines && (
        <tr className="bg-slate-50/70">
          <td colSpan={6} className="px-6 py-3">
            <table className="w-full text-left text-xs">
              <thead>
                <tr className="border-b border-border uppercase text-slate-500">
                  <th className="py-1 pr-3">{t("journal.account")}</th>
                  <th className="py-1 pr-3">{t("journal.currency")}</th>
                  <th className="py-1 pr-3 text-right">{t("journal.debit")}</th>
                  <th className="py-1 pr-3 text-right">{t("journal.credit")}</th>
                  <th className="py-1">{t("journal.memo")}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border/60">
                {entry.lines.map((line) => (
                  <tr key={line.id}>
                    <td className="py-1.5 pr-3">
                      <span className="mr-1.5 font-mono text-slate-500">
                        {line.account?.code ?? ""}
                      </span>
                      <span>{line.account?.name ?? line.account_id}</span>
                    </td>
                    <td className="py-1.5 pr-3 font-mono">{line.currency}</td>
                    <td className="py-1.5 pr-3 text-right font-mono">{line.debit}</td>
                    <td className="py-1.5 pr-3 text-right font-mono">{line.credit}</td>
                    <td className="py-1.5 text-slate-600">{line.memo ?? "—"}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </td>
        </tr>
      )}
    </>
  );
}

export function LedgerWorkspaceView() {
  return (
    <AppShell>
      <LedgerWorkspaceContent />
    </AppShell>
  );
}
