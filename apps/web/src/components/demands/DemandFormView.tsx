"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, Plus, Trash2 } from "lucide-react";
import { useTranslations } from "next-intl";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState, type FormEvent } from "react";

import { AppShell, useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import {
  getApiClient,
  primeCsrfCookie,
  type DemandItem,
  type DemandStatus,
  type EmployerItem,
} from "@/lib/api";

interface PositionDraft {
  trade: string;
  quantity: string;
  salary_amount: string;
  salary_currency: string;
  gender_requirement: "any" | "male" | "female";
  min_age: string;
  max_age: string;
  min_experience_years: string;
  food_provided: boolean;
  accommodation_provided: boolean;
  overtime_provided: boolean;
}

const DEMAND_STATUSES: readonly DemandStatus[] = [
  "draft",
  "open",
  "on_hold",
  "filled",
  "closed",
  "cancelled",
];

function emptyPosition(): PositionDraft {
  return {
    trade: "",
    quantity: "10",
    salary_amount: "1800.0000",
    salary_currency: "SAR",
    gender_requirement: "male",
    min_age: "21",
    max_age: "42",
    min_experience_years: "2",
    food_provided: true,
    accommodation_provided: true,
    overtime_provided: true,
  };
}

function DemandFormContent({ id }: { id?: string }) {
  const me = useMe();
  const t = useTranslations("Demands");
  const tCommon = useTranslations("Common");
  const router = useRouter();
  const queryClient = useQueryClient();

  const canManage = me.capabilities.includes("demands.manage");

  const [employerId, setEmployerId] = useState("");
  const [title, setTitle] = useState("");
  const [destinationCountry, setDestinationCountry] = useState("");
  const [status, setStatus] = useState<DemandStatus>("open");
  const [deadline, setDeadline] = useState("");
  const [notes, setNotes] = useState("");
  const [positions, setPositions] = useState<PositionDraft[]>([emptyPosition()]);
  const [saving, setSaving] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  const { data: employersData } = useQuery({
    queryKey: ["employers-select"],
    enabled: canManage,
    queryFn: async (): Promise<EmployerItem[]> => {
      const result = await getApiClient().GET("/v1/employers", {
        params: { query: { per_page: 100 } as never },
      });
      if (!result.response.ok) {
        return [];
      }
      return (result.data as unknown as { data: EmployerItem[] }).data;
    },
  });

  const { data: existingDemand, isLoading } = useQuery({
    queryKey: ["demand", id],
    enabled: Boolean(id) && canManage,
    queryFn: async (): Promise<DemandItem> => {
      const result = await getApiClient().GET("/v1/demands/{demand}", {
        params: { path: { demand: id as string } },
      });
      if (result.error !== undefined || !result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return (result.data as unknown as { data: DemandItem }).data;
    },
  });

  useEffect(() => {
    if (!existingDemand) {
      return;
    }
    setEmployerId(existingDemand.employer_id);
    setTitle(existingDemand.title);
    setDestinationCountry(existingDemand.destination_country);
    setStatus(existingDemand.status);
    setDeadline(existingDemand.deadline ?? "");
    setNotes(existingDemand.notes ?? "");
    setPositions(
      existingDemand.positions.length > 0
        ? existingDemand.positions.map((pos) => ({
            trade: pos.trade,
            quantity: String(pos.quantity),
            salary_amount: pos.salary_amount,
            salary_currency: pos.salary_currency,
            gender_requirement: pos.gender_requirement,
            min_age: pos.min_age !== null ? String(pos.min_age) : "",
            max_age: pos.max_age !== null ? String(pos.max_age) : "",
            min_experience_years:
              pos.min_experience_years !== null ? String(pos.min_experience_years) : "",
            food_provided: pos.food_provided,
            accommodation_provided: pos.accommodation_provided,
            overtime_provided: pos.overtime_provided,
          }))
        : [emptyPosition()],
    );
  }, [existingDemand]);

  if (!canManage) {
    return <Alert variant="danger">{t("noPermission")}</Alert>;
  }

  if (id && isLoading) {
    return <p className="text-sm text-slate-500">{tCommon("loading")}</p>;
  }

  const updatePosition = (index: number, patch: Partial<PositionDraft>) => {
    setPositions((prev) => prev.map((pos, i) => (i === index ? { ...pos, ...patch } : pos)));
  };

  const handleSubmit = async (event: FormEvent) => {
    event.preventDefault();
    setSaving(true);
    setErrorMsg(null);

    const payload = {
      employer_id: employerId,
      title: title.trim(),
      destination_country: destinationCountry.trim(),
      status,
      deadline: deadline || undefined,
      notes: notes.trim() || undefined,
      positions: positions.map((pos) => ({
        trade: pos.trade.trim(),
        quantity: Math.max(1, Number(pos.quantity) || 1),
        salary_amount: Number(pos.salary_amount) || 0,
        salary_currency: pos.salary_currency.trim().toUpperCase(),
        gender_requirement: pos.gender_requirement,
        min_age: pos.min_age ? Number(pos.min_age) : undefined,
        max_age: pos.max_age ? Number(pos.max_age) : undefined,
        min_experience_years: pos.min_experience_years ? Number(pos.min_experience_years) : undefined,
        food_provided: pos.food_provided,
        accommodation_provided: pos.accommodation_provided,
        overtime_provided: pos.overtime_provided,
      })),
    };

    try {
      await primeCsrfCookie();
      const result = id
        ? await getApiClient().PUT("/v1/demands/{demand}", {
            params: { path: { demand: id } },
            body: payload,
          })
        : await getApiClient().POST("/v1/demands", { body: payload });

      if (!result.response.ok) {
        setErrorMsg(tCommon("error"));
        return;
      }

      const saved = (result.data as unknown as { data: DemandItem }).data;
      await queryClient.invalidateQueries({ queryKey: ["demands"] });
      await queryClient.invalidateQueries({ queryKey: ["demand", saved.id] });
      router.replace(`/demands/${saved.id}`);
    } catch {
      setErrorMsg(tCommon("error"));
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="space-y-5">
      <div>
        <Link
          href={id ? `/demands/${id}` : "/demands"}
          className="mb-1 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-brand"
        >
          <ArrowLeft className="h-3.5 w-3.5" />
          <span>{t("backToList")}</span>
        </Link>
        <h1 className="text-2xl font-semibold text-foreground">
          {id ? t("editDemand") : t("newTitle")}
        </h1>
        {!id && <p className="text-sm text-slate-500">{t("newSubtitle")}</p>}
      </div>

      {errorMsg && <Alert variant="danger">{errorMsg}</Alert>}

      <form onSubmit={handleSubmit} className="space-y-5">
        <Card>
          <CardContent className="grid gap-3 pt-6 sm:grid-cols-2 lg:grid-cols-3">
            <div className="space-y-1">
              <label className="text-xs font-medium text-slate-600">{t("employer")}</label>
              <select
                required
                value={employerId}
                onChange={(e) => setEmployerId(e.target.value)}
                className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
              >
                <option value="">{t("selectOption")}</option>
                {(employersData ?? []).map((emp) => (
                  <option key={emp.id} value={emp.id}>
                    {emp.company_name} ({emp.country})
                  </option>
                ))}
              </select>
            </div>
            <div className="space-y-1 sm:col-span-2">
              <label className="text-xs font-medium text-slate-600">{t("demandTitle")}</label>
              <Input required value={title} onChange={(e) => setTitle(e.target.value)} />
            </div>
            <div className="space-y-1">
              <label className="text-xs font-medium text-slate-600">{t("destinationCountry")}</label>
              <Input
                required
                value={destinationCountry}
                onChange={(e) => setDestinationCountry(e.target.value)}
              />
            </div>
            <div className="space-y-1">
              <label className="text-xs font-medium text-slate-600">{t("status")}</label>
              <select
                value={status}
                onChange={(e) => setStatus(e.target.value as DemandStatus)}
                className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
              >
                {DEMAND_STATUSES.map((s) => (
                  <option key={s} value={s}>
                    {t(`statuses.${s}`)}
                  </option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <label className="text-xs font-medium text-slate-600">{t("deadline")}</label>
              <Input type="date" value={deadline} onChange={(e) => setDeadline(e.target.value)} />
            </div>
            <div className="space-y-1 sm:col-span-2 lg:col-span-3">
              <label className="text-xs font-medium text-slate-600">{t("notes")}</label>
              <Input value={notes} onChange={(e) => setNotes(e.target.value)} />
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="flex flex-row items-center justify-between space-y-0">
            <CardTitle className="text-base">{t("positionsSection")}</CardTitle>
            <Button
              type="button"
              variant="secondary"
              size="sm"
              onClick={() => setPositions((prev) => [...prev, emptyPosition()])}
            >
              <Plus className="h-3.5 w-3.5" />
              <span>{t("addPosition")}</span>
            </Button>
          </CardHeader>
          <CardContent className="space-y-3">
            {positions.map((pos, idx) => (
              <div
                key={idx}
                className="grid gap-3 rounded-lg border border-border bg-slate-50/60 p-4 sm:grid-cols-2 lg:grid-cols-4"
              >
                <div className="space-y-1">
                  <label className="text-xs text-slate-600">{t("trade")}</label>
                  <Input
                    required
                    value={pos.trade}
                    onChange={(e) => updatePosition(idx, { trade: e.target.value })}
                  />
                </div>
                <div className="space-y-1">
                  <label className="text-xs text-slate-600">{t("quantity")}</label>
                  <Input
                    type="number"
                    min={1}
                    required
                    value={pos.quantity}
                    onChange={(e) => updatePosition(idx, { quantity: e.target.value })}
                  />
                </div>
                <div className="space-y-1">
                  <label className="text-xs text-slate-600">{t("salaryAmount")}</label>
                  <Input
                    type="number"
                    step="0.0001"
                    min={0}
                    required
                    value={pos.salary_amount}
                    onChange={(e) => updatePosition(idx, { salary_amount: e.target.value })}
                  />
                </div>
                <div className="space-y-1">
                  <label className="text-xs text-slate-600">{t("salaryCurrency")}</label>
                  <Input
                    maxLength={3}
                    required
                    value={pos.salary_currency}
                    onChange={(e) => updatePosition(idx, { salary_currency: e.target.value.toUpperCase() })}
                  />
                </div>
                <div className="space-y-1">
                  <label className="text-xs text-slate-600">{t("genderRequirement")}</label>
                  <select
                    value={pos.gender_requirement}
                    onChange={(e) =>
                      updatePosition(idx, {
                        gender_requirement: e.target.value as "any" | "male" | "female",
                      })
                    }
                    className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                  >
                    <option value="any">{t("genderAny")}</option>
                    <option value="male">{t("genderMale")}</option>
                    <option value="female">{t("genderFemale")}</option>
                  </select>
                </div>
                <div className="grid grid-cols-2 gap-2">
                  <div className="space-y-1">
                    <label className="text-xs text-slate-600">{t("minAge")}</label>
                    <Input
                      type="number"
                      min={18}
                      max={65}
                      value={pos.min_age}
                      onChange={(e) => updatePosition(idx, { min_age: e.target.value })}
                    />
                  </div>
                  <div className="space-y-1">
                    <label className="text-xs text-slate-600">{t("maxAge")}</label>
                    <Input
                      type="number"
                      min={18}
                      max={70}
                      value={pos.max_age}
                      onChange={(e) => updatePosition(idx, { max_age: e.target.value })}
                    />
                  </div>
                </div>
                <div className="flex flex-wrap items-center gap-3 pt-5 text-xs text-slate-700 lg:col-span-2">
                  <label className="inline-flex items-center gap-1">
                    <input
                      type="checkbox"
                      checked={pos.food_provided}
                      onChange={(e) => updatePosition(idx, { food_provided: e.target.checked })}
                    />
                    <span>{t("foodProvided")}</span>
                  </label>
                  <label className="inline-flex items-center gap-1">
                    <input
                      type="checkbox"
                      checked={pos.accommodation_provided}
                      onChange={(e) =>
                        updatePosition(idx, { accommodation_provided: e.target.checked })
                      }
                    />
                    <span>{t("accommodationProvided")}</span>
                  </label>
                  <label className="inline-flex items-center gap-1">
                    <input
                      type="checkbox"
                      checked={pos.overtime_provided}
                      onChange={(e) => updatePosition(idx, { overtime_provided: e.target.checked })}
                    />
                    <span>{t("overtimeProvided")}</span>
                  </label>
                  {positions.length > 1 && (
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      onClick={() => setPositions((prev) => prev.filter((_, i) => i !== idx))}
                    >
                      <Trash2 className="h-3.5 w-3.5 text-red-600" />
                    </Button>
                  )}
                </div>
              </div>
            ))}
          </CardContent>
        </Card>

        <div className="flex justify-end gap-2">
          <Link href={id ? `/demands/${id}` : "/demands"}>
            <Button type="button" variant="secondary">
              {tCommon("cancel")}
            </Button>
          </Link>
          <Button type="submit" disabled={saving}>
            {tCommon("save")}
          </Button>
        </div>
      </form>
    </div>
  );
}

export function DemandFormView({ id }: { id?: string }) {
  return (
    <AppShell>
      <DemandFormContent id={id} />
    </AppShell>
  );
}
