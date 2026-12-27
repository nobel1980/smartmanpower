"use client";

import { Building2, FileSearch, ShieldCheck, Users } from "lucide-react";
import { useTranslations } from "next-intl";
import Link from "next/link";

import { AppShell, useMe } from "@/components/shell/AppShell";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";

function DashboardContent() {
  const me = useMe();
  const t = useTranslations("Dashboard");
  const tCommon = useTranslations("Common");
  const tNav = useTranslations("Nav");

  const canViewCandidates = me.capabilities.includes("candidates.view");
  const canViewBranches = me.capabilities.includes("branches.view");
  const canViewAuditLogs = me.capabilities.includes("audit_logs.view");
  const featureEntries = Object.entries(me.features).sort(([a], [b]) => a.localeCompare(b));

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-semibold text-foreground">
          {t("welcome", { name: me.user.name })}
        </h1>
        <p className="mt-1 text-sm text-slate-500">
          {t("workspace")}: <span className="font-medium text-foreground">{me.tenant?.name}</span>
          {me.tenant?.slug ? ` (${me.tenant.slug})` : ""}
        </p>
      </div>

      <div className="grid gap-4 md:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>{t("roles")}</CardTitle>
          </CardHeader>
          <CardContent>
            {me.roles.length === 0 ? (
              <p className="text-sm text-slate-500">{t("noRoles")}</p>
            ) : (
              <div className="flex flex-wrap gap-2">
                {me.roles.map((role) => (
                  <Badge key={role} variant="brand">
                    {role}
                  </Badge>
                ))}
              </div>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{t("enabledFeatures")}</CardTitle>
          </CardHeader>
          <CardContent>
            <div className="flex flex-wrap gap-2">
              {featureEntries.map(([key, enabled]) => (
                <Badge key={key} variant={enabled ? "success" : "neutral"}>
                  {key}: {enabled ? tCommon("enabled") : tCommon("disabled")}
                </Badge>
              ))}
            </div>
          </CardContent>
        </Card>
      </div>

      <section className="space-y-3">
        <h2 className="text-base font-semibold text-foreground">{t("quickActions")}</h2>
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {canViewCandidates && (
            <Link href="/candidates">
              <Card className="h-full transition-colors hover:border-brand/50">
                <CardHeader>
                  <Users className="h-5 w-5 text-brand" />
                  <CardTitle className="mt-2 text-base">{tNav("candidates")}</CardTitle>
                  <CardDescription>{t("manageCandidates")}</CardDescription>
                </CardHeader>
              </Card>
            </Link>
          )}
          {canViewBranches && (
            <Link href="/branches">
              <Card className="h-full transition-colors hover:border-brand/50">
                <CardHeader>
                  <Building2 className="h-5 w-5 text-brand" />
                  <CardTitle className="mt-2 text-base">{tNav("branches")}</CardTitle>
                  <CardDescription>{t("manageBranches")}</CardDescription>
                </CardHeader>
              </Card>
            </Link>
          )}
          {canViewAuditLogs && (
            <Link href="/audit-logs">
              <Card className="h-full transition-colors hover:border-brand/50">
                <CardHeader>
                  <FileSearch className="h-5 w-5 text-brand" />
                  <CardTitle className="mt-2 text-base">{tNav("auditLogs")}</CardTitle>
                  <CardDescription>{t("viewAuditLogs")}</CardDescription>
                </CardHeader>
              </Card>
            </Link>
          )}
          <Link href="/settings/security">
            <Card className="h-full transition-colors hover:border-brand/50">
              <CardHeader>
                <ShieldCheck className="h-5 w-5 text-brand" />
                <CardTitle className="mt-2 text-base">{tNav("security")}</CardTitle>
                <CardDescription>{t("manageSecurity")}</CardDescription>
              </CardHeader>
            </Card>
          </Link>
        </div>
      </section>
    </div>
  );
}

export function DashboardView() {
  return (
    <AppShell>
      <DashboardContent />
    </AppShell>
  );
}
