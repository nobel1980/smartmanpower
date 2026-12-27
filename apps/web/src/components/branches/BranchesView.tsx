"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus } from "lucide-react";
import { useTranslations } from "next-intl";
import { useState } from "react";
import { useForm } from "react-hook-form";
import { z } from "zod";

import { AppShell, useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Dialog } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { getApiClient, primeCsrfCookie, type BranchItem, type PaginationMeta } from "@/lib/api";
import { applyServerErrors } from "@/lib/api-errors";

interface BranchListResponse {
  data: BranchItem[];
  meta?: PaginationMeta;
}

function BranchesContent() {
  const me = useMe();
  const t = useTranslations("Branches");
  const tCommon = useTranslations("Common");
  const tAuth = useTranslations("Auth");
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [dialogOpen, setDialogOpen] = useState(false);
  const [feedback, setFeedback] = useState<string | null>(null);
  const [serverError, setServerError] = useState<string | null>(null);

  const canView = me.capabilities.includes("branches.view");
  const canManage = me.capabilities.includes("branches.manage");

  const { data, isLoading, error } = useQuery({
    queryKey: ["branches", page],
    enabled: canView,
    queryFn: async (): Promise<BranchListResponse> => {
      const result = await getApiClient().GET("/v1/branches", {
        params: { query: { page } as unknown as undefined },
      });
      if (result.error !== undefined || !result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return result.data as unknown as BranchListResponse;
    },
  });

  const branchSchema = z.object({
    name: z.string().min(1, tAuth("requiredField")).max(255),
    code: z.string().min(1, tAuth("requiredField")).max(32),
    city: z.string().max(255).optional(),
  });

  type BranchFormValues = z.infer<typeof branchSchema>;

  const form = useForm<BranchFormValues>({
    resolver: zodResolver(branchSchema),
    defaultValues: { name: "", code: "", city: "" },
  });

  const onCreate = async (values: BranchFormValues) => {
    setServerError(null);
    await primeCsrfCookie();

    const { error: apiError, response } = await getApiClient().POST("/v1/branches", {
      body: {
        name: values.name,
        code: values.code,
        city: values.city || null,
      },
    });

    if (apiError !== undefined || !response.ok) {
      const msg = applyServerErrors(apiError, form.setError, ["name", "code", "city"]);
      setServerError(msg ?? tCommon("error"));
      return;
    }

    form.reset({ name: "", code: "", city: "" });
    setDialogOpen(false);
    setFeedback(t("createdSuccess"));
    await queryClient.invalidateQueries({ queryKey: ["branches"] });
  };

  if (!canView) {
    return <Alert variant="warning">{t("noPermission")}</Alert>;
  }

  const items = data?.data ?? [];
  const meta = data?.meta;

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-foreground">{t("title")}</h1>
          <p className="text-sm text-slate-500">{t("subtitle")}</p>
        </div>
        {canManage && (
          <Button
            onClick={() => {
              setServerError(null);
              setDialogOpen(true);
            }}
          >
            <Plus className="h-4 w-4" />
            <span>{t("createBranch")}</span>
          </Button>
        )}
      </div>

      {feedback && <Alert variant="success">{feedback}</Alert>}
      {error && <Alert variant="danger">{tCommon("error")}</Alert>}

      <Card>
        <CardHeader className="pb-3">
          <CardTitle className="text-base">{t("title")}</CardTitle>
        </CardHeader>
        <CardContent>
          {isLoading ? (
            <p className="py-6 text-sm text-slate-500">{tCommon("loading")}</p>
          ) : items.length === 0 ? (
            <p className="py-6 text-sm text-slate-500">{t("empty")}</p>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead className="border-b border-border text-xs uppercase text-slate-500">
                  <tr>
                    <th className="pb-3 pr-4 font-medium">{t("name")}</th>
                    <th className="pb-3 pr-4 font-medium">{t("code")}</th>
                    <th className="pb-3 pr-4 font-medium">{t("city")}</th>
                    <th className="pb-3 font-medium">{t("status")}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {items.map((branch) => (
                    <tr key={branch.id}>
                      <td className="py-3 pr-4 font-medium text-foreground">{branch.name}</td>
                      <td className="py-3 pr-4 font-mono text-xs text-slate-600">{branch.code}</td>
                      <td className="py-3 pr-4 text-slate-600">{branch.city ?? "—"}</td>
                      <td className="py-3">
                        <Badge variant={branch.is_active ? "success" : "neutral"}>
                          {branch.is_active ? tCommon("active") : tCommon("inactive")}
                        </Badge>
                      </td>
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

      <Dialog
        open={dialogOpen}
        onClose={() => setDialogOpen(false)}
        title={t("createBranch")}
        closeLabel={tCommon("close")}
      >
        {serverError && (
          <Alert variant="danger" className="mb-4">
            {serverError}
          </Alert>
        )}
        <form onSubmit={form.handleSubmit(onCreate)} className="space-y-4" noValidate>
          <div className="space-y-1.5">
            <Label htmlFor="branch-name">{t("name")}</Label>
            <Input id="branch-name" {...form.register("name")} />
            {form.formState.errors.name && (
              <p className="text-xs text-red-600">{form.formState.errors.name.message}</p>
            )}
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="branch-code">{t("code")}</Label>
            <Input id="branch-code" {...form.register("code")} />
            {form.formState.errors.code && (
              <p className="text-xs text-red-600">{form.formState.errors.code.message}</p>
            )}
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="branch-city">{t("city")}</Label>
            <Input id="branch-city" {...form.register("city")} />
            {form.formState.errors.city && (
              <p className="text-xs text-red-600">{form.formState.errors.city.message}</p>
            )}
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <Button variant="secondary" onClick={() => setDialogOpen(false)}>
              {tCommon("cancel")}
            </Button>
            <Button type="submit" disabled={form.formState.isSubmitting}>
              {tCommon("save")}
            </Button>
          </div>
        </form>
      </Dialog>
    </div>
  );
}

export function BranchesView() {
  return (
    <AppShell>
      <BranchesContent />
    </AppShell>
  );
}
