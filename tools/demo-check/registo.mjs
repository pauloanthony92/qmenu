// Ensaio do registo de um restaurante novo, do zero até ao menu publicado.
//   node registo.mjs        (servidores locais ligados, como no guião da demo)
// Cria um café com um endereço único (cafe-ensaio-<hora>) e confirma que o site fica público.
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const here = path.dirname(fileURLToPath(import.meta.url));
const shots = path.join(here, 'capturas');
fs.mkdirSync(shots, { recursive: true });
const CHROME = process.env.CHROME_PATH ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const PANEL = (process.env.DEMO_PANEL ?? 'http://localhost:8000').replace(/\/$/, '');
const LOG = path.resolve(here, '../../apps/api/storage/logs/laravel.log');
const stamp = Date.now().toString(36);
const slug = `cafe-ensaio-${stamp}`;
const email = `ensaio-${stamp}@exemplo.pt`;

const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const errors = [];
let n = 0;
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
const clickText = (p, label) =>
  until(
    () =>
      p.evaluate((label) => {
        const el = [...document.querySelectorAll('button, a')].find((e) => e.offsetParent !== null && !e.disabled && e.innerText.replace(/\s+/g, ' ').trim().startsWith(label));
        el?.click();
        return !!el;
      }, label),
    `não encontrei "${label}"`,
  );
async function step(title, fn) {
  n++;
  try {
    await fn();
    console.log(`✓ ${n}. ${title}`);
  } catch (e) {
    console.log(`✗ ${n}. ${title} — ${e.message}`);
    errors.push(title);
  }
  await p.screenshot({ path: path.join(shots, `registo-${String(n).padStart(2, '0')}.png`) }).catch(() => {});
}

const browser = await puppeteer.launch({ executablePath: CHROME, headless: true });
const ctx = await browser.createBrowserContext();
const p = await ctx.newPage();
await p.setViewport({ width: 1280, height: 900 });
await p.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: 'light' }]);
p.on('pageerror', (e) => errors.push(`JS: ${e.message}`));

await step('Criar conta (passo 1 de 3)', async () => {
  await p.goto(`${PANEL}/register`, { waitUntil: 'load' });
  await p.waitForSelector('#name');
  await p.type('#name', 'Ana Ensaio');
  await p.type('#email', email);
  await p.type('#password', 'palavra-passe-1');
  await p.type('#password_confirmation', 'palavra-passe-1');
  await p.click('button[type=submit]');
  await until(() => p.url().includes('/registo/restaurante'), 'não passou ao passo 2');
});

await step('Dados do restaurante (passo 2 de 3)', async () => {
  await p.waitForSelector('#r-nome');
  await p.type('#r-nome', 'Café Ensaio');
  await p.click('input[value=balcao]');
  await until(async () => (await p.$eval('#r-endereco', (e) => e.value)) === 'cafe-ensaio', 'o endereço não foi sugerido a partir do nome');
  await p.click('#r-endereco', { clickCount: 3 });
  await p.type('#r-endereco', slug);
  await until(async () => (await p.$eval('#r-endereco-estado', (e) => e.textContent)).includes('Disponível'), 'o endereço não foi confirmado como disponível');
  await p.type('#r-nif', '503504564');
  await clickText(p, 'Seguinte');
});

await step('Horário e criar (passo 3 de 3)', async () => {
  await clickText(p, 'Todos os dias 8–20');
  await clickText(p, 'Criar o meu restaurante');
  await until(() => p.url().includes('/primeiros-passos'), 'não abriu os Primeiros passos');
  await until(async () => (await p.evaluate(() => document.body.innerText)).includes('de 5'), 'não mostra o progresso "de 5"');
});

