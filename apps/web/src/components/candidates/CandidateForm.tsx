"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useQuery } from "@tanstack/react-query";
import { Plus, Trash2 } from "lucide-react";
import { useTranslations } from "next-intl";
import { useState } from "react";
import { useFieldArray, useForm } from "react-hook-form";
import { z } from "zod";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Select } from "@/components/ui/select";
import {
  getApiClient,
  primeCsrfCookie,
  type BranchItem,
  type CandidateDetailItem,
  type DuplicateMatchItem,
  type SubAgentItem,
} from "@/lib/api";
import { applyServerErrors } from "@/lib/api-errors";

interface CandidateFormProps {
  mode: "create" | "edit";
  initial?: CandidateDetailItem;
  onSuccess: (candidate: CandidateDetailItem) => void;
  onCancel: () => void;
}

export function CandidateForm({ mode, initial, onSuccess, onCancel }: CandidateFormProps) {
  const t = useTranslations("Candidates");
  const tCommon = useTranslations("Common");
  const tAuth = useTranslations("Auth");

  const [serverError, setServerError] = useState<string | null>(null);
  const [duplicates, setDuplicates] = useState<DuplicateMatchItem[] | null>(null);
  const [checkingDup, setCheckingDup] = useState(false);

  const branchesQuery = useQuery({
    queryKey: ["branches-all"],
    queryFn: async (): Promise<BranchItem[]> => {
      const result = await getApiClient().GET("/v1/branches");
      if (result.error !== undefined || !result.response.ok) {
        return [];
      }
      return (result.data as unknown as { data: BranchItem[] }).data;
    },
  });

  const subAgentsQuery = useQuery({
    queryKey: ["sub-agents-all"],
    queryFn: async (): Promise<SubAgentItem[]> => {
      const result = await getApiClient().GET("/v1/sub-agents");
      if (result.error !== undefined || !result.response.ok) {
        return [];
      }
      return (result.data as unknown as { data: SubAgentItem[] }).data;
    },
  });

  const skillSchema = z.object({
    name: z.string().min(1, tAuth("requiredField")).max(120),
    level: z.enum(["", "beginner", "intermediate", "expert"]).optional(),
    years_of_experience: z.string().optional(),
  });

  const experienceSchema = z.object({
    job_title: z.string().min(1, tAuth("requiredField")).max(150),
    employer_name: z.string().max(150).optional(),
    country: z.string().max(80).optional(),
    start_date: z.string().optional(),
    end_date: z.string().optional(),
  });

  const schema = z.object({
    full_name: z.string().min(1, tAuth("requiredField")).max(255),
    father_name: z.string().max(255).optional(),
    mother_name: z.string().max(255).optional(),
    date_of_birth: z.string().optional(),
    gender: z.enum(["", "male", "female", "other"]).optional(),
    marital_status: z.string().max(24).optional(),
    nationality: z.string().max(64).optional(),
    religion: z.string().max(32).optional(),
    education_level: z.string().max(64).optional(),
    primary_trade: z.string().max(120).optional(),
    phone: z.string().min(1, tAuth("requiredField")).max(32),
    alternate_phone: z.string().max(32).optional(),
    email: z.string().optional(),
    district: z.string().max(100).optional(),
    address: z.string().optional(),
    branch_id: z.string().optional(),
    sub_agent_id: z.string().optional(),
    passport_no: z.string().max(32).optional(),
    passport_expiry_date: z.string().optional(),
    national_id: z.string().max(32).optional(),
    notes: z.string().optional(),
    allow_duplicate_phone: z.boolean().optional(),
    skills: z.array(skillSchema),
    experiences: z.array(experienceSchema),
  });

  type FormValues = z.infer<typeof schema>;

  const form = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: {
      full_name: initial?.full_name ?? "",
      father_name: initial?.father_name ?? "",
      mother_name: initial?.mother_name ?? "",
      date_of_birth: initial?.date_of_birth ?? "",
      gender: (initial?.gender as "" | "male" | "female" | "other" | null) ?? "",
      marital_status: initial?.marital_status ?? "",
      nationality: initial?.nationality ?? "Bangladeshi",
      religion: initial?.religion ?? "",
      education_level: initial?.education_level ?? "",
      primary_trade: initial?.primary_trade ?? "",
      phone: initial?.phone ?? "",
      alternate_phone: initial?.alternate_phone ?? "",
      email: initial?.email ?? "",
      district: initial?.district ?? "",
      address: initial?.address ?? "",
      branch_id: initial?.branch_id ?? "",
      sub_agent_id: initial?.sub_agent_id ?? "",
      passport_no: initial?.passport_no ?? "",
      passport_expiry_date: initial?.passport_expiry_date ?? "",
      national_id: initial?.national_id ?? "",
      notes: initial?.notes ?? "",
      allow_duplicate_phone: false,
      skills: (initial?.skills ?? []).map((s) => ({
        name: s.name,
        level: (s.level ?? "") as "" | "beginner" | "intermediate" | "expert",
        years_of_experience: s.years_of_experience !== null ? String(s.years_of_experience) : "",
      })),
      experiences: (initial?.experiences ?? []).map((e) => ({
        job_title: e.job_title,
        employer_name: e.employer_name ?? "",
        country: e.country ?? "",
        start_date: e.start_date ?? "",
        end_date: e.end_date ?? "",
      })),
    },
  });

  const skillsArray = useFieldArray({ control: form.control, name: "skills" });
  const expArray = useFieldArray({ control: form.control, name: "experiences" });

  const handleCheckDuplicates = async () => {
    const passportNo = form.getValues("passport_no")?.trim() || null;
    const phone = form.getValues("phone")?.trim() || null;
    if (!passportNo && !phone) {
      return;
    }

    setCheckingDup(true);
    try {
      await primeCsrfCookie();
      const { data, error, response } = await getApiClient().POST(
        "/v1/candidates/check-duplicates",
        {
          body: {
            passport_no: passportNo,
            phone,
            ignore_id: initial?.id ?? null,
          },
        },
      );
      if (error === undefined && response.ok) {
        setDuplicates((data as unknown as { data: DuplicateMatchItem[] }).data);
      }
    } finally {
      setCheckingDup(false);
    }
  };

  const onSubmit = async (values: FormValues) => {
    setServerError(null);
    await primeCsrfCookie();

    const payload = {
      full_name: values.full_name,
      father_name: values.father_name || null,
      mother_name: values.mother_name || null,
      date_of_birth: values.date_of_birth || null,
      gender: (values.gender || null) as "male" | "female" | "other" | null,
      marital_status: values.marital_status || null,
      nationality: values.nationality || "Bangladeshi",
      religion: values.religion || null,
      education_level: values.education_level || null,
      primary_trade: values.primary_trade || null,
      phone: values.phone,
      alternate_phone: values.alternate_phone || null,
      email: values.email || null,
      district: values.district || null,
      address: values.address || null,
      branch_id: values.branch_id || null,
      sub_agent_id: values.sub_agent_id || null,
      passport_no: values.passport_no || null,
      passport_expiry_date: values.passport_expiry_date || null,
      national_id: values.national_id || null,
      notes: values.notes || null,
      allow_duplicate_phone: Boolean(values.allow_duplicate_phone),
      skills: values.skills.map((s) => ({
        name: s.name,
        level: (s.level || null) as "beginner" | "intermediate" | "expert" | null,
        years_of_experience:
          s.years_of_experience && s.years_of_experience.trim() !== ""
            ? Number(s.years_of_experience)
            : null,
      })),
      experiences: values.experiences.map((e) => ({
        job_title: e.job_title,
        employer_name: e.employer_name || null,
        country: e.country || null,
        start_date: e.start_date || null,
        end_date: e.end_date || null,
      })),
    };

    const result =
      mode === "create"
        ? await getApiClient().POST("/v1/candidates", { body: payload })
        : await getApiClient().PUT("/v1/candidates/{candidate}", {
            params: { path: { candidate: initial?.id ?? "" } },
            body: payload,
          });

    if (result.error !== undefined || !result.response.ok) {
      const msg = applyServerErrors(result.error, form.setError);
      setServerError(msg ?? tCommon("error"));
      return;
    }

    onSuccess((result.data as unknown as { data: CandidateDetailItem }).data);
  };

  const branches = branchesQuery.data ?? [];
  const subAgents = subAgentsQuery.data ?? [];

  return (
    <form onSubmit={form.handleSubmit(onSubmit)} className="space-y-6" noValidate>
      {serverError && <Alert variant="danger">{serverError}</Alert>}

      {duplicates !== null && duplicates.length === 0 && (
        <Alert variant="success">{t("noDuplicates")}</Alert>
      )}

      {duplicates !== null && duplicates.length > 0 && (
        <Alert variant="warning" className="space-y-2">
          <p className="font-medium">{t("duplicateWarningTitle")}</p>
          <ul className="space-y-1 text-xs">
            {duplicates.map((match) => (
              <li key={match.id} className="flex flex-wrap items-center gap-2">
                <span className="font-medium">{match.full_name}</span>
                <span className="font-mono text-slate-600">({match.candidate_code})</span>
                {match.reasons.map((r) => (
                  <Badge key={r} variant="warning">
                    {r === "passport_no" ? t("duplicateReasonPassport") : t("duplicateReasonPhone")}
                  </Badge>
                ))}
              </li>
            ))}
          </ul>
        </Alert>
      )}

      {/* Personal Info */}
      <Card>
        <CardHeader>
          <CardTitle className="text-base">{t("personalSection")}</CardTitle>
        </CardHeader>
        <CardContent className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <div className="space-y-1.5">
            <Label htmlFor="cand-full-name">{t("fullName")}</Label>
            <Input id="cand-full-name" {...form.register("full_name")} />
            {form.formState.errors.full_name && (
              <p className="text-xs text-red-600">{form.formState.errors.full_name.message}</p>
            )}
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="cand-father">{t("fatherName")}</Label>
            <Input id="cand-father" {...form.register("father_name")} />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="cand-mother">{t("motherName")}</Label>
            <Input id="cand-mother" {...form.register("mother_name")} />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="cand-dob">{t("dateOfBirth")}</Label>
            <Input id="cand-dob" type="date" {...form.register("date_of_birth")} />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="cand-gender">{t("gender")}</Label>
            <Select id="cand-gender" {...form.register("gender")}>
              <option value="">{t("selectOption")}</option>
              <option value="male">{t("male")}</option>
              <option value="female">{t("female")}</option>
              <option value="other">{t("other")}</option>
            </Select>
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="cand-trade">{t("primaryTrade")}</Label>
            <Input id="cand-trade" {...form.register("primary_trade")} />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="cand-edu">{t("educationLevel")}</Label>
            <Input id="cand-edu" {...form.register("education_level")} />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="cand-nationality">{t("nationality")}</Label>
            <Input id="cand-nationality" {...form.register("nationality")} />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="cand-marital">{t("maritalStatus")}</Label>
            <Input id="cand-marital" {...form.register("marital_status")} />
          </div>
        </CardContent>
      </Card>

      {/* Contact & Attribution */}
      <Card>
        <CardHeader>
          <CardTitle className="text-base">{t("contactSection")}</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div className="space-y-1.5">
              <Label htmlFor="cand-phone">{t("phone")}</Label>
              <Input id="cand-phone" {...form.register("phone")} />
              {form.formState.errors.phone && (
                <p className="text-xs text-red-600">{form.formState.errors.phone.message}</p>
              )}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="cand-alt-phone">{t("alternatePhone")}</Label>
              <Input id="cand-alt-phone" {...form.register("alternate_phone")} />
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="cand-email">{t("email")}</Label>
              <Input id="cand-email" type="email" {...form.register("email")} />
              {form.formState.errors.email && (
                <p className="text-xs text-red-600">{form.formState.errors.email.message}</p>
              )}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="cand-district">{t("district")}</Label>
              <Input id="cand-district" {...form.register("district")} />
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="cand-branch">{t("branch")}</Label>
              <Select id="cand-branch" {...form.register("branch_id")}>
                <option value="">{t("noneOption")}</option>
                {branches.map((branch) => (
                  <option key={branch.id} value={branch.id}>
                    {branch.name} ({branch.code})
                  </option>
                ))}
              </Select>
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="cand-sub-agent">{t("subAgent")}</Label>
              <Select id="cand-sub-agent" {...form.register("sub_agent_id")}>
                <option value="">{t("noneOption")}</option>
                {subAgents.map((agent) => (
                  <option key={agent.id} value={agent.id}>
                    {agent.name} ({agent.code})
                  </option>
                ))}
              </Select>
            </div>
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="cand-address">{t("address")}</Label>
            <Input id="cand-address" {...form.register("address")} />
          </div>

          <label className="flex items-center gap-2 text-sm text-slate-600">
            <input
              type="checkbox"
              className="h-4 w-4 rounded border-border accent-brand"
              {...form.register("allow_duplicate_phone")}
            />
            <span>{t("allowDuplicatePhone")}</span>
          </label>
        </CardContent>
      </Card>

      {/* Encrypted PII */}
      <Card>
        <CardHeader className="flex flex-row items-center justify-between space-y-0">
          <CardTitle className="text-base">{t("piiSection")}</CardTitle>
          <Button
            variant="secondary"
            size="sm"
            onClick={handleCheckDuplicates}
            disabled={checkingDup}
          >
            {t("checkDuplicates")}
          </Button>
        </CardHeader>
        <CardContent className="grid gap-4 pt-4 sm:grid-cols-3">
          <div className="space-y-1.5">
            <Label htmlFor="cand-passport">{t("passportNo")}</Label>
            <Input id="cand-passport" {...form.register("passport_no")} />
            {form.formState.errors.passport_no && (
              <p className="text-xs text-red-600">{form.formState.errors.passport_no.message}</p>
            )}
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="cand-passport-exp">{t("passportExpiry")}</Label>
            <Input id="cand-passport-exp" type="date" {...form.register("passport_expiry_date")} />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="cand-nid">{t("nationalId")}</Label>
            <Input id="cand-nid" {...form.register("national_id")} />
            {form.formState.errors.national_id && (
              <p className="text-xs text-red-600">{form.formState.errors.national_id.message}</p>
            )}
          </div>
        </CardContent>
      </Card>

      {/* Skills */}
      <Card>
        <CardHeader className="flex flex-row items-center justify-between space-y-0">
          <CardTitle className="text-base">{t("skillsSection")}</CardTitle>
          <Button
            variant="secondary"
            size="sm"
            onClick={() => skillsArray.append({ name: "", level: "", years_of_experience: "" })}
          >
            <Plus className="h-3.5 w-3.5" />
            <span>{t("addSkill")}</span>
          </Button>
        </CardHeader>
        <CardContent className="space-y-3 pt-4">
          {skillsArray.fields.map((field, index) => (
            <div key={field.id} className="grid gap-3 sm:grid-cols-12">
              <div className="sm:col-span-5">
                <Input
                  placeholder={t("skillName")}
                  {...form.register(`skills.${index}.name`)}
                />
              </div>
              <div className="sm:col-span-3">
                <Select {...form.register(`skills.${index}.level`)}>
                  <option value="">{t("skillLevel")}</option>
                  <option value="beginner">{t("beginner")}</option>
                  <option value="intermediate">{t("intermediate")}</option>
                  <option value="expert">{t("expert")}</option>
                </Select>
              </div>
              <div className="sm:col-span-3">
                <Input
                  type="number"
                  min={0}
                  max={60}
                  placeholder={t("skillYears")}
                  {...form.register(`skills.${index}.years_of_experience`)}
                />
              </div>
              <div className="flex justify-end sm:col-span-1">
                <Button
                  variant="ghost"
                  size="icon"
                  aria-label={t("remove")}
                  onClick={() => skillsArray.remove(index)}
                >
                  <Trash2 className="h-4 w-4 text-slate-500" />
                </Button>
              </div>
            </div>
          ))}
        </CardContent>
      </Card>

      {/* Work Experiences */}
      <Card>
        <CardHeader className="flex flex-row items-center justify-between space-y-0">
          <CardTitle className="text-base">{t("experiencesSection")}</CardTitle>
          <Button
            variant="secondary"
            size="sm"
            onClick={() =>
              expArray.append({
                job_title: "",
                employer_name: "",
                country: "",
                start_date: "",
                end_date: "",
              })
            }
          >
            <Plus className="h-3.5 w-3.5" />
            <span>{t("addExperience")}</span>
          </Button>
        </CardHeader>
        <CardContent className="space-y-4 pt-4">
          {expArray.fields.map((field, index) => (
            <div key={field.id} className="grid gap-3 rounded-lg border border-border p-3 sm:grid-cols-12">
              <div className="sm:col-span-4">
                <Input
                  placeholder={t("jobTitle")}
                  {...form.register(`experiences.${index}.job_title`)}
                />
              </div>
              <div className="sm:col-span-4">
                <Input
                  placeholder={t("employerName")}
                  {...form.register(`experiences.${index}.employer_name`)}
                />
              </div>
              <div className="sm:col-span-3">
                <Input
                  placeholder={t("country")}
                  {...form.register(`experiences.${index}.country`)}
                />
              </div>
              <div className="flex justify-end sm:col-span-1">
                <Button
                  variant="ghost"
                  size="icon"
                  aria-label={t("remove")}
                  onClick={() => expArray.remove(index)}
                >
                  <Trash2 className="h-4 w-4 text-slate-500" />
                </Button>
              </div>
              <div className="sm:col-span-4">
                <Input
                  type="date"
                  aria-label={t("startDate")}
                  {...form.register(`experiences.${index}.start_date`)}
                />
              </div>
              <div className="sm:col-span-4">
                <Input
                  type="date"
                  aria-label={t("endDate")}
                  {...form.register(`experiences.${index}.end_date`)}
                />
              </div>
            </div>
          ))}
        </CardContent>
      </Card>

      <div className="flex justify-end gap-2">
        <Button variant="secondary" onClick={onCancel}>
          {tCommon("cancel")}
        </Button>
        <Button type="submit" disabled={form.formState.isSubmitting}>
          {tCommon("save")}
        </Button>
      </div>
    </form>
  );
}
