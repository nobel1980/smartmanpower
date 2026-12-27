# Development image for apps/web (Next.js). Source and packages/api-client are bind-mounted.
FROM node:22-alpine

WORKDIR /workspace/apps/web
ENV NEXT_TELEMETRY_DISABLED=1
EXPOSE 3000
CMD ["sh", "-c", "npm install && npm run dev -- -H 0.0.0.0 -p 3000"]
