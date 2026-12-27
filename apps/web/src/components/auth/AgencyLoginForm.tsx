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

export function AgencyLoginForm() {
  const t = useTranslations("Auth");
  const tApp = useTranslations("App");
  const tCommon = useTranslations("Common");
  const router = useRouter();
  const queryClient = useQueryClient();

  const [step, setStep] = useState<"credentials" | "twoFactor">("credentials");
  const [useRecovery, setUseRecovery] = useState(false);
  const [serverError, setServerError] = useState<string | null>(null);

  const loginSchema = z.object({
    email: z.string().email(t("invalidEmail")),
    password: z.string().min(1, t("requiredField")),
    remember: z.boolean().optional(),
  });

  type LoginValues = z.infer<typeof loginSchema>;

  const twoFactorSchema = z.object({
    code: z.string().min(1, t("requiredField")),
  });

  type TwoFactorValues = z.infer<typeof twoFactorSchema>;

  const loginForm = useForm<LoginValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { email: "", password: "", remember: false },
  });

  const twoFactorForm = useForm<TwoFactorValues>({
    resolver: zodResolver(twoFactorSchema),
    defaultValues: { code: "" },
  });

  const onLoginSubmit = async (values: LoginValues) => {
    setServerError(null);
    await primeCsrfCookie();

    const { data, error, response } = await getApiClient().POST("/v1/auth/login", {
      body: {
        email: values.email,
        password: values.password,
        remember: values.remember,
      },
    });

    if (error !== undefined || !response.ok) {
      const msg = applyServerErrors(error, loginForm.setError, ["email", "password"]);
      setServerError(msg ?? (response.status === 422 ? t("loginFailed") : tCommon("error")));
      return;
    }

    const payload = data as unknown as { two_factor_required?: boolean };
    if (payload.two_factor_required) {
      setStep("twoFactor");
      twoFactorForm.reset({ code: "" });
      return;
    }

    await queryClient.invalidateQueries({ queryKey: ["me"] });
    router.replace("/");
  };

  const onTwoFactorSubmit = async (values: TwoFactorValues) => {
    setServerError(null);
    await primeCsrfCookie();

    const body = useRecovery
      ? { recovery_code: values.code }
      : { code: values.code };

    const { error, response } = await getApiClient().POST("/v1/auth/two-factor-challenge", {
      body,
    });

    if (error !== undefined || !response.ok) {
      const msg = applyServerErrors(error, twoFactorForm.setError);
      setServerError(msg ?? tCommon("error"));
      return;
    }

    await queryClient.invalidateQueries({ queryKey: ["me"] });
    router.replace("/");
  };

  return (
    <div className="flex min-h-screen flex-col items-center justify-center bg-background p-4">
      <div className="mb-4 flex w-full max-w-md items-center justify-between">
        <span className="text-lg font-semibold text-brand">{tApp("name")}</span>
        <LanguageSwitcher />
      </div>

      <Card className="w-full max-w-md">
        <CardHeader>
          <CardTitle>{step === "credentials" ? t("loginTitle") : t("twoFactorTitle")}</CardTitle>
          <CardDescription>
            {step === "credentials" ? t("loginSubtitle") : t("twoFactorSubtitle")}
          </CardDescription>
        </CardHeader>
        <CardContent>
          {serverError && (
            <Alert variant="danger" className="mb-4">
              {serverError}
            </Alert>
          )}

          {step === "credentials" ? (
            <form onSubmit={loginForm.handleSubmit(onLoginSubmit)} className="space-y-4" noValidate>
              <div className="space-y-1.5">
                <Label htmlFor="email">{t("email")}</Label>
                <Input
                  id="email"
                  type="email"
                  autoComplete="email"
                  {...loginForm.register("email")}
                />
                {loginForm.formState.errors.email && (
                  <p className="text-xs text-red-600">{loginForm.formState.errors.email.message}</p>
                )}
              </div>

              <div className="space-y-1.5">
                <Label htmlFor="password">{t("password")}</Label>
                <Input
                  id="password"
                  type="password"
                  autoComplete="current-password"
                  {...loginForm.register("password")}
                />
                {loginForm.formState.errors.password && (
                  <p className="text-xs text-red-600">
                    {loginForm.formState.errors.password.message}
                  </p>
                )}
              </div>

              <label className="flex items-center gap-2 text-sm text-slate-600">
                <input
                  type="checkbox"
                  className="h-4 w-4 rounded border-border accent-brand"
                  {...loginForm.register("remember")}
                />
                <span>{t("remember")}</span>
              </label>

              <Button
                type="submit"
                className="w-full"
                disabled={loginForm.formState.isSubmitting}
              >
                {loginForm.formState.isSubmitting ? t("signingIn") : t("signIn")}
              </Button>
            </form>
          ) : (
            <form
              onSubmit={twoFactorForm.handleSubmit(onTwoFactorSubmit)}
              className="space-y-4"
              noValidate
            >
              <div className="space-y-1.5">
                <Label htmlFor="code">
                  {useRecovery ? t("recoveryCode") : t("totpCode")}
                </Label>
                <Input
                  id="code"
                  type="text"
                  autoComplete="one-time-code"
                  {...twoFactorForm.register("code")}
                />
                {twoFactorForm.formState.errors.code && (
                  <p className="text-xs text-red-600">
                    {twoFactorForm.formState.errors.code.message}
                  </p>
                )}
              </div>

              <Button
                type="submit"
                className="w-full"
                disabled={twoFactorForm.formState.isSubmitting}
              >
                {t("verify")}
              </Button>

              <div className="flex items-center justify-between text-sm">
                <button
                  type="button"
                  className="text-brand hover:underline"
                  onClick={() => {
                    setUseRecovery((prev) => !prev);
                    twoFactorForm.reset({ code: "" });
                  }}
                >
                  {useRecovery ? t("useTotpCode") : t("useRecoveryCode")}
                </button>
                <button
                  type="button"
                  className="text-slate-500 hover:underline"
                  onClick={() => {
                    setStep("credentials");
                    setServerError(null);
                  }}
                >
                  {t("backToLogin")}
                </button>
              </div>
            </form>
          )}

          <div className="mt-5 border-t border-border pt-4 text-center text-sm">
            <Link href="/platform/login" className="text-slate-500 hover:text-brand hover:underline">
              {t("platformAdminLink")}
            </Link>
          </div>
        </CardContent>
      </Card>
    </div>
  );
}
