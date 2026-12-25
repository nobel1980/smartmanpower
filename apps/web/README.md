# apps/web — SmartManpower web / PWA (Next.js)

Rules: [CLAUDE.md](./CLAUDE.md). Talks only to the Laravel API.

```sh
npm install
npm run dev          # http://localhost:3000
npm run lint && npm run typecheck && npm test && npm run build
```

- i18n: `messages/bn.json` and `messages/en.json` must have identical keys (enforced by `npm test`).
- Locale is read from the `NEXT_LOCALE` cookie (default `en`); the switcher arrives in Milestone 1.5.
