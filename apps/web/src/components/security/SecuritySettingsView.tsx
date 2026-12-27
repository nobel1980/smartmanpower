"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useQueryClient } from "@tanstack/react-query";
import { useTranslations } from "next-intl";
import { useState } from "react";
import { useForm } from "react-hook-form";
import { z } from "zod";

import { AppShell, useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { getApiClient, primeCsrfCookie } from "@/lib/api";
import { applyServerErrors } from "@/lib/api-errors";

interface SetupPayload {
  secret: string;
  otpauth_uri: string;
  recovery_codes: string[];
}

function SecurityContent() {
  const me = useMe();
  const t = useTranslations("Security");
  const tCommon = useTranslations("Common");
  const tAuth = useTranslations("Auth");
  const queryClient = useQueryClient();

  const [setup, setSetup] = useState<SetupPayload | null>(null);
  const [feedback, setFeedback] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const confirmSchema = z.object({
    code: z.string().min(6, tAuth("requiredField")),
  });
  type ConfirmValues = z.infer<typeof confirmSchema>;

  const disableSchema = z.object({
    password: z.string().min(1, tAuth("requiredField")),
  });
  type DisableValues = z.infer<typeof disableSchema>;

  const confirmForm = useForm<ConfirmValues>({
    resolver: zodResolver(confirmSchema),
    defaultValues: { code: "" },
  });

  const disableForm = useForm<DisableValues>({
    resolver: zodResolver(disableSchema),
    defaultValues: { password: "" },
  });

  const handleEnable = async () => {
    setError(null);
    setFeedback(null);
    setBusy(true);
    try {
      await primeCsrfCookie();
      const { data, error: apiError, response } = await getApiClient().POST(
        "/v1/auth/two-factor/enable",
      );
      if (apiError !== undefined || !response.ok) {
        setError(tCommon("error"));
        return;
      }
      setSetup((data as unknown as { data: SetupPayload }).data);
    } finally {
      setBusy(false);
    }
  };

  const onConfirm = async (values: ConfirmValues) => {
    setError(null);
    setFeedback(null);
    await primeCsrfCookie();

    const { error: apiError, response } = await getApiClient().POST(
      "/v1/auth/two-factor/confirm",
      { body: { code: values.code } },
    );

    if (apiError !== undefined || !response.ok) {
      const msg = applyServerErrors(apiError, confirmForm.setError, ["code"]);
      setError(msg ?? tCommon("error"));
      return;
    }

    setSetup(null);
    confirmForm.reset({ code: "" });
    setFeedback(t("confirmedSuccess"));
    await queryClient.invalidateQueries({ queryKey: ["me"] });
  };

  const onDisable = async (values: DisableValues) => {
    setError(null);
    setFeedback(null);
    await primeCsrfCookie();

    // Keep password in the JSON request body (never in URL query logs), even though
    // Scramble emits DELETE FormRequest rules under query parameters in OpenAPI.
    const { error: apiError, response } = await getApiClient().DELETE("/v1/auth/two-factor", {
      body: { password: values.password },
    } as never);

    if (apiError !== undefined || !response.ok) {
      const msg = applyServerErrors(apiError, disableForm.setError, ["password"]);
      setError(msg ?? tCommon("error"));
      return;
    }

    disableForm.reset({ password: "" });
    setFeedback(t("disabledSuccess"));
    await queryClient.invalidateQueries({ queryKey: ["me"] });
  };

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-2xl font-semibold text-foreground">{t("title")}</h1>
        <p className="text-sm text-slate-500">{t("subtitle")}</p>
      </div>

      {feedback && <Alert variant="success">{feedback}</Alert>}
      {error && <Alert variant="danger">{error}</Alert>}

      <Card className="max-w-2xl">
        <CardHeader className="flex flex-row items-center justify-between space-y-0">
          <div>
            <CardTitle>{t("twoFactorStatus")}</CardTitle>
            <CardDescription>{t("subtitle")}</CardDescription>
          </div>
          <Badge variant={me.user.two_factor_enabled ? "success" : "neutral"}>
            {me.user.two_factor_enabled ? tCommon("enabled") : tCommon("disabled")}
          </Badge>
        </CardHeader>
        <CardContent className="space-y-5 pt-4">
          {!me.user.two_factor_enabled && !setup && (
            <Button onClick={handleEnable} disabled={busy}>
              {t("enableButton")}
            </Button>
          )}

          {setup && (
            <div className="space-y-4">
              <div className="space-y-1">
                <Label>{t("secretLabel")}</Label>
                <p className="rounded-lg bg-slate-100 px-3 py-2 font-mono text-sm break-all">
                  {setup.secret}
                </p>
              </div>
              <div className="space-y-1">
                <Label>{t("uriLabel")}</Label>
                <p className="rounded-lg bg-slate-100 px-3 py-2 font-mono text-xs break-all text-slate-600">
                  {setup.otpauth_uri}
                </p>
              </div>
              <Alert variant="warning">
                <p className="font-medium">{t("recoveryCodesTitle")}</p>
                <p className="mt-1 text-xs">{t("recoveryCodesNotice")}</p>
                <div className="mt-2 grid grid-cols-2 gap-1.5 font-mono text-xs">
                  {setup.recovery_codes.map((code) => (
                    <span key={code} className="rounded bg-white px-2 py-1">
                      {code}
                    </span>
                  ))}
                </div>
              </Alert>

              <form onSubmit={confirmForm.handleSubmit(onConfirm)} className="space-y-3" noValidate>
                <div className="space-y-1.5">
                  <Label htmlFor="confirm-code">{t("confirmCode")}</Label>
                  <Input
                    id="confirm-code"
                    type="text"
                    autoComplete="one-time-code"
                    {...confirmForm.register("code")}
                  />
                  {confirmForm.formState.errors.code && (
                    <p className="text-xs text-red-600">
                      {confirmForm.formState.errors.code.message}
                    </p>
                  )}
                </div>
                <Button type="submit" disabled={confirmForm.formState.isSubmitting}>
                  {t("confirmButton")}
                </Button>
              </form>
            </div>
          )}

          {me.user.two_factor_enabled && (
            <form onSubmit={disableForm.handleSubmit(onDisable)} className="space-y-3" noValidate>
              <div className="space-y-1.5">
                <Label htmlFor="disable-password">{t("disablePassword")}</Label>
                <Input
                  id="disable-password"
                  type="password"
                  autoComplete="current-password"
                  {...disableForm.register("password")}
                />
                {disableForm.formState.errors.password && (
                  <p className="text-xs text-red-600">
                    {disableForm.formState.errors.password.message}
                  </p>
                )}
              </div>
              <Button variant="danger" type="submit" disabled={disableForm.formState.isSubmitting}>
                {t("disableButton")}
              </Button>
            </form>
          )}
        </CardContent>
      </Card>
    </div>
  );
}

export function SecuritySettingsView() {
  return (
    <AppShell>
      <SecurityContent />
    </AppShell>
  );
}
