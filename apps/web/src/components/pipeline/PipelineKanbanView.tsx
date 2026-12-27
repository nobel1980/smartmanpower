"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowRight, CheckCircle2, Circle, Plus, Settings, Trash2, X } from "lucide-react";
import { useTranslations } from "next-intl";
import Link from "next/link";
import { useMemo, useState, type FormEvent } from "react";

import { AppShell, useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import {
  getApiClient,
  primeCsrfCookie,
  type ApplicationItem,
  type CandidateSummaryItem,
  type DemandItem,
  type PipelineDefinitionItem,
} from "@/lib/api";

function extractValidationMessages(body: unknown, fallback: string): string[] {
  if (typeof body !== "object" || body === null) {
    return [fallback];
  }
  const obj = body as { message?: unknown; errors?: unknown };
  const messages: string[] = [];
  if (typeof obj.errors === "object" && obj.errors !== null) {
    for (const val of Object.values(obj.errors as Record<string, unknown>)) {
      if (Array.isArray(val)) {
        for (const item of val) {
          if (typeof item === "string") {
            messages.push(item);
          }
        }
      }
    }
  }
  if (messages.length > 0) {
    return messages;
  }
  if (typeof obj.message === "string" && obj.message.trim() !== "") {
    return [obj.message];
  }
  return [fallback];
}

function stageAccent(color: string | null): string {
  switch (color) {
    case "blue":
      return "border-t-blue-500";
    case "indigo":
      return "border-t-indigo-500";
    case "violet":
      return "border-t-violet-500";
    case "amber":
      return "border-t-amber-500";
    case "cyan":
      return "border-t-cyan-500";
    case "teal":
      return "border-t-teal-500";
    case "sky":
      return "border-t-sky-500";
    case "emerald":
      return "border-t-emerald-500";
    case "rose":
      return "border-t-rose-500";
    default:
      return "border-t-slate-400";
  }
}

function PipelineKanbanContent() {
  const me = useMe();
  const t = useTranslations("Pipeline");
  const tCommon = useTranslations("Common");
  const queryClient = useQueryClient();

  const canView = me.capabilities.includes("pipeline.view");
  const canTransition = me.capabilities.includes("pipeline.transition");
  const canConfigure = me.capabilities.includes("pipeline.configure");

  const [demandFilter, setDemandFilter] = useState("");
  const [search, setSearch] = useState("");
  const [showAddForm, setShowAddForm] = useState(false);
  const [selectedAppId, setSelectedAppId] = useState<string | null>(null);
  const [targetStageId, setTargetStageId] = useState("");
  const [transitionNote, setTransitionNote] = useState("");
  const [feedback, setFeedback] = useState<{ kind: "success" | "danger"; messages: string[] } | null>(null);

  // Add Application form state
  const [candidateId, setCandidateId] = useState("");
  const [demandId, setDemandId] = useState("");
  const [positionId, setPositionId] = useState("");
  const [appNotes, setAppNotes] = useState("");
  const [saving, setSaving] = useState(false);

  const { data: pipelines = [], isLoading: loadingPipelines } = useQuery({
    queryKey: ["pipelines"],
    enabled: canView,
    queryFn: async (): Promise<PipelineDefinitionItem[]> => {
      const result = await getApiClient().GET("/v1/pipelines");
      if (!result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return (result.data as unknown as { data: PipelineDefinitionItem[] }).data;
    },
  });

  const activePipeline = useMemo(
    () => pipelines.find((p) => p.is_default) ?? pipelines[0] ?? null,
    [pipelines],
  );

  const { data: applications = [], isLoading: loadingApps } = useQuery({
    queryKey: ["applications", activePipeline?.id, demandFilter, search],
    enabled: canView && Boolean(activePipeline),
    queryFn: async (): Promise<ApplicationItem[]> => {
      const result = await getApiClient().GET("/v1/applications", {
        params: {
          query: {
            pipeline_definition_id: activePipeline?.id,
            demand_id: demandFilter || undefined,
            search: search.trim() || undefined,
            per_page: 200,
          } as never,
        },
      });
      if (!result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return (result.data as unknown as { data: ApplicationItem[] }).data;
    },
  });

  const { data: selectedApp } = useQuery({
    queryKey: ["application", selectedAppId],
    enabled: Boolean(selectedAppId) && canView,
    queryFn: async (): Promise<ApplicationItem> => {
      const result = await getApiClient().GET("/v1/applications/{application}", {
        params: { path: { application: selectedAppId as string } },
      });
      if (!result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return (result.data as unknown as { data: ApplicationItem }).data;
    },
  });

  const { data: demands = [] } = useQuery({
    queryKey: ["demands-select"],
    enabled: canView && (me.capabilities.includes("demands.view") || canTransition),
    queryFn: async (): Promise<DemandItem[]> => {
      const result = await getApiClient().GET("/v1/demands", {
        params: { query: { per_page: 100 } as never },
      });
      if (!result.response.ok) {
        return [];
      }
      return (result.data as unknown as { data: DemandItem[] }).data;
    },
  });

  const { data: candidates = [] } = useQuery({
    queryKey: ["candidates-select"],
    enabled: showAddForm && canTransition,
    queryFn: async (): Promise<CandidateSummaryItem[]> => {
      const result = await getApiClient().GET("/v1/candidates", {
        params: { query: { per_page: 100 } as never },
      });
      if (!result.response.ok) {
        return [];
      }
      return (result.data as unknown as { data: CandidateSummaryItem[] }).data;
    },
  });

  const selectedDemandObj = useMemo(
    () => demands.find((d) => d.id === demandId) ?? null,
    [demands, demandId],
  );

  const groupedByStage = useMemo(() => {
    const map = new Map<string, ApplicationItem[]>();
    for (const stage of activePipeline?.stages ?? []) {
      map.set(stage.id, []);
    }
    for (const app of applications) {
      const bucket = map.get(app.current_stage_id) ?? [];
      bucket.push(app);
      map.set(app.current_stage_id, bucket);
    }
    return map;
  }, [activePipeline, applications]);

  if (!canView) {
    return <Alert variant="danger">{t("noPermission")}</Alert>;
  }

  const handleCreateApplication = async (event: FormEvent) => {
    event.preventDefault();
    setSaving(true);
    setFeedback(null);

    try {
      await primeCsrfCookie();
      const result = await getApiClient().POST("/v1/applications", {
        body: {
          candidate_id: candidateId,
          demand_id: demandId,
          demand_position_id: positionId,
          pipeline_definition_id: activePipeline?.id,
          notes: appNotes.trim() || undefined,
        },
      });

      if (!result.response.ok) {
        setFeedback({
          kind: "danger",
          messages: extractValidationMessages(result.error, tCommon("error")),
        });
        return;
      }

      setCandidateId("");
      setDemandId("");
      setPositionId("");
      setAppNotes("");
      setShowAddForm(false);
      setFeedback({ kind: "success", messages: [t("createdSuccess")] });
      await queryClient.invalidateQueries({ queryKey: ["applications"] });
    } catch {
      setFeedback({ kind: "danger", messages: [tCommon("error")] });
    } finally {
      setSaving(false);
    }
  };

  const handleMoveStage = async () => {
    if (!selectedApp || !targetStageId) {
      return;
    }

    setFeedback(null);
    await primeCsrfCookie();
    const result = await getApiClient().POST("/v1/applications/{application}/transition", {
      params: { path: { application: selectedApp.id } },
      body: {
        to_stage_id: targetStageId,
        note: transitionNote.trim() || undefined,
      },
    });

    if (!result.response.ok) {
      setFeedback({
        kind: "danger",
        messages: extractValidationMessages(result.error, tCommon("error")),
      });
      return;
    }

    setTransitionNote("");
    setTargetStageId("");
    setFeedback({ kind: "success", messages: [t("movedSuccess")] });
    await queryClient.invalidateQueries({ queryKey: ["applications"] });
    await queryClient.invalidateQueries({ queryKey: ["application", selectedApp.id] });
  };

  const handleToggleTask = async (taskId: string, currentStatus: "open" | "completed" | "cancelled") => {
    if (!selectedApp) {
      return;
    }
    const nextStatus = currentStatus === "completed" ? "open" : "completed";
    await primeCsrfCookie();
    const result = await getApiClient().PATCH("/v1/applications/{application}/tasks/{task}", {
      params: { path: { application: selectedApp.id, task: taskId } },
      body: { status: nextStatus },
    });
    if (result.response.ok) {
      await queryClient.invalidateQueries({ queryKey: ["application", selectedApp.id] });
      await queryClient.invalidateQueries({ queryKey: ["applications"] });
    }
  };

  const handleDeleteApp = async () => {
    if (!selectedApp || !window.confirm(t("confirmDelete"))) {
      return;
    }
    await primeCsrfCookie();
    const result = await getApiClient().DELETE("/v1/applications/{application}", {
      params: { path: { application: selectedApp.id } },
    });
    if (result.response.ok) {
      setSelectedAppId(null);
      await queryClient.invalidateQueries({ queryKey: ["applications"] });
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-foreground">{t("title")}</h1>
          <p className="text-sm text-slate-500">
            {activePipeline ? activePipeline.name : t("subtitle")}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          {canConfigure && (
            <Link href="/pipeline/settings">
              <Button variant="secondary">
                <Settings className="h-4 w-4" />
                <span>{t("configure")}</span>
              </Button>
            </Link>
          )}
          {canTransition && (
            <Button onClick={() => setShowAddForm((v) => !v)}>
              <Plus className="h-4 w-4" />
              <span>{showAddForm ? tCommon("cancel") : t("addApplication")}</span>
            </Button>
          )}
        </div>
      </div>

      {feedback && (
        <Alert variant={feedback.kind === "success" ? "success" : "danger"}>
          <div className="space-y-1">
            {feedback.messages.map((msg, idx) => (
              <p key={idx}>{msg}</p>
            ))}
          </div>
        </Alert>
      )}

      {showAddForm && canTransition && (
        <Card>
          <CardHeader>
            <CardTitle className="text-base">{t("addApplication")}</CardTitle>
          </CardHeader>
          <CardContent>
            <form onSubmit={handleCreateApplication} className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
              <div className="space-y-1">
                <label className="text-xs font-medium text-slate-600">{t("candidate")}</label>
                <select
                  required
                  value={candidateId}
                  onChange={(e) => setCandidateId(e.target.value)}
                  className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                >
                  <option value="">{t("selectOption")}</option>
                  {candidates.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.full_name} ({c.candidate_code})
                    </option>
                  ))}
                </select>
              </div>
              <div className="space-y-1">
                <label className="text-xs font-medium text-slate-600">{t("demand")}</label>
                <select
                  required
                  value={demandId}
                  onChange={(e) => {
                    setDemandId(e.target.value);
                    setPositionId("");
                  }}
                  className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                >
                  <option value="">{t("selectOption")}</option>
                  {demands.map((d) => (
                    <option key={d.id} value={d.id}>
                      {d.title} ({d.demand_code})
                    </option>
                  ))}
                </select>
              </div>
              <div className="space-y-1">
                <label className="text-xs font-medium text-slate-600">{t("position")}</label>
                <select
                  required
                  value={positionId}
                  onChange={(e) => setPositionId(e.target.value)}
                  className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                >
                  <option value="">{t("selectOption")}</option>
                  {(selectedDemandObj?.positions ?? []).map((p) => (
                    <option key={p.id} value={p.id}>
                      {p.trade} ({p.filled_quantity}/{p.quantity})
                    </option>
                  ))}
                </select>
              </div>
              <div className="space-y-1">
                <label className="text-xs font-medium text-slate-600">{t("notes")}</label>
                <Input value={appNotes} onChange={(e) => setAppNotes(e.target.value)} />
              </div>
              <div className="flex justify-end gap-2 sm:col-span-2 lg:col-span-4">
                <Button type="submit" disabled={saving}>
                  {tCommon("save")}
                </Button>
              </div>
            </form>
          </CardContent>
        </Card>
      )}

      <Card>
        <CardContent className="flex flex-wrap gap-3 pt-6">
          <Input
            className="max-w-sm"
            placeholder={t("searchPlaceholder")}
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
          {demands.length > 0 && (
            <select
              value={demandFilter}
              onChange={(e) => setDemandFilter(e.target.value)}
              className="h-10 rounded-lg border border-border bg-card px-3 text-sm"
            >
              <option value="">{t("allDemands")}</option>
              {demands.map((d) => (
                <option key={d.id} value={d.id}>
                  {d.title}
                </option>
              ))}
            </select>
          )}
        </CardContent>
      </Card>

      {loadingPipelines || loadingApps ? (
        <p className="text-sm text-slate-500">{tCommon("loading")}</p>
      ) : !activePipeline ? (
        <Alert variant="danger">{tCommon("error")}</Alert>
      ) : (
        <div className="flex gap-3 overflow-x-auto pb-4">
          {activePipeline.stages.map((stage) => {
            const stageApps = groupedByStage.get(stage.id) ?? [];
            return (
              <div
                key={stage.id}
                className={`flex w-72 shrink-0 flex-col rounded-xl border border-border border-t-4 bg-slate-50/70 ${stageAccent(stage.color)}`}
              >
                <div className="flex items-center justify-between border-b border-border px-3 py-2.5">
                  <span className="truncate text-sm font-semibold text-foreground">{stage.name}</span>
                  <Badge variant={stage.is_rejection ? "danger" : stage.is_terminal ? "success" : "neutral"}>
                    {stageApps.length}
                  </Badge>
                </div>
                <div className="flex-1 space-y-2 p-2.5">
                  {stageApps.length === 0 ? (
                    <p className="py-4 text-center text-xs text-slate-400">{t("emptyStage")}</p>
                  ) : (
                    stageApps.map((app) => (
                      <button
                        key={app.id}
                        type="button"
                        onClick={() => {
                          setSelectedAppId(app.id);
                          setTargetStageId("");
                          setTransitionNote("");
                          setFeedback(null);
                        }}
                        className={`w-full rounded-lg border bg-card p-3 text-left shadow-sm transition hover:border-brand ${
                          selectedAppId === app.id ? "border-brand ring-1 ring-brand" : "border-border"
                        }`}
                      >
                        <p className="truncate text-sm font-medium text-foreground">
                          {app.candidate?.full_name ?? "—"}
                        </p>
                        <p className="font-mono text-[11px] text-slate-500">
                          {app.application_code} · {app.position?.trade ?? "—"}
                        </p>
                        <p className="mt-1 truncate text-xs text-slate-500">
                          {app.demand?.title ?? "—"}
                        </p>
                        {app.open_tasks_count > 0 && (
                          <div className="mt-2">
                            <Badge variant="brand">
                              {t("openTasks", { count: app.open_tasks_count })}
                            </Badge>
                          </div>
                        )}
                      </button>
                    ))
                  )}
                </div>
              </div>
            );
          })}
        </div>
      )}

      {selectedApp && (
        <Card>
          <CardHeader className="flex flex-row items-center justify-between space-y-0">
            <div>
              <CardTitle className="text-base">
                {selectedApp.candidate?.full_name} · {selectedApp.current_stage?.name}
              </CardTitle>
              <p className="font-mono text-xs text-slate-500">
                {selectedApp.application_code} · {selectedApp.demand?.demand_code} ·{" "}
                {selectedApp.position?.trade}
              </p>
            </div>
            <div className="flex items-center gap-2">
              {canConfigure && (
                <Button variant="ghost" size="sm" onClick={handleDeleteApp}>
                  <Trash2 className="h-4 w-4 text-red-600" />
                </Button>
              )}
              <Button variant="ghost" size="icon" onClick={() => setSelectedAppId(null)} aria-label={t("close")}>
                <X className="h-4 w-4" />
              </Button>
            </div>
          </CardHeader>
          <CardContent className="grid gap-5 lg:grid-cols-2">
            <div className="space-y-4">
              {canTransition && (
                <div className="space-y-2 rounded-lg border border-border p-3">
                  <p className="text-xs font-semibold uppercase text-slate-500">{t("moveToStage")}</p>
                  {selectedApp.available_transitions.length === 0 ? (
                    <p className="text-xs text-slate-500">{t("noTransitions")}</p>
                  ) : (
                    <div className="space-y-2">
                      <select
                        value={targetStageId}
                        onChange={(e) => setTargetStageId(e.target.value)}
                        className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                      >
                        <option value="">{t("selectOption")}</option>
                        {selectedApp.available_transitions.map((tr) => (
                          <option key={tr.id} value={tr.to_stage_id}>
                            {tr.to_stage_name}
                            {tr.requires_note ? ` (${t("noteRequired")})` : ""}
                          </option>
                        ))}
                      </select>
                      <Input
                        placeholder={t("transitionNote")}
                        value={transitionNote}
                        onChange={(e) => setTransitionNote(e.target.value)}
                      />
                      <Button size="sm" disabled={!targetStageId} onClick={handleMoveStage}>
                        <ArrowRight className="h-3.5 w-3.5" />
                        <span>{t("moveButton")}</span>
                      </Button>
                    </div>
                  )}
                </div>
              )}

              <div className="space-y-2">
                <p className="text-xs font-semibold uppercase text-slate-500">{t("tasksSection")}</p>
                {!selectedApp.tasks || selectedApp.tasks.length === 0 ? (
                  <p className="text-xs text-slate-500">{t("noTasks")}</p>
                ) : (
                  <div className="space-y-1.5">
                    {selectedApp.tasks.map((task) => (
                      <div
                        key={task.id}
                        className="flex items-center justify-between gap-2 rounded-lg border border-border p-2.5 text-sm"
                      >
                        <div className="flex min-w-0 items-center gap-2">
                          {task.status === "completed" ? (
                            <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-600" />
                          ) : (
                            <Circle className="h-4 w-4 shrink-0 text-slate-400" />
                          )}
                          <span
                            className={`truncate ${task.status === "completed" ? "line-through text-slate-400" : ""}`}
                          >
                            {task.title}
                          </span>
                        </div>
                        {canTransition && (
                          <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => handleToggleTask(task.id, task.status)}
                          >
                            {task.status === "completed" ? t("reopenTask") : t("markDone")}
                          </Button>
                        )}
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </div>

            <div className="space-y-2">
              <p className="text-xs font-semibold uppercase text-slate-500">{t("historySection")}</p>
              <div className="space-y-2">
                {(selectedApp.stage_history ?? []).map((entry) => (
                  <div key={entry.id} className="rounded-lg border border-border p-2.5 text-xs">
                    <p className="font-medium text-foreground">
                      {entry.from_stage_name ?? t("initialIntake")} → {entry.to_stage_name}
                    </p>
                    {entry.note && <p className="mt-1 text-slate-600">{entry.note}</p>}
                    <p className="mt-1 text-slate-400">
                      {entry.moved_by_name ?? "—"} · {new Date(entry.moved_at).toLocaleString()}
                    </p>
                  </div>
                ))}
              </div>
            </div>
          </CardContent>
        </Card>
      )}
    </div>
  );
}

export function PipelineKanbanView() {
  return (
    <AppShell>
      <PipelineKanbanContent />
    </AppShell>
  );
}
