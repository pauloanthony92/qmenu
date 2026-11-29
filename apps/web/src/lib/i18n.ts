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
