"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useTranslations } from "next-intl";
import { useRouter } from "next/navigation";

import { CandidateForm } from "@/components/candidates/CandidateForm";
import { AppShell } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { getApiClient, type CandidateDetailItem } from "@/lib/api";

function CandidateEditContent({ id }: { id: string }) {
  const t = useTranslations("Candidates");
  const tCommon = useTranslations("Common");
  const router = useRouter();
  const queryClient = useQueryClient();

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

  if (isLoading) {
    return <p className="text-sm text-slate-500">{tCommon("loading")}</p>;
  }

  if (error || !candidate) {
    return <Alert variant="danger">{tCommon("error")}</Alert>;
  }

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-2xl font-semibold text-foreground">{t("editCandidate")}</h1>
        <p className="font-mono text-xs text-slate-500">{candidate.candidate_code}</p>
      </div>
      <CandidateForm
        mode="edit"
        initial={candidate}
        onSuccess={async (updated) => {
          await queryClient.invalidateQueries({ queryKey: ["candidates"] });
          await queryClient.invalidateQueries({ queryKey: ["candidate", id] });
          router.replace(`/candidates/${updated.id}`);
        }}
        onCancel={() => router.push(`/candidates/${id}`)}
      />
    </div>
  );
}

export function CandidateEditView({ id }: { id: string }) {
  return (
    <AppShell>
      <CandidateEditContent id={id} />
    </AppShell>
  );
}
