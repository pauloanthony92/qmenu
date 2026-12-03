// Ensaio dos menus inferiores e do "Chamar empregado".
//   node barra.mjs        (servidores locais ligados, com a demo preparada: npm start ou php artisan qmenu:demo)
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const here = path.dirname(fileURLToPath(import.meta.url));
const shots = path.join(here, 'capturas');
fs.mkdirSync(shots, { recursive: true });
const CHROME = process.env.CHROME_PATH ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const PANEL = 'http://localhost:8000';
const api = path.resolve(here, '../../apps/api');
const tinker = (code) => execFileSync('php', ['artisan', 'tinker', `--execute=${code}`], { cwd: api, encoding: 'utf8' }).trim().split('\n').pop();

// Começar sempre da demo reposta (outro ensaio pode ter esgotado pratos). Em SQLite, a base pode estar ocupada uns segundos.
for (let i = 1; ; i++) {
  try {
    execFileSync('php', ['artisan', 'qmenu:demo'], { cwd: api, encoding: 'utf8' });
    break;
  } catch (e) {
    if (i >= 3) throw e;
    await new Promise((r) => setTimeout(r, 3000));
  }
}
execFileSync('php', ['artisan', 'cache:clear'], { cwd: api });
tinker('App\\Models\\WaiterCall::query()->delete(); echo 1;');
const token = tinker("echo App\\Support\\TableToken::for(App\\Models\\Restaurant::where('slug','taberna')->first()->tables()->where('label','7')->first());");
const MESA = `http://taberna.localhost:4321/m/7?t=${token}`;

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
  await p.screenshot({ path: path.join(shots, `barra-${String(n).padStart(2, '0')}.png`) }).catch(() => {});
}
const text = (pg) => pg.evaluate(() => document.body.innerText);
const navItem = (pg, name) => pg.$(`[data-bottom-nav] [data-nav="${name}"]`);

const browser = await puppeteer.launch({ executablePath: CHROME, headless: true });
const ctx = await browser.createBrowserContext();
p = await ctx.newPage();
await p.setViewport({ width: 390, height: 844 });
p.on('pageerror', (e) => errors.push(`JS: ${e.message}`));
// O pedido de WhatsApp não entra neste ensaio.
await p.evaluateOnNewDocument(() => localStorage.setItem('qmenu:wa:taberna.localhost', 'dismissed'));

await step('Cliente na mesa vê Menu · Pedido · Conta · Empregado', async () => {
  await p.goto(MESA, { waitUntil: 'networkidle0' });
  for (const k of ['menu', 'pedido', 'conta', 'empregado']) if (!(await navItem(p, k))) throw new Error(`falta ${k}`);
  if (!(await p.$eval('[data-nav="conta"]', (b) => b.disabled))) throw new Error('"Conta" ativa sem conta aberta');
});

await step('Pedido mostra o número de itens e abre o carrinho', async () => {
  // Adicionar o Bacalhau à Brás pela folha do prato.
  await p.evaluate(() => [...document.querySelectorAll('[data-open]')].find((e) => (e.getAttribute('aria-label') ?? '').startsWith('Bacalhau à Brás'))?.click());
  await p.waitForSelector('dialog.sheet[open] form', { timeout: 5000 });
  await p.waitForFunction(() => !document.getAnimations().some((a) => a.playState === 'running' && a.animationName?.startsWith('sheet')), { timeout: 5000 }); // a folha acabou de subir
  await p.click('dialog.sheet[open] button[type=submit]');
  await until(() => p.$eval('[data-nav="pedido"] [data-count]', (e) => e.textContent.trim() === '1').catch(() => false), 'o contador do Pedido não mostra 1');
  await (await navItem(p, 'pedido')).click();
  await until(() => p.$('#carrinho-titulo'), 'não abriu o carrinho');
  await p.waitForFunction(() => !document.getAnimations().some((a) => a.playState === 'running'), { timeout: 5000 }); // o ecrã acabou de entrar
  // O botão de enviar o pedido não pode ficar por baixo do menu inferior.
  const overlap = await p.evaluate(() => {
    const send = [...document.querySelectorAll('button')].find((b) => /Enviar/.test(b.textContent));
    const nav = document.querySelector('[data-bottom-nav]');
    if (!send || !nav) return 'falta o botão ou a barra';
    return send.getBoundingClientRect().bottom <= nav.getBoundingClientRect().top ? null : 'o botão Enviar fica tapado pelo menu inferior';
  });
  if (overlap) throw new Error(overlap);
  await (await navItem(p, 'menu')).click();
  await until(async () => !(await p.$('#carrinho-titulo')), 'Menu não voltou ao menu');
});

