"use client";

import { useQueryClient } from "@tanstack/react-query";
import { useTranslations } from "next-intl";
import { useRouter } from "next/navigation";

import { CandidateForm } from "@/components/candidates/CandidateForm";
import { AppShell } from "@/components/shell/AppShell";

function CandidateCreateContent() {
  const t = useTranslations("Candidates");
  const router = useRouter();
  const queryClient = useQueryClient();

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-2xl font-semibold text-foreground">{t("newTitle")}</h1>
        <p className="text-sm text-slate-500">{t("newSubtitle")}</p>
      </div>
      <CandidateForm
        mode="create"
        onSuccess={async (candidate) => {
          await queryClient.invalidateQueries({ queryKey: ["candidates"] });
          router.replace(`/candidates/${candidate.id}`);
        }}
        onCancel={() => router.push("/candidates")}
      />
    </div>
  );
}

export function CandidateCreateView() {
  return (
    <AppShell>
      <CandidateCreateContent />
    </AppShell>
  );
}
