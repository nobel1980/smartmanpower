import { describe, expect, it, vi } from "vitest";
import type { UseFormSetError } from "react-hook-form";

import { applyServerErrors, extractApiErrors } from "./api-errors";

describe("api-errors", () => {
  it("extracts Laravel 422 message and first field error per key", () => {
    const parsed = extractApiErrors({
      message: "The given data was invalid.",
      errors: {
        email: ["The email field is required.", "Must be valid."],
        slug: "The slug has already been taken.",
      },
    });

    expect(parsed.message).toBe("The given data was invalid.");
    expect(parsed.fieldErrors).toEqual({
      email: "The email field is required.",
      slug: "The slug has already been taken.",
    });
  });

  it("handles null or non-object errors gracefully", () => {
    expect(extractApiErrors(null)).toEqual({ message: null, fieldErrors: {} });
    expect(extractApiErrors("boom")).toEqual({ message: null, fieldErrors: {} });
  });

  it("maps allowed server field errors onto React Hook Form setError", () => {
    const setError = vi.fn();

    const msg = applyServerErrors<{ email: string; password: string }>(
      {
        message: "Validation failed",
        errors: {
          email: ["Invalid email"],
          unknown_field: ["Ignored"],
        },
      },
      setError as unknown as UseFormSetError<{ email: string; password: string }>,
      ["email", "password"],
    );

    expect(msg).toBe("Validation failed");
    expect(setError).toHaveBeenCalledTimes(1);
    expect(setError).toHaveBeenCalledWith("email", {
      type: "server",
      message: "Invalid email",
    });
  });
});
