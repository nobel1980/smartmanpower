"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus, SlidersHorizontal } from "lucide-react";
import { useTranslations } from "next-intl";
import { useState } from "react";
import { useForm } from "react-hook-form";
import { z } from "zod";

import { PlatformShell } from "@/components/platform/PlatformShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Dialog } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Select } from "@/components/ui/select";
import {
  getApiClient,
  primeCsrfCookie,
  type PaginationMeta,
  type PlanItem,
  type PlatformTenantItem,
} from "@/lib/api";
import { applyServerErrors } from "@/lib/api-errors";

interface TenantListResponse {
  data: PlatformTenantItem[];
  meta?: PaginationMeta;
}

interface PlanListResponse {
  data: PlanItem[];
}

function PlatformTenantsContent() {
  const t = useTranslations("Platform");
  const tCommon = useTranslations("Common");
  const tAuth = useTranslations("Auth");
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [onboardOpen, setOnboardOpen] = useState(false);
  const [flagTenant, setFlagTenant] = useState<PlatformTenantItem | null>(null);
  const [feedback, setFeedback] = useState<string | null>(null);
  const [serverError, setServerError] = useState<string | null>(null);

  const tenantsQuery = useQuery({
    queryKey: ["platform-tenants", page],
    queryFn: async (): Promise<TenantListResponse> => {
      const result = await getApiClient().GET("/v1/platform/tenants", {
        params: { query: { page } as unknown as undefined },
      });
      if (result.error !== undefined || !result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return result.data as unknown as TenantListResponse;
    },
  });

  const plansQuery = useQuery({
    queryKey: ["platform-plans"],
    queryFn: async (): Promise<PlanListResponse> => {
      const result = await getApiClient().GET("/v1/platform/plans");
      if (result.error !== undefined || !result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return result.data as unknown as PlanListResponse;
    },
  });

  const onboardSchema = z.object({
    name: z.string().min(1, tAuth("requiredField")).max(255),
    slug: z
      .string()
      .min(1, tAuth("requiredField"))
      .max(64)
      .regex(/^[a-z0-9-]+$/, t("slugHint")),
    plan_code: z.string().min(1, tAuth("requiredField")),
    admin_name: z.string().min(1, tAuth("requiredField")).max(255),
    admin_email: z.string().email(tAuth("invalidEmail")),
    admin_password: z.string().min(8, tAuth("requiredField")),
    hq_branch_name: z.string().max(255).optional(),
    hq_branch_code: z.string().max(32).optional(),
    hq_branch_city: z.string().max(255).optional(),
  });

  type OnboardValues = z.infer<typeof onboardSchema>;

  const form = useForm<OnboardValues>({
    resolver: zodResolver(onboardSchema),
    defaultValues: {
      name: "",
      slug: "",
      plan_code: "starter",
      admin_name: "",
      admin_email: "",
      admin_password: "",
      hq_branch_name: "",
      hq_branch_code: "",
      hq_branch_city: "",
    },
  });

  const onOnboard = async (values: OnboardValues) => {
    setServerError(null);
    await primeCsrfCookie();

    const { error, response } = await getApiClient().POST("/v1/platform/tenants", {
      body: {
        name: values.name,
        slug: values.slug,
        plan_code: values.plan_code,
        admin_name: values.admin_name,
        admin_email: values.admin_email,
        admin_password: values.admin_password,
        hq_branch_name: values.hq_branch_name || null,
        hq_branch_code: values.hq_branch_code || null,
        hq_branch_city: values.hq_branch_city || null,
      },
    });

    if (error !== undefined || !response.ok) {
      const msg = applyServerErrors(error, form.setError);
      setServerError(msg ?? tCommon("error"));
      return;
    }

    form.reset();
    setOnboardOpen(false);
    setFeedback(t("onboardSuccess"));
    await queryClient.invalidateQueries({ queryKey: ["platform-tenants"] });
  };

  const handleToggleStatus = async (tenant: PlatformTenantItem) => {
    setFeedback(null);
    setServerError(null);
    await primeCsrfCookie();
    const nextStatus = tenant.status === "active" ? "suspended" : "active";

    const { error, response } = await getApiClient().PATCH("/v1/platform/tenants/{tenant}", {
      params: { path: { tenant: tenant.id } },
      body: { status: nextStatus },
    });

    if (error !== undefined || !response.ok) {
      setServerError(tCommon("error"));
      return;
    }

    await queryClient.invalidateQueries({ queryKey: ["platform-tenants"] });
  };

  const handleToggleFeature = async (
    tenant: PlatformTenantItem,
    featureKey: string,
    currentlyEnabled: boolean,
  ) => {
    await primeCsrfCookie();

    const { data, error, response } = await getApiClient().PUT(
      "/v1/platform/tenants/{tenant}/feature-flags",
      {
        params: { path: { tenant: tenant.id } },
        body: {
          feature_key: featureKey as
            | "core.erp"
            | "finance.ledger"
            | "processing.bmet"
            | "ai.ocr"
            | "ai.matching"
            | "whatsapp.inbox"
            | "whatsapp.agent",
          enabled: !currentlyEnabled,
        },
      },
    );

    if (error !== undefined || !response.ok) {
      setServerError(tCommon("error"));
      return;
    }

    const updated = (data as unknown as { data: PlatformTenantItem }).data;
    setFlagTenant(updated);
    await queryClient.invalidateQueries({ queryKey: ["platform-tenants"] });
  };

  const tenants = tenantsQuery.data?.data ?? [];
  const meta = tenantsQuery.data?.meta;
  const plans = plansQuery.data?.data ?? [];

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-foreground">{t("tenantsTitle")}</h1>
          <p className="text-sm text-slate-500">{t("tenantsSubtitle")}</p>
        </div>
        <Button
          onClick={() => {
            setServerError(null);
            setOnboardOpen(true);
          }}
        >
          <Plus className="h-4 w-4" />
          <span>{t("onboardAgency")}</span>
        </Button>
      </div>

      {feedback && <Alert variant="success">{feedback}</Alert>}
      {(serverError || tenantsQuery.error) && <Alert variant="danger">{serverError ?? tCommon("error")}</Alert>}

      <Card>
        <CardHeader className="pb-3">
          <CardTitle className="text-base">{t("tenantsTitle")}</CardTitle>
        </CardHeader>
        <CardContent>
          {tenantsQuery.isLoading ? (
            <p className="py-6 text-sm text-slate-500">{tCommon("loading")}</p>
          ) : tenants.length === 0 ? (
            <p className="py-6 text-sm text-slate-500">{t("emptyTenants")}</p>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead className="border-b border-border text-xs uppercase text-slate-500">
                  <tr>
                    <th className="pb-3 pr-4 font-medium">{t("agencyName")}</th>
                    <th className="pb-3 pr-4 font-medium">{t("slug")}</th>
                    <th className="pb-3 pr-4 font-medium">{t("plan")}</th>
                    <th className="pb-3 pr-4 font-medium">{t("featureOverrides")}</th>
                    <th className="pb-3 text-right font-medium" />
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {tenants.map((tenant) => {
                    const enabledCount = Object.values(tenant.features).filter(Boolean).length;
                    return (
                      <tr key={tenant.id}>
                        <td className="py-3 pr-4">
                          <div className="font-medium text-foreground">{tenant.name}</div>
                          <Badge
                            variant={tenant.status === "active" ? "success" : "danger"}
                            className="mt-1"
                          >
                            {tenant.status === "active" ? tCommon("active") : tCommon("suspended")}
                          </Badge>
                        </td>
                        <td className="py-3 pr-4 font-mono text-xs text-slate-600">
                          {tenant.slug}
                        </td>
                        <td className="py-3 pr-4 text-slate-700">
                          {tenant.subscription?.plan?.name ?? "—"}
                        </td>
                        <td className="py-3 pr-4">
                          <Button
                            variant="secondary"
                            size="sm"
                            onClick={() => setFlagTenant(tenant)}
                          >
                            <SlidersHorizontal className="h-3.5 w-3.5" />
                            <span>{enabledCount}</span>
                          </Button>
                        </td>
                        <td className="py-3 text-right">
                          <Button
                            variant={tenant.status === "active" ? "danger" : "secondary"}
                            size="sm"
                            onClick={() => handleToggleStatus(tenant)}
                          >
                            {tenant.status === "active" ? t("suspend") : t("activate")}
                          </Button>
                        </td>
                      </tr>
                    );
                  })}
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

      {/* Onboard Agency Dialog */}
      <Dialog
        open={onboardOpen}
        onClose={() => setOnboardOpen(false)}
        title={t("onboardAgency")}
        closeLabel={tCommon("close")}
      >
        {serverError && (
          <Alert variant="danger" className="mb-4">
            {serverError}
          </Alert>
        )}
        <form onSubmit={form.handleSubmit(onOnboard)} className="space-y-4" noValidate>
          <div className="space-y-1.5">
            <Label htmlFor="agency-name">{t("agencyName")}</Label>
            <Input id="agency-name" {...form.register("name")} />
            {form.formState.errors.name && (
              <p className="text-xs text-red-600">{form.formState.errors.name.message}</p>
            )}
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-1.5">
              <Label htmlFor="agency-slug">{t("slug")}</Label>
              <Input id="agency-slug" {...form.register("slug")} />
              <p className="text-xs text-slate-500">{t("slugHint")}</p>
              {form.formState.errors.slug && (
                <p className="text-xs text-red-600">{form.formState.errors.slug.message}</p>
              )}
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="agency-plan">{t("plan")}</Label>
              <Select id="agency-plan" {...form.register("plan_code")}>
                {plans.map((plan) => (
                  <option key={plan.id} value={plan.code}>
                    {plan.name} ({plan.monthly_price} {plan.currency})
                  </option>
                ))}
              </Select>
              {form.formState.errors.plan_code && (
                <p className="text-xs text-red-600">{form.formState.errors.plan_code.message}</p>
              )}
            </div>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-1.5">
              <Label htmlFor="admin-name">{t("adminName")}</Label>
              <Input id="admin-name" {...form.register("admin_name")} />
              {form.formState.errors.admin_name && (
                <p className="text-xs text-red-600">{form.formState.errors.admin_name.message}</p>
              )}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="admin-email">{t("adminEmail")}</Label>
              <Input id="admin-email" type="email" {...form.register("admin_email")} />
              {form.formState.errors.admin_email && (
                <p className="text-xs text-red-600">{form.formState.errors.admin_email.message}</p>
              )}
            </div>
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="admin-password">{t("adminPassword")}</Label>
            <Input id="admin-password" type="password" {...form.register("admin_password")} />
            {form.formState.errors.admin_password && (
              <p className="text-xs text-red-600">{form.formState.errors.admin_password.message}</p>
            )}
          </div>

          <div className="grid gap-4 sm:grid-cols-3">
            <div className="space-y-1.5">
              <Label htmlFor="hq-name">{t("hqBranchName")}</Label>
              <Input id="hq-name" {...form.register("hq_branch_name")} />
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="hq-code">{t("hqBranchCode")}</Label>
              <Input id="hq-code" {...form.register("hq_branch_code")} />
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="hq-city">{t("hqBranchCity")}</Label>
              <Input id="hq-city" {...form.register("hq_branch_city")} />
            </div>
          </div>

          <div className="flex justify-end gap-2 pt-2">
            <Button variant="secondary" onClick={() => setOnboardOpen(false)}>
              {tCommon("cancel")}
            </Button>
            <Button type="submit" disabled={form.formState.isSubmitting}>
              {tCommon("save")}
            </Button>
          </div>
        </form>
      </Dialog>

      {/* Feature Flag Overrides Dialog */}
      <Dialog
        open={flagTenant !== null}
        onClose={() => setFlagTenant(null)}
        title={flagTenant ? t("featureOverrideTitle", { name: flagTenant.name }) : ""}
        closeLabel={tCommon("close")}
      >
        {flagTenant && (
          <div className="space-y-2">
            {Object.entries(flagTenant.features)
              .sort(([a], [b]) => a.localeCompare(b))
              .map(([key, enabled]) => (
                <div
                  key={key}
                  className="flex items-center justify-between rounded-lg border border-border px-3 py-2"
                >
                  <span className="font-mono text-xs text-foreground">{key}</span>
                  <Button
                    size="sm"
                    variant={enabled ? "primary" : "secondary"}
                    onClick={() => handleToggleFeature(flagTenant, key, enabled)}
                  >
                    {enabled ? tCommon("enabled") : tCommon("disabled")}
                  </Button>
                </div>
              ))}
          </div>
        )}
      </Dialog>
    </div>
  );
}

export function PlatformTenantsView() {
  return (
    <PlatformShell>
      <PlatformTenantsContent />
    </PlatformShell>
  );
}
