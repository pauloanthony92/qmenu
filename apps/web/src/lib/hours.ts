import type { Site } from './site';
import { ui, WEEKDAYS, type Locale } from './i18n';

/** Linha de estado: "Aberto até às 23:00" ou "Abre terça às 12:00". */
export function statusLine(site: Site, locale: Locale): string {
  const t = ui(locale);
  const h = site.hours;
  if (h.is_open && isAllDayToday(site)) return t.openAllDay;
  if (h.is_open && h.closes_at) return t.openUntil(h.closes_at);
  if (h.next_opening) return t.opensAt(WEEKDAYS[locale][h.next_opening.weekday], h.next_opening.time, h.next_opening.is_today);
  return t.closedNow;
}

/** Aviso quando não se pode pedir, ou null. */
export function closedNotice(site: Site, locale: Locale): string | null {
  if (site.ordering.enabled) return null;
  const t = ui(locale);
  if (site.ordering.paused) return t.orderingPaused; // desligados pelo restaurante, não "fora de horas"
  const n = site.hours.next_opening;
  const when = n
    ? n.is_today
      ? locale === 'pt' ? `hoje às ${n.time}` : `today at ${n.time}`
      : locale === 'pt' ? `${WEEKDAYS.pt[n.weekday]} às ${n.time}` : `on ${WEEKDAYS.en[n.weekday]} at ${n.time}`
    : locale === 'pt' ? 'em breve' : 'soon';
  return t.closedNotice(when);
}

/** Hoje está aberto 24 horas (período 00:00–00:00) no fuso do restaurante. */
function isAllDayToday(site: Site): boolean {
  const name = new Intl.DateTimeFormat('en-US', { weekday: 'short', timeZone: site.restaurant.timezone || 'Europe/Lisbon' }).format(new Date());
  const wd = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].indexOf(name);
  return site.hours.weekly.some((p) => p.weekday === wd && p.opens === '00:00' && p.closes === '00:00');
}