await step('Substituir os pratos de exemplo', async () => {
  await p.goto(`${PANEL}/menu`, { waitUntil: 'load' });
  await p.waitForSelector('#f-preco');
  // Edita 3 pratos e apaga os restantes, pelos mesmos pedidos que o editor faz.
  const left = await p.evaluate(async () => {
    const xsrf = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
    const pageData = JSON.parse(document.querySelector('#app').dataset.page);
    const headers = { 'X-XSRF-TOKEN': xsrf, 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/json', Accept: 'application/json' };
    const dishes = pageData.props.categories.flatMap((c) => c.dishes);
    const names = ['Bica', 'Torrada', 'Sumo natural'];
    for (const [i, d] of dishes.entries()) {
      if (i < 3) {
        const r = await fetch(`/menu/pratos/${d.id}`, { method: 'PUT', redirect: 'manual', headers, body: JSON.stringify({ category_id: d.category_id, name: { pt: names[i] }, description: { pt: '' }, price: '2,50', tag: null, allergens: [], sold_out: false, is_visible: true, option_groups: [] }) }); if (!r.ok && r.type !== 'opaqueredirect') return 'PUT ' + r.status + ' ' + (await r.text()).slice(0, 200);
      } else {
        const r2 = await fetch(`/menu/pratos/${d.id}`, { method: 'DELETE', redirect: 'manual', headers }); if (!r2.ok && r2.type !== 'opaqueredirect') return 'DELETE ' + r2.status;
      }
    }
    return dishes.length;
  });
  await p.goto(`${PANEL}/menu`, { waitUntil: 'load' });
  await p.waitForSelector('#f-preco');
  const t = await p.evaluate(() => document.body.innerText);
  if (!t.includes('Torrada') || !t.includes('3 pratos')) throw new Error(`o menu não ficou com os 3 pratos novos (tinha ${left})`);
});

await step('Aparência guardada e pré-visualização', async () => {
  await p.goto(`${PANEL}/aparencia`, { waitUntil: 'load' });
  await p.waitForSelector('#frase-pt');
  await p.type('#frase-pt', 'Café e pastelaria');
  await clickText(p, 'Guardar aparência');
  await until(async () => (await p.evaluate(() => document.body.innerText)).includes('Aparência guardada'), 'não guardou a aparência');
  const src = await p.$eval('iframe', (f) => f.src);
  const tab = await ctx.newPage();
  const res = await tab.goto(src, { waitUntil: 'load' });
  const banner = await tab.evaluate(() => document.body.innerText.includes('ainda não está publicado'));
  await tab.close();
  if (res.status() !== 200 || !banner) throw new Error(`pré-visualização respondeu ${res.status()}`);
});

await step('Publicar só depois de confirmar o email', async () => {
  await p.goto(`${PANEL}/primeiros-passos`, { waitUntil: 'load' });
  await until(async () => (await p.evaluate(() => document.body.innerText)).includes('Confirme o seu email'), 'não pede para confirmar o email');
  const link = await until(() => {
    const log = fs.readFileSync(LOG, 'utf8');
    const all = [...log.matchAll(/http:\/\/[^\s"<>]+\/verify-email\/[^\s"<>\]]+/g)].map((m) => m[0].replace(/&amp;/g, '&').replace(/=\r?$/, ''));
    return all.reverse().find((u) => u.includes('expires='));
  }, 'não encontrei o email de confirmação no log');
  await p.goto(link, { waitUntil: 'load' });
  await p.goto(`${PANEL}/primeiros-passos`, { waitUntil: 'load' });
  await clickText(p, 'Publicar');
  await until(() => p.url().includes('/pedidos/sala'), 'não publicou');
});

await step('Site público no ar', async () => {
  const url = `http://${slug}.localhost:4321/`;
  await until(async () => (await p.goto(url, { waitUntil: 'load' })).status() === 200, `${url} não abriu`, 15_000);
  const t = await p.evaluate(() => document.body.innerText);
  if (!t.includes('Café Ensaio') || !t.includes('Torrada')) throw new Error('o site público não mostra o menu novo');
});

await browser.close();
console.log(errors.length ? `\nFalhas: ${errors.join('; ')}` : '\nRegisto completo: do zero ao menu publicado.');
process.exit(errors.length ? 1 : 0);
