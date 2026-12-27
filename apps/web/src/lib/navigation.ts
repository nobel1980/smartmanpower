export type NavIconName =
  | "dashboard"
  | "candidates"
  | "documents"
  | "employers"
  | "demands"
  | "pipeline"
  | "processing"
  | "ledger"
  | "receivables"
  | "reports"
  | "branches"
  | "audit"
  | "billing"
  | "security";

export interface NavItem {
  id: string;
  href: string;
  labelKey:
    | "dashboard"
    | "candidates"
    | "expiringDocuments"
    | "employers"
    | "demands"
    | "pipeline"
    | "processing"
    | "ledger"
    | "receivables"
    | "reports"
    | "branches"
    | "auditLogs"
    | "billing"
    | "security";
  icon: NavIconName;
  requiredCapability?: string;
  requiredFeature?: string;
}

export const AGENCY_NAV_ITEMS: readonly NavItem[] = [
  {
    id: "dashboard",
    href: "/",
    labelKey: "dashboard",
    icon: "dashboard",
  },
  {
    id: "candidates",
    href: "/candidates",
    labelKey: "candidates",
    icon: "candidates",
    requiredCapability: "candidates.view",
  },
  {
    id: "expiring-documents",
    href: "/documents/expiring",
    labelKey: "expiringDocuments",
    icon: "documents",
    requiredCapability: "documents.view",
  },
  {
    id: "employers",
    href: "/employers",
    labelKey: "employers",
    icon: "employers",
    requiredCapability: "demands.view",
  },
  {
    id: "demands",
    href: "/demands",
    labelKey: "demands",
    icon: "demands",
    requiredCapability: "demands.view",
  },
  {
    id: "pipeline",
    href: "/pipeline",
    labelKey: "pipeline",
    icon: "pipeline",
    requiredCapability: "pipeline.view",
  },
  {
    id: "processing",
    href: "/processing",
    labelKey: "processing",
    icon: "processing",
    requiredCapability: "processing.view",
  },
  {
    id: "ledger",
    href: "/finance/ledger",
    labelKey: "ledger",
    icon: "ledger",
    requiredCapability: "finance.view",
  },
  {
    id: "receivables",
    href: "/finance/receivables",
    labelKey: "receivables",
    icon: "receivables",
    requiredCapability: "finance.view",
  },
  {
    id: "reports",
    href: "/reports",
    labelKey: "reports",
    icon: "reports",
    requiredCapability: "reports.view",
  },
  {
    id: "branches",
    href: "/branches",
    labelKey: "branches",
    icon: "branches",
    requiredCapability: "branches.view",
  },
  {
    id: "audit-logs",
    href: "/audit-logs",
    labelKey: "auditLogs",
    icon: "audit",
    requiredCapability: "audit_logs.view",
  },
  {
    id: "billing",
    href: "/settings/billing",
    labelKey: "billing",
    icon: "billing",
    requiredCapability: "settings.view",
  },
  {
    id: "security",
    href: "/settings/security",
    labelKey: "security",
    icon: "security",
  },
];

/**
 * Hides navigation items when the active user lacks a required capability
 * or the tenant's plan/override disables a required feature.
 * Security is always enforced on the Laravel backend.
 */
export function filterNavItems(
  items: readonly NavItem[],
  capabilities: readonly string[],
  features: Readonly<Record<string, boolean>>,
): NavItem[] {
  const capabilitySet = new Set(capabilities);

  return items.filter((item) => {
    if (item.requiredCapability !== undefined && !capabilitySet.has(item.requiredCapability)) {
      return false;
    }

    if (item.requiredFeature !== undefined && features[item.requiredFeature] !== true) {
      return false;
    }

    return true;
  });
}
