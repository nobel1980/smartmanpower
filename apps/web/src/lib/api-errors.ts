import type { FieldValues, Path, UseFormSetError } from "react-hook-form";

export interface ExtractedApiError {
  message: string | null;
  fieldErrors: Record<string, string>;
}

/**
 * Extracts message and field-level validation errors from a Laravel JSON error body
 * (e.g. 422 { message, errors: { email: ["..."] } }).
 */
export function extractApiErrors(error: unknown): ExtractedApiError {
  if (typeof error !== "object" || error === null) {
    return { message: null, fieldErrors: {} };
  }

  const record = error as Record<string, unknown>;
  const message = typeof record.message === "string" ? record.message : null;
  const fieldErrors: Record<string, string> = {};

  if (typeof record.errors === "object" && record.errors !== null) {
    for (const [field, rawMessages] of Object.entries(record.errors as Record<string, unknown>)) {
      if (Array.isArray(rawMessages) && typeof rawMessages[0] === "string") {
        fieldErrors[field] = rawMessages[0];
      } else if (typeof rawMessages === "string") {
        fieldErrors[field] = rawMessages;
      }
    }
  }

  return { message, fieldErrors };
}

/**
 * Maps Laravel 422 validation errors onto React Hook Form field errors.
 * Returns any top-level message for display in an alert banner.
 */
export function applyServerErrors<TFieldValues extends FieldValues>(
  error: unknown,
  setError: UseFormSetError<TFieldValues>,
  allowedFields?: readonly Path<TFieldValues>[],
): string | null {
  const { message, fieldErrors } = extractApiErrors(error);
  const allowed = allowedFields !== undefined ? new Set<string>(allowedFields) : null;

  for (const [field, msg] of Object.entries(fieldErrors)) {
    if (allowed === null || allowed.has(field)) {
      setError(field as Path<TFieldValues>, { type: "server", message: msg });
    }
  }

  return message;
}
