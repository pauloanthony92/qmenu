// @ts-check
import { defineConfig } from 'astro/config';
import node from '@astrojs/node';
import vue from '@astrojs/vue';
import tailwindcss from '@tailwindcss/vite';

// Sites públicos dos restaurantes: SSR, porque cada domínio é um restaurante diferente.
export default defineConfig({
  output: 'server',
  adapter: node({ mode: 'standalone' }),
  integrations: [vue()],
  security: { checkOrigin: true },
  vite: {
    plugins: [tailwindcss()],
    // Em desenvolvimento os restaurantes abrem em <slug>.localhost:4321.
    server: { allowedHosts: ['.localhost'] },
  },
});
