import type { APIRoute } from 'astro';
import { forward } from '../../../../lib/proxy';

export const POST: APIRoute = async ({ params, request, clientAddress }) => {
  const id = params.id ?? '';
  if (!/^[0-9A-Za-z]{26}$/.test(id)) return new Response(JSON.stringify({ message: 'Reserva inválida.' }), { status: 404 });
  return forward(`/api/public/v1/reservations/${id}/cancel`, request, clientAddress, { method: 'POST', body: '{}' });
};
