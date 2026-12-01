// Ensaio da página pública (qmenu.pt): textos, formulário "Pedir apresentação", privacidade e telemóvel.
//   node landing.mjs        (servidores locais ligados: Laravel em :8000, Astro em :4321)
// Em local, o domínio principal é localhost:4321; os restaurantes continuam em <slug>.localhost:4321.
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const here = path.dirname(fileURLToPath(import.meta.url));
const shots = path.join(here, 'capturas');
fs.mkdirSync(shots, { recursive: true });
const CHROME = process.env.CHROME_PATH ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const WEB = (process.env.WEB ?? 'http://localhost:4321').replace(/\/$/, '');
const MENU = process.env.MENU ?? 'http://taberna.localhost:4321/';
const api = path.resolve(here, '../../apps/api');
const stamp = Date.now().toString(36);
const email = `landing-${stamp}@exemplo.pt`;

const errors = [];
let n = 0;
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
async function until(fn, why, timeout = 10_000) {
  const end = Date.now() + timeout;
  while (Date.now() < end) {
    try {
      const v = await fn();
      if (v) return v;
    } catch {}
    await wait(250);
  }
  throw new Error(why);
}
const text = (p) => p.evaluate(() => document.body.innerText);
async function step(title, fn) {
  n++;
  try {
    await fn();
    console.log(`✓ ${n}. ${title}`);
  } catch (e) {
    console.log(`✗ ${n}. ${title} — ${e.message}`);
    errors.push(title);
  }
  await p.screenshot({ path: path.join(shots, `landing-${String(n).padStart(2, '0')}.png`), fullPage: true }).catch(() => {});
}
const countRequests = () =>
  Number(execFileSync('php', ['artisan', 'tinker', `--execute=echo App\\Models\\DemoRequest::where('email','${email}')->count();`], { cwd: api, encoding: 'utf8' }).trim().split('\n').pop());

// O limite anti-spam guarda-se na cache: limpar para o ensaio poder correr várias vezes.
execFileSync('php', ['artisan', 'cache:clear'], { cwd: api });

const browser = await puppeteer.launch({ executablePath: CHROME, headless: true });
const p = await browser.newPage();
await p.setViewport({ width: 1280, height: 900 });
p.on('pageerror', (e) => errors.push(`JS: ${e.message}`));

await step('A página pública abre no domínio principal', async () => {
  const res = await p.goto(`${WEB}/`, { waitUntil: 'load' });
  if (res.status() !== 200) throw new Error(`estado ${res.status()}`);
  if (!(await p.title()).includes('QMenu')) throw new Error('título sem "QMenu"');
  const h1 = await p.$eval('h1', (e) => e.textContent.replace(/\s+/g, ' ').trim());
  if (h1 !== 'O menu, o pedido e a conta. Tudo a partir da mesa.') throw new Error(`h1: ${h1}`);
  for (const t of ['Como funciona', '19 €', 'Pedir apresentação', 'Entrar (clientes)']) if (!(await text(p)).includes(t)) throw new Error(`falta "${t}"`);
  if (await p.evaluate(() => document.querySelectorAll('script:not([type="application/ld+json"])').length)) throw new Error('a página tem JavaScript');
});

await step('Formulário vazio mostra os erros e mantém o que foi escrito', async () => {
  await p.type('#pedir-cidade', 'Braga');
  await p.$eval('#pedir form', (f) => f.submit()); // sem a validação do browser, para chegar à API
  await p.waitForNavigation({ waitUntil: 'load' });
  await until(async () => (await text(p)).includes('Indique o seu nome.'), 'não mostrou "Indique o seu nome."');
  if ((await p.$eval('#pedir-cidade', (e) => e.value)) !== 'Braga') throw new Error('a cidade escrita perdeu-se');
});

await step('Formulário válido envia o pedido', async () => {
  await p.goto(`${WEB}/#pedir`, { waitUntil: 'load' });
  await p.type('#pedir-nome', 'Ana Landing');
  await p.type('#pedir-restaurante', 'Tasca do Ensaio');
  await p.type('#pedir-email', email);
  await p.type('#pedir-telemovel', '912 345 678');
  await p.type('#pedir-cidade', 'Porto');
  await p.select('#pedir-mesas', '11_25');
  await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#pedir button[type=submit]')]);
  await until(async () => (await text(p)).includes('Pedido recebido. Obrigado!'), 'não mostrou a confirmação');
  if (countRequests() !== 1) throw new Error('o pedido não ficou guardado');
});

await step('Página de privacidade', async () => {
  const res = await p.goto(`${WEB}/privacidade`, { waitUntil: 'load' });
  if (res.status() !== 200) throw new Error(`estado ${res.status()}`);
  if (!(await text(p)).includes('ajuda@qmenu.pt')) throw new Error('sem contacto');
});

await step('Os menus dos restaurantes continuam nos subdomínios', async () => {
  const res = await p.goto(MENU, { waitUntil: 'load' });
  if (res.status() !== 200) throw new Error(`estado ${res.status()}`);
  if ((await text(p)).includes('Pedir apresentação')) throw new Error('o subdomínio mostrou a página pública');
});

await step('No telemóvel (360 px) não há scroll para o lado', async () => {
  await p.setViewport({ width: 360, height: 780 });
  await p.goto(`${WEB}/`, { waitUntil: 'load' });
  const w = await p.evaluate(() => document.documentElement.scrollWidth);
  if (w > 360) throw new Error(`largura ${w}px`);
});

await step('Browsers sem Sec-Fetch-Site também conseguem enviar (verificação de origem)', async () => {
  // Safari antigo e algumas webviews mandam só Origin; com o domínio certo não pode dar 403.
  const res = await fetch('http://127.0.0.1:4321/', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded', Origin: 'http://127.0.0.1:4321' },
    body: 'name=',
    redirect: 'manual',
  });
  if (res.status === 403) throw new Error('403: a verificação de origem recusou o formulário');
});

await step('O limite anti-spam não se contorna com X-Forwarded-For falsos', async () => {
  let last = '';
  for (let i = 0; i < 11; i++) {
    const res = await fetch(`${WEB}/`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
        'Sec-Fetch-Site': 'same-origin',
        'X-Real-IP': '203.0.113.7',
        'X-Forwarded-For': `198.51.100.${i + 1}`,
      },
      body: 'name=',
      redirect: 'manual',
    });
    last = await res.text();
  }
  if (!last.includes('Muitos pedidos seguidos')) throw new Error('11 envios do mesmo cliente não foram travados');
});

await browser.close();
console.log(errors.length ? `\n${errors.length} problema(s): ${errors.join('; ')}` : '\nTudo certo.');
process.exit(errors.length ? 1 : 0);
