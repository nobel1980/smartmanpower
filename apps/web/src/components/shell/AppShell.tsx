"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import {
  BarChart3,
  Briefcase,
  Building2,
  ClipboardCheck,
  ClipboardList,
  CreditCard,
  FileSearch,
  FileText,
  Kanban,
  Landmark,
  LayoutDashboard,
  LogOut,
  Menu,
  ShieldCheck,
  Users,
  Wallet,
  X,
} from "lucide-react";
import { useTranslations } from "next-intl";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { createContext, useContext, useEffect, useMemo, useState, type ReactNode } from "react";

import { LanguageSwitcher } from "@/components/LanguageSwitcher";
import { TenantBrandStyle } from "@/components/shell/TenantBrandStyle";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ApiRequestError, fetchMe, getApiClient, type MePayload } from "@/lib/api";
import { cn } from "@/lib/cn";
import { AGENCY_NAV_ITEMS, filterNavItems, type NavIconName } from "@/lib/navigation";

const MeContext = createContext<MePayload | null>(null);

export function useMe(): MePayload {
  const me = useContext(MeContext);
  if (me === null) {
    throw new Error("useMe must be used inside AppShell");
  }
  return me;
}

function renderIcon(name: NavIconName) {
  switch (name) {
    case "dashboard":
      return <LayoutDashboard className="h-4 w-4 shrink-0" />;
    case "candidates":
      return <Users className="h-4 w-4 shrink-0" />;
    case "documents":
      return <FileText className="h-4 w-4 shrink-0" />;
    case "employers":
      return <Briefcase className="h-4 w-4 shrink-0" />;
    case "demands":
      return <ClipboardList className="h-4 w-4 shrink-0" />;
    case "pipeline":
      return <Kanban className="h-4 w-4 shrink-0" />;
    case "processing":
      return <ClipboardCheck className="h-4 w-4 shrink-0" />;
    case "ledger":
      return <Landmark className="h-4 w-4 shrink-0" />;
    case "receivables":
      return <Wallet className="h-4 w-4 shrink-0" />;
    case "reports":
      return <BarChart3 className="h-4 w-4 shrink-0" />;
    case "branches":
      return <Building2 className="h-4 w-4 shrink-0" />;
    case "audit":
      return <FileSearch className="h-4 w-4 shrink-0" />;
    case "billing":
      return <CreditCard className="h-4 w-4 shrink-0" />;
    case "security":
      return <ShieldCheck className="h-4 w-4 shrink-0" />;
  }
}

export function AppShell({ children }: { children: ReactNode }) {
  const tCommon = useTranslations("Common");
  const tNav = useTranslations("Nav");
  const tApp = useTranslations("App");
  const pathname = usePathname();
  const router = useRouter();
  const queryClient = useQueryClient();
  const [sidebarOpen, setSidebarOpen] = useState(false);

  const { data: me, isLoading, error } = useQuery({
    queryKey: ["me"],
    queryFn: fetchMe,
  });

  useEffect(() => {
    if (error instanceof ApiRequestError && (error.status === 401 || error.status === 404)) {
      router.replace("/login");
    }
  }, [error, router]);

  const navItems = useMemo(() => {
    if (!me) {
      return [];
    }
    return filterNavItems(AGENCY_NAV_ITEMS, me.capabilities, me.features);
  }, [me]);

  const handleLogout = async () => {
    await getApiClient().POST("/v1/auth/logout");
    queryClient.clear();
    router.replace("/login");
  };

  if (isLoading) {
    return (
      <div className="flex min-h-screen items-center justify-center p-6 text-sm text-slate-500">
        {tCommon("loading")}
      </div>
    );
  }

  if (error || !me) {
    return (
      <div className="flex min-h-screen items-center justify-center p-6 text-sm text-slate-500">
        {tCommon("loading")}
      </div>
    );
  }

  const workspaceName = me.tenant?.name ?? tApp("name");
  const monogram = workspaceName.slice(0, 1).toUpperCase();

  return (
    <MeContext.Provider value={me}>
      <TenantBrandStyle />
      <div className="min-h-screen bg-background">
        {/* Mobile sidebar backdrop */}
        {sidebarOpen && (
          <div
            className="fixed inset-0 z-30 bg-slate-900/40 lg:hidden"
            onClick={() => setSidebarOpen(false)}
          />
        )}

        {/* Sidebar */}
        <aside
          className={cn(
            "fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-border bg-card transition-transform lg:translate-x-0",
            sidebarOpen ? "translate-x-0" : "-translate-x-full",
          )}
        >
          <div className="flex h-16 items-center justify-between border-b border-border px-4">
            <Link href="/" className="flex min-w-0 items-center gap-2.5">
              <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand text-sm font-semibold text-brand-foreground">
                {monogram}
              </span>
              <span className="truncate text-sm font-semibold text-foreground">
                {workspaceName}
              </span>
            </Link>
            <Button
              variant="ghost"
              size="icon"
              className="lg:hidden"
              onClick={() => setSidebarOpen(false)}
              aria-label={tCommon("close")}
            >
              <X className="h-4 w-4" />
            </Button>
          </div>

          <nav className="flex-1 space-y-1 p-3">
            {navItems.map((item) => {
              const active =
                item.href === "/" ? pathname === "/" : pathname.startsWith(item.href);

              return (
                <Link
                  key={item.id}
                  href={item.href}
                  onClick={() => setSidebarOpen(false)}
                  className={cn(
                    "flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition-colors",
                    active
                      ? "bg-brand-muted text-brand"
                      : "text-slate-600 hover:bg-slate-100 hover:text-foreground",
                  )}
                >
                  {renderIcon(item.icon)}
                  <span className="truncate">{tNav(item.labelKey)}</span>
                </Link>
              );
            })}
          </nav>

          <div className="border-t border-border p-3">
            <div className="mb-2 px-2">
              <p className="truncate text-sm font-medium text-foreground">{me.user.name}</p>
              <p className="truncate text-xs text-slate-500">{me.user.email}</p>
              {me.roles.length > 0 && (
                <div className="mt-1.5 flex flex-wrap gap-1">
                  {me.roles.map((role) => (
                    <Badge key={role} variant="brand">
                      {role}
                    </Badge>
                  ))}
                </div>
              )}
            </div>
            <Button
              variant="ghost"
              size="sm"
              className="w-full justify-start text-slate-600"
              onClick={handleLogout}
            >
              <LogOut className="h-4 w-4" />
              <span>{tCommon("signOut")}</span>
            </Button>
          </div>
        </aside>

        {/* Main column */}
        <div className="lg:pl-64">
          <header className="sticky top-0 z-20 flex h-16 items-center justify-between border-b border-border bg-card/95 px-4 backdrop-blur sm:px-6">
            <div className="flex items-center gap-2">
              <Button
                variant="ghost"
                size="icon"
                className="lg:hidden"
                onClick={() => setSidebarOpen(true)}
                aria-label={tNav("menuToggle")}
              >
                <Menu className="h-5 w-5" />
              </Button>
              <span className="truncate text-sm font-medium text-slate-600 lg:hidden">
                {workspaceName}
              </span>
            </div>
            <div className="flex items-center gap-2">
              <LanguageSwitcher />
            </div>
          </header>

          <main className="mx-auto max-w-6xl p-4 sm:p-6">{children}</main>
        </div>
      </div>
    </MeContext.Provider>
  );
}
