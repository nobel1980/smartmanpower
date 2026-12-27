"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { CheckCircle2, Download, FileUp, ShieldAlert, Trash2, XCircle } from "lucide-react";
import { useTranslations } from "next-intl";
import { useState, type FormEvent } from "react";

import { useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import {
  getApiClient,
  primeCsrfCookie,
  type CandidateDocumentItem,
  type PresignUploadPayload,
} from "@/lib/api";

const DOCUMENT_TYPES = [
  "passport",
  "national_id",
  "photo",
  "gamca_medical",
  "police_clearance",
  "visa",
  "training_certificate",
  "bmet_card",
  "flight_ticket",
  "cv",
  "other",
] as const;

type DocumentType = (typeof DOCUMENT_TYPES)[number];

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

function formatBytes(bytes: number): string {
  if (bytes < 1024) {
    return `${bytes} B`;
  }
  if (bytes < 1024 * 1024) {
    return `${(bytes / 1024).toFixed(1)} KB`;
  }
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export function CandidateDocumentsPanel({ candidateId }: { candidateId: string }) {
  const me = useMe();
  const t = useTranslations("Documents");
  const tCommon = useTranslations("Common");
  const queryClient = useQueryClient();

  const canUpload = me.capabilities.includes("documents.upload");
  const canVerify = me.capabilities.includes("documents.verify");
  const canDelete = me.capabilities.includes("documents.delete");

  const [showForm, setShowForm] = useState(false);
  const [documentType, setDocumentType] = useState<DocumentType>("passport");
  const [title, setTitle] = useState("");
  const [documentNumber, setDocumentNumber] = useState("");
  const [issuedAt, setIssuedAt] = useState("");
  const [expiresAt, setExpiresAt] = useState("");
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const [uploading, setUploading] = useState(false);
  const [downloadingId, setDownloadingId] = useState<string | null>(null);
  const [feedback, setFeedback] = useState<{ kind: "success" | "danger"; message: string } | null>(null);

  const { data: documents = [], isLoading, error } = useQuery({
    queryKey: ["candidate-documents", candidateId],
    queryFn: async (): Promise<CandidateDocumentItem[]> => {
      const result = await getApiClient().GET("/v1/candidates/{candidate}/documents", {
        params: { path: { candidate: candidateId } },
      });
      if (result.error !== undefined || !result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return (result.data as unknown as { data: CandidateDocumentItem[] }).data;
    },
  });

  const handleUpload = async (event: FormEvent) => {
    event.preventDefault();
    if (!selectedFile) {
      return;
    }

    if (!isAllowedMimeType(selectedFile.type)) {
      setFeedback({ kind: "danger", message: t("uploadFailed") });
      return;
    }

    setUploading(true);
    setFeedback(null);

    try {
      await primeCsrfCookie();
      const presignResult = await getApiClient().POST(
        "/v1/candidates/{candidate}/documents/presign",
        {
          params: { path: { candidate: candidateId } },
          body: {
            document_type: documentType,
            title: title.trim() || undefined,
            document_number: documentNumber.trim() || undefined,
            original_name: selectedFile.name,
            mime_type: selectedFile.type,
            size_bytes: selectedFile.size,
            issued_at: issuedAt || undefined,
            expires_at: expiresAt || undefined,
          },
        },
      );

      if (presignResult.error !== undefined || !presignResult.response.ok) {
        setFeedback({ kind: "danger", message: t("uploadFailed") });
        return;
      }

      const payload = presignResult.data as unknown as {
        data: CandidateDocumentItem;
        upload: PresignUploadPayload;
      };

      // Direct upload to presigned S3/MinIO object storage URL.
      const putResponse = await fetch(payload.upload.url, {
        method: "PUT",
        headers: payload.upload.headers,
        body: selectedFile,
      });

      if (!putResponse.ok) {
        setFeedback({ kind: "danger", message: t("uploadFailed") });
        return;
      }

      await primeCsrfCookie();
      const finalizeResult = await getApiClient().POST(
        "/v1/candidates/{candidate}/documents/{document}/finalize",
        {
          params: { path: { candidate: candidateId, document: payload.data.id } },
        },
      );

      if (finalizeResult.error !== undefined || !finalizeResult.response.ok) {
        setFeedback({ kind: "danger", message: t("uploadFailed") });
        return;
      }

      setTitle("");
      setDocumentNumber("");
      setIssuedAt("");
      setExpiresAt("");
      setSelectedFile(null);
      setShowForm(false);
      setFeedback({ kind: "success", message: t("uploadSuccess") });
      await queryClient.invalidateQueries({ queryKey: ["candidate-documents", candidateId] });
    } catch {
      setFeedback({ kind: "danger", message: t("uploadFailed") });
    } finally {
      setUploading(false);
    }
  };

  const handleDownload = async (doc: CandidateDocumentItem) => {
    setDownloadingId(doc.id);
    setFeedback(null);

    try {
      const result = await getApiClient().GET(
        "/v1/candidates/{candidate}/documents/{document}/download",
        {
          params: { path: { candidate: candidateId, document: doc.id } },
          parseAs: "blob",
        },
      );

      if (result.error !== undefined || !result.response.ok || !(result.data instanceof Blob)) {
        setFeedback({ kind: "danger", message: t("downloadFailed") });
        return;
      }

      const url = URL.createObjectURL(result.data);
      const anchor = document.createElement("a");
      anchor.href = url;
      anchor.download = doc.file?.original_name ?? `${doc.document_type}.bin`;
      document.body.appendChild(anchor);
      anchor.click();
      anchor.remove();
      URL.revokeObjectURL(url);
    } catch {
      setFeedback({ kind: "danger", message: t("downloadFailed") });
    } finally {
      setDownloadingId(null);
    }
  };

  const handleVerify = async (doc: CandidateDocumentItem, status: "verified" | "rejected") => {
    let rejectionReason: string | undefined;
    if (status === "rejected") {
      const input = window.prompt(t("rejectPrompt"));
      if (input === null || input.trim() === "") {
        return;
      }
      rejectionReason = input.trim();
    }

    setFeedback(null);
    await primeCsrfCookie();
    const result = await getApiClient().PATCH(
      "/v1/candidates/{candidate}/documents/{document}/verify",
      {
        params: { path: { candidate: candidateId, document: doc.id } },
        body: { status, rejection_reason: rejectionReason },
      },
    );

    if (result.response.ok) {
      await queryClient.invalidateQueries({ queryKey: ["candidate-documents", candidateId] });
    } else {
      setFeedback({ kind: "danger", message: tCommon("error") });
    }
  };

  const handleDelete = async (doc: CandidateDocumentItem) => {
    if (!window.confirm(t("confirmDelete"))) {
      return;
    }

    setFeedback(null);
    await primeCsrfCookie();
    const result = await getApiClient().DELETE(
      "/v1/candidates/{candidate}/documents/{document}",
      {
        params: { path: { candidate: candidateId, document: doc.id } },
      },
    );

    if (result.response.ok) {
      await queryClient.invalidateQueries({ queryKey: ["candidate-documents", candidateId] });
    } else {
      setFeedback({ kind: "danger", message: tCommon("error") });
    }
  };

  const renderScanBadge = (doc: CandidateDocumentItem) => {
    const file = doc.file;
    if (!file) {
      return null;
    }
    if (file.upload_status !== "uploaded") {
      return <Badge variant="neutral">{t("uploadPending")}</Badge>;
    }
    switch (file.scan_status) {
      case "clean":
        return <Badge variant="success">{t("scanClean")}</Badge>;
      case "infected":
        return (
          <Badge variant="danger" className="gap-1">
            <ShieldAlert className="h-3 w-3" />
            {t("scanInfected")}
          </Badge>
        );
      case "scanning":
        return <Badge variant="brand">{t("scanScanning")}</Badge>;
      case "scan_error":
        return <Badge variant="danger">{t("scanError")}</Badge>;
      default:
        return <Badge variant="neutral">{t("scanPending")}</Badge>;
    }
  };

  const renderExpiryBadge = (status: CandidateDocumentItem["expiry_status"]) => {
    switch (status) {
      case "expired":
        return <Badge variant="danger">{t("expiryExpired")}</Badge>;
      case "expiring_soon":
        return <Badge variant="brand">{t("expirySoon")}</Badge>;
      case "valid":
        return <Badge variant="success">{t("expiryValid")}</Badge>;
      default:
        return null;
    }
  };

  const renderVerificationBadge = (status: CandidateDocumentItem["verification_status"]) => {
    switch (status) {
      case "verified":
        return <Badge variant="success">{t("statusVerified")}</Badge>;
      case "rejected":
        return <Badge variant="danger">{t("statusRejected")}</Badge>;
      default:
        return <Badge variant="neutral">{t("statusPending")}</Badge>;
    }
  };

  const docTypeLabel = (type: string): string => {
    if ((DOCUMENT_TYPES as readonly string[]).includes(type)) {
      return t(`types.${type}` as `types.${(typeof DOCUMENT_TYPES)[number]}`);
    }
    return type;
  };

  return (
    <Card>
      <CardHeader className="flex flex-row items-center justify-between space-y-0">
        <CardTitle className="text-base">{t("title")}</CardTitle>
        {canUpload && (
          <Button variant="secondary" size="sm" onClick={() => setShowForm((v) => !v)}>
            <FileUp className="h-3.5 w-3.5" />
            <span>{showForm ? tCommon("cancel") : t("uploadDocument")}</span>
          </Button>
        )}
      </CardHeader>
      <CardContent className="space-y-4">
        {feedback && (
          <Alert variant={feedback.kind === "success" ? "success" : "danger"}>
            {feedback.message}
          </Alert>
        )}

        {showForm && canUpload && (
          <form onSubmit={handleUpload} className="grid gap-3 rounded-lg border border-border bg-slate-50/70 p-4 sm:grid-cols-2">
            <div className="space-y-1">
              <label className="text-xs font-medium text-slate-600">{t("documentType")}</label>
              <select
                value={documentType}
                onChange={(e) => setDocumentType(e.target.value as DocumentType)}
                className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
              >
                {DOCUMENT_TYPES.map((type) => (
                  <option key={type} value={type}>
                    {docTypeLabel(type)}
                  </option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <label className="text-xs font-medium text-slate-600">{t("docTitle")}</label>
              <Input value={title} onChange={(e) => setTitle(e.target.value)} maxLength={255} />
            </div>
            <div className="space-y-1">
              <label className="text-xs font-medium text-slate-600">{t("documentNumber")}</label>
              <Input value={documentNumber} onChange={(e) => setDocumentNumber(e.target.value)} maxLength={100} />
            </div>
            <div className="space-y-1">
              <label className="text-xs font-medium text-slate-600">{t("selectFile")}</label>
              <input
                type="file"
                required
                accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                onChange={(e) => setSelectedFile(e.target.files?.[0] ?? null)}
                className="flex h-10 w-full rounded-lg border border-border bg-card px-3 py-2 text-xs"
              />
            </div>
            <div className="space-y-1">
              <label className="text-xs font-medium text-slate-600">{t("issuedAt")}</label>
              <Input type="date" value={issuedAt} onChange={(e) => setIssuedAt(e.target.value)} />
            </div>
            <div className="space-y-1">
              <label className="text-xs font-medium text-slate-600">{t("expiresAt")}</label>
              <Input type="date" value={expiresAt} onChange={(e) => setExpiresAt(e.target.value)} />
            </div>
            <div className="flex justify-end gap-2 sm:col-span-2">
              <Button type="submit" disabled={uploading || !selectedFile}>
                <FileUp className="h-4 w-4" />
                <span>{uploading ? t("uploading") : t("uploadDocument")}</span>
              </Button>
            </div>
          </form>
        )}

        {isLoading ? (
          <p className="text-sm text-slate-500">{tCommon("loading")}</p>
        ) : error ? (
          <Alert variant="danger">{tCommon("error")}</Alert>
        ) : documents.length === 0 ? (
          <p className="text-sm text-slate-500">{t("empty")}</p>
        ) : (
          <div className="space-y-2">
            {documents.map((doc) => (
              <div
                key={doc.id}
                className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border p-3 text-sm"
              >
                <div className="min-w-0 space-y-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-medium text-foreground">{docTypeLabel(doc.document_type)}</span>
                    {doc.title && <span className="text-slate-500">· {doc.title}</span>}
                    {doc.document_number_last4 && (
                      <span className="font-mono text-xs text-slate-500">••••{doc.document_number_last4}</span>
                    )}
                  </div>
                  <div className="flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                    {doc.file && (
                      <span>
                        {doc.file.original_name} ({formatBytes(doc.file.size_bytes)})
                      </span>
                    )}
                    {doc.expires_at && <span>· {t("expiresAt")}: {doc.expires_at}</span>}
                  </div>
                  <div className="flex flex-wrap items-center gap-1.5">
                    {renderScanBadge(doc)}
                    {renderVerificationBadge(doc.verification_status)}
                    {renderExpiryBadge(doc.expiry_status)}
                  </div>
                  {doc.rejection_reason && (
                    <p className="text-xs text-red-600">{doc.rejection_reason}</p>
                  )}
                </div>
                <div className="flex flex-wrap items-center gap-1.5">
                  <Button
                    variant="secondary"
                    size="sm"
                    disabled={!doc.can_download || downloadingId === doc.id}
                    onClick={() => handleDownload(doc)}
                  >
                    <Download className="h-3.5 w-3.5" />
                    <span>{downloadingId === doc.id ? t("downloading") : t("download")}</span>
                  </Button>
                  {canVerify && doc.file?.upload_status === "uploaded" && doc.file.scan_status === "clean" && (
                    <>
                      <Button
                        variant="secondary"
                        size="sm"
                        onClick={() => handleVerify(doc, "verified")}
                      >
                        <CheckCircle2 className="h-3.5 w-3.5" />
                        <span>{t("verify")}</span>
                      </Button>
                      <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => handleVerify(doc, "rejected")}
                      >
                        <XCircle className="h-3.5 w-3.5" />
                        <span>{t("reject")}</span>
                      </Button>
                    </>
                  )}
                  {canDelete && (
                    <Button variant="ghost" size="sm" onClick={() => handleDelete(doc)}>
                      <Trash2 className="h-3.5 w-3.5 text-red-600" />
                    </Button>
                  )}
                </div>
              </div>
            ))}
          </div>
        )}
      </CardContent>
    </Card>
  );
}
