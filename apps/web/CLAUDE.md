# Next.js Rules (apps/web)

- TypeScript strict. App Router. Server Components by default; client components only where interactive.
- Use the generated API client from `packages/api-client`. Never hand-write fetch to the API.
- Forms: React Hook Form + Zod. Server errors map to fields.
- i18n with next-intl (`bn`, `en`). No hardcoded strings. Test long Bangla text and Bengali digits.
- Permissions: hide UI by capability from the `/me` endpoint, but never rely on UI for security.
- Data tables: server-side pagination, filtering, sorting. Virtualize large lists.
- Accessibility and mobile-first: field staff use phones on slow networks.
- PWA: offline draft storage in IndexedDB, upload queue with retry.
- Components: shadcn/ui. Keep a design token file for tenant branding (logo, primary color).

## Stack
Next.js 14/15 (App Router), TypeScript strict, Tailwind + shadcn/ui, TanStack Query,
React Hook Form + Zod, next-intl, Noto Sans Bengali.

## Boundaries
- Talks only to Laravel (`NEXT_PUBLIC_API_URL`). Never to FastAPI.
- Holds no secrets.
