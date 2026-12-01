import type { components } from './api-types';

export type Site = components['schemas']['Site'];
export type Restaurant = components['schemas']['Restaurant'];
export type Category = components['schemas']['Category'];
export type Dish = components['schemas']['Dish'];
export type LocalizedText = components['schemas']['LocalizedText'];
export type AllergenCode = components['schemas']['AllergenCode'];
export type DishTag = components['schemas']['DishTag'];

export const env = (name: string, fallback = ''): string =>
  (typeof process !== 'undefined' ? process.env[name] : undefined) ?? import.meta.env[name] ?? fallback;

export const API_URL = env('QMENU_API_URL', 'http://localhost:8000').replace(/\/$/, '');
export const INTERNAL_SECRET = env('QMENU_INTERNAL_SECRET');

/** Tempo em que uma resposta é servida sem perguntar ao Laravel. A invalidação chega antes, por purga. */
const FRESH_MS = 60_000;
/** Se o Laravel falhar, o site continua a mostrar o último menu conhecido durante este tempo. */
const STALE_MS = 24 * 60 * 60_000;
const NOT_FOUND_MS = 30_000;

type Entry = { site: Site | null; etag: string | null; at: number; gone?: boolean };

/**
 * Cache em memória, por domínio. A CDN da Railway não purga por restaurante,
 * por isso o Laravel chama /api/internal/cache-purge quando o menu muda.
 * Com mais de uma réplica do serviço web, passar para Redis.
 */
const cache = new Map<string, Entry>();
const inflight = new Map<string, Promise<Site | null>>();

export function normalizeHost(host: string): string {
  return host.toLowerCase().trim().split(':')[0].replace(/^www\./, '');
}

export function purgeHosts(hosts: string[]): number {
  let n = 0;
  for (const h of hosts) if (cache.delete(normalizeHost(h))) n++;
  return n;
}

/** Pré-visualização de um site por publicar: pedido direto à API, nunca guardado na cache. */
export async function getPreviewSite(rawHost: string, token: string): Promise<Site | null> {
  const host = normalizeHost(rawHost);
  const res = await fetch(`${API_URL}/api/public/v1/sites/${encodeURIComponent(host)}?preview=${encodeURIComponent(token)}`, {
    headers: { Accept: 'application/json' },
    signal: AbortSignal.timeout(5000),
  });
  if (res.status === 404) return null;
  if (!res.ok) throw new Error(`API respondeu ${res.status}`);
  return (await res.json()) as Site;
}

/** O site deste domínio saiu do ar (mensalidade por pagar)? Só depois de getSite. */
export function isGone(rawHost: string): boolean {
  return cache.get(normalizeHost(rawHost))?.gone === true;
}

export async function getSite(rawHost: string): Promise<Site | null> {
  const host = normalizeHost(rawHost);
  const hit = cache.get(host);
  const age = hit ? Date.now() - hit.at : Infinity;

  if (hit && age < (hit.site ? FRESH_MS : NOT_FOUND_MS)) return hit.site;

  const pending = inflight.get(host);
  if (pending) return pending;

  const request = fetchSite(host, hit)
    .catch((error) => {
      if (hit?.site && age < STALE_MS) {
        console.error(`[site] API indisponível para ${host}; a servir o menu em cache.`, error);
        return hit.site;
      }
      throw error;
    })
    .finally(() => inflight.delete(host));

  inflight.set(host, request);
  return request;
}

async function fetchSite(host: string, previous?: Entry): Promise<Site | null> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (previous?.etag && previous.site) headers['If-None-Match'] = previous.etag;

  const res = await fetch(`${API_URL}/api/public/v1/sites/${encodeURIComponent(host)}`, {
    headers,
    signal: AbortSignal.timeout(5000),
  });

  if (res.status === 304 && previous?.site) {
    cache.set(host, { ...previous, at: Date.now() });
    return previous.site;
  }
  if (res.status === 404 || res.status === 410) {
    // 410: o restaurante deixou de pagar a mensalidade há 30 dias; o site saiu do ar.
    cache.set(host, { site: null, etag: null, at: Date.now(), gone: res.status === 410 });
    return null;
  }
  if (!res.ok) throw new Error(`API respondeu ${res.status}`);

  const site = (await res.json()) as Site;
  cache.set(host, { site, etag: res.headers.get('ETag'), at: Date.now() });
  return site;
}
