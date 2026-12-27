import { describe, expect, it } from "vitest";

import { AGENCY_NAV_ITEMS, filterNavItems, type NavItem } from "./navigation";

describe("filterNavItems", () => {
  it("shows all agency items for Agency Admin", () => {
    const items = filterNavItems(
      AGENCY_NAV_ITEMS,
      ["candidates.view", "branches.view", "branches.manage", "audit_logs.view"],
      {},
    );

    expect(items.map((item) => item.id)).toEqual([
      "dashboard",
      "candidates",
      "branches",
      "audit-logs",
      "security",
    ]);
  });

  it("hides audit logs for Field Agent lacking audit_logs.view", () => {
    const items = filterNavItems(
      AGENCY_NAV_ITEMS,
      ["candidates.view", "branches.view", "candidates.create"],
      {},
    );

    expect(items.map((item) => item.id)).toEqual([
      "dashboard",
      "candidates",
      "branches",
      "security",
    ]);
  });

  it("hides candidates, branches, and audit logs when user has no capabilities", () => {
    const items = filterNavItems(AGENCY_NAV_ITEMS, [], {});

    expect(items.map((item) => item.id)).toEqual(["dashboard", "security"]);
  });

  it("filters out items whose requiredFeature is disabled", () => {
    const custom: NavItem[] = [
      {
        id: "ocr",
        href: "/ocr",
        labelKey: "dashboard",
        icon: "dashboard",
        requiredFeature: "ai.ocr",
      },
      {
        id: "open",
        href: "/open",
        labelKey: "dashboard",
        icon: "dashboard",
      },
    ];

    expect(filterNavItems(custom, [], { "ai.ocr": false }).map((i) => i.id)).toEqual(["open"]);
    expect(filterNavItems(custom, [], { "ai.ocr": true }).map((i) => i.id)).toEqual([
      "ocr",
      "open",
    ]);
  });
});
