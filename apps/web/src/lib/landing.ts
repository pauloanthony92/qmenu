import { API_URL, INTERNAL_SECRET, env, normalizeHost } from './site';

/** Domínio principal da QMenu (qmenu.pt): mostra a página pública em vez de um menu. */
export const ROOT_DOMAIN = normalizeHost(env('QMENU_ROOT_DOMAIN', 'qmenu.pt'));

/** Em desenvolvimento, localhost (sem subdomínio) faz de domínio principal. */
export function isRootHost(rawHost: string): boolean {
  const host = normalizeHost(rawHost);
  return host === ROOT_DOMAIN || host === 'localhost' || host === '127.0.0.1';
}

export const TABLES: [string, string][] = [
  ['ate_10', 'Até 10'],
  ['11_25', '11 a 25'],
  ['26_50', '26 a 50'],
  ['mais_50', 'Mais de 50'],
];

export const FIELDS = ['name', 'restaurant', 'email', 'phone', 'city', 'tables', 'message', 'website'] as const;
export type DemoValues = Record<(typeof FIELDS)[number], string>;

export type DemoResult = { ok: true } | { ok: false; errors: Partial<Record<string, string>>; message?: string };

export const SEND_FAILED = 'Não foi possível enviar o pedido. Tente outra vez daqui a pouco ou escreva para ajuda@qmenu.pt.';

export function readDemoForm(form: FormData): DemoValues {
  const v = {} as DemoValues;
  for (const f of FIELDS) v[f] = String(form.get(f) ?? '').trim();
  return v;
}

/** Envia o pedido de apresentação para a API (com o IP do cliente, para o limite anti-spam). */
export async function submitDemoRequest(values: DemoValues, request: Request, clientAddress: string): Promise<DemoResult> {
  try {
    const res = await fetch(`${API_URL}/api/public/v1/demo-requests`, {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-QMenu-Internal': INTERNAL_SECRET,
        'X-QMenu-Client-IP': request.headers.get('x-forwarded-for')?.split(',')[0].trim() || clientAddress,
      },
      body: JSON.stringify(values),
      signal: AbortSignal.timeout(8000),
    });
    if (res.status === 201) return { ok: true };
    const body = (await res.json().catch(() => ({}))) as { errors?: Record<string, string[]>; message?: string };
    if (res.status === 422 && body.errors) {
      return { ok: false, errors: Object.fromEntries(Object.entries(body.errors).map(([k, m]) => [k, m[0]])) };
    }
    if (res.status === 429 && body.message) return { ok: false, errors: {}, message: body.message };
    return { ok: false, errors: {}, message: SEND_FAILED };
  } catch {
    return { ok: false, errors: {}, message: SEND_FAILED };
  }
}
