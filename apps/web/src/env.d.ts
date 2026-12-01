/// <reference types="astro/client" />

declare namespace App {
  interface Locals {
    site: import('./lib/site').Site | null;
    locale: import('./lib/i18n').Locale;
    /** O site saiu do ar (mensalidade por pagar há 30 dias). */
    gone?: boolean;
  }
}
