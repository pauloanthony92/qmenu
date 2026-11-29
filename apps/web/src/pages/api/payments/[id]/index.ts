import type { APIRoute } from 'astro';
import { forward } from '../../../../lib/proxy';

export const GET: APIRoute = async ({ params, request, clientAddress }) => {
  const id = params.id ?? '';
  if (!/^[0-9A-Za-z]{26}$/.test(id)) return new Response(JSON.stringify({ message: 'Pagamento inválido.' }), { status: 404 });
  return forward(`/api/public/v1/payments/${id}`, request, clientAddress);
};
