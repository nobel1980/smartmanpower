"use client";

import { useQuery } from "@tanstack/react-query";
import { useTranslations } from "next-intl";

import { PlatformShell } from "@/components/platform/PlatformShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { getApiClient, type PlanItem } from "@/lib/api";

function PlatformPlansContent() {
  const t = useTranslations("Platform");
  const tCommon = useTranslations("Common");

  const { data, isLoading, error } = useQuery({
    queryKey: ["platform-plans"],
    queryFn: async (): Promise<PlanItem[]> => {
      const result = await getApiClient().GET("/v1/platform/plans");
      if (result.error !== undefined || !result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return (result.data as unknown as { data: PlanItem[] }).data;
    },
  });

  const plans = data ?? [];

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-2xl font-semibold text-foreground">{t("plansTitle")}</h1>
        <p className="text-sm text-slate-500">{t("plansSubtitle")}</p>
      </div>

      {error && <Alert variant="danger">{tCommon("error")}</Alert>}

      {isLoading ? (
        <p className="text-sm text-slate-500">{tCommon("loading")}</p>
      ) : plans.length === 0 ? (
        <p className="text-sm text-slate-500">{t("emptyPlans")}</p>
      ) : (
        <div className="grid gap-4 md:grid-cols-3">
          {plans.map((plan) => (
            <Card key={plan.id}>
              <CardHeader>
                <div className="flex items-center justify-between gap-2">
                  <CardTitle>{plan.name}</CardTitle>
                  <Badge variant={plan.is_active ? "success" : "neutral"}>
                    {plan.is_active ? tCommon("active") : tCommon("inactive")}
                  </Badge>
                </div>
                {plan.description && <CardDescription>{plan.description}</CardDescription>}
              </CardHeader>
              <CardContent className="space-y-4">
                <div>
                  <p className="text-xs uppercase text-slate-500">{t("monthlyPrice")}</p>
                  <p className="font-mono text-xl font-semibold text-foreground">
                    {plan.monthly_price} {plan.currency}
                  </p>
                </div>
                <div className="space-y-1.5">
                  <p className="text-xs uppercase text-slate-500">{t("entitlements")}</p>
                  <div className="flex flex-wrap gap-1.5">
                    {(plan.features ?? []).map((feature) => (
                      <Badge
                        key={feature.feature_key}
                        variant={feature.enabled ? "brand" : "neutral"}
                      >
                        {feature.feature_key}
                        {feature.enabled && feature.limit_value !== null
                          ? ` (${feature.limit_value})`
                          : ""}
                      </Badge>
                    ))}
                  </div>
                </div>
              </CardContent>
            </Card>
          ))}
        </div>
      )}
    </div>
  );
}

export function PlatformPlansView() {
  return (
    <PlatformShell>
      <PlatformPlansContent />
    </PlatformShell>
  );
}
