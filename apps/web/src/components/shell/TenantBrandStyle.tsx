"use client";

import { useEffect } from "react";

const HEX_COLOR_RE = /^#[0-9a-fA-F]{6}$/;

interface TenantBrandStyleProps {
  primaryColor?: string | null;
}

/**
 * Safely applies tenant branding token overrides on :root after validating hex format.
 */
export function TenantBrandStyle({ primaryColor }: TenantBrandStyleProps) {
  useEffect(() => {
    const root = document.documentElement;

    if (typeof primaryColor === "string" && HEX_COLOR_RE.test(primaryColor)) {
      root.style.setProperty("--brand-primary", primaryColor);
    } else {
      root.style.removeProperty("--brand-primary");
    }
  }, [primaryColor]);

  return null;
}
