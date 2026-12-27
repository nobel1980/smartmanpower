"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useQueryClient } from "@tanstack/react-query";
import { useTranslations } from "next-intl";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { useForm } from "react-hook-form";
import { z } from "zod";

import { LanguageSwitcher } from "@/components/LanguageSwitcher";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { getApiClient, primeCsrfCookie } from "@/lib/api";
import { applyServerErrors } from "@/lib/api-errors";

export function PlatformLoginForm() {
  const t = useTranslations("Platform");
  const tAuth = useTranslations("Auth");
  const tCommon = useTranslations("Common");
  const router = useRouter();
  const queryClient = useQueryClient();
  const [serverError, setServerError] = useState<string | null>(null);

  const schema = z.object({
    email: z.string().email(tAuth("invalidEmail")),
    password: z.string().min(1, tAuth("requiredField")),
  });

  type Values = z.infer<typeof schema>;

  const form = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { email: "", password: "" },
  });

  const onSubmit = async (values: Values) => {
    setServerError(null);
    await primeCsrfCookie();

    const { error, response } = await getApiClient().POST("/v1/platform/auth/login", {
      body: values,
    });

    if (error !== undefined || !response.ok) {
      const msg = applyServerErrors(error, form.setError, ["email", "password"]);
      setServerError(msg ?? (response.status === 422 ? tAuth("loginFailed") : tCommon("error")));
      return;
    }

    await queryClient.invalidateQueries({ queryKey: ["platform-me"] });
    router.replace("/platform/tenants");
  };

  return (
    <div className="flex min-h-screen flex-col items-center justify-center bg-background p-4">
      <div className="mb-4 flex w-full max-w-md items-center justify-between">
        <span className="text-lg font-semibold text-foreground">{t("title")}</span>
        <LanguageSwitcher />
      </div>

      <Card className="w-full max-w-md">
        <CardHeader>
          <CardTitle>{t("loginTitle")}</CardTitle>
          <CardDescription>{t("loginSubtitle")}</CardDescription>
        </CardHeader>
        <CardContent>
          {serverError && (
            <Alert variant="danger" className="mb-4">
              {serverError}
            </Alert>
          )}

          <form onSubmit={form.handleSubmit(onSubmit)} className="space-y-4" noValidate>
            <div className="space-y-1.5">
              <Label htmlFor="platform-email">{tAuth("email")}</Label>
              <Input
                id="platform-email"
                type="email"
                autoComplete="email"
                {...form.register("email")}
              />
              {form.formState.errors.email && (
                <p className="text-xs text-red-600">{form.formState.errors.email.message}</p>
              )}
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="platform-password">{tAuth("password")}</Label>
              <Input
                id="platform-password"
                type="password"
                autoComplete="current-password"
                {...form.register("password")}
              />
              {form.formState.errors.password && (
                <p className="text-xs text-red-600">{form.formState.errors.password.message}</p>
              )}
            </div>

            <Button type="submit" className="w-full" disabled={form.formState.isSubmitting}>
              {form.formState.isSubmitting ? tAuth("signingIn") : tAuth("signIn")}
            </Button>
          </form>

          <div className="mt-5 border-t border-border pt-4 text-center text-sm">
            <Link href="/login" className="text-slate-500 hover:text-brand hover:underline">
              {t("agencyLink")}
            </Link>
          </div>
        </CardContent>
      </Card>
    </div>
  );
}
