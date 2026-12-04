// Frases gravadas dos avisos por voz do painel (uma gravação por frase).
// O painel junta-as: "Mesa sete." + "Está a chamar." O que não estiver aqui é dito pela voz do tablet.

const UNIDADES = ['zero', 'um', 'dois', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove', 'dez', 'onze', 'doze', 'treze', 'catorze', 'quinze', 'dezasseis', 'dezassete', 'dezoito', 'dezanove'];
const DEZENAS = ['', '', 'vinte', 'trinta', 'quarenta', 'cinquenta', 'sessenta', 'setenta', 'oitenta', 'noventa'];

/** 1–99 por extenso, em português de Portugal. */
export function extenso(n) {
  if (n < 20) return UNIDADES[n];
  const d = Math.floor(n / 10);
  const u = n % 10;
  return u ? `${DEZENAS[d]} e ${UNIDADES[u]}` : DEZENAS[d];
}

export const FRASES = {
  'novo-pedido': 'Novo pedido.',
  'nova-encomenda': 'Nova encomenda para levantar.',
  'falta-aceitar': 'Falta aceitar.',
  'a-chamar': 'Está a chamar.',
  'cliente-a-chamar': 'Um cliente está a chamar.',
  'pronto': 'Pedido pronto para servir.',
  'pronta-levantar': 'Encomenda pronta para levantar.',
  'pagar-empregado': 'Quer pagar ao empregado.',
  'cliente-pagar-empregado': 'Um cliente quer pagar ao empregado.',
  'pagou': 'Pagou a conta.',
  'pagamento': 'Pagamento recebido.',
  'reserva': 'Novo pedido de reserva.',
  'balcao': 'Balcão.',
  'voz-ligada': 'Avisos por voz ligados.',
};
for (let n = 1; n <= 99; n++) FRASES[`mesa-${n}`] = `Mesa ${extenso(n)}.`;
