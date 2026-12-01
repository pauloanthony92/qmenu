import { defineMiddleware } from 'astro:middleware';
import { getPreviewSite, getSite, isGone } from './lib/site';
import { pickLocale } from './lib/i18n';
import { isRootHost } from './lib/landing';

/**
 * Identifica o restaurante pelo domínio (taberna.qmenu.pt ou domínio próprio)
 * e escolhe o idioma. As páginas leem o resultado em Astro.locals.
 */
export const onRequest = defineMiddleware(async (context, next) => {
  if (context.url.pathname.startsWith('/api/') || context.url.pathname.startsWith('/_astro/') || context.url.pathname.startsWith('/_image')) {
    return next();
  }

  // O domínio vem do cabeçalho Host (o proxy da Railway mantém-no); context.url usa o endereço do servidor.
  const host =
    context.request.headers.get('x-forwarded-host')?.split(',')[0] ?? context.request.headers.get('host') ?? context.url.host;
  // Domínio principal (qmenu.pt): página pública da QMenu, sem procurar restaurante.
  if (isRootHost(host)) {
    context.locals.site = null;
    context.locals.landing = true;
    context.locals.landingHost = host.split(':')[0].replace(/^www\./, '');
    context.locals.locale = 'pt';
    return next();
  }

  const preview = context.url.searchParams.get('preview');
  const site = preview ? await getPreviewSite(host, preview) : await getSite(host);

  context.locals.site = site;
  context.locals.gone = !site && !preview && isGone(host);
  context.locals.locale = site
    ? pickLocale(
        site.restaurant.locales,
        site.restaurant.default_locale,
        context.url.searchParams.get('lang'),
        context.request.headers.get('accept-language'),
      )
    : pickLocale(['pt', 'en'], 'pt', context.url.searchParams.get('lang'), context.request.headers.get('accept-language'));

  const response = await next();
  if (site) {
    // Cache curta no browser; o conteúdo depende do idioma do telemóvel.
    response.headers.set('Cache-Control', 'private, max-age=0, must-revalidate');
    response.headers.append('Vary', 'Accept-Language');
  }
  return response;
});
