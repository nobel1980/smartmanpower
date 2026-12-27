"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, Download, FileUp, Pencil, ShieldAlert, Trash2 } from "lucide-react";
import { useTranslations } from "next-intl";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type ChangeEvent } from "react";

import { AppShell, useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import {
  getApiClient,
  primeCsrfCookie,
  type DemandItem,
  type DemandStatus,
  type PresignUploadPayload,
} from "@/lib/api";

const DEMAND_STATUSES: readonly DemandStatus[] = [
  "draft",
  "open",
  "on_hold",
  "filled",
  "closed",
  "cancelled",
];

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

function DemandDetailContent({ id }: { id: string }) {
  const me = useMe();
  const t = useTranslations("Demands");
  const tDocs = useTranslations("Documents");
  const tCommon = useTranslations("Common");
  const router = useRouter();
  const queryClient = useQueryClient();

  const canManage = me.capabilities.includes("demands.manage");
  const [feedback, setFeedback] = useState<{ kind: "success" | "danger"; message: string } | null>(null);
  const [uploading, setUploading] = useState(false);

  const { data: demand, isLoading, error } = useQuery({
    queryKey: ["demand", id],
    queryFn: async (): Promise<DemandItem> => {
      const result = await getApiClient().GET("/v1/demands/{demand}", {
        params: { path: { demand: id } },
      });
      if (result.error !== undefined || !result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return (result.data as unknown as { data: DemandItem }).data;
    },
  });

  if (isLoading) {
    return <p className="text-sm text-slate-500">{tCommon("loading")}</p>;
  }

  if (error || !demand) {
    return <Alert variant="danger">{tCommon("error")}</Alert>;
  }

  const handleStatusChange = async (newStatus: DemandStatus) => {
    setFeedback(null);
    await primeCsrfCookie();
    const result = await getApiClient().PATCH("/v1/demands/{demand}/status", {
      params: { path: { demand: demand.id } },
      body: { status: newStatus },
    });
    if (result.response.ok) {
      setFeedback({ kind: "success", message: t("statusUpdated") });
      await queryClient.invalidateQueries({ queryKey: ["demand", demand.id] });
      await queryClient.invalidateQueries({ queryKey: ["demands"] });
    } else {
      setFeedback({ kind: "danger", message: tCommon("error") });
    }
  };

  const handleLetterUpload = async (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file || !isAllowedMimeType(file.type)) {
      if (file) {
        setFeedback({ kind: "danger", message: t("letterUploadFailed") });
      }
      return;
    }

    setUploading(true);
    setFeedback(null);

    try {
      await primeCsrfCookie();
      const presign = await getApiClient().POST("/v1/demands/{demand}/letter/presign", {
        params: { path: { demand: demand.id } },
        body: {
          original_name: file.name,
          mime_type: file.type,
          size_bytes: file.size,
        },
      });
      if (!presign.response.ok) {
        setFeedback({ kind: "danger", message: t("letterUploadFailed") });
        return;
      }

      const payload = presign.data as unknown as { upload: PresignUploadPayload };
      const putRes = await fetch(payload.upload.url, {
        method: "PUT",
        headers: payload.upload.headers,
        body: file,
      });
      if (!putRes.ok) {
        setFeedback({ kind: "danger", message: t("letterUploadFailed") });
        return;
      }

      await primeCsrfCookie();
      const finalizeRes = await getApiClient().POST("/v1/demands/{demand}/letter/finalize", {
        params: { path: { demand: demand.id } },
      });
      if (!finalizeRes.response.ok) {
        setFeedback({ kind: "danger", message: t("letterUploadFailed") });
        return;
      }

      setFeedback({ kind: "success", message: t("letterUploadSuccess") });
      await queryClient.invalidateQueries({ queryKey: ["demand", demand.id] });
    } catch {
      setFeedback({ kind: "danger", message: t("letterUploadFailed") });
    } finally {
      setUploading(false);
    }
  };

  const handleDownloadLetter = async () => {
    setFeedback(null);
    const result = await getApiClient().GET("/v1/demands/{demand}/letter/download", {
      params: { path: { demand: demand.id } },
      parseAs: "blob",
    });
    if (!result.response.ok || !(result.data instanceof Blob)) {
      setFeedback({ kind: "danger", message: t("letterDownloadFailed") });
      return;
    }

    const url = URL.createObjectURL(result.data);
    const anchor = document.createElement("a");
    anchor.href = url;
    anchor.download = demand.demand_letter?.original_name ?? "demand-letter";
    document.body.appendChild(anchor);
    anchor.click();
    anchor.remove();
    URL.revokeObjectURL(url);
  };

  const handleDelete = async () => {
    if (!window.confirm(t("confirmDelete"))) {
      return;
    }
    await primeCsrfCookie();
    const result = await getApiClient().DELETE("/v1/demands/{demand}", {
      params: { path: { demand: demand.id } },
    });
    if (result.response.ok) {
      await queryClient.invalidateQueries({ queryKey: ["demands"] });
      router.replace("/demands");
    }
  };

  const primaryContact = demand.employer?.contacts?.[0];

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <Link
            href="/demands"
            className="mb-1 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-brand"
          >
            <ArrowLeft className="h-3.5 w-3.5" />
            <span>{t("backToList")}</span>
          </Link>
          <h1 className="text-2xl font-semibold text-foreground">{demand.title}</h1>
          <p className="font-mono text-xs text-slate-500">{demand.demand_code}</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {canManage && (
            <>
              <select
                value={demand.status}
                onChange={(e) => handleStatusChange(e.target.value as DemandStatus)}
                className="h-9 rounded-lg border border-border bg-card px-3 text-sm"
              >
                {DEMAND_STATUSES.map((s) => (
                  <option key={s} value={s}>
                    {t(`statuses.${s}`)}
                  </option>
                ))}
              </select>
              <Link href={`/demands/${demand.id}/edit`}>
                <Button variant="secondary" size="sm">
                  <Pencil className="h-3.5 w-3.5" />
                  <span>{t("edit")}</span>
                </Button>
              </Link>
              <Button variant="danger" size="sm" onClick={handleDelete}>
                <Trash2 className="h-3.5 w-3.5" />
                <span>{t("delete")}</span>
              </Button>
            </>
          )}
        </div>
      </div>

      {feedback && (
        <Alert variant={feedback.kind === "success" ? "success" : "danger"}>
          {feedback.message}
        </Alert>
      )}

      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle className="text-base">{t("employer")}</CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p className="font-medium text-foreground">{demand.employer?.company_name ?? "—"}</p>
            <p className="text-slate-500">
              {[demand.employer?.city, demand.employer?.country].filter(Boolean).join(", ")}
            </p>
            {primaryContact && (
              <p className="text-xs text-slate-600">
                {primaryContact.name} · {primaryContact.phone ?? primaryContact.email ?? "—"}
              </p>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle className="text-base">{t("letterSection")}</CardTitle>
          </CardHeader>
          <CardContent className="space-y-3 text-sm">
            {demand.demand_letter ? (
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="space-y-1">
                  <p className="font-medium text-foreground">{demand.demand_letter.original_name}</p>
                  <div className="flex gap-1.5">
                    {demand.demand_letter.scan_status === "clean" ? (
                      <Badge variant="success">{tDocs("scanClean")}</Badge>
                    ) : demand.demand_letter.scan_status === "infected" ? (
                      <Badge variant="danger" className="gap-1">
                        <ShieldAlert className="h-3 w-3" />
                        {tDocs("scanInfected")}
                      </Badge>
                    ) : (
                      <Badge variant="neutral">{tDocs("scanPending")}</Badge>
                    )}
                  </div>
                </div>
                <Button
                  variant="secondary"
                  size="sm"
                  disabled={!demand.can_download_letter}
                  onClick={handleDownloadLetter}
                >
                  <Download className="h-3.5 w-3.5" />
                  <span>{t("downloadLetter")}</span>
                </Button>
              </div>
            ) : (
              <p className="text-slate-500">{t("noLetter")}</p>
            )}

            {canManage && (
              <label className="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-border bg-card px-3 py-1.5 text-xs font-medium hover:bg-slate-50">
                <FileUp className="h-3.5 w-3.5" />
                <span>
                  {uploading
                    ? tDocs("uploading")
                    : demand.demand_letter
                      ? t("replaceLetter")
                      : t("uploadLetter")}
                </span>
                <input
                  type="file"
                  className="hidden"
                  disabled={uploading}
                  accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                  onChange={handleLetterUpload}
                />
              </label>
            )}
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardHeader>
          <CardTitle className="text-base">{t("positionsSection")}</CardTitle>
        </CardHeader>
        <CardContent>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b border-border text-xs uppercase text-slate-500">
                  <th className="py-2 pr-4">{t("trade")}</th>
                  <th className="py-2 pr-4">{t("headcount")}</th>
                  <th className="py-2 pr-4">{t("salaryAmount")}</th>
                  <th className="py-2 pr-4">{t("genderRequirement")}</th>
                  <th className="py-2 pr-4">{t("benefits")}</th>
                </tr>
              </thead>
              <tbody>
                {demand.positions.map((pos, idx) => (
                  <tr key={pos.id ?? idx} className="border-b border-border/60 last:border-0">
                    <td className="py-3 pr-4 font-medium">{pos.trade}</td>
                    <td className="py-3 pr-4 font-mono">
                      {pos.filled_quantity} / {pos.quantity}
                    </td>
                    <td className="py-3 pr-4 font-mono">
                      {pos.salary_amount} {pos.salary_currency}
                    </td>
                    <td className="py-3 pr-4 capitalize">{pos.gender_requirement}</td>
                    <td className="py-3 pr-4">
                      <div className="flex flex-wrap gap-1">
                        {pos.food_provided && <Badge variant="neutral">{t("foodProvided")}</Badge>}
                        {pos.accommodation_provided && (
                          <Badge variant="neutral">{t("accommodationProvided")}</Badge>
                        )}
                        {pos.overtime_provided && (
                          <Badge variant="neutral">{t("overtimeProvided")}</Badge>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </CardContent>
      </Card>
    </div>
  );
}

export function DemandDetailView({ id }: { id: string }) {
  return (
    <AppShell>
      <DemandDetailContent id={id} />
    </AppShell>
  );
}
