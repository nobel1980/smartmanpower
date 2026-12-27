"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Download, Eye, EyeOff, FileUp, Plus, ShieldAlert, Trash2, X } from "lucide-react";
import { useTranslations } from "next-intl";
import { useState, type ChangeEvent, type FormEvent } from "react";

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
  type AutoTransitionResult,
  type PipelineDefinitionItem,
  type PresignUploadPayload,
  type ProcessingTaskDetailItem,
  type ProcessingTaskItem,
  type ProcessingTransitionRuleItem,
} from "@/lib/api";

const TASK_TYPES = [
  "passport",
  "gamca_medical",
  "visa_application",
  "training",
  "fingerprint",
  "bmet_clearance",
  "manpower_card",
  "flight_ticket",
] as const;

const TASK_STATUSES = [
  "pending",
  "in_progress",
  "submitted",
  "passed",
  "approved",
  "issued",
  "failed",
  "rejected",
  "cancelled",
] as const;

const ALLOWED_MIME_TYPES = [
  "application/pdf",
  "image/jpeg",
  "image/png",
  "image/webp",
] as const;

type AllowedMimeType = (typeof ALLOWED_MIME_TYPES)[number];

function isAllowedMimeType(mime: string): mime is AllowedMimeType {
  return (ALLOWED_MIME_TYPES as readonly string[]).includes(mime);
}

function statusVariant(status: string): "success" | "danger" | "brand" | "neutral" {
  if (status === "passed" || status === "approved" || status === "issued") {
    return "success";
  }
  if (status === "failed" || status === "rejected" || status === "cancelled") {
    return "danger";
  }
  if (status === "in_progress" || status === "submitted") {
    return "brand";
  }
  return "neutral";
}

