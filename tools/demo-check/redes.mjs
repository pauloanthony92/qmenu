// Ensaio das redes sociais, do botão do Google e do pedido de WhatsApp no menu público.
//   node redes.mjs        (servidores locais ligados: Laravel em :8000, Astro em :4321, com os restaurantes da demo)
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const here = path.dirname(fileURLToPath(import.meta.url));
const shots = path.join(here, 'capturas');
fs.mkdirSync(shots, { recursive: true });
const CHROME = process.env.CHROME_PATH ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const api = path.resolve(here, '../../apps/api');
const tinker = (code) => execFileSync('php', ['artisan', 'tinker', `--execute=${code}`], { cwd: api, encoding: 'utf8' }).trim().split('\n').pop();

// Preparar: Taberna com redes, Google e pedido de WhatsApp; Aurora sem nada; sem contactos antigos.
tinker(
  "$t=App\\Models\\Restaurant::where('slug','taberna')->first(); $t->update(['instagram'=>'tabernadolargo','facebook'=>'tabernadolargo','tiktok'=>'taberna.lx','google_maps_url'=>'https://maps.app.goo.gl/AbC123','whatsapp_optin'=>true]); $t->bumpMenuVersion();" +
    "$a=App\\Models\\Restaurant::where('slug','aurora')->first(); $a->update(['instagram'=>null,'facebook'=>null,'tiktok'=>null,'google_maps_url'=>null,'whatsapp_optin'=>true]); $a->bumpMenuVersion();" +
    "App\\Models\\WhatsappContact::query()->delete(); echo 'ok';",
);
const token = tinker("echo App\\Support\\TableToken::for(App\\Models\\Restaurant::where('slug','taberna')->first()->tables()->where('label','7')->first());");
const MESA = `http://taberna.localhost:4321/m/7?t=${token}`;
await new Promise((r) => setTimeout(r, 1500)); // a purga da cache do site é assíncrona

const errors = [];
let n = 0;
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
async function until(fn, why, timeout = 8000) {
  const end = Date.now() + timeout;
  while (Date.now() < end) {
    try {
      const v = await fn();
      if (v) return v;
    } catch {}
    await wait(200);
  }
  throw new Error(why);
}
let p;
async function step(title, fn) {
  n++;
  try {
    await fn();
    console.log(`✓ ${n}. ${title}`);
  } catch (e) {
    console.log(`✗ ${n}. ${title} — ${e.message}`);
    errors.push(title);
  }
  await p.screenshot({ path: path.join(shots, `redes-${String(n).padStart(2, '0')}.png`) }).catch(() => {});
}
const dialogOpen = () => p.evaluate(() => !!document.querySelector('[data-wa-prompt]'));
const text = () => p.evaluate(() => document.body.innerText);

const browser = await puppeteer.launch({ executablePath: CHROME, headless: true });
let ctx = await browser.createBrowserContext();
p = await ctx.newPage();
await p.setViewport({ width: 390, height: 844 });
p.on('pageerror', (e) => errors.push(`JS: ${e.message}`));

await step('Redes e Google no topo do menu', async () => {
  await p.goto(MESA, { waitUntil: 'networkidle0' });
  for (const l of ['Instagram', 'Facebook', 'TikTok']) {
    const href = await p.$eval(`[data-social] a[aria-label="${l}"]`, (a) => a.href).catch(() => null);
    if (!href) throw new Error(`falta ${l}`);
  }
  const g = await p.$eval('[data-social] a[data-google]', (a) => a.href);
  if (g !== 'https://maps.app.goo.gl/AbC123') throw new Error(`link do Google: ${g}`);
});

await step('Ao ler o QR aparece o pedido de WhatsApp; só envia com a caixa marcada', async () => {
  await until(dialogOpen, 'o pedido de WhatsApp não apareceu');
  if (!(await text()).includes('Promoções por WhatsApp') || !(await text()).includes('Taberna do Largo')) throw new Error('sem título');
  if (!(await p.$eval('[data-wa-send]', (b) => b.disabled))) throw new Error('"Quero receber" ativo sem consentimento');
  if (await p.$eval('[data-wa-consent]', (c) => c.checked)) throw new Error('a caixa vem marcada');
  await p.type('[data-wa-number]', '912 345 678');
  await p.click('[data-wa-consent]');
  await p.click('[data-wa-send]');
  await until(async () => (await text()).includes('Obrigado!'), 'não confirmou');
  const saved = tinker("echo App\\Models\\WhatsappContact::where('phone','+351912345678')->count();");
  if (saved !== '1') throw new Error('o contacto não ficou guardado');
});

await step('Não volta a pedir no mesmo telemóvel', async () => {
  await p.goto(MESA, { waitUntil: 'networkidle0' });
  await wait(1200);
  if (await dialogOpen()) throw new Error('voltou a pedir');
});

await step('"Agora não" fecha e não volta a pedir', async () => {
  await ctx.close();
  ctx = await browser.createBrowserContext();
  p = await ctx.newPage();
  await p.setViewport({ width: 390, height: 844 });
  await p.goto(MESA, { waitUntil: 'networkidle0' });
  await until(dialogOpen, 'o pedido não apareceu');
  await p.click('[data-wa-dismiss]');
  await until(async () => !(await dialogOpen()), 'não fechou');
  await p.goto(MESA, { waitUntil: 'networkidle0' });
  await wait(1200);
  if (await dialogOpen()) throw new Error('voltou a pedir');
});

await step('Tocar fora da folha fecha-a, como "Agora não"', async () => {
  await ctx.close();
  ctx = await browser.createBrowserContext();
  p = await ctx.newPage();
  await p.setViewport({ width: 390, height: 844 });
  await p.goto(MESA, { waitUntil: 'networkidle0' });
  await until(dialogOpen, 'o pedido não apareceu');
  await p.mouse.click(195, 120); // na fotografia da capa
  await until(async () => !(await dialogOpen()), 'tocar fora não fechou a folha');
  await p.goto(MESA, { waitUntil: 'networkidle0' });
  await wait(1200);
  if (await dialogOpen()) throw new Error('voltou a pedir');
});

await step('Sem mesa (menu geral) não pede o WhatsApp', async () => {
  await ctx.close();
  ctx = await browser.createBrowserContext();
  p = await ctx.newPage();
  await p.setViewport({ width: 390, height: 844 });
  await p.goto('http://taberna.localhost:4321/', { waitUntil: 'networkidle0' });
  await wait(1200);
  if (await dialogOpen()) throw new Error('pediu sem QR');
});

await step('Restaurante sem redes nem Google: topo como antes', async () => {
  await p.goto('http://aurora.localhost:4321/', { waitUntil: 'networkidle0' });
  if (await p.$('[data-social]')) throw new Error('apareceu a linha das redes vazia');
});

await browser.close();
console.log(errors.length ? `\n${errors.length} problema(s): ${errors.join('; ')}` : '\nTudo certo.');
process.exit(errors.length ? 1 : 0);
