import { describe, expect, it } from "vitest";

import bn from "../../messages/bn.json";
import en from "../../messages/en.json";
import { defaultLocale, isLocale, locales } from "./config";

type Messages = { [key: string]: string | Messages };

function flattenKeys(messages: Messages, prefix = ""): string[] {
  return Object.entries(messages).flatMap(([key, value]) => {
    const path = prefix ? `${prefix}.${key}` : key;
    return typeof value === "string" ? [path] : flattenKeys(value, path);
  });
}

describe("i18n", () => {
  it("bn and en define exactly the same message keys", () => {
    expect(flattenKeys(bn).sort()).toEqual(flattenKeys(en).sort());
  });

  it("has no empty translations", () => {
    for (const messages of [bn, en] as Messages[]) {
      const empty = flattenKeys(messages).filter((path) => {
        const value = path
          .split(".")
          .reduce<string | Messages>((node, key) => (node as Messages)[key]!, messages);
        return typeof value === "string" && value.trim() === "";
      });
      expect(empty).toEqual([]);
    }
  });

  it("supports bn and en with a valid default", () => {
    expect(locales).toEqual(["bn", "en"]);
    expect(isLocale(defaultLocale)).toBe(true);
    expect(isLocale("fr")).toBe(false);
  });
});
