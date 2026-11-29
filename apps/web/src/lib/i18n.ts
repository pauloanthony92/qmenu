import type { AllergenCode, DishTag, LocalizedText } from './site';

export type Locale = 'pt' | 'en';

const UI = {
  pt: {
    table: 'Mesa',
    counter: 'Ao balcão',
    openUntil: (t: string) => `Aberto até às ${t}`,
    closedNow: 'Fechado agora',
    opensAt: (day: string, t: string, today: boolean) => (today ? `Abre hoje às ${t}` : `Abre ${day} às ${t}`),
    closedNotice: (when: string) => `Estamos fechados. Pode ver o menu; os pedidos voltam ${when}.`,
    categories: 'Categorias',
    soldOut: 'Esgotado',
    allergens: 'Alergénios',
    allergensLaw: 'Reg. UE 1169/2011',
    noAllergens: 'Não contém nenhum dos 14 alergénios de declaração obrigatória.',
    close: 'Fechar',
    included: 'Incluído',
    required: 'Obrigatório',
    priceNote: 'Preços com IVA incluído.',
    complaints: 'Livro de Reclamações',
    poweredBy: 'Menu digital por QMenu',
    language: 'Idioma',
    notFoundTitle: 'Restaurante não encontrado',
    notFoundText: 'Não existe nenhum restaurante ativo neste endereço. Confirme o link ou leia de novo o QR da mesa.',
    invalidQrTitle: 'Este QR já não é válido',
    invalidQrText: 'Pode ver o menu, mas para pedir leia outra vez o QR da mesa ou peça ajuda ao empregado.',
    scanToOrder: 'Para pedir, leia o QR da sua mesa.',
    optional: 'Opcional',
    add: (price: string) => `Adicionar · ${price}`,
    less: 'Menos um',
    more: 'Mais um',
    remove: 'Remover',
    quantity: 'Quantidade',
    noteKitchen: 'Nota para a cozinha',
    noteCounter: 'Nota para o balcão',
    notePlaceholder: 'Ex.: sem cebola, bem passado…',
    added: (name: string) => `${name} adicionado ao pedido.`,
    viewOrder: 'Ver pedido',
    yourOrder: 'O seu pedido',
    back: 'Voltar ao menu',
    emptyTitle: 'Ainda não escolheu nada',
    emptyText: 'O que adicionar aparece aqui antes de seguir para a cozinha.',
    addMore: 'Adicionar mais',
    total: 'Total',
    payLater: 'IVA incluído. Paga no fim, quando pedir a conta.',
    payCounter: 'IVA incluído. Paga ao balcão quando levantar o pedido.',
    sendKitchen: 'Enviar para a cozinha',
    sendCounter: 'Enviar pedido',
    sending: 'A enviar…',
    sent: 'O seu pedido seguiu para a cozinha.',
    sentCounter: (n: number) => `Pedido enviado. O seu número é o ${n}.`,
    sendError: 'Não foi possível enviar o pedido. Verifique a ligação à internet e tente outra vez.',
    orderSent: 'Pedido enviado · ver estado',
    orderStatus: 'Estado do pedido',
    tableTotal: 'Total da mesa',
    toPayCounter: 'A pagar ao balcão',
    orderNumber: 'Número do pedido',
    showAtCounter: 'Mostre ao balcão',
    orderMore: 'Pedir mais',
    estimate: (m: string) => `Tempo estimado: ${m}`,
    live: 'Atualiza sozinho',
    status: {
      received: ['Recebido', 'O restaurante recebeu o seu pedido.'],
      preparing: ['Em preparação', 'A cozinha começou o seu pedido.'],
      ready: ['A caminho', 'O empregado vai levar à mesa.'],
      readyCounter: ['Pronto a levantar', 'Mostre o número ao balcão e pague ao levantar.'],
      served: ['Servido', 'Bom apetite.'],
      cancelled: ['Cancelado', 'O restaurante cancelou este pedido. Fale com o empregado.'],
    },
  },
  en: {
    table: 'Table',
    counter: 'Counter',
    openUntil: (t: string) => `Open until ${t}`,
    closedNow: 'Closed now',
    opensAt: (day: string, t: string, today: boolean) => (today ? `Opens today at ${t}` : `Opens ${day} at ${t}`),
    closedNotice: (when: string) => `We're closed. You can browse the menu; ordering reopens ${when}.`,
    categories: 'Categories',
    soldOut: 'Sold out',
    allergens: 'Allergens',
    allergensLaw: 'EU Reg. 1169/2011',
    noAllergens: 'Contains none of the 14 allergens that must be declared.',
    close: 'Close',
    included: 'Included',
    required: 'Required',
    priceNote: 'Prices include VAT.',
    complaints: 'Complaints book',
    poweredBy: 'Digital menu by QMenu',
    language: 'Language',
    notFoundTitle: 'Restaurant not found',
    notFoundText: 'There is no active restaurant at this address. Check the link or scan the table QR code again.',
    invalidQrTitle: 'This QR code is no longer valid',
    invalidQrText: 'You can browse the menu, but to order please scan the table QR code again or ask a member of staff.',
    scanToOrder: 'To order, scan the QR code on your table.',
    optional: 'Optional',
    add: (price: string) => `Add · ${price}`,
    less: 'One less',
    more: 'One more',
    remove: 'Remove',
    quantity: 'Quantity',
    noteKitchen: 'Note for the kitchen',
    noteCounter: 'Note for the counter',
    notePlaceholder: 'E.g. no onion, well done…',
    added: (name: string) => `${name} added to your order.`,
    viewOrder: 'View order',
    yourOrder: 'Your order',
    back: 'Back to the menu',
    emptyTitle: "You haven't picked anything yet",
    emptyText: 'What you add appears here before it goes to the kitchen.',
    addMore: 'Add more',
    total: 'Total',
    payLater: 'VAT included. You pay at the end, when you ask for the bill.',
    payCounter: 'VAT included. You pay at the counter when you collect.',
    sendKitchen: 'Send to the kitchen',
    sendCounter: 'Send order',
    sending: 'Sending…',
    sent: 'Your order is on its way to the kitchen.',
    sentCounter: (n: number) => `Order sent. Your number is ${n}.`,
    sendError: "We couldn't send your order. Check your internet connection and try again.",
    orderSent: 'Order sent · see status',
    orderStatus: 'Order status',
    tableTotal: 'Table total',
    toPayCounter: 'To pay at the counter',
    orderNumber: 'Order number',
    showAtCounter: 'Show at the counter',
    orderMore: 'Order more',
    estimate: (m: string) => `Estimated time: ${m}`,
    live: 'Updates automatically',
    status: {
      received: ['Received', 'The restaurant has your order.'],
      preparing: ['Being prepared', 'The kitchen has started your order.'],
      ready: ['On its way', 'Your server will bring it to the table.'],
      readyCounter: ['Ready to collect', 'Show your number at the counter and pay when you collect.'],
      served: ['Served', 'Enjoy your meal.'],
      cancelled: ['Cancelled', 'The restaurant cancelled this order. Please speak to a member of staff.'],
    },
  },
} as const;

