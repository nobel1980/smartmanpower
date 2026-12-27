"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Building, CreditCard, LogOut, Menu, Receipt, X } from "lucide-react";
import { useTranslations } from "next-intl";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";

import { LanguageSwitcher } from "@/components/LanguageSwitcher";
import { Button } from "@/components/ui/button";
import { ApiRequestError, fetchPlatformMe, getApiClient } from "@/lib/api";
import { cn } from "@/lib/cn";

export function PlatformShell({ children }: { children: ReactNode }) {
  const t = useTranslations("Platform");
  const tNav = useTranslations("Nav");
  const tCommon = useTranslations("Common");
  const pathname = usePathname();
  const router = useRouter();
  const queryClient = useQueryClient();
  const [sidebarOpen, setSidebarOpen] = useState(false);

  const { data: owner, isLoading, error } = useQuery({
    queryKey: ["platform-me"],
    queryFn: fetchPlatformMe,
  });

  useEffect(() => {
    if (error instanceof ApiRequestError && (error.status === 401 || error.status === 403)) {
      router.replace("/platform/login");
    }
  }, [error, router]);

  const handleLogout = async () => {
    await getApiClient().POST("/v1/platform/auth/logout");
    queryClient.clear();
    router.replace("/platform/login");
  };

  if (isLoading || error || !owner) {
    return (
      <div className="flex min-h-screen items-center justify-center p-6 text-sm text-slate-500">
        {tCommon("loading")}
      </div>
    );
  }

  const navLinks = [
    { href: "/platform/tenants", label: tNav("platformTenants"), icon: Building },
    { href: "/platform/plans", label: tNav("platformPlans"), icon: CreditCard },
    { href: "/platform/billing", label: tNav("platformBilling"), icon: Receipt },
  ];

  return (
    <div className="min-h-screen bg-background">
      {sidebarOpen && (
        <div
          className="fixed inset-0 z-30 bg-slate-900/40 lg:hidden"
          onClick={() => setSidebarOpen(false)}
        />
      )}

      <aside
        className={cn(
          "fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-slate-800 bg-slate-900 text-slate-100 transition-transform lg:translate-x-0",
          sidebarOpen ? "translate-x-0" : "-translate-x-full",
        )}
      >
        <div className="flex h-16 items-center justify-between border-b border-slate-800 px-4">
          <Link href="/platform/tenants" className="truncate text-sm font-semibold text-white">
            {t("title")}
          </Link>
          <Button
            variant="ghost"
            size="icon"
            className="text-slate-300 hover:bg-slate-800 lg:hidden"
            onClick={() => setSidebarOpen(false)}
            aria-label={tCommon("close")}
          >
            <X className="h-4 w-4" />
          </Button>
        </div>

        <nav className="flex-1 space-y-1 p-3">
          {navLinks.map(({ href, label, icon: Icon }) => {
            const active = pathname === href || (href === "/platform/tenants" && pathname === "/platform");
            return (
              <Link
                key={href}
                href={href}
                onClick={() => setSidebarOpen(false)}
                className={cn(
                  "flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition-colors",
                  active
                    ? "bg-slate-800 text-white"
                    : "text-slate-300 hover:bg-slate-800/60 hover:text-white",
                )}
              >
                <Icon className="h-4 w-4 shrink-0" />
                <span className="truncate">{label}</span>
              </Link>
            );
          })}
        </nav>

        <div className="border-t border-slate-800 p-3">
          <div className="mb-2 px-2">
            <p className="truncate text-sm font-medium text-white">{owner.name}</p>
            <p className="truncate text-xs text-slate-400">{owner.email}</p>
          </div>
          <Button
            variant="ghost"
            size="sm"
            className="w-full justify-start text-slate-300 hover:bg-slate-800 hover:text-white"
            onClick={handleLogout}
          >
            <LogOut className="h-4 w-4" />
            <span>{tCommon("signOut")}</span>
          </Button>
        </div>
      </aside>

      <div className="lg:pl-64">
        <header className="sticky top-0 z-20 flex h-16 items-center justify-between border-b border-border bg-card/95 px-4 backdrop-blur sm:px-6">
          <Button
            variant="ghost"
            size="icon"
            className="lg:hidden"
            onClick={() => setSidebarOpen(true)}
            aria-label={tNav("menuToggle")}
          >
            <Menu className="h-5 w-5" />
          </Button>
          <div className="ml-auto">
            <LanguageSwitcher />
          </div>
        </header>

        <main className="mx-auto max-w-6xl p-4 sm:p-6">{children}</main>
      </div>
    </div>
  );
}
