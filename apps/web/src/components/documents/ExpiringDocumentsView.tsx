"use client";

import { useQuery } from "@tanstack/react-query";
import { useTranslations } from "next-intl";
import Link from "next/link";
import { useState } from "react";

import { AppShell, useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { getApiClient, type CandidateDocumentItem, type PaginationMeta } from "@/lib/api";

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

function ExpiringDocumentsContent() {
  const me = useMe();
  const t = useTranslations("Documents");
  const tCommon = useTranslations("Common");

  const [days, setDays] = useState(30);
  const [documentType, setDocumentType] = useState("");
  const [includeExpired, setIncludeExpired] = useState(true);
  const [page, setPage] = useState(1);

  const canView = me.capabilities.includes("documents.view");

  const { data, isLoading, error } = useQuery({
    queryKey: ["expiring-documents", days, documentType, includeExpired, page],
    enabled: canView,
    queryFn: async (): Promise<{ data: CandidateDocumentItem[]; meta: PaginationMeta }> => {
      const result = await getApiClient().GET("/v1/documents/expiring", {
        params: {
          query: {
            days,
            document_type: documentType || undefined,
            include_expired: includeExpired,
            per_page: 20,
            page,
          } as never,
        },
      });
      if (result.error !== undefined || !result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return result.data as unknown as { data: CandidateDocumentItem[]; meta: PaginationMeta };
    },
  });

  if (!canView) {
    return <Alert variant="danger">{t("noPermission")}</Alert>;
  }

  const docTypeLabel = (type: string): string => {
    if ((DOCUMENT_TYPES as readonly string[]).includes(type)) {
      return t(`types.${type}` as `types.${(typeof DOCUMENT_TYPES)[number]}`);
    }
    return type;
  };

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-2xl font-semibold text-foreground">{t("expiringTitle")}</h1>
        <p className="text-sm text-slate-500">{t("expiringSubtitle")}</p>
      </div>

      <Card>
        <CardHeader>
          <CardTitle className="text-base">{t("windowLabel")}</CardTitle>
        </CardHeader>
        <CardContent className="flex flex-wrap items-center gap-3">
          <select
            value={days}
            onChange={(e) => {
              setDays(Number(e.target.value));
              setPage(1);
            }}
            className="h-10 rounded-lg border border-border bg-card px-3 text-sm"
          >
            {[7, 30, 60, 90].map((windowDays) => (
              <option key={windowDays} value={windowDays}>
                {t("daysOption", { days: windowDays })}
              </option>
            ))}
          </select>

          <select
            value={documentType}
            onChange={(e) => {
              setDocumentType(e.target.value);
              setPage(1);
            }}
            className="h-10 rounded-lg border border-border bg-card px-3 text-sm"
          >
            <option value="">{t("allTypes")}</option>
            {DOCUMENT_TYPES.map((type) => (
              <option key={type} value={type}>
                {docTypeLabel(type)}
              </option>
            ))}
          </select>

          <label className="inline-flex items-center gap-2 text-sm text-slate-600">
            <input
              type="checkbox"
              checked={includeExpired}
              onChange={(e) => {
                setIncludeExpired(e.target.checked);
                setPage(1);
              }}
            />
            <span>{t("includeExpired")}</span>
          </label>
        </CardContent>
      </Card>

      <Card>
        <CardContent className="pt-6">
          {isLoading ? (
            <p className="text-sm text-slate-500">{tCommon("loading")}</p>
          ) : error ? (
            <Alert variant="danger">{tCommon("error")}</Alert>
          ) : !data || data.data.length === 0 ? (
            <p className="text-sm text-slate-500">{t("emptyExpiring")}</p>
          ) : (
            <div className="space-y-4">
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead>
                    <tr className="border-b border-border text-xs uppercase text-slate-500">
                      <th className="py-2 pr-4">{t("candidateColumn")}</th>
                      <th className="py-2 pr-4">{t("documentType")}</th>
                      <th className="py-2 pr-4">{t("expiresAt")}</th>
                      <th className="py-2 pr-4">{t("statusPending")}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.data.map((doc) => (
                      <tr key={doc.id} className="border-b border-border/60 last:border-0">
                        <td className="py-3 pr-4">
                          {doc.candidate ? (
                            <Link
                              href={`/candidates/${doc.candidate.id}`}
                              className="font-medium text-brand hover:underline"
                            >
                              {doc.candidate.full_name}{" "}
                              <span className="font-mono text-xs text-slate-500">
                                ({doc.candidate.candidate_code})
                              </span>
                            </Link>
                          ) : (
                            "—"
                          )}
                        </td>
                        <td className="py-3 pr-4">{docTypeLabel(doc.document_type)}</td>
                        <td className="py-3 pr-4 font-mono text-xs">{doc.expires_at ?? "—"}</td>
                        <td className="py-3 pr-4">
                          <div className="flex flex-wrap gap-1.5">
                            <Badge variant={doc.expiry_status === "expired" ? "danger" : "brand"}>
                              {doc.expiry_status === "expired" ? t("expiryExpired") : t("expirySoon")}
                            </Badge>
                            <Badge
                              variant={
                                doc.verification_status === "verified"
                                  ? "success"
                                  : doc.verification_status === "rejected"
                                    ? "danger"
                                    : "neutral"
                              }
                            >
                              {doc.verification_status === "verified"
                                ? t("statusVerified")
                                : doc.verification_status === "rejected"
                                  ? t("statusRejected")
                                  : t("statusPending")}
                            </Badge>
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              {data.meta.last_page > 1 && (
                <div className="flex items-center justify-between">
                  <span className="text-xs text-slate-500">
                    {tCommon("pageOf", { page: data.meta.current_page, lastPage: data.meta.last_page })}
                  </span>
                  <div className="flex gap-2">
                    <Button
                      variant="secondary"
                      size="sm"
                      disabled={data.meta.current_page <= 1}
                      onClick={() => setPage((p) => Math.max(1, p - 1))}
                    >
                      {tCommon("previous")}
                    </Button>
                    <Button
                      variant="secondary"
                      size="sm"
                      disabled={data.meta.current_page >= data.meta.last_page}
                      onClick={() => setPage((p) => p + 1)}
                    >
                      {tCommon("next")}
                    </Button>
                  </div>
                </div>
              )}
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  );
}

export function ExpiringDocumentsView() {
  return (
    <AppShell>
      <ExpiringDocumentsContent />
    </AppShell>
  );
}