await step('Chamar empregado: confirmar e avisar a sala', async () => {
  await (await navItem(p, 'empregado')).click();
  await until(() => p.$('[data-waiter-confirm]'), 'não pediu confirmação');
  await p.click('[data-waiter-confirm]');
  await until(async () => (await text(p)).includes('Avisámos a sala'), 'não confirmou o aviso');
  if (tinker('echo App\\Models\\WaiterCall::count();') !== '1') throw new Error('a chamada não ficou registada');
  if (!(await p.$eval('[data-nav="empregado"]', (b) => b.disabled))) throw new Error('o botão não ficou em espera');
});

let panel;
await step('A Sala mostra "Mesa 7 chama o empregado" e marca Atendido', async () => {
  const pctx = await browser.createBrowserContext();
  panel = await pctx.newPage();
  await panel.setViewport({ width: 390, height: 844 });
  await panel.goto(`${PANEL}/login`, { waitUntil: 'networkidle0' });
  await panel.waitForSelector('#email', { timeout: 15_000 });
  await panel.type('#email', 'demo@qmenu.pt');
  await panel.type('#password', 'qmenu-demo');
  await Promise.all([panel.waitForNavigation({ waitUntil: 'load' }), panel.click('button[type=submit]')]);
  await panel.goto(`${PANEL}/pedidos/sala`, { waitUntil: 'networkidle0' });
  p = panel;
  await until(async () => (await text(panel)).includes('chama o empregado'), 'a Sala não mostra a chamada');
  const badge = await panel.$('[aria-label="Navegação rápida"] [aria-label*="chamada"]');
  if (!badge) throw new Error('o menu inferior do painel não mostra o contador');
  await panel.evaluate(() => [...document.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Atendido')?.click());
  await until(async () => !(await text(panel)).includes('chama o empregado'), 'a chamada não saiu depois de Atendido');
});

await step('O sino toca no painel quando chega uma chamada (mesmo noutra página)', async () => {
  // Contar as badaladas: cada sino cria osciladores no AudioContext do painel.
  await panel.evaluateOnNewDocument(() => {
    window.__bells = 0;
    const orig = AudioContext.prototype.createOscillator;
    AudioContext.prototype.createOscillator = function (...a) {
      window.__bells++;
      return orig.apply(this, a);
    };
  });
  await panel.goto(`${PANEL}/menu`, { waitUntil: 'networkidle0' });
  await panel.mouse.click(5, 300); // o primeiro toque desbloqueia o som
  await wait(1500); // a ligação ao Reverb
  // Novo cliente na mesa 7 chama outra vez.
  const cctx = await browser.createBrowserContext();
  const c = await cctx.newPage();
  await c.setViewport({ width: 390, height: 844 });
  await c.evaluateOnNewDocument(() => localStorage.setItem('qmenu:wa:taberna.localhost', 'dismissed'));
  await c.goto(MESA, { waitUntil: 'networkidle0' });
  await c.click('[data-nav="empregado"]');
  await c.waitForSelector('[data-waiter-confirm]');
  await c.click('[data-waiter-confirm]');
  await until(() => panel.evaluate(() => window.__bells > 0), 'o sino não tocou no painel', 10_000);
  await until(async () => (await panel.$('[aria-label="Navegação rápida"] [aria-label*="chamada"]')) !== null, 'o contador da Sala não atualizou noutra página', 10_000);
  await cctx.close();
});

await step('Menu inferior do painel no telemóvel: Sala · Cozinha · Menu · Mais', async () => {
  const labels = await panel.$$eval('[aria-label="Navegação rápida"] a, [aria-label="Navegação rápida"] button', (els) => els.map((e) => e.textContent.trim()));
  for (const l of ['Sala', 'Cozinha', 'Menu', 'Mais']) if (!labels.some((x) => x.startsWith(l))) throw new Error(`falta ${l}`);
  await panel.setViewport({ width: 1280, height: 800 });
  await wait(300);
  const visible = await panel.$eval('[aria-label="Navegação rápida"]', (e) => getComputedStyle(e).display !== 'none');
  if (visible) throw new Error('no computador o menu inferior não devia aparecer');
});

await browser.close();
console.log(errors.length ? `\n${errors.length} problema(s): ${errors.join('; ')}` : '\nTudo certo.');
process.exit(errors.length ? 1 : 0);
