"use client";

import { useQuery } from "@tanstack/react-query";
import { Plus, Search } from "lucide-react";
import { useTranslations } from "next-intl";
import Link from "next/link";
import { useState } from "react";

import { AppShell, useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Select } from "@/components/ui/select";
import {
  getApiClient,
  type BranchItem,
  type CandidateSummaryItem,
  type PaginationMeta,
  type SubAgentItem,
} from "@/lib/api";

interface CandidateListResponse {
  data: CandidateSummaryItem[];
  meta?: PaginationMeta;
}

function CandidatesListContent() {
  const me = useMe();
  const t = useTranslations("Candidates");
  const tCommon = useTranslations("Common");

  const [search, setSearch] = useState("");
  const [branchId, setBranchId] = useState("");
  const [subAgentId, setSubAgentId] = useState("");
  const [gender, setGender] = useState("");
  const [page, setPage] = useState(1);

  const canView = me.capabilities.includes("candidates.view");
  const canCreate = me.capabilities.includes("candidates.create");

  const branchesQuery = useQuery({
    queryKey: ["branches-all"],
    enabled: canView,
    queryFn: async (): Promise<BranchItem[]> => {
      const result = await getApiClient().GET("/v1/branches");
      if (result.error !== undefined || !result.response.ok) {
        return [];
      }
      return (result.data as unknown as { data: BranchItem[] }).data;
    },
  });

  const subAgentsQuery = useQuery({
    queryKey: ["sub-agents-all"],
    enabled: canView,
    queryFn: async (): Promise<SubAgentItem[]> => {
      const result = await getApiClient().GET("/v1/sub-agents");
      if (result.error !== undefined || !result.response.ok) {
        return [];
      }
      return (result.data as unknown as { data: SubAgentItem[] }).data;
    },
  });

  const candidatesQuery = useQuery({
    queryKey: ["candidates", search, branchId, subAgentId, gender, page],
    enabled: canView,
    queryFn: async (): Promise<CandidateListResponse> => {
      const query: Record<string, string | number> = { page, per_page: 20 };
      if (search.trim() !== "") {
        query.search = search.trim();
      }
      if (branchId !== "") {
        query.branch_id = branchId;
      }
      if (subAgentId !== "") {
        query.sub_agent_id = subAgentId;
      }
      if (gender !== "") {
        query.gender = gender;
      }

      const result = await getApiClient().GET("/v1/candidates", {
        params: { query: query as unknown as never },
      });
      if (result.error !== undefined || !result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return result.data as unknown as CandidateListResponse;
    },
  });

  if (!canView) {
    return <Alert variant="warning">{t("noPermission")}</Alert>;
  }

  const items = candidatesQuery.data?.data ?? [];
  const meta = candidatesQuery.data?.meta;
  const branches = branchesQuery.data ?? [];
  const subAgents = subAgentsQuery.data ?? [];

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-foreground">{t("title")}</h1>
          <p className="text-sm text-slate-500">{t("subtitle")}</p>
        </div>
        {canCreate && (
          <Link href="/candidates/new">
            <Button>
              <Plus className="h-4 w-4" />
              <span>{t("addCandidate")}</span>
            </Button>
          </Link>
        )}
      </div>

      <Card>
        <CardContent className="grid gap-3 pt-5 sm:grid-cols-2 lg:grid-cols-4">
          <div className="relative">
            <Search className="pointer-events-none absolute left-3 top-3 h-4 w-4 text-slate-400" />
            <Input
              className="pl-9"
              placeholder={t("searchPlaceholder")}
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setPage(1);
              }}
            />
          </div>
          <Select
            aria-label={t("branch")}
            value={branchId}
            onChange={(e) => {
              setBranchId(e.target.value);
              setPage(1);
            }}
          >
            <option value="">{t("allBranches")}</option>
            {branches.map((b) => (
              <option key={b.id} value={b.id}>
                {b.name}
              </option>
            ))}
          </Select>
          <Select
            aria-label={t("subAgent")}
            value={subAgentId}
            onChange={(e) => {
              setSubAgentId(e.target.value);
              setPage(1);
            }}
          >
            <option value="">{t("allSubAgents")}</option>
            {subAgents.map((a) => (
              <option key={a.id} value={a.id}>
                {a.name}
              </option>
            ))}
          </Select>
          <Select
            aria-label={t("gender")}
            value={gender}
            onChange={(e) => {
              setGender(e.target.value);
              setPage(1);
            }}
          >
            <option value="">{t("allGenders")}</option>
            <option value="male">{t("male")}</option>
            <option value="female">{t("female")}</option>
            <option value="other">{t("other")}</option>
          </Select>
        </CardContent>
      </Card>

      {candidatesQuery.error && <Alert variant="danger">{tCommon("error")}</Alert>}

      <Card>
        <CardHeader className="pb-3">
          <CardTitle className="text-base">{t("title")}</CardTitle>
        </CardHeader>
        <CardContent>
          {candidatesQuery.isLoading ? (
            <p className="py-6 text-sm text-slate-500">{tCommon("loading")}</p>
          ) : items.length === 0 ? (
            <p className="py-6 text-sm text-slate-500">{t("empty")}</p>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead className="border-b border-border text-xs uppercase text-slate-500">
                  <tr>
                    <th className="pb-3 pr-4 font-medium">{t("fullName")}</th>
                    <th className="pb-3 pr-4 font-medium">{t("primaryTrade")}</th>
                    <th className="pb-3 pr-4 font-medium">{t("phone")}</th>
                    <th className="pb-3 pr-4 font-medium">{t("passportNo")}</th>
                    <th className="pb-3 pr-4 font-medium">{t("branch")}</th>
                    <th className="pb-3 font-medium">{t("subAgent")}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {items.map((cand) => (
                    <tr key={cand.id}>
                      <td className="py-3 pr-4">
                        <Link
                          href={`/candidates/${cand.id}`}
                          className="font-medium text-brand hover:underline"
                        >
                          {cand.full_name}
                        </Link>
                        <div className="font-mono text-xs text-slate-500">
                          {cand.candidate_code}
                        </div>
                      </td>
                      <td className="py-3 pr-4 text-slate-700">{cand.primary_trade ?? "—"}</td>
                      <td className="py-3 pr-4 font-mono text-xs text-slate-600">{cand.phone}</td>
                      <td className="py-3 pr-4 font-mono text-xs text-slate-600">
                        {cand.passport_no_last4 ? (
                          <Badge variant="neutral">••••{cand.passport_no_last4}</Badge>
                        ) : (
                          "—"
                        )}
                      </td>
                      <td className="py-3 pr-4 text-slate-600">{cand.branch?.name ?? "—"}</td>
                      <td className="py-3 text-slate-600">{cand.sub_agent?.name ?? "—"}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {meta && meta.last_page > 1 && (
            <div className="mt-4 flex items-center justify-between border-t border-border pt-4 text-sm">
              <span className="text-slate-500">
                {tCommon("pageOf", { page: meta.current_page, lastPage: meta.last_page })}
              </span>
              <div className="flex gap-2">
                <Button
                  variant="secondary"
                  size="sm"
                  disabled={meta.current_page <= 1}
                  onClick={() => setPage((p) => Math.max(1, p - 1))}
                >
                  {tCommon("previous")}
                </Button>
                <Button
                  variant="secondary"
                  size="sm"
                  disabled={meta.current_page >= meta.last_page}
                  onClick={() => setPage((p) => p + 1)}
                >
                  {tCommon("next")}
                </Button>
              </div>
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  );
}

export function CandidatesListView() {
  return (
    <AppShell>
      <CandidatesListContent />
    </AppShell>
  );
}
