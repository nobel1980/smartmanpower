"use client";

import { Languages } from "lucide-react";
import { useLocale, useTranslations } from "next-intl";
import { useRouter } from "next/navigation";
import { useTransition } from "react";

import { Button } from "@/components/ui/button";
import { setLocale } from "@/i18n/actions";
import type { Locale } from "@/i18n/config";

export function LanguageSwitcher() {
  const locale = useLocale() as Locale;
  const t = useTranslations("Common");
  const router = useRouter();
  const [isPending, startTransition] = useTransition();

  const nextLocale: Locale = locale === "en" ? "bn" : "en";

  const handleToggle = () => {
    startTransition(async () => {
      await setLocale(nextLocale);
      router.refresh();
    });
  };

  return (
    <Button
      variant="secondary"
      size="sm"
      onClick={handleToggle}
      disabled={isPending}
      aria-label={t("switchLanguage")}
    >
      <Languages className="h-4 w-4" />
      <span>{locale === "en" ? t("langBn") : t("langEn")}</span>
    </Button>
  );
}