function ProcessingWorkspaceContent() {
  const me = useMe();
  const t = useTranslations("Processing");
  const tDocs = useTranslations("Documents");
  const tCommon = useTranslations("Common");
  const queryClient = useQueryClient();

  const canView = me.capabilities.includes("processing.view");
  const canManage = me.capabilities.includes("processing.manage");

  const [tab, setTab] = useState<"tasks" | "rules">("tasks");
  const [typeFilter, setTypeFilter] = useState("");
  const [statusFilter, setStatusFilter] = useState("");
  const [search, setSearch] = useState("");

  const [showForm, setShowForm] = useState(false);
  const [editingTaskId, setEditingTaskId] = useState<string | null>(null);
  const [selectedTaskId, setSelectedTaskId] = useState<string | null>(null);
  const [revealPii, setRevealPii] = useState(false);
  const [attachmentLabel, setAttachmentLabel] = useState("");
  const [uploading, setUploading] = useState(false);
  const [saving, setSaving] = useState(false);
  const [feedback, setFeedback] = useState<{ kind: "success" | "danger"; message: string } | null>(null);

  // Task form fields
  const [applicationId, setApplicationId] = useState("");
  const [taskType, setTaskType] = useState<string>("gamca_medical");
  const [status, setStatus] = useState<string>("pending");
  const [title, setTitle] = useState("");
  const [scheduledAt, setScheduledAt] = useState("");
  const [submittedAt, setSubmittedAt] = useState("");
  const [expiresAt, setExpiresAt] = useState("");
  const [referenceNo, setReferenceNo] = useState("");
  const [medicalResult, setMedicalResult] = useState("");
  const [notes, setNotes] = useState("");

  // Rules editor state
  const [ruleDrafts, setRuleDrafts] = useState<
    Array<{ task_type: string; trigger_status: string; target_stage_id: string; is_active: boolean }>
  >([]);

  const { data: tasks = [], isLoading } = useQuery({
    queryKey: ["processing-tasks", typeFilter, statusFilter, search],
    enabled: canView && tab === "tasks",
    queryFn: async (): Promise<ProcessingTaskItem[]> => {
      const result = await getApiClient().GET("/v1/processing/tasks", {
        params: {
          query: {
            task_type: typeFilter || undefined,
            status: statusFilter || undefined,
            search: search.trim() || undefined,
            per_page: 50,
          } as never,
        },
      });
      if (!result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return (result.data as unknown as { data: ProcessingTaskItem[] }).data;
    },
  });

  const { data: selectedTask } = useQuery({
    queryKey: ["processing-task", selectedTaskId],
    enabled: canView && Boolean(selectedTaskId),
    queryFn: async (): Promise<ProcessingTaskDetailItem> => {
      const result = await getApiClient().GET("/v1/processing/tasks/{task}", {
        params: { path: { task: selectedTaskId as string } },
      });
      if (!result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return (result.data as unknown as { data: ProcessingTaskDetailItem }).data;
    },
  });

  const { data: applications = [] } = useQuery({
    queryKey: ["applications-select"],
    enabled: canManage && showForm && !editingTaskId,
    queryFn: async (): Promise<ApplicationItem[]> => {
      const result = await getApiClient().GET("/v1/applications", {
        params: { query: { per_page: 100 } as never },
      });
      if (!result.response.ok) {
        return [];
      }
      return (result.data as unknown as { data: ApplicationItem[] }).data;
    },
  });

  const { data: pipelines = [] } = useQuery({
    queryKey: ["pipelines"],
    enabled: canView && tab === "rules",
    queryFn: async (): Promise<PipelineDefinitionItem[]> => {
      const result = await getApiClient().GET("/v1/pipelines");
      if (!result.response.ok) {
        return [];
      }
      return (result.data as unknown as { data: PipelineDefinitionItem[] }).data;
    },
  });

  const defaultPipeline = pipelines.find((p) => p.is_default) ?? pipelines[0] ?? null;

  const { data: rules = [], isLoading: loadingRules } = useQuery({
    queryKey: ["processing-rules", defaultPipeline?.id],
    enabled: canView && tab === "rules" && Boolean(defaultPipeline),
    queryFn: async (): Promise<ProcessingTransitionRuleItem[]> => {
      const result = await getApiClient().GET("/v1/processing/transition-rules", {
        params: {
          query: { pipeline_definition_id: defaultPipeline?.id } as never,
        },
      });
      if (!result.response.ok) {
        return [];
      }
      const loaded = (result.data as unknown as { data: ProcessingTransitionRuleItem[] }).data;
      setRuleDrafts(
        loaded.map((r) => ({
          task_type: r.task_type,
          trigger_status: r.trigger_status,
          target_stage_id: r.target_stage_id,
          is_active: r.is_active,
        })),
      );
      return loaded;
    },
  });

  if (!canView) {
    return <Alert variant="danger">{t("noPermission")}</Alert>;
  }

  const resetForm = () => {
    setEditingTaskId(null);
    setApplicationId("");
    setTaskType("gamca_medical");
    setStatus("pending");
    setTitle("");
    setScheduledAt("");
    setSubmittedAt("");
    setExpiresAt("");
    setReferenceNo("");
    setMedicalResult("");
    setNotes("");
    setShowForm(false);
  };

  const openEdit = (task: ProcessingTaskDetailItem) => {
    setEditingTaskId(task.id);
    setApplicationId(task.application_id);
    setTaskType(task.task_type);
    setStatus(task.status);
    setTitle(task.title ?? "");
    setScheduledAt(task.scheduled_at ?? "");
    setSubmittedAt(task.submitted_at ?? "");
    setExpiresAt(task.expires_at ?? "");
    setReferenceNo(task.reference_no ?? "");
    setMedicalResult(task.medical_result ?? "");
    setNotes(task.notes ?? "");
    setShowForm(true);
    setFeedback(null);
  };

  const handleSaveTask = async (event: FormEvent) => {
    event.preventDefault();
    setSaving(true);
    setFeedback(null);

    try {
      await primeCsrfCookie();
      const body = {
        application_id: editingTaskId ? undefined : applicationId,
        task_type: taskType,
        status,
        title: title.trim() || undefined,
        scheduled_at: scheduledAt || undefined,
        submitted_at: submittedAt || undefined,
        expires_at: expiresAt || undefined,
        reference_no: referenceNo.trim() || undefined,
        medical_result: medicalResult.trim() || undefined,
        notes: notes.trim() || undefined,
      };

      const result = editingTaskId
        ? await getApiClient().PUT("/v1/processing/tasks/{task}", {
            params: { path: { task: editingTaskId } },
            body: body as never,
          })
        : await getApiClient().POST("/v1/processing/tasks", {
            body: body as never,
          });

      if (!result.response.ok) {
        setFeedback({ kind: "danger", message: tCommon("error") });
        return;
      }

      const payload = result.data as unknown as {
        data: ProcessingTaskDetailItem;
        auto_transition: AutoTransitionResult;
      };

      let msg = editingTaskId ? t("updatedSuccess") : t("createdSuccess");
      if (payload.auto_transition.fired && payload.auto_transition.to_stage_code) {
        msg = `${msg} ${t("autoTransitionFired", { stage: payload.auto_transition.to_stage_code })}`;
      } else if (payload.auto_transition.reason) {
        msg = `${msg} ${t("autoTransitionSkipped", { reason: payload.auto_transition.reason })}`;
      }

      setFeedback({ kind: "success", message: msg });
      setSelectedTaskId(payload.data.id);
      resetForm();
      await queryClient.invalidateQueries({ queryKey: ["processing-tasks"] });
      await queryClient.invalidateQueries({ queryKey: ["processing-task", payload.data.id] });
    } catch {
      setFeedback({ kind: "danger", message: tCommon("error") });
    } finally {
      setSaving(false);
    }
  };

  const handleDeleteTask = async (id: string) => {
    if (!window.confirm(t("confirmDelete"))) {
      return;
    }
    await primeCsrfCookie();
    const res = await getApiClient().DELETE("/v1/processing/tasks/{task}", {
      params: { path: { task: id } },
    });
    if (res.response.ok) {
      if (selectedTaskId === id) {
        setSelectedTaskId(null);
      }
      await queryClient.invalidateQueries({ queryKey: ["processing-tasks"] });
    }
  };

  const handleUploadAttachment = async (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file || !selectedTask || !isAllowedMimeType(file.type)) {
      if (file) {
        setFeedback({ kind: "danger", message: t("attachmentUploadFailed") });
      }
      return;
    }

    setUploading(true);
    setFeedback(null);

    try {
      await primeCsrfCookie();
      const presign = await getApiClient().POST("/v1/processing/tasks/{task}/attachments/presign", {
        params: { path: { task: selectedTask.id } },
        body: {
          label: attachmentLabel.trim() || undefined,
          original_name: file.name,
          mime_type: file.type,
          size_bytes: file.size,
        },
      });
      if (!presign.response.ok) {
        setFeedback({ kind: "danger", message: t("attachmentUploadFailed") });
        return;
      }

      const payload = presign.data as unknown as {
        data: { id: string };
        upload: PresignUploadPayload;
      };
      const putRes = await fetch(payload.upload.url, {
        method: "PUT",
        headers: payload.upload.headers,
        body: file,
      });
      if (!putRes.ok) {
        setFeedback({ kind: "danger", message: t("attachmentUploadFailed") });
        return;
      }

      await primeCsrfCookie();
      const finalizeRes = await getApiClient().POST(
        "/v1/processing/tasks/{task}/attachments/{attachment}/finalize",
        {
          params: { path: { task: selectedTask.id, attachment: payload.data.id } },
        },
      );
      if (!finalizeRes.response.ok) {
        setFeedback({ kind: "danger", message: t("attachmentUploadFailed") });
        return;
      }

      setAttachmentLabel("");
      setFeedback({ kind: "success", message: t("attachmentUploadSuccess") });
      await queryClient.invalidateQueries({ queryKey: ["processing-task", selectedTask.id] });
    } catch {
      setFeedback({ kind: "danger", message: t("attachmentUploadFailed") });
    } finally {
      setUploading(false);
    }
  };

  const handleDownloadAttachment = async (attachmentId: string, filename: string) => {
    if (!selectedTask) {
      return;
    }
    const res = await getApiClient().GET(
      "/v1/processing/tasks/{task}/attachments/{attachment}/download",
      {
        params: { path: { task: selectedTask.id, attachment: attachmentId } },
        parseAs: "blob",
      },
    );
    if (!res.response.ok || !(res.data instanceof Blob)) {
      setFeedback({ kind: "danger", message: tCommon("error") });
      return;
    }
    const url = URL.createObjectURL(res.data);
    const anchor = document.createElement("a");
    anchor.href = url;
    anchor.download = filename;
    document.body.appendChild(anchor);
    anchor.click();
    anchor.remove();
    URL.revokeObjectURL(url);
  };

  const handleSaveRules = async () => {
    if (!defaultPipeline) {
      return;
    }
    setSaving(true);
    setFeedback(null);
    await primeCsrfCookie();
    const res = await getApiClient().PUT("/v1/processing/transition-rules", {
      body: {
        pipeline_definition_id: defaultPipeline.id,
        rules: ruleDrafts,
      } as never,
    });
    setSaving(false);
    if (res.response.ok) {
      setFeedback({ kind: "success", message: t("rulesSaved") });
      await queryClient.invalidateQueries({ queryKey: ["processing-rules", defaultPipeline.id] });
    } else {
      setFeedback({ kind: "danger", message: tCommon("error") });
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-foreground">{t("title")}</h1>
          <p className="text-sm text-slate-500">{t("subtitle")}</p>
        </div>
        {canManage && tab === "tasks" && (
          <Button
            onClick={() => {
              if (showForm) {
                resetForm();
              } else {
                setShowForm(true);
              }
            }}
          >
            <Plus className="h-4 w-4" />
            <span>{showForm ? tCommon("cancel") : t("addTask")}</span>
          </Button>
        )}
      </div>

      <div className="flex gap-2 border-b border-border pb-3">
        <Button size="sm" variant={tab === "tasks" ? "primary" : "secondary"} onClick={() => setTab("tasks")}>
          {t("tabs.tasks")}
        </Button>
        <Button size="sm" variant={tab === "rules" ? "primary" : "secondary"} onClick={() => setTab("rules")}>
          {t("tabs.rules")}
        </Button>
      </div>

      {feedback && (
        <Alert variant={feedback.kind === "success" ? "success" : "danger"}>{feedback.message}</Alert>
      )}

      {tab === "tasks" && (
        <>
          {showForm && canManage && (
            <Card>
              <CardHeader>
                <CardTitle className="text-base">{editingTaskId ? t("editTask") : t("addTask")}</CardTitle>
              </CardHeader>
              <CardContent>
                <form onSubmit={handleSaveTask} className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                  {!editingTaskId && (
                    <div className="space-y-1">
                      <label className="text-xs font-medium text-slate-600">{t("application")}</label>
                      <select
                        required
                        value={applicationId}
                        onChange={(e) => setApplicationId(e.target.value)}
                        className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                      >
                        <option value="">{t("selectOption")}</option>
                        {applications.map((app) => (
                          <option key={app.id} value={app.id}>
                            {app.application_code} · {app.candidate?.full_name}
                          </option>
                        ))}
                      </select>
                    </div>
                  )}
                  <div className="space-y-1">
                    <label className="text-xs font-medium text-slate-600">{t("taskType")}</label>
                    <select
                      value={taskType}
                      onChange={(e) => setTaskType(e.target.value)}
                      className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                    >
                      {TASK_TYPES.map((tt) => (
                        <option key={tt} value={tt}>
                          {t(`types.${tt}`)}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div className="space-y-1">
                    <label className="text-xs font-medium text-slate-600">{t("status")}</label>
                    <select
                      value={status}
                      onChange={(e) => setStatus(e.target.value)}
                      className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                    >
                      {TASK_STATUSES.map((st) => (
                        <option key={st} value={st}>
                          {t(`statuses.${st}`)}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div className="space-y-1">
                    <label className="text-xs font-medium text-slate-600">{t("taskTitle")}</label>
                    <Input value={title} onChange={(e) => setTitle(e.target.value)} />
                  </div>
                  <div className="space-y-1">
                    <label className="text-xs font-medium text-slate-600">{t("scheduledAt")}</label>
                    <Input type="date" value={scheduledAt} onChange={(e) => setScheduledAt(e.target.value)} />
                  </div>
                  <div className="space-y-1">
                    <label className="text-xs font-medium text-slate-600">{t("expiresAt")}</label>
                    <Input type="date" value={expiresAt} onChange={(e) => setExpiresAt(e.target.value)} />
                  </div>
                  <div className="space-y-1">
                    <label className="text-xs font-medium text-slate-600">{t("referenceNo")}</label>
                    <Input value={referenceNo} onChange={(e) => setReferenceNo(e.target.value)} />
                  </div>
                  {taskType === "gamca_medical" && (
                    <div className="space-y-1">
                      <label className="text-xs font-medium text-slate-600">{t("medicalResult")}</label>
                      <Input value={medicalResult} onChange={(e) => setMedicalResult(e.target.value)} />
                    </div>
                  )}
                  <div className="space-y-1 sm:col-span-2 lg:col-span-3">
                    <label className="text-xs font-medium text-slate-600">{t("notes")}</label>
                    <Input value={notes} onChange={(e) => setNotes(e.target.value)} />
                  </div>
                  <div className="flex justify-end gap-2 sm:col-span-2 lg:col-span-3">
                    <Button type="button" variant="secondary" onClick={resetForm}>
                      {tCommon("cancel")}
                    </Button>
                    <Button type="submit" disabled={saving}>
                      {t("save")}
                    </Button>
                  </div>
                </form>
              </CardContent>
            </Card>
          )}

          <Card>
            <CardContent className="flex flex-wrap gap-3 pt-6">
              <Input
                className="max-w-xs"
                placeholder={t("searchPlaceholder")}
                value={search}
                onChange={(e) => setSearch(e.target.value)}
              />
              <select
                value={typeFilter}
                onChange={(e) => setTypeFilter(e.target.value)}
                className="h-10 rounded-lg border border-border bg-card px-3 text-sm"
              >
                <option value="">{t("allTypes")}</option>
                {TASK_TYPES.map((tt) => (
                  <option key={tt} value={tt}>
                    {t(`types.${tt}`)}
                  </option>
                ))}
              </select>
              <select
                value={statusFilter}
                onChange={(e) => setStatusFilter(e.target.value)}
                className="h-10 rounded-lg border border-border bg-card px-3 text-sm"
              >
                <option value="">{t("allStatuses")}</option>
                {TASK_STATUSES.map((st) => (
                  <option key={st} value={st}>
                    {t(`statuses.${st}`)}
                  </option>
                ))}
              </select>
            </CardContent>
          </Card>

          <Card>
            <CardContent className="pt-6">
              {isLoading ? (
                <p className="text-sm text-slate-500">{tCommon("loading")}</p>
              ) : tasks.length === 0 ? (
                <p className="text-sm text-slate-500">{t("empty")}</p>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <thead>
                      <tr className="border-b border-border text-xs uppercase text-slate-500">
                        <th className="py-2 pr-4">{t("taskTitle")}</th>
                        <th className="py-2 pr-4">{t("taskType")}</th>
                        <th className="py-2 pr-4">{t("application")}</th>
                        <th className="py-2 pr-4">{t("status")}</th>
                        <th className="py-2 pr-4">{t("scheduledAt")}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {tasks.map((task) => (
                        <tr
                          key={task.id}
                          onClick={() => {
                            setSelectedTaskId(task.id);
                            setRevealPii(false);
                          }}
                          className="cursor-pointer border-b border-border/60 last:border-0 hover:bg-slate-50"
                        >
                          <td className="py-3 pr-4">
                            <p className="font-medium text-foreground">{task.title}</p>
                            <p className="font-mono text-xs text-slate-500">
                              {task.task_code}
                              {task.reference_no_last4 ? ` · ••••${task.reference_no_last4}` : ""}
                            </p>
                          </td>
                          <td className="py-3 pr-4">{t(`types.${task.task_type}` as never)}</td>
                          <td className="py-3 pr-4 text-xs">
                            <p className="font-medium text-foreground">
                              {task.application?.candidate?.full_name ?? "—"}
                            </p>
                            <p className="text-slate-500">
                              {task.application?.application_code} · {task.application?.current_stage?.name}
                            </p>
                          </td>
                          <td className="py-3 pr-4">
                            <Badge variant={statusVariant(task.status)}>
                              {t(`statuses.${task.status}` as never)}
                            </Badge>
                          </td>
                          <td className="py-3 pr-4 font-mono text-xs">{task.scheduled_at ?? "—"}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </CardContent>
          </Card>

          {selectedTask && (
            <Card>
              <CardHeader className="flex flex-row items-center justify-between space-y-0">
                <div>
                  <CardTitle className="text-base">{selectedTask.title}</CardTitle>
                  <p className="font-mono text-xs text-slate-500">
                    {selectedTask.task_code} · {t(`types.${selectedTask.task_type}` as never)}
                  </p>
                </div>
                <div className="flex gap-2">
                  {canManage && (
                    <>
                      <Button variant="secondary" size="sm" onClick={() => openEdit(selectedTask)}>
                        {t("editTask")}
                      </Button>
                      <Button variant="ghost" size="sm" onClick={() => handleDeleteTask(selectedTask.id)}>
                        <Trash2 className="h-4 w-4 text-red-600" />
                      </Button>
                    </>
                  )}
                  <Button variant="ghost" size="icon" onClick={() => setSelectedTaskId(null)}>
                    <X className="h-4 w-4" />
                  </Button>
                </div>
              </CardHeader>
              <CardContent className="grid gap-4 lg:grid-cols-2">
                <div className="space-y-3 text-sm">
                  <div className="flex items-center justify-between">
                    <span className="text-slate-500">{t("status")}</span>
                    <Badge variant={statusVariant(selectedTask.status)}>
                      {t(`statuses.${selectedTask.status}` as never)}
                    </Badge>
                  </div>
                  <div className="flex items-center justify-between rounded-lg border border-border p-3">
                    <div className="space-y-1">
                      <p className="text-xs text-slate-500">{t("referenceNo")}</p>
                      <p className="font-mono">
                        {revealPii
                          ? (selectedTask.reference_no ?? "—")
                          : selectedTask.reference_no_last4
                            ? `••••${selectedTask.reference_no_last4}`
                            : "—"}
                      </p>
                      {selectedTask.task_type === "gamca_medical" && (
                        <>
                          <p className="mt-2 text-xs text-slate-500">{t("medicalResult")}</p>
                          <p>{revealPii ? (selectedTask.medical_result ?? "—") : "••••••"}</p>
                        </>
                      )}
                    </div>
                    <Button variant="secondary" size="sm" onClick={() => setRevealPii((v) => !v)}>
                      {revealPii ? <EyeOff className="h-3.5 w-3.5" /> : <Eye className="h-3.5 w-3.5" />}
                      <span>{revealPii ? t("hide") : t("reveal")}</span>
                    </Button>
                  </div>
                </div>

                <div className="space-y-3">
                  <p className="text-xs font-semibold uppercase text-slate-500">{t("attachmentsSection")}</p>
                  {canManage && (
                    <div className="flex flex-wrap items-center gap-2">
                      <Input
                        className="max-w-[200px]"
                        placeholder={t("attachmentLabel")}
                        value={attachmentLabel}
                        onChange={(e) => setAttachmentLabel(e.target.value)}
                      />
                      <label className="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-xs font-medium hover:bg-slate-50">
                        <FileUp className="h-3.5 w-3.5" />
                        <span>{uploading ? tDocs("uploading") : t("uploadAttachment")}</span>
                        <input
                          type="file"
                          className="hidden"
                          disabled={uploading}
                          accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                          onChange={handleUploadAttachment}
                        />
                      </label>
                    </div>
                  )}
                  {(selectedTask.attachments ?? []).length === 0 ? (
                    <p className="text-xs text-slate-500">{t("noAttachments")}</p>
                  ) : (
                    <div className="space-y-2">
                      {(selectedTask.attachments ?? []).map((att) => (
                        <div key={att.id} className="flex items-center justify-between gap-2 rounded-lg border border-border p-2.5 text-xs">
                          <div>
                            <p className="font-medium text-foreground">
                              {att.label ?? att.file?.original_name ?? "—"}
                            </p>
                            {att.file?.scan_status === "infected" ? (
                              <Badge variant="danger" className="mt-1 gap-1">
                                <ShieldAlert className="h-3 w-3" />
                                {tDocs("scanInfected")}
                              </Badge>
                            ) : att.file?.scan_status === "clean" ? (
                              <Badge variant="success" className="mt-1">{tDocs("scanClean")}</Badge>
                            ) : (
                              <Badge variant="neutral" className="mt-1">{tDocs("scanPending")}</Badge>
                            )}
                          </div>
                          <Button
                            variant="secondary"
                            size="sm"
                            disabled={!att.can_download}
                            onClick={() => handleDownloadAttachment(att.id, att.file?.original_name ?? "attachment")}
                          >
                            <Download className="h-3.5 w-3.5" />
                            <span>{t("downloadAttachment")}</span>
                          </Button>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              </CardContent>
            </Card>
          )}
        </>
      )}

      {tab === "rules" && (
        <Card>
          <CardHeader className="flex flex-row items-center justify-between space-y-0">
            <div>
              <CardTitle className="text-base">{t("tabs.rules")}</CardTitle>
              <p className="text-xs text-slate-500">{t("rulesSubtitle")}</p>
            </div>
            {canManage && defaultPipeline && (
              <Button
                variant="secondary"
                size="sm"
                onClick={() =>
                  setRuleDrafts((prev) => [
                    ...prev,
                    {
                      task_type: "gamca_medical",
                      trigger_status: "passed",
                      target_stage_id: defaultPipeline.stages[0]?.id ?? "",
                      is_active: true,
                    },
                  ])
                }
              >
                <Plus className="h-3.5 w-3.5" />
                <span>{t("addRule")}</span>
              </Button>
            )}
          </CardHeader>
          <CardContent className="space-y-3">
            {loadingRules ? (
              <p className="text-sm text-slate-500">{tCommon("loading")}</p>
            ) : (
              ruleDrafts.map((rule, idx) => (
                <div key={`${idx}-${rules.length}`} className="flex flex-wrap items-center gap-2 rounded-lg border border-border bg-slate-50/60 p-3">
                  <select
                    disabled={!canManage}
                    value={rule.task_type}
                    onChange={(e) =>
                      setRuleDrafts((prev) => prev.map((r, i) => (i === idx ? { ...r, task_type: e.target.value } : r)))
                    }
                    className="h-9 rounded-lg border border-border bg-card px-2 text-xs"
                  >
                    {TASK_TYPES.map((tt) => (
                      <option key={tt} value={tt}>{t(`types.${tt}`)}</option>
                    ))}
                  </select>
                  <select
                    disabled={!canManage}
                    value={rule.trigger_status}
                    onChange={(e) =>
                      setRuleDrafts((prev) => prev.map((r, i) => (i === idx ? { ...r, trigger_status: e.target.value } : r)))
                    }
                    className="h-9 rounded-lg border border-border bg-card px-2 text-xs"
                  >
                    {TASK_STATUSES.map((st) => (
                      <option key={st} value={st}>{t(`statuses.${st}`)}</option>
                    ))}
                  </select>
                  <select
                    disabled={!canManage}
                    value={rule.target_stage_id}
                    onChange={(e) =>
                      setRuleDrafts((prev) => prev.map((r, i) => (i === idx ? { ...r, target_stage_id: e.target.value } : r)))
                    }
                    className="h-9 rounded-lg border border-border bg-card px-2 text-xs"
                  >
                    {(defaultPipeline?.stages ?? []).map((s) => (
                      <option key={s.id} value={s.id}>{s.name}</option>
                    ))}
                  </select>
                  <label className="inline-flex items-center gap-1 text-xs">
                    <input
                      type="checkbox"
                      disabled={!canManage}
                      checked={rule.is_active}
                      onChange={(e) =>
                        setRuleDrafts((prev) => prev.map((r, i) => (i === idx ? { ...r, is_active: e.target.checked } : r)))
                      }
                    />
                    {t("active")}
                  </label>
                  {canManage && (
                    <Button
                      variant="ghost"
                      size="sm"
                      className="ml-auto"
                      onClick={() => setRuleDrafts((prev) => prev.filter((_, i) => i !== idx))}
                    >
                      {t("remove")}
                    </Button>
                  )}
                </div>
              ))
            )}
            {canManage && (
              <div className="flex justify-end pt-2">
                <Button disabled={saving} onClick={handleSaveRules}>
                  {t("save")}
                </Button>
              </div>
            )}
          </CardContent>
        </Card>
      )}
    </div>
  );
}

export function ProcessingWorkspaceView() {
  return (
    <AppShell>
      <ProcessingWorkspaceContent />
    </AppShell>
  );
}
