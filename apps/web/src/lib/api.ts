import { createApiClient, ensureCsrfCookie } from "@smartmanpower/api-client";

/**
 * Resolves the Laravel API base URL.
 * In the browser, default to same-origin `/api` so Sanctum cookies work seamlessly
 * across tenant subdomains (e.g. alpha.smartmanpower.test:8088).
 */
export function resolveApiBaseUrl(): string {
  if (typeof window !== "undefined") {
    return "/api";
  }

  return process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8088/api";
}

export function getApiClient() {
  return createApiClient(resolveApiBaseUrl());
}

export async function primeCsrfCookie(): Promise<void> {
  await ensureCsrfCookie("");
}

export interface MePayload {
  user: {
    id: string;
    name: string;
    email: string;
    email_verified_at: string | null;
    two_factor_enabled: boolean;
  };
  tenant: {
    id: string;
    name: string;
    slug: string;
    status: string;
  } | null;
  roles: string[];
  capabilities: string[];
  features: Record<string, boolean>;
}

export interface BranchItem {
  id: string;
  tenant_id: string;
  name: string;
  code: string;
  city: string | null;
  is_active: boolean;
  created_at: string | null;
  updated_at: string | null;
}

export interface AuditLogItem {
  id: string;
  tenant_id: string;
  event: string;
  auditable_type: string | null;
  auditable_id: string | null;
  actor_type: string | null;
  actor_id: string | null;
  before: Record<string, unknown> | null;
  after: Record<string, unknown> | null;
  ip_address: string | null;
  user_agent: string | null;
  request_id: string | null;
  created_at: string | null;
}

export interface PaginationMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export interface PlatformUserPayload {
  id: string;
  name: string;
  email: string;
  is_active: boolean;
}

export interface PlanItem {
  id: string;
  code: string;
  name: string;
  description: string | null;
  monthly_price: string;
  currency: string;
  is_active: boolean;
  sort_order: number;
  features?: Array<{
    feature_key: string;
    enabled: boolean;
    limit_value: number | null;
    config: Record<string, unknown>;
  }>;
}

export interface PlatformTenantItem {
  id: string;
  name: string;
  slug: string;
  status: string;
  subscription: {
    id: string;
    status: string;
    starts_at: string;
    ends_at: string | null;
    plan: {
      id: string;
      code: string;
      name: string;
      monthly_price: string;
      currency: string;
    } | null;
  } | null;
  features: Record<string, boolean>;
  created_at: string | null;
  updated_at: string | null;
}

export interface SubAgentItem {
  id: string;
  tenant_id: string;
  name: string;
  code: string;
  phone: string | null;
  email: string | null;
  district: string | null;
  branch_id: string | null;
  is_active: boolean;
}

export interface CandidateSkillItem {
  id?: string;
  name: string;
  level: "beginner" | "intermediate" | "expert" | null;
  years_of_experience: number | null;
}

export interface CandidateExperienceItem {
  id?: string;
  job_title: string;
  employer_name: string | null;
  country: string | null;
  start_date: string | null;
  end_date: string | null;
  description: string | null;
}

