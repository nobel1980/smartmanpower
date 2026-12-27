"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, Eye, EyeOff, Pencil, Trash2 } from "lucide-react";
import { useTranslations } from "next-intl";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";

import { CandidateDocumentsPanel } from "@/components/candidates/CandidateDocumentsPanel";
import { AppShell, useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { getApiClient, primeCsrfCookie, type CandidateDetailItem } from "@/lib/api";

function CandidateDetailContent({ id }: { id: string }) {
  const me = useMe();
  const t = useTranslations("Candidates");
  const tCommon = useTranslations("Common");
  const router = useRouter();
  const queryClient = useQueryClient();
  const [revealPii, setRevealPii] = useState(false);

  const canUpdate = me.capabilities.includes("candidates.update");
  const canDelete = me.capabilities.includes("candidates.delete");
  const canViewDocuments = me.capabilities.includes("documents.view");

  const { data: candidate, isLoading, error } = useQuery({
    queryKey: ["candidate", id],
    queryFn: async (): Promise<CandidateDetailItem> => {
      const result = await getApiClient().GET("/v1/candidates/{candidate}", {
        params: { path: { candidate: id } },
      });
      if (result.error !== undefined || !result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return (result.data as unknown as { data: CandidateDetailItem }).data;
    },
  });

  const handleDelete = async () => {
    if (!window.confirm(t("confirmDelete"))) {
      return;
    }

    await primeCsrfCookie();
    const { response } = await getApiClient().DELETE("/v1/candidates/{candidate}", {
      params: { path: { candidate: id } },
    });
    if (response.ok) {
      await queryClient.invalidateQueries({ queryKey: ["candidates"] });
      router.replace("/candidates");
    }
  };

  if (isLoading) {
    return <p className="text-sm text-slate-500">{tCommon("loading")}</p>;
  }

  if (error || !candidate) {
    return <Alert variant="danger">{tCommon("error")}</Alert>;
  }

  const maskValue = (last4: string | null, full: string | null): string => {
    if (revealPii) {
      return full ?? "—";
    }
    return last4 ? `••••${last4}` : "—";
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <Link
            href="/candidates"
            className="mb-1 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-brand"
          >
            <ArrowLeft className="h-3.5 w-3.5" />
            <span>{t("backToList")}</span>
          </Link>
          <h1 className="text-2xl font-semibold text-foreground">{candidate.full_name}</h1>
          <p className="font-mono text-xs text-slate-500">{candidate.candidate_code}</p>
        </div>
        <div className="flex gap-2">
          {canUpdate && (
            <Link href={`/candidates/${candidate.id}/edit`}>
              <Button variant="secondary">
                <Pencil className="h-4 w-4" />
                <span>{t("edit")}</span>
              </Button>
            </Link>
          )}
          {canDelete && (
            <Button variant="danger" onClick={handleDelete}>
              <Trash2 className="h-4 w-4" />
              <span>{t("delete")}</span>
            </Button>
          )}
        </div>
      </div>

      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle className="text-base">{t("personalSection")}</CardTitle>
          </CardHeader>
          <CardContent className="grid gap-2 text-sm sm:grid-cols-2">
            <div><span className="text-slate-500">{t("primaryTrade")}:</span> {candidate.primary_trade ?? "—"}</div>
            <div><span className="text-slate-500">{t("gender")}:</span> {candidate.gender ?? "—"}</div>
            <div><span className="text-slate-500">{t("dateOfBirth")}:</span> {candidate.date_of_birth ?? "—"}</div>
            <div><span className="text-slate-500">{t("nationality")}:</span> {candidate.nationality}</div>
            <div><span className="text-slate-500">{t("educationLevel")}:</span> {candidate.education_level ?? "—"}</div>
            <div><span className="text-slate-500">{t("maritalStatus")}:</span> {candidate.marital_status ?? "—"}</div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle className="text-base">{t("contactSection")}</CardTitle>
          </CardHeader>
          <CardContent className="grid gap-2 text-sm sm:grid-cols-2">
            <div><span className="text-slate-500">{t("phone")}:</span> <span className="font-mono">{candidate.phone}</span></div>
            <div><span className="text-slate-500">{t("district")}:</span> {candidate.district ?? "—"}</div>
            <div><span className="text-slate-500">{t("email")}:</span> {candidate.email ?? "—"}</div>
            <div><span className="text-slate-500">{t("branch")}:</span> {candidate.branch?.name ?? "—"}</div>
            <div className="sm:col-span-2"><span className="text-slate-500">{t("subAgent")}:</span> {candidate.sub_agent?.name ?? "—"}</div>
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardHeader className="flex flex-row items-center justify-between space-y-0">
          <CardTitle className="text-base">{t("piiSection")}</CardTitle>
          <Button variant="secondary" size="sm" onClick={() => setRevealPii((v) => !v)}>
            {revealPii ? <EyeOff className="h-3.5 w-3.5" /> : <Eye className="h-3.5 w-3.5" />}
            <span>{revealPii ? t("hide") : t("reveal")}</span>
          </Button>
        </CardHeader>
        <CardContent className="grid gap-3 pt-4 text-sm sm:grid-cols-3">
          <div>
            <p className="text-xs uppercase text-slate-500">{t("passportNo")}</p>
            <p className="font-mono font-medium">{maskValue(candidate.passport_no_last4, candidate.passport_no)}</p>
          </div>
          <div>
            <p className="text-xs uppercase text-slate-500">{t("passportExpiry")}</p>
            <p>{candidate.passport_expiry_date ?? "—"}</p>
          </div>
          <div>
            <p className="text-xs uppercase text-slate-500">{t("nationalId")}</p>
            <p className="font-mono font-medium">{maskValue(candidate.national_id_last4, candidate.national_id)}</p>
          </div>
        </CardContent>
      </Card>

      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle className="text-base">{t("skillsSection")}</CardTitle>
          </CardHeader>
          <CardContent>
            {candidate.skills.length === 0 ? (
              <p className="text-sm text-slate-500">—</p>
            ) : (
              <div className="flex flex-wrap gap-2">
                {candidate.skills.map((skill, idx) => (
                  <Badge key={skill.id ?? idx} variant="brand">
                    {skill.name}
                    {skill.level ? ` · ${skill.level}` : ""}
                    {skill.years_of_experience !== null ? ` (${skill.years_of_experience}y)` : ""}
                  </Badge>
                ))}
              </div>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle className="text-base">{t("experiencesSection")}</CardTitle>
          </CardHeader>
          <CardContent className="space-y-3 text-sm">
            {candidate.experiences.length === 0 ? (
              <p className="text-slate-500">—</p>
            ) : (
              candidate.experiences.map((exp, idx) => (
                <div key={exp.id ?? idx} className="rounded-lg border border-border p-3">
                  <p className="font-medium text-foreground">{exp.job_title}</p>
                  <p className="text-xs text-slate-500">
                    {[exp.employer_name, exp.country].filter(Boolean).join(" · ") || "—"}
                  </p>
                  {(exp.start_date || exp.end_date) && (
                    <p className="mt-1 text-xs text-slate-500">
                      {[exp.start_date, exp.end_date].filter(Boolean).join(" — ")}
                    </p>
                  )}
                </div>
              ))
            )}
          </CardContent>
        </Card>
      </div>

      {canViewDocuments && <CandidateDocumentsPanel candidateId={candidate.id} />}
    </div>
  );
}

export function CandidateDetailView({ id }: { id: string }) {
  return (
    <AppShell>
      <CandidateDetailContent id={id} />
    </AppShell>
  );
}
