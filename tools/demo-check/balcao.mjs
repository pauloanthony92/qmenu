// Ensaio Sala → Balcão → Cozinha: o balcão aceita um pedido e recusa outro, e o cliente vê o resultado.
//   node balcao.mjs        (servidores locais ligados)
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
const token = (label) => tinker(`echo App\\Support\\TableToken::for(App\\Models\\Restaurant::where('slug','taberna')->first()->tables()->where('label','${label}')->first());`);

const errors = [];
let n = 0;
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
async function until(fn, why, timeout = 12_000) {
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
let shot;
async function step(title, fn) {
  n++;
  try {
    await fn();
    console.log(`✓ ${n}. ${title}`);
  } catch (e) {
    console.log(`✗ ${n}. ${title} — ${e.message}`);
    errors.push(title);
  }
  await shot?.screenshot({ path: path.join(shots, `balcao-${String(n).padStart(2, '0')}.png`) }).catch(() => {});
}
const text = (pg) => pg.evaluate(() => document.body.innerText);

const browser = await puppeteer.launch({ executablePath: CHROME, headless: true });

async function customer(label) {
  const ctx = await browser.createBrowserContext();
  const c = await ctx.newPage();
  await c.setViewport({ width: 390, height: 844 });
  await c.evaluateOnNewDocument(() => localStorage.setItem('qmenu:wa:taberna.localhost', 'dismissed'));
  await c.goto(`http://taberna.localhost:4321/m/${label}?t=${token(label)}`, { waitUntil: 'networkidle0' });
  await until(() => c.evaluate(() => document.body.dataset.ordering === 'on'), 'o menu não ficou pronto para pedir');
  await c.evaluate(() => [...document.querySelectorAll('[data-open]')].find((e) => (e.getAttribute('aria-label') ?? '').startsWith('Bacalhau'))?.click());
  await c.waitForSelector('dialog.sheet[open] form', { timeout: 5000 });
  await c.waitForFunction(() => !document.getAnimations().some((a) => a.playState === 'running' && a.animationName?.startsWith('sheet')), { timeout: 5000 }); // a folha acabou de subir
  await c.click('dialog.sheet[open] button[type=submit]');
  await wait(400);
  await c.evaluate(() => [...document.querySelectorAll('button')].find((b) => /Ver pedido/.test(b.innerText))?.click());
  await c.waitForSelector('#carrinho-titulo');
  await c.evaluate(() => [...document.querySelectorAll('button')].find((b) => /Enviar/.test(b.innerText))?.click());
  return c;
}

// Painel (dono da demo) no Balcão, com o contador de sinos.
const pctx = await browser.createBrowserContext();
const panel = await pctx.newPage();
await panel.setViewport({ width: 1280, height: 900 });
await panel.evaluateOnNewDocument(() => {
  window.__bells = 0;
  const orig = AudioContext.prototype.createOscillator;
  AudioContext.prototype.createOscillator = function (...a) {
    window.__bells++;
    return orig.apply(this, a);
  };
});
await panel.goto(`${PANEL}/login`, { waitUntil: 'networkidle0' });
await panel.waitForSelector('#email', { timeout: 15_000 });
await panel.type('#email', 'demo@qmenu.pt');
await panel.type('#password', 'qmenu-demo');
await panel.click('button[type=submit]');
await panel.waitForFunction(() => !location.pathname.startsWith('/login'), { timeout: 15_000 }); // o login do Inertia termina sem recarregar
await panel.goto(`${PANEL}/pedidos/balcao`, { waitUntil: 'networkidle0' });
await panel.waitForFunction(() => document.body.innerText.includes('Confirmar os pedidos no balcão'), { timeout: 15_000 });
await panel.mouse.click(5, 400); // desbloqueia o som
const inCounter = (label) => panel.evaluate((l) => [...document.querySelectorAll('[aria-label="Pedidos por confirmar"] li b')].some((b) => b.textContent.trim() === l), label);
await wait(1500);

let c1;
await step('O pedido fica à espera do balcão, que o vê e toca o sino', async () => {
  c1 = await customer('7');
  shot = c1;
  await until(async () => (await text(c1)).includes('À espera de confirmação'), 'o cliente não vê "À espera de confirmação"');
  shot = panel;
  await until(() => inCounter('Mesa 7'), 'o Balcão não mostra o pedido da mesa 7 sem recarregar');
  await until(() => panel.evaluate(() => window.__bells > 0), 'o sino não tocou no Balcão');
  if (tinker("echo App\\Models\\Order::where('status','pending')->count();") !== '1') throw new Error('o pedido não ficou por confirmar');
});

await step('Aceitar: vai para a cozinha e o cliente vê "Recebido"', async () => {
  await panel.evaluate(() => [...document.querySelectorAll('button')].find((b) => b.innerText.trim() === 'Aceitar')?.click());
  shot = c1;
  await until(async () => (await text(c1)).includes('Recebido'), 'o cliente não passou a "Recebido"');
  await until(async () => !(await inCounter('Mesa 7')), 'o pedido aceite não saiu do Balcão');
  if (tinker("echo App\\Models\\Order::where('status','pending')->count();") !== '0') throw new Error('o pedido continua por confirmar');
});

await step('Recusar com motivo: o cliente vê o motivo', async () => {
  const c2 = await customer('3');
  shot = panel;
  await until(() => inCounter('Mesa 3'), 'o pedido da mesa 3 não chegou ao Balcão');
  await panel.evaluate(() => [...document.querySelectorAll('button')].find((b) => b.innerText.trim() === 'Recusar')?.click());
  await panel.waitForSelector('input[id^="motivo-"]');
  await panel.evaluate(() => [...document.querySelectorAll('button')].find((b) => b.innerText.trim() === 'Prato esgotado')?.click());
  await panel.evaluate(() => [...document.querySelectorAll('button')].find((b) => b.innerText.trim() === 'Recusar pedido')?.click());
  shot = c2;
  await until(async () => (await text(c2)).includes('não pôde aceitar o pedido: Prato esgotado'), 'o cliente não vê o motivo da recusa');
});

await step('O cliente avisa que paga em dinheiro e a Sala confirma "Recebido"', async () => {
  shot = c1;
  await c1.evaluate(() => localStorage.clear());
  await c1.click('[data-nav="conta"]');
  await c1.waitForSelector('#conta-titulo', { timeout: 10_000 });
  await until(() => c1.evaluate(() => [...document.querySelectorAll('input[name=metodo]')].some((i) => i.value === 'waiter')), 'a conta não mostra "Pagar ao empregado"');
  await c1.evaluate(() => [...document.querySelectorAll('input[name=metodo]')].find((i) => i.value === 'waiter')?.click());
  await c1.waitForSelector('[data-outside]');
  await c1.evaluate(() => [...document.querySelectorAll('button')].find((b) => b.innerText.startsWith('Avisar que vou pagar'))?.click());
  await until(async () => (await text(c1)).includes('À espera do empregado'), 'o cliente não ficou "À espera do empregado"');
  shot = panel;
  await panel.goto(`${PANEL}/pedidos/sala`, { waitUntil: 'networkidle0' });
  await until(async () => /Mesa 7\s*vai pagar/.test(await text(panel)), 'a Sala não mostra "Mesa 7 vai pagar"');
  await panel.evaluate(() => [...document.querySelectorAll('button')].find((b) => b.innerText.trim() === 'Recebido')?.click());
  shot = c1;
  await until(async () => (await text(c1)).includes('Pagamento feito'), 'o cliente não viu "Pagamento feito"');
});

await step('Pago fora da app: a Sala regista o pagamento em dinheiro e a mesa fica livre (mesa 5)', async () => {
  shot = panel;
  await panel.goto(`${PANEL}/pedidos/sala`, { waitUntil: 'networkidle0' });
  const card = () => panel.evaluateHandle(() => [...document.querySelectorAll('article')].find((a) => a.innerText.startsWith('Mesa 5')));
  await panel.evaluate((el) => [...el.querySelectorAll('button')].find((b) => b.innerText.trim() === 'Pago fora da app')?.click(), await card());
  await panel.waitForSelector('#pago-fora-titulo');
  await panel.evaluate(() => [...document.querySelectorAll('button[type=submit]')].find((b) => b.innerText.trim() === 'Registar')?.click());
  await until(() => panel.evaluate(() => /Mesa 5\s*Livre/i.test([...document.querySelectorAll('article')].find((a) => a.innerText.startsWith('Mesa 5'))?.innerText ?? '')), 'a mesa 5 não ficou livre');
  if (tinker("echo App\\Models\\Payment::where('split_mode','outside')->where('method','cash')->count();") !== '1') throw new Error('o pagamento não ficou registado');
});

await browser.close();
console.log(errors.length ? `\n${errors.length} problema(s): ${errors.join('; ')}` : '\nTudo certo.');
process.exit(errors.length ? 1 : 0);