export interface CandidateSummaryItem {
  id: string;
  tenant_id: string;
  candidate_code: string;
  full_name: string;
  gender: string | null;
  primary_trade: string | null;
  phone: string;
  district: string | null;
  passport_no_last4: string | null;
  passport_expiry_date: string | null;
  national_id_last4: string | null;
  branch_id: string | null;
  sub_agent_id: string | null;
  branch?: { id: string; name: string; code: string } | null;
  sub_agent?: { id: string; name: string; code: string } | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface CandidateDetailItem extends CandidateSummaryItem {
  created_by: string | null;
  father_name: string | null;
  mother_name: string | null;
  date_of_birth: string | null;
  marital_status: string | null;
  nationality: string;
  religion: string | null;
  education_level: string | null;
  phone_normalized: string;
  alternate_phone: string | null;
  email: string | null;
  address: string | null;
  passport_no: string | null;
  national_id: string | null;
  notes: string | null;
  skills: CandidateSkillItem[];
  experiences: CandidateExperienceItem[];
}

export interface DuplicateMatchItem {
  id: string;
  candidate_code: string;
  full_name: string;
  reasons: string[];
}

export interface StoredFileSummary {
  id: string;
  original_name: string;
  mime_type: string;
  size_bytes: number;
  upload_status: "pending_upload" | "uploaded" | "failed";
  scan_status: "pending" | "scanning" | "clean" | "infected" | "scan_error";
  scanned_at: string | null;
}

export interface CandidateDocumentItem {
  id: string;
  tenant_id: string;
  candidate_id: string;
  candidate?: {
    id: string;
    candidate_code: string;
    full_name: string;
  } | null;
  document_type: string;
  title: string | null;
  document_number_last4: string | null;
  issued_at: string | null;
  expires_at: string | null;
  expiry_status: "none" | "expired" | "expiring_soon" | "valid";
  verification_status: "pending" | "verified" | "rejected";
  verified_by: string | null;
  verified_at: string | null;
  rejection_reason: string | null;
  file: StoredFileSummary | null;
  can_download: boolean;
  created_at: string | null;
  updated_at: string | null;
}

export interface PresignUploadPayload {
  url: string;
  headers: Record<string, string>;
  expires_at: string;
}

export interface EmployerContactItem {
  id?: string;
  name: string;
  designation: string | null;
  email: string | null;
  phone: string | null;
  whatsapp: string | null;
  is_primary: boolean;
}

export interface EmployerItem {
  id: string;
  tenant_id: string;
  employer_code: string;
  company_name: string;
  country: string;
  city: string | null;
  industry: string | null;
  license_number: string | null;
  website: string | null;
  address: string | null;
  notes: string | null;
  is_active: boolean;
  demands_count?: number;
  contacts: EmployerContactItem[];
  created_at: string | null;
  updated_at: string | null;
}

export type DemandStatus = "draft" | "open" | "on_hold" | "filled" | "closed" | "cancelled";

export interface DemandPositionItem {
  id?: string;
  trade: string;
  quantity: number;
  filled_quantity: number;
  salary_amount: string;
  salary_currency: string;
  gender_requirement: "any" | "male" | "female";
  min_age: number | null;
  max_age: number | null;
  min_experience_years: number | null;
  education_requirement: string | null;
  food_provided: boolean;
  accommodation_provided: boolean;
  overtime_provided: boolean;
  deadline: string | null;
  requirements_notes: string | null;
}

export interface DemandItem {
  id: string;
  tenant_id: string;
  demand_code: string;
  employer_id: string;
  branch_id: string | null;
  title: string;
  destination_country: string;
  status: DemandStatus;
  deadline: string | null;
  notes: string | null;
  status_changed_at: string | null;
  total_quantity: number;
  filled_quantity: number;
  employer: {
    id: string;
    employer_code: string;
    company_name: string;
    country: string;
    city: string | null;
    contacts: EmployerContactItem[];
  } | null;
  branch: {
    id: string;
    name: string;
    code: string;
  } | null;
  positions: DemandPositionItem[];
  demand_letter: StoredFileSummary | null;
  can_download_letter: boolean;
  created_at: string | null;
  updated_at: string | null;
}

export interface PipelineStageItem {
  id: string;
  name: string;
  code: string;
  position: number;
  is_terminal: boolean;
  is_rejection: boolean;
  color: string | null;
}

export interface StageAutoTaskItem {
  title: string;
  category?: string | null;
  due_days?: number | null;
  assigned_role?: string | null;
}

export interface StageTransitionItem {
  id: string;
  from_stage_id: string;
  from_stage_code: string | null;
  to_stage_id: string;
  to_stage_code: string | null;
  required_fields: string[];
  required_documents: string[];
  require_verified_documents: boolean;
  allowed_roles: string[];
  auto_tasks: StageAutoTaskItem[];
  requires_note: boolean;
  is_active: boolean;
}

export interface PipelineDefinitionItem {
  id: string;
  tenant_id: string;
  name: string;
  slug: string;
  is_default: boolean;
  is_active: boolean;
  stages: PipelineStageItem[];
  transitions: StageTransitionItem[];
}

export interface ApplicationTaskItem {
  id: string;
  stage_id: string | null;
  title: string;
  category: string | null;
  assigned_role: string | null;
  status: "open" | "completed" | "cancelled";
  due_at: string | null;
  completed_at: string | null;
}

export interface ApplicationStageHistoryItem {
  id: string;
  from_stage_name: string | null;
  to_stage_name: string | null;
  moved_by_name: string | null;
  note: string | null;
  auto_tasks_created: Array<{ id: string; title: string }>;
  moved_at: string;
}

export interface AvailableTransitionItem {
  id: string;
  to_stage_id: string;
  to_stage_name: string | null;
  to_stage_code: string | null;
  to_stage_is_rejection: boolean;
  required_fields: string[];
  required_documents: string[];
  require_verified_documents: boolean;
  allowed_roles: string[];
  requires_note: boolean;
}

export interface ApplicationItem {
  id: string;
  tenant_id: string;
  application_code: string;
  candidate_id: string;
  demand_id: string;
  demand_position_id: string;
  pipeline_definition_id: string;
  current_stage_id: string;
  notes: string | null;
  stage_entered_at: string;
  open_tasks_count: number;
  candidate: {
    id: string;
    candidate_code: string;
    full_name: string;
    primary_trade: string | null;
    phone: string;
    passport_no_last4: string | null;
  } | null;
  demand: {
    id: string;
    demand_code: string;
    title: string;
    destination_country: string;
    employer_name: string | null;
  } | null;
  position: {
    id: string;
    trade: string;
    quantity: number;
    filled_quantity: number;
    salary_amount: string;
    salary_currency: string;
  } | null;
  current_stage: PipelineStageItem | null;
  available_transitions: AvailableTransitionItem[];
  tasks?: ApplicationTaskItem[];
  stage_history?: ApplicationStageHistoryItem[];
  created_at: string | null;
  updated_at: string | null;
}

export interface PipelineFunnelReportData {
  pipelines: Array<{ id: string; name: string; is_default: boolean }>;
  pipeline: { id: string; name: string; is_default: boolean } | null;
  stages: Array<{
    stage_id: string;
    stage_name: string;
    stage_code: string;
    stage_position: number;
    is_terminal: boolean;
    is_rejection: boolean;
    color: string | null;
    active_applications_count: number;
    total_entered_count: number;
    avg_days_in_stage: string;
    conversion_rate_pct: string;
  }>;
}

export interface DemandFillRateReportData {
  summary: {
    demands_count: number;
    total_quantity: number;
    filled_quantity: number;
    overall_fill_rate_pct: string;
    active_applications_count: number;
  };
  items: Array<{
    demand_id: string;
    demand_code: string;
    demand_title: string;
    employer_id: string;
    employer_name: string;
    destination_country: string;
    status: string;
    deadline: string | null;
    positions_count: number;
    total_quantity: number;
    filled_quantity: number;
    active_applications_count: number;
    fill_rate_pct: string;
  }>;
}

export interface DocumentExpiryReportData {
  summary: {
    expired: number;
    expiring_7_days: number;
    expiring_30_days: number;
    expiring_60_days: number;
    valid: number;
    no_expiry: number;
    total: number;
  };
  by_type: Array<{
    document_type: string;
    expired: number;
    expiring_30_days: number;
    total: number;
  }>;
  items: Array<{
    document_id: string;
    candidate_id: string;
    candidate_code: string;
    candidate_name: string;
    document_type: string;
    verification_status: string;
    expires_at: string | null;
    days_remaining: number | null;
    expiry_bucket: string;
  }>;
}

export interface RecruiterPerformanceReportData {
  totals: {
    candidates_added: number;
    applications_created: number;
    transitions_performed: number;
    deployments_count: number;
    open_tasks_count: number;
    completed_tasks_count: number;
  };
  items: Array<{
    user_id: string;
    user_name: string;
    user_email: string;
    candidates_added: number;
    applications_created: number;
    transitions_performed: number;
    deployments_count: number;
    open_tasks_count: number;
    completed_tasks_count: number;
  }>;
}

export interface ProcessingAttachmentItem {
  id: string;
  label: string | null;
  file: StoredFileSummary | null;
  can_download: boolean;
  created_at: string | null;
}

export interface ProcessingTaskItem {
  id: string;
  tenant_id: string;
  task_code: string;
  application_id: string;
  task_type: string;
  status: string;
  title: string | null;
  scheduled_at: string | null;
  submitted_at: string | null;
  completed_at: string | null;
  expires_at: string | null;
  reference_no_last4: string | null;
  metadata: Record<string, unknown>;
  auto_transition_stage_id: string | null;
  auto_transition_stage?: { id: string; name: string; code: string } | null;
  assigned_to: string | null;
  assignee?: { id: string; name: string } | null;
  application?: {
    id: string;
    application_code: string;
    candidate: { id: string; candidate_code: string; full_name: string } | null;
    demand: { id: string; demand_code: string; title: string } | null;
    current_stage: { id: string; name: string; code: string } | null;
  } | null;
  attachments?: ProcessingAttachmentItem[];
  notes: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface ProcessingTaskDetailItem extends ProcessingTaskItem {
  reference_no: string | null;
  medical_result: string | null;
}

export interface AutoTransitionResult {
  fired: boolean;
  to_stage_code: string | null;
  reason: string | null;
}

export interface ProcessingTransitionRuleItem {
  id: string;
  pipeline_definition_id: string;
  task_type: string;
  trigger_status: string;
  target_stage_id: string;
  target_stage_name: string | null;
  target_stage_code: string | null;
  is_active: boolean;
}

export type AccountType = "asset" | "liability" | "equity" | "revenue" | "expense";

export interface LedgerAccountItem {
  id: string;
  tenant_id: string;
  code: string;
  name: string;
  type: AccountType;
  normal_balance: "debit" | "credit";
  parent_id: string | null;
  currency: string | null;
  is_system: boolean;
  is_active: boolean;
  description: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface JournalLineItem {
  id: string;
  line_no: number;
  account_id: string;
  account?: {
    id: string;
    code: string;
    name: string;
    type: AccountType;
  };
  currency: string;
  debit: string;
  credit: string;
  memo: string | null;
}

export interface JournalEntryItem {
  id: string;
  tenant_id: string;
  entry_no: string;
  entry_date: string;
  description: string;
  reference_type: string | null;
  reference_id: string | null;
  reverses_entry_id: string | null;
  reversed_by_entry_id: string | null;
  is_reversed: boolean;
  is_reversal: boolean;
  idempotency_key: string | null;
  posted_by?: { id: string; name: string } | null;
  posted_at: string;
  totals_by_currency: Array<{ currency: string; total: string }>;
  lines?: JournalLineItem[];
  created_at: string | null;
}

export interface FiscalPeriodItem {
  id: string;
  tenant_id: string;
  name: string;
  start_date: string;
  end_date: string;
  status: "open" | "locked";
  locked_by?: { id: string; name: string } | null;
  locked_at: string | null;
  lock_reason: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface TrialBalanceData {
  filters: {
    from_date: string | null;
    as_of_date: string | null;
    currency: string | null;
  };
  rows: Array<{
    account_id: string;
    account_code: string;
    account_name: string;
    account_type: AccountType;
    normal_balance: "debit" | "credit";
    currency: string;
    total_debits: string;
    total_credits: string;
    ending_balance: string;
    net_debit: string;
    net_credit: string;
  }>;
  totals_by_currency: Array<{
    currency: string;
    total_debits: string;
    total_credits: string;
    total_net_debits: string;
    total_net_credits: string;
    is_balanced: boolean;
  }>;
}

export interface AccountStatementData {
  account: {
    id: string;
    code: string;
    name: string;
    type: AccountType;
    normal_balance: "debit" | "credit";
    currency: string | null;
  };
  filters: {
    from_date: string | null;
    to_date: string | null;
    currency: string | null;
  };
  statements: Array<{
    currency: string;
    opening_balance: string;
    total_debits: string;
    total_credits: string;
    closing_balance: string;
    lines: Array<{
      line_id: string;
      journal_entry_id: string;
      entry_no: string;
      entry_date: string;
      description: string;
      memo: string | null;
      reverses_entry_id: string | null;
      debit: string;
      credit: string;
      running_balance: string;
    }>;
  }>;
}

export interface ExchangeRateItem {
  id: string;
  tenant_id: string;
  base_currency: string;
  quote_currency: string;
  rate: string;
  effective_date: string;
  source: string | null;
  created_at: string | null;
}

export interface PaymentScheduleItemData {
  id: string;
  installment_no: number;
  label: string;
  stage_code: string | null;
  due_date: string;
  amount: string;
  paid_amount: string;
  status: "pending" | "partial" | "paid" | "cancelled";
}

export interface CandidateReceiptItem {
  id: string;
  receipt_no: string;
  candidate_receivable_id: string;
  payment_schedule_item_id: string | null;
  receipt_date: string;
  amount: string;
  currency: string;
  paid_amount: string;
  paid_currency: string;
  exchange_rate_id: string | null;
  applied_rate: string | null;
  payment_method: "cash" | "bank" | "mobile_banking" | "cheque";
  deposit_account_id: string;
  deposit_account?: { id: string; code: string; name: string } | null;
  reference_no: string | null;
  notes: string | null;
  journal_entry_id: string;
  created_at: string | null;
}

export interface CandidateRefundItem {
  id: string;
  tenant_id: string;
  refund_no: string;
  candidate_receivable_id: string;
  receivable?: { id: string; receivable_code: string; candidate_name: string | null } | null;
  processing_task_id: string | null;
  refund_date: string;
  amount: string;
  currency: string;
  reason_type: "visa_failed" | "medical_unfit" | "candidate_withdrew" | "other";
  reason: string;
  payout_account_id: string;
  payout_account?: { id: string; code: string; name: string } | null;
  status: "pending" | "approved" | "paid" | "rejected";
  journal_entry_id: string | null;
  approved_at: string | null;
  paid_at: string | null;
  created_at: string | null;
}

export interface CandidateReceivableItem {
  id: string;
  tenant_id: string;
  receivable_code: string;
  candidate_id: string;
  candidate?: { id: string; candidate_code: string; full_name: string } | null;
  application_id: string | null;
  total_amount: string;
  paid_amount: string;
  refunded_amount: string;
  remaining_amount: string;
  currency: string;
  status: "open" | "partial" | "paid" | "refunded" | "cancelled";
  revenue_recognized_at: string | null;
  journal_entry_id: string;
  recognition_journal_entry_id: string | null;
  notes: string | null;
  schedule_items?: PaymentScheduleItemData[];
  receipts?: CandidateReceiptItem[];
  refunds?: CandidateRefundItem[];
  created_at: string | null;
}

export interface CommissionRuleItem {
  id: string;
  tenant_id: string;
  name: string;
  sub_agent_id: string | null;
  sub_agent?: { id: string; name: string; code: string } | null;
  demand_id: string | null;
  demand?: { id: string; demand_code: string; title: string } | null;
  calculation_type: "fixed" | "percent" | "per_stage";
  fixed_amount: string | null;
  percent_rate: string | null;
  currency: string;
  trigger_stage_code: string | null;
  priority: number;
  is_active: boolean;
  created_at: string | null;
}

export interface CommissionItem {
  id: string;
  tenant_id: string;
  commission_code: string;
  sub_agent_id: string;
  sub_agent?: { id: string; name: string; code: string } | null;
  candidate_id: string;
  candidate?: { id: string; candidate_code: string; full_name: string } | null;
  application_id: string | null;
  commission_rule_id: string | null;
  rule?: { id: string; name: string; calculation_type: string } | null;
  stage_code: string | null;
  amount: string;
  paid_amount: string;
  remaining_amount: string;
  currency: string;
  status: "accrued" | "partial" | "paid" | "reversed";
  accrual_journal_entry_id: string;
  reversal_journal_entry_id: string | null;
  notes: string | null;
  created_at: string | null;
}

export interface CommissionPayoutItemData {
  id: string;
  tenant_id: string;
  payout_no: string;
  sub_agent_id: string;
  sub_agent?: { id: string; name: string; code: string } | null;
  payout_date: string;
  total_amount: string;
  currency: string;
  paid_amount: string;
  paid_currency: string;
  exchange_rate_id: string | null;
  applied_rate: string | null;
  payment_method: "cash" | "bank" | "mobile_banking" | "cheque";
  payout_account_id: string;
  payout_account?: { id: string; code: string; name: string } | null;
  reference_no: string | null;
  notes: string | null;
  journal_entry_id: string;
  items?: Array<{ id: string; commission_id: string; commission_code: string | null; amount: string }>;
  created_at: string | null;
}

export interface PlatformInvoiceLineItem {
  id: string;
  line_no: number;
  line_type: "subscription" | "usage_overage" | "credit" | "adjustment";
  meter_key: string | null;
  description: string;
  quantity: string;
  unit_price: string;
  amount: string;
}

export interface PlatformInvoiceItem {
  id: string;
  invoice_no: string;
  tenant_id: string;
  tenant?: { id: string; name: string; slug: string } | null;
  subscription_id: string;
  billing_period_start: string;
  billing_period_end: string;
  currency: string;
  subtotal_amount: string;
  tax_amount: string;
  total_amount: string;
  paid_amount: string;
  status: "draft" | "issued" | "paid" | "past_due" | "void";
  due_date: string;
  issued_at: string | null;
  paid_at: string | null;
  payment_method: string | null;
  payment_reference: string | null;
  notes: string | null;
  lines?: PlatformInvoiceLineItem[];
  created_at: string | null;
}

export interface UsageMeterSummaryItem {
  meter_key: string;
  label: string;
  feature_key: string;
  period_month: string;
  enabled: boolean;
  used_units: number;
  quota_limit: number | null;
  overage_units: number;
  hard_cap: boolean;
  overage_unit_price: string;
  currency: string;
  warn_threshold_pct: number;
  utilization_pct: number;
  warning_reached: boolean;
}

export interface PlatformUsagePayload {
  period_month: string;
  tenants: Array<{
    tenant_id: string;
    tenant_name: string;
    tenant_slug: string;
    tenant_status: string;
    plan_name: string | null;
    meters: UsageMeterSummaryItem[];
  }>;
}

export interface TenantBillingSummaryPayload {
  period_month: string;
  subscription: {
    id: string;
    status: string;
    starts_at: string;
    ends_at: string | null;
    plan: {
      id: string;
      code: string;
      name: string;
      monthly_price: string;
      currency: string;
    } | null;
  } | null;
  meters: UsageMeterSummaryItem[];
  invoices: PlatformInvoiceItem[];
}

export class ApiRequestError extends Error {
  constructor(
    public readonly status: number,
    public readonly body: unknown,
  ) {
    super(`API request failed with status ${status}`);
    this.name = "ApiRequestError";
  }
}

export async function fetchMe(): Promise<MePayload> {
  const { data, error, response } = await getApiClient().GET("/v1/me");
  if (error !== undefined || !response.ok) {
    throw new ApiRequestError(response.status, error);
  }

  return (data as unknown as { data: MePayload }).data;
}

export async function fetchPlatformMe(): Promise<PlatformUserPayload> {
  const { data, error, response } = await getApiClient().GET("/v1/platform/me");
  if (error !== undefined || !response.ok) {
    throw new ApiRequestError(response.status, error);
  }

  return (data as unknown as { data: PlatformUserPayload }).data;
}
