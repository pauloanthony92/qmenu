import { API_URL, INTERNAL_SECRET, normalizeHost } from './site';

/**
 * IP do cliente final. Nunca o X-Forwarded-For (o cliente pode inventá-lo):
 * o Cloudflare põe o IP verdadeiro em CF-Connecting-IP e a Railway em X-Real-IP.
 */
export function clientIp(request: Request, clientAddress: string): string {
  return request.headers.get('cf-connecting-ip')?.trim() || request.headers.get('x-real-ip')?.trim() || clientAddress;
}

/** Domínio pedido pelo cliente (o proxy da Railway mantém o cabeçalho Host). */
export function requestHost(request: Request): string {
  return normalizeHost(request.headers.get('x-forwarded-host')?.split(',')[0] ?? request.headers.get('host') ?? '');
}

/**
 * Reencaminha um pedido do browser para a API do Laravel.
 * O browser fala só com o próprio domínio do restaurante: sem CORS e sem expor a API.
 */
export async function forward(path: string, request: Request, clientAddress: string, init: RequestInit = {}): Promise<Response> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-QMenu-Internal': INTERNAL_SECRET,
    'X-QMenu-Client-IP': clientIp(request, clientAddress),
  };
  if (init.body) headers['Content-Type'] = 'application/json';

  try {
    const res = await fetch(`${API_URL}${path}`, { ...init, headers, signal: AbortSignal.timeout(8000) });
    return new Response(await res.text(), {
      status: res.status,
      headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' },
    });
  } catch {
    return new Response(JSON.stringify({ message: 'Serviço indisponível. Tente outra vez daqui a pouco.' }), {
      status: 503,
      headers: { 'Content-Type': 'application/json' },
    });
  }
}

export type TableCheck = { label: string; session_id: string | null } | null;

/** Valida o QR da mesa (label + token). */
export async function checkTable(host: string, label: string, token: string | null): Promise<TableCheck> {
  if (!token) return null;
  const res = await fetch(
    `${API_URL}/api/public/v1/sites/${encodeURIComponent(host)}/tables/${encodeURIComponent(label)}?t=${encodeURIComponent(token)}`,
    { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(5000) },
  ).catch(() => null);
  return res?.ok ? ((await res.json()) as TableCheck) : null;
}