export const WEEKDAYS: Record<Locale, string[]> = {
  pt: ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'],
  en: ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
};

export const ALLERGENS: Record<AllergenCode, Record<Locale, string>> = {
  gluten: { pt: 'Glúten', en: 'Gluten' },
  crustaceans: { pt: 'Crustáceos', en: 'Crustaceans' },
  eggs: { pt: 'Ovos', en: 'Eggs' },
  fish: { pt: 'Peixes', en: 'Fish' },
  peanuts: { pt: 'Amendoins', en: 'Peanuts' },
  soy: { pt: 'Soja', en: 'Soy' },
  milk: { pt: 'Leite', en: 'Milk' },
  nuts: { pt: 'Frutos de casca rija', en: 'Tree nuts' },
  celery: { pt: 'Aipo', en: 'Celery' },
  mustard: { pt: 'Mostarda', en: 'Mustard' },
  sesame: { pt: 'Sésamo', en: 'Sesame' },
  sulphites: { pt: 'Sulfitos', en: 'Sulphites' },
  lupin: { pt: 'Tremoço', en: 'Lupin' },
  molluscs: { pt: 'Moluscos', en: 'Molluscs' },
};

export const TAGS: Record<DishTag, Record<Locale, string>> = {
  chef: { pt: 'Sugestão do chef', en: "Chef's pick" },
  house: { pt: 'Da casa', en: 'House special' },
  vegetarian: { pt: 'Vegetariano', en: 'Vegetarian' },
  spicy: { pt: 'Picante', en: 'Spicy' },
  new: { pt: 'Novo', en: 'New' },
};

export const ui = (locale: Locale) => UI[locale];

/** Escolhe o idioma: ?lang= explícito, depois o do telemóvel, depois o do restaurante. */
export function pickLocale(available: string[], fallback: string, query: string | null, acceptLanguage: string | null): Locale {
  const ok = (l: string | null | undefined): l is Locale => !!l && available.includes(l) && (l === 'pt' || l === 'en');
  if (ok(query)) return query;
  for (const part of (acceptLanguage ?? '').split(',')) {
    const code = part.split(';')[0].trim().slice(0, 2).toLowerCase();
    if (ok(code)) return code;
  }
  return ok(fallback) ? fallback : 'pt';
}

/** Texto no idioma pedido, com o português como recurso. */
export function tr(text: LocalizedText | null | undefined, locale: Locale): string {
  if (!text) return '';
  return (text as Record<string, string>)[locale] || text.pt;
}

export function money(cents: number, locale: Locale): string {
  return new Intl.NumberFormat(locale === 'pt' ? 'pt-PT' : 'en-IE', { style: 'currency', currency: 'EUR' }).format(cents / 100);
}
