"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowDown, ArrowLeft, ArrowUp, Plus, Trash2 } from "lucide-react";
import { useTranslations } from "next-intl";
import Link from "next/link";
import { useEffect, useState, type FormEvent } from "react";

import { AppShell, useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import {
  getApiClient,
  primeCsrfCookie,
  type PipelineDefinitionItem,
} from "@/lib/api";

interface StageDraft {
  id?: string;
  name: string;
  code: string;
  is_terminal: boolean;
  is_rejection: boolean;
  color: string;
}

interface TransitionDraft {
  from_stage_code: string;
  to_stage_code: string;
  required_fields_csv: string;
  required_documents_csv: string;
  require_verified_documents: boolean;
  allowed_roles_csv: string;
  requires_note: boolean;
  auto_task_title: string;
  auto_task_role: string;
  auto_task_due_days: string;
}

function PipelineSettingsContent() {
  const me = useMe();
  const t = useTranslations("Pipeline");
  const tCommon = useTranslations("Common");
  const queryClient = useQueryClient();

  const canConfigure = me.capabilities.includes("pipeline.configure");

  const [name, setName] = useState("");
  const [stages, setStages] = useState<StageDraft[]>([]);
  const [transitions, setTransitions] = useState<TransitionDraft[]>([]);
  const [saving, setSaving] = useState(false);
  const [feedback, setFeedback] = useState<{ kind: "success" | "danger"; message: string } | null>(null);

  const { data: pipelines = [], isLoading } = useQuery({
    queryKey: ["pipelines"],
    enabled: canConfigure,
    queryFn: async (): Promise<PipelineDefinitionItem[]> => {
      const result = await getApiClient().GET("/v1/pipelines");
      if (!result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return (result.data as unknown as { data: PipelineDefinitionItem[] }).data;
    },
  });

  const activePipeline = pipelines.find((p) => p.is_default) ?? pipelines[0] ?? null;

  useEffect(() => {
    if (!activePipeline) {
      return;
    }
    setName(activePipeline.name);
    setStages(
      activePipeline.stages.map((s) => ({
        id: s.id,
        name: s.name,
        code: s.code,
        is_terminal: s.is_terminal,
        is_rejection: s.is_rejection,
        color: s.color ?? "slate",
      })),
    );
    setTransitions(
      activePipeline.transitions.map((tr) => ({
        from_stage_code: tr.from_stage_code ?? "",
        to_stage_code: tr.to_stage_code ?? "",
        required_fields_csv: tr.required_fields.join(", "),
        required_documents_csv: tr.required_documents.join(", "),
        require_verified_documents: tr.require_verified_documents,
        allowed_roles_csv: tr.allowed_roles.join(", "),
        requires_note: tr.requires_note,
        auto_task_title: tr.auto_tasks[0]?.title ?? "",
        auto_task_role: tr.auto_tasks[0]?.assigned_role ?? "",
        auto_task_due_days:
          tr.auto_tasks[0]?.due_days !== null && tr.auto_tasks[0]?.due_days !== undefined
            ? String(tr.auto_tasks[0].due_days)
            : "",
      })),
    );
  }, [activePipeline]);

  if (!canConfigure) {
    return <Alert variant="danger">{t("noConfigurePermission")}</Alert>;
  }

  if (isLoading) {
    return <p className="text-sm text-slate-500">{tCommon("loading")}</p>;
  }

  const moveStage = (index: number, delta: -1 | 1) => {
    setStages((prev) => {
      const target = index + delta;
      if (target < 0 || target >= prev.length) {
        return prev;
      }
      const next = [...prev];
      const temp = next[index];
      next[index] = next[target];
      next[target] = temp;
      return next;
    });
  };

  const splitCsv = (val: string): string[] =>
    val
      .split(",")
      .map((s) => s.trim())
      .filter(Boolean);

  const handleSave = async (event: FormEvent) => {
    event.preventDefault();
    if (!activePipeline) {
      return;
    }

    setSaving(true);
    setFeedback(null);

    try {
      await primeCsrfCookie();
      const result = await getApiClient().PUT("/v1/pipelines/{pipeline}", {
        params: { path: { pipeline: activePipeline.id } },
        body: {
          name: name.trim(),
          is_default: activePipeline.is_default,
          is_active: activePipeline.is_active,
          stages: stages.map((s) => ({
            id: s.id,
            name: s.name.trim(),
            code: s.code.trim(),
            is_terminal: s.is_terminal,
            is_rejection: s.is_rejection,
            color: s.color || undefined,
          })),
          transitions: transitions
            .filter((tr) => tr.from_stage_code && tr.to_stage_code)
            .map((tr) => ({
              from_stage_code: tr.from_stage_code,
              to_stage_code: tr.to_stage_code,
              required_fields: splitCsv(tr.required_fields_csv),
              required_documents: splitCsv(tr.required_documents_csv),
              require_verified_documents: tr.require_verified_documents,
              allowed_roles: splitCsv(tr.allowed_roles_csv),
              requires_note: tr.requires_note,
              is_active: true,
              auto_tasks: tr.auto_task_title.trim()
                ? [
                    {
                      title: tr.auto_task_title.trim(),
                      assigned_role: tr.auto_task_role.trim() || undefined,
                      due_days: tr.auto_task_due_days ? Number(tr.auto_task_due_days) : undefined,
                    },
                  ]
                : [],
            })),
        } as never,
      });

      if (!result.response.ok) {
        const msg =
          typeof result.error === "object" &&
          result.error !== null &&
          "message" in result.error &&
          typeof (result.error as { message: unknown }).message === "string"
            ? (result.error as { message: string }).message
            : tCommon("error");
        setFeedback({ kind: "danger", message: msg });
        return;
      }

      setFeedback({ kind: "success", message: t("savedSuccess") });
      await queryClient.invalidateQueries({ queryKey: ["pipelines"] });
    } catch {
      setFeedback({ kind: "danger", message: tCommon("error") });
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="space-y-5">
      <div>
        <Link
          href="/pipeline"
          className="mb-1 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-brand"
        >
          <ArrowLeft className="h-3.5 w-3.5" />
          <span>{t("backToBoard")}</span>
        </Link>
        <h1 className="text-2xl font-semibold text-foreground">{t("settingsTitle")}</h1>
        <p className="text-sm text-slate-500">{t("settingsSubtitle")}</p>
      </div>

      {feedback && (
        <Alert variant={feedback.kind === "success" ? "success" : "danger"}>
          {feedback.message}
        </Alert>
      )}

      <form onSubmit={handleSave} className="space-y-5">
        <Card>
          <CardContent className="pt-6">
            <label className="text-xs font-medium text-slate-600">{t("pipelineName")}</label>
            <Input className="mt-1 max-w-md" required value={name} onChange={(e) => setName(e.target.value)} />
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="flex flex-row items-center justify-between space-y-0">
            <CardTitle className="text-base">{t("stagesSection")}</CardTitle>
            <Button
              type="button"
              variant="secondary"
              size="sm"
              onClick={() =>
                setStages((prev) => [
                  ...prev,
                  {
                    name: "",
                    code: "",
                    is_terminal: false,
                    is_rejection: false,
                    color: "slate",
                  },
                ])
              }
            >
              <Plus className="h-3.5 w-3.5" />
              <span>{t("addStage")}</span>
            </Button>
          </CardHeader>
          <CardContent className="space-y-2">
            {stages.map((stage, idx) => (
              <div
                key={stage.id ?? idx}
                className="flex flex-wrap items-center gap-2 rounded-lg border border-border bg-slate-50/60 p-2.5"
              >
                <Input
                  className="w-44"
                  placeholder={t("stageName")}
                  required
                  value={stage.name}
                  onChange={(e) =>
                    setStages((prev) =>
                      prev.map((s, i) => (i === idx ? { ...s, name: e.target.value } : s)),
                    )
                  }
                />
                <Input
                  className="w-36 font-mono text-xs"
                  placeholder={t("stageCode")}
                  required
                  value={stage.code}
                  onChange={(e) =>
                    setStages((prev) =>
                      prev.map((s, i) => (i === idx ? { ...s, code: e.target.value } : s)),
                    )
                  }
                />
                <select
                  value={stage.color}
                  onChange={(e) =>
                    setStages((prev) =>
                      prev.map((s, i) => (i === idx ? { ...s, color: e.target.value } : s)),
                    )
                  }
                  className="h-10 rounded-lg border border-border bg-card px-2 text-xs"
                >
                  {["slate", "blue", "indigo", "violet", "amber", "cyan", "teal", "sky", "emerald", "rose"].map((c) => (
                    <option key={c} value={c}>
                      {c}
                    </option>
                  ))}
                </select>
                <label className="inline-flex items-center gap-1 text-xs">
                  <input
                    type="checkbox"
                    checked={stage.is_terminal}
                    onChange={(e) =>
                      setStages((prev) =>
                        prev.map((s, i) => (i === idx ? { ...s, is_terminal: e.target.checked } : s)),
                      )
                    }
                  />
                  {t("terminal")}
                </label>
                <label className="inline-flex items-center gap-1 text-xs">
                  <input
                    type="checkbox"
                    checked={stage.is_rejection}
                    onChange={(e) =>
                      setStages((prev) =>
                        prev.map((s, i) => (i === idx ? { ...s, is_rejection: e.target.checked } : s)),
                      )
                    }
                  />
                  {t("rejection")}
                </label>
                <div className="ml-auto flex gap-1">
                  <Button type="button" variant="ghost" size="sm" onClick={() => moveStage(idx, -1)}>
                    <ArrowUp className="h-3.5 w-3.5" />
                  </Button>
                  <Button type="button" variant="ghost" size="sm" onClick={() => moveStage(idx, 1)}>
                    <ArrowDown className="h-3.5 w-3.5" />
                  </Button>
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => setStages((prev) => prev.filter((_, i) => i !== idx))}
                  >
                    <Trash2 className="h-3.5 w-3.5 text-red-600" />
                  </Button>
                </div>
              </div>
            ))}
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="flex flex-row items-center justify-between space-y-0">
            <CardTitle className="text-base">{t("transitionsSection")}</CardTitle>
            <Button
              type="button"
              variant="secondary"
              size="sm"
              onClick={() =>
                setTransitions((prev) => [
                  ...prev,
                  {
                    from_stage_code: stages[0]?.code ?? "",
                    to_stage_code: stages[1]?.code ?? "",
                    required_fields_csv: "",
                    required_documents_csv: "",
                    require_verified_documents: false,
                    allowed_roles_csv: "",
                    requires_note: false,
                    auto_task_title: "",
                    auto_task_role: "",
                    auto_task_due_days: "",
                  },
                ])
              }
            >
              <Plus className="h-3.5 w-3.5" />
              <span>{t("addTransition")}</span>
            </Button>
          </CardHeader>
          <CardContent className="space-y-3">
            {transitions.map((tr, idx) => (
              <div
                key={idx}
                className="grid gap-2 rounded-lg border border-border bg-slate-50/60 p-3 sm:grid-cols-2 lg:grid-cols-4"
              >
                <select
                  value={tr.from_stage_code}
                  onChange={(e) =>
                    setTransitions((prev) =>
                      prev.map((row, i) => (i === idx ? { ...row, from_stage_code: e.target.value } : row)),
                    )
                  }
                  className="h-10 rounded-lg border border-border bg-card px-2 text-xs"
                >
                  {stages.map((s) => (
                    <option key={s.code} value={s.code}>
                      {s.name || s.code}
                    </option>
                  ))}
                </select>
                <select
                  value={tr.to_stage_code}
                  onChange={(e) =>
                    setTransitions((prev) =>
                      prev.map((row, i) => (i === idx ? { ...row, to_stage_code: e.target.value } : row)),
                    )
                  }
                  className="h-10 rounded-lg border border-border bg-card px-2 text-xs"
                >
                  {stages.map((s) => (
                    <option key={s.code} value={s.code}>
                      {s.name || s.code}
                    </option>
                  ))}
                </select>
                <Input
                  placeholder={t("requiredFields")}
                  value={tr.required_fields_csv}
                  onChange={(e) =>
                    setTransitions((prev) =>
                      prev.map((row, i) => (i === idx ? { ...row, required_fields_csv: e.target.value } : row)),
                    )
                  }
                />
                <Input
                  placeholder={t("requiredDocs")}
                  value={tr.required_documents_csv}
                  onChange={(e) =>
                    setTransitions((prev) =>
                      prev.map((row, i) => (i === idx ? { ...row, required_documents_csv: e.target.value } : row)),
                    )
                  }
                />
                <Input
                  placeholder={t("allowedRoles")}
                  value={tr.allowed_roles_csv}
                  onChange={(e) =>
                    setTransitions((prev) =>
                      prev.map((row, i) => (i === idx ? { ...row, allowed_roles_csv: e.target.value } : row)),
                    )
                  }
                />
                <Input
                  placeholder={t("autoTaskTitle")}
                  value={tr.auto_task_title}
                  onChange={(e) =>
                    setTransitions((prev) =>
                      prev.map((row, i) => (i === idx ? { ...row, auto_task_title: e.target.value } : row)),
                    )
                  }
                />
                <div className="flex flex-wrap items-center gap-3 text-xs">
                  <label className="inline-flex items-center gap-1">
                    <input
                      type="checkbox"
                      checked={tr.require_verified_documents}
                      onChange={(e) =>
                        setTransitions((prev) =>
                          prev.map((row, i) =>
                            i === idx ? { ...row, require_verified_documents: e.target.checked } : row,
                          ),
                        )
                      }
                    />
                    {t("requireVerifiedDocs")}
                  </label>
                  <label className="inline-flex items-center gap-1">
                    <input
                      type="checkbox"
                      checked={tr.requires_note}
                      onChange={(e) =>
                        setTransitions((prev) =>
                          prev.map((row, i) => (i === idx ? { ...row, requires_note: e.target.checked } : row)),
                        )
                      }
                    />
                    {t("noteRequired")}
                  </label>
                </div>
                <div className="flex justify-end">
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => setTransitions((prev) => prev.filter((_, i) => i !== idx))}
                  >
                    <Trash2 className="h-3.5 w-3.5 text-red-600" />
                  </Button>
                </div>
              </div>
            ))}
          </CardContent>
        </Card>

        <div className="flex justify-end">
          <Button type="submit" disabled={saving}>
            {tCommon("save")}
          </Button>
        </div>
      </form>
    </div>
  );
}

export function PipelineSettingsView() {
  return (
    <AppShell>
      <PipelineSettingsContent />
    </AppShell>
  );
}
