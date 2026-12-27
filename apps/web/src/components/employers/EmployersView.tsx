"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Pencil, Plus, Trash2 } from "lucide-react";
import { useTranslations } from "next-intl";
import { useState, type FormEvent } from "react";

import { AppShell, useMe } from "@/components/shell/AppShell";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import {
  getApiClient,
  primeCsrfCookie,
  type EmployerContactItem,
  type EmployerItem,
  type PaginationMeta,
} from "@/lib/api";

function emptyContact(isPrimary = false): EmployerContactItem {
  return {
    name: "",
    designation: "",
    email: "",
    phone: "",
    whatsapp: "",
    is_primary: isPrimary,
  };
}

function EmployersContent() {
  const me = useMe();
  const t = useTranslations("Employers");
  const tCommon = useTranslations("Common");
  const queryClient = useQueryClient();

  const canView = me.capabilities.includes("demands.view");
  const canManage = me.capabilities.includes("demands.manage");

  const [search, setSearch] = useState("");
  const [countryFilter, setCountryFilter] = useState("");
  const [page, setPage] = useState(1);

  const [showForm, setShowForm] = useState(false);
  const [editingId, setEditingId] = useState<string | null>(null);
  const [companyName, setCompanyName] = useState("");
  const [country, setCountry] = useState("");
  const [city, setCity] = useState("");
  const [industry, setIndustry] = useState("");
  const [licenseNumber, setLicenseNumber] = useState("");
  const [website, setWebsite] = useState("");
  const [isActive, setIsActive] = useState(true);
  const [contacts, setContacts] = useState<EmployerContactItem[]>([emptyContact(true)]);
  const [saving, setSaving] = useState(false);
  const [feedback, setFeedback] = useState<{ kind: "success" | "danger"; message: string } | null>(null);

  const { data, isLoading, error } = useQuery({
    queryKey: ["employers", search, countryFilter, page],
    enabled: canView,
    queryFn: async (): Promise<{ data: EmployerItem[]; meta: PaginationMeta }> => {
      const result = await getApiClient().GET("/v1/employers", {
        params: {
          query: {
            search: search.trim() || undefined,
            country: countryFilter.trim() || undefined,
            per_page: 20,
            page,
          } as never,
        },
      });
      if (result.error !== undefined || !result.response.ok) {
        throw new Error(tCommon("error"));
      }
      return result.data as unknown as { data: EmployerItem[]; meta: PaginationMeta };
    },
  });

  if (!canView) {
    return <Alert variant="danger">{t("noPermission")}</Alert>;
  }

  const resetForm = () => {
    setEditingId(null);
    setCompanyName("");
    setCountry("");
    setCity("");
    setIndustry("");
    setLicenseNumber("");
    setWebsite("");
    setIsActive(true);
    setContacts([emptyContact(true)]);
    setShowForm(false);
  };

  const openEdit = (employer: EmployerItem) => {
    setEditingId(employer.id);
    setCompanyName(employer.company_name);
    setCountry(employer.country);
    setCity(employer.city ?? "");
    setIndustry(employer.industry ?? "");
    setLicenseNumber(employer.license_number ?? "");
    setWebsite(employer.website ?? "");
    setIsActive(employer.is_active);
    setContacts(
      employer.contacts.length > 0
        ? employer.contacts.map((c) => ({ ...c }))
        : [emptyContact(true)],
    );
    setShowForm(true);
    setFeedback(null);
  };

  const handleSubmit = async (event: FormEvent) => {
    event.preventDefault();
    setSaving(true);
    setFeedback(null);

    const payload = {
      company_name: companyName.trim(),
      country: country.trim(),
      city: city.trim() || undefined,
      industry: industry.trim() || undefined,
      license_number: licenseNumber.trim() || undefined,
      website: website.trim() || undefined,
      is_active: isActive,
      contacts: contacts
        .filter((c) => c.name.trim() !== "")
        .map((c) => ({
          name: c.name.trim(),
          designation: c.designation?.trim() || undefined,
          email: c.email?.trim() || undefined,
          phone: c.phone?.trim() || undefined,
          whatsapp: c.whatsapp?.trim() || undefined,
          is_primary: c.is_primary,
        })),
    };

    try {
      await primeCsrfCookie();
      const response = editingId
        ? await getApiClient().PUT("/v1/employers/{employer}", {
            params: { path: { employer: editingId } },
            body: payload,
          })
        : await getApiClient().POST("/v1/employers", { body: payload });

      if (!response.response.ok) {
        setFeedback({ kind: "danger", message: tCommon("error") });
        return;
      }

      setFeedback({
        kind: "success",
        message: editingId ? t("updatedSuccess") : t("createdSuccess"),
      });
      resetForm();
      await queryClient.invalidateQueries({ queryKey: ["employers"] });
    } catch {
      setFeedback({ kind: "danger", message: tCommon("error") });
    } finally {
      setSaving(false);
    }
  };

  const handleDelete = async (employer: EmployerItem) => {
    if (!window.confirm(t("confirmDelete"))) {
      return;
    }

    setFeedback(null);
    await primeCsrfCookie();
    const result = await getApiClient().DELETE("/v1/employers/{employer}", {
      params: { path: { employer: employer.id } },
    });

    if (result.response.ok) {
      await queryClient.invalidateQueries({ queryKey: ["employers"] });
    } else {
      setFeedback({ kind: "danger", message: tCommon("error") });
    }
  };

  const updateContact = (index: number, patch: Partial<EmployerContactItem>) => {
    setContacts((prev) => prev.map((c, idx) => (idx === index ? { ...c, ...patch } : c)));
  };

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
              if (showForm) {
                resetForm();
              } else {
                setShowForm(true);
              }
            }}
          >
            <Plus className="h-4 w-4" />
            <span>{showForm ? tCommon("cancel") : t("addEmployer")}</span>
          </Button>
        )}
      </div>

      {feedback && (
        <Alert variant={feedback.kind === "success" ? "success" : "danger"}>
          {feedback.message}
        </Alert>
      )}

      {showForm && canManage && (
        <Card>
          <CardHeader>
            <CardTitle className="text-base">
              {editingId ? t("editEmployer") : t("addEmployer")}
            </CardTitle>
          </CardHeader>
          <CardContent>
            <form onSubmit={handleSubmit} className="space-y-4">
              <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div className="space-y-1">
                  <label className="text-xs font-medium text-slate-600">{t("companyName")}</label>
                  <Input required value={companyName} onChange={(e) => setCompanyName(e.target.value)} />
                </div>
                <div className="space-y-1">
                  <label className="text-xs font-medium text-slate-600">{t("country")}</label>
                  <Input required value={country} onChange={(e) => setCountry(e.target.value)} />
                </div>
                <div className="space-y-1">
                  <label className="text-xs font-medium text-slate-600">{t("city")}</label>
                  <Input value={city} onChange={(e) => setCity(e.target.value)} />
                </div>
                <div className="space-y-1">
                  <label className="text-xs font-medium text-slate-600">{t("industry")}</label>
                  <Input value={industry} onChange={(e) => setIndustry(e.target.value)} />
                </div>
                <div className="space-y-1">
                  <label className="text-xs font-medium text-slate-600">{t("licenseNumber")}</label>
                  <Input value={licenseNumber} onChange={(e) => setLicenseNumber(e.target.value)} />
                </div>
                <div className="space-y-1">
                  <label className="text-xs font-medium text-slate-600">{t("website")}</label>
                  <Input value={website} onChange={(e) => setWebsite(e.target.value)} />
                </div>
              </div>

              <label className="inline-flex items-center gap-2 text-sm text-slate-700">
                <input
                  type="checkbox"
                  checked={isActive}
                  onChange={(e) => setIsActive(e.target.checked)}
                />
                <span>{t("isActive")}</span>
              </label>

              <div className="space-y-2 border-t border-border pt-4">
                <div className="flex items-center justify-between">
                  <h3 className="text-sm font-medium text-foreground">{t("contactsSection")}</h3>
                  <Button
                    type="button"
                    variant="secondary"
                    size="sm"
                    onClick={() => setContacts((prev) => [...prev, emptyContact(false)])}
                  >
                    <Plus className="h-3.5 w-3.5" />
                    <span>{t("addContact")}</span>
                  </Button>
                </div>
                {contacts.map((contact, idx) => (
                  <div
                    key={idx}
                    className="grid gap-2 rounded-lg border border-border bg-slate-50/60 p-3 sm:grid-cols-3 lg:grid-cols-6"
                  >
                    <Input
                      placeholder={t("contactName")}
                      value={contact.name}
                      onChange={(e) => updateContact(idx, { name: e.target.value })}
                    />
                    <Input
                      placeholder={t("designation")}
                      value={contact.designation ?? ""}
                      onChange={(e) => updateContact(idx, { designation: e.target.value })}
                    />
                    <Input
                      type="email"
                      placeholder={t("email")}
                      value={contact.email ?? ""}
                      onChange={(e) => updateContact(idx, { email: e.target.value })}
                    />
                    <Input
                      placeholder={t("phone")}
                      value={contact.phone ?? ""}
                      onChange={(e) => updateContact(idx, { phone: e.target.value })}
                    />
                    <label className="flex items-center gap-1.5 text-xs text-slate-600">
                      <input
                        type="checkbox"
                        checked={contact.is_primary}
                        onChange={(e) => updateContact(idx, { is_primary: e.target.checked })}
                      />
                      <span>{t("primary")}</span>
                    </label>
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      onClick={() => setContacts((prev) => prev.filter((_, i) => i !== idx))}
                    >
                      {t("remove")}
                    </Button>
                  </div>
                ))}
              </div>

              <div className="flex justify-end gap-2">
                <Button type="button" variant="secondary" onClick={resetForm}>
                  {tCommon("cancel")}
                </Button>
                <Button type="submit" disabled={saving}>
                  {tCommon("save")}
                </Button>
              </div>
            </form>
          </CardContent>
        </Card>
      )}

      <Card>
        <CardContent className="flex flex-wrap gap-3 pt-6">
          <Input
            className="max-w-sm"
            placeholder={t("searchPlaceholder")}
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
          />
          <Input
            className="max-w-xs"
            placeholder={t("allCountries")}
            value={countryFilter}
            onChange={(e) => {
              setCountryFilter(e.target.value);
              setPage(1);
            }}
          />
        </CardContent>
      </Card>

      <Card>
        <CardContent className="pt-6">
          {isLoading ? (
            <p className="text-sm text-slate-500">{tCommon("loading")}</p>
          ) : error ? (
            <Alert variant="danger">{tCommon("error")}</Alert>
          ) : !data || data.data.length === 0 ? (
            <p className="text-sm text-slate-500">{t("empty")}</p>
          ) : (
            <div className="space-y-4">
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead>
                    <tr className="border-b border-border text-xs uppercase text-slate-500">
                      <th className="py-2 pr-4">{t("companyName")}</th>
                      <th className="py-2 pr-4">{t("country")}</th>
                      <th className="py-2 pr-4">{t("contactsSection")}</th>
                      <th className="py-2 pr-4">{t("demandsCount")}</th>
                      <th className="py-2 pr-4" />
                    </tr>
                  </thead>
                  <tbody>
                    {data.data.map((employer) => {
                      const primary = employer.contacts[0];
                      return (
                        <tr key={employer.id} className="border-b border-border/60 last:border-0">
                          <td className="py-3 pr-4">
                            <p className="font-medium text-foreground">{employer.company_name}</p>
                            <p className="font-mono text-xs text-slate-500">{employer.employer_code}</p>
                          </td>
                          <td className="py-3 pr-4">
                            <span>{employer.country}</span>
                            {employer.city && <span className="text-xs text-slate-500"> · {employer.city}</span>}
                            <div className="mt-1">
                              <Badge variant={employer.is_active ? "success" : "neutral"}>
                                {employer.is_active ? tCommon("active") : tCommon("inactive")}
                              </Badge>
                            </div>
                          </td>
                          <td className="py-3 pr-4 text-xs text-slate-600">
                            {primary ? (
                              <>
                                <p className="font-medium text-foreground">{primary.name}</p>
                                <p>{primary.phone ?? primary.email ?? "—"}</p>
                              </>
                            ) : (
                              "—"
                            )}
                          </td>
                          <td className="py-3 pr-4 font-mono">{employer.demands_count ?? 0}</td>
                          <td className="py-3 text-right">
                            {canManage && (
                              <div className="inline-flex gap-1">
                                <Button variant="ghost" size="sm" onClick={() => openEdit(employer)}>
                                  <Pencil className="h-3.5 w-3.5" />
                                </Button>
                                <Button variant="ghost" size="sm" onClick={() => handleDelete(employer)}>
                                  <Trash2 className="h-3.5 w-3.5 text-red-600" />
                                </Button>
                              </div>
                            )}
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>

              {data.meta.last_page > 1 && (
                <div className="flex items-center justify-between">
                  <span className="text-xs text-slate-500">
                    {tCommon("pageOf", { page: data.meta.current_page, lastPage: data.meta.last_page })}
                  </span>
                  <div className="flex gap-2">
                    <Button
                      variant="secondary"
                      size="sm"
                      disabled={data.meta.current_page <= 1}
                      onClick={() => setPage((p) => Math.max(1, p - 1))}
                    >
                      {tCommon("previous")}
                    </Button>
                    <Button
                      variant="secondary"
                      size="sm"
                      disabled={data.meta.current_page >= data.meta.last_page}
                      onClick={() => setPage((p) => p + 1)}
                    >
                      {tCommon("next")}
                    </Button>
                  </div>
                </div>
              )}
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  );
}

export function EmployersView() {
  return (
    <AppShell>
      <EmployersContent />
    </AppShell>
  );
}
