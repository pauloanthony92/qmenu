# Sites e menus públicos (Astro SSR, Node). Contexto de build: a raiz do repositório (workspaces).
FROM node:22-alpine AS build
WORKDIR /app
COPY package.json package-lock.json ./
COPY apps/web/package.json apps/web/package.json
COPY packages/ui/package.json packages/ui/package.json
RUN npm ci --no-audit --no-fund
COPY packages/ui packages/ui
COPY apps/web apps/web
RUN npm run build -w web

FROM node:22-alpine
WORKDIR /app
ENV NODE_ENV=production HOST=0.0.0.0 PORT=4321
COPY --from=build /app /app
EXPOSE 4321
CMD ["node", "apps/web/dist/server/entry.mjs"]
