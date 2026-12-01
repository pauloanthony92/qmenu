// @ts-check
import { defineConfig, fontProviders } from 'astro/config';
import node from '@astrojs/node';
import vue from '@astrojs/vue';
import tailwindcss from '@tailwindcss/vite';

// Sites públicos dos restaurantes: SSR, porque cada domínio é um restaurante diferente.
export default defineConfig({
  output: 'server',
  adapter: node({ mode: 'standalone' }),
  integrations: [vue()],
  security: {
    checkOrigin: true,
    // Domínios em que o Astro confia no Host / X-Forwarded-Host: sem isto, a verificação de origem
    // compara com localhost e recusa formulários de browsers que não mandam Sec-Fetch-Site.
    allowedDomains: [
      { hostname: 'qmenu.pt', protocol: 'https' },
      { hostname: '**.qmenu.pt', protocol: 'https' },
      { hostname: 'localhost' },
      { hostname: '**.localhost' },
      { hostname: '127.0.0.1' },
    ],
  },
  // Letras da página pública servidas pelo próprio site (sem pedidos ao Google a cada visita).
  fonts: [
    {
      provider: fontProviders.google(),
      name: 'Bricolage Grotesque',
      cssVariable: '--font-landing-display',
      weights: [700, 800],
      styles: ['normal'],
      subsets: ['latin'],
      fallbacks: ['Arial Narrow', 'sans-serif'],
    },
    {
      provider: fontProviders.google(),
      name: 'Inter',
      cssVariable: '--font-landing-sans',
      weights: [400, 500, 600, 700],
      styles: ['normal'],
      subsets: ['latin'],
      fallbacks: ['system-ui', 'sans-serif'],
    },
  ],
  vite: {
    plugins: [tailwindcss()],
    // Em desenvolvimento os restaurantes abrem em <slug>.localhost:4321.
    server: { allowedHosts: ['.localhost'] },
  },
});
