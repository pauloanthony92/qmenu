import type { APIRoute } from 'astro';
import { forward } from '../../../../lib/proxy';

/** Só funciona com pagamentos simulados (QMENU_PAYMENTS=fake no Laravel); em produção o Laravel responde 404. */
export const POST: APIRoute = async ({ params, request, clientAddress }) => {
  const id = params.id ?? '';
  if (!/^[0-9A-Za-z]{26}$/.test(id)) return new Response(JSON.stringify({ message: 'Pagamento inválido.' }), { status: 404 });
  return forward(`/api/public/v1/payments/${id}/simulate`, request, clientAddress, { method: 'POST', body: await request.text() });
};
