// Ensaio: encomendas para levantar (ao levantar e online), reservas de mesa e convite para instalar a app.
// Precisa do Laravel em :8000 e do Astro em :4321 (taberna.localhost). Corre: node encomendas.mjs
import puppeteer from 'puppeteer-core';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import fs from 'node:fs';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const shots = path.join(here, 'capturas');
fs.mkdirSync(shots, { recursive: true });
const CHROME = process.env.CHROME_PATH ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const PANEL = 'http://localhost:8000';
const SITE = 'http://taberna.localhost:4321';
const api = path.resolve(here, '../../apps/api');
const tinker = (code) => execFileSync('php', ['artisan', 'tinker', `--execute=${code}`], { cwd: api, encoding: 'utf8' }).trim().split('\n').pop();

// A base de dados SQLite pode estar ocupada pela fila: tenta outra vez.
function resetDemo() {
  for (let i = 1; ; i++) {
    try {
      execFileSync('php', ['artisan', 'qmenu:demo'], { cwd: api, encoding: 'utf8' });
      return;
    } catch (e) {
      if (i >= 4) throw e;
      execFileSync('node', ['-e', 'setTimeout(()=>{},3000)']);
    }
  }
}
resetDemo();
// Aberta 24 horas para o ensaio não depender da hora a que corre; encomendas e reservas ligadas.
tinker(
  "$r=App\\Models\\Restaurant::where('slug','taberna')->first(); $r->openingHours()->delete(); foreach(range(0,6) as $d){ $r->openingHours()->create(['weekday'=>$d,'opens'=>'00:00','closes'=>'00:00']); } $r->update(['takeaway_enabled'=>true,'takeaway_payment'=>'pickup','reservations_enabled'=>true,'confirm_orders'=>false]); echo 'ok';",
);
execFileSync('php', ['artisan', 'cache:clear'], { cwd: api });

const errors = [];
let n = 0;
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
async function until(fn, why, timeout = 15_000) {
  const end = Date.now() + timeout;
  while (Date.now() < end) {
    try {
      if (await fn()) return;
    } catch {
      /* ainda não */
    }
    await wait(300);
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
  await shot?.screenshot({ path: path.join(shots, `encomendas-${String(n).padStart(2, '0')}.png`) }).catch(() => {});
}
const text = (pg) => pg.evaluate(() => document.body.innerText);
const clickText = (pg, re) => pg.evaluate((src) => {
  const r = new RegExp(src);
  const b = [...document.querySelectorAll('button, a')].find((x) => r.test(x.innerText));
  b?.click();
  return !!b;
}, re.source);

const browser = await puppeteer.launch({ executablePath: CHROME, headless: true });
const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';

async function phone() {
  const ctx = await browser.createBrowserContext();
  const p = await ctx.newPage();
  await p.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
  await p.setUserAgent(IPHONE);
  return p;
}

async function takeawayOrder(p) {
  await p.goto(`${SITE}/encomendar`, { waitUntil: 'networkidle0' });
  await until(() => p.evaluate(() => document.body.dataset.ordering === 'on'), 'a página de encomenda não ficou pronta');
  await p.evaluate(() => [...document.querySelectorAll('[data-open]')].find((e) => (e.getAttribute('aria-label') ?? '').startsWith('Bacalhau'))?.click());
  await p.waitForSelector('dialog.sheet[open] form', { timeout: 5000 });
  await p.waitForFunction(() => !document.getAnimations().some((a) => a.playState === 'running' && a.animationName?.startsWith('sheet')), { timeout: 5000 }); // a folha acabou de subir
  await p.click('dialog.sheet[open] button[type=submit]');
  await wait(400);
  await clickText(p, /Ver pedido/);
  await p.waitForSelector('#lev-hora', { timeout: 8000 });
  await p.type('#lev-nome', 'Ana Ensaio');
  await p.type('#lev-tel', '912345678');
  await p.click('[data-send]');
}

// Painel
const pctx = await browser.createBrowserContext();
const panel = await pctx.newPage();
await panel.setViewport({ width: 1280, height: 900 });
await panel.goto(`${PANEL}/login`, { waitUntil: 'networkidle0' });
await panel.waitForSelector('#email', { timeout: 15_000 });
await panel.type('#email', 'demo@qmenu.pt');
await panel.type('#password', 'qmenu-demo');
await panel.click('button[type=submit]');
await panel.waitForFunction(() => !location.pathname.startsWith('/login'), { timeout: 15_000 });

const c = await phone();

await step('O menu mostra "Encomendar para levantar" e "Reservar mesa"; manifesto e ícone existem', async () => {
  shot = c;
  await c.goto(`${SITE}/`, { waitUntil: 'networkidle0' });
  const t = await text(c);
  if (!t.includes('Encomendar para levantar') || !t.includes('Reservar mesa')) throw new Error('faltam os atalhos no menu');
  const m = await c.evaluate(async () => (await fetch('/manifest.webmanifest')).json());
  if (m.display !== 'standalone' || !m.name.includes('Taberna')) throw new Error('manifesto inválido');
  const icon = await c.evaluate(async () => (await fetch('/icon-192.png')).headers.get('content-type'));
  if (icon !== 'image/png') throw new Error(`ícone com tipo ${icon}`);
  if (await c.$('[data-install]')) throw new Error('o convite para instalar apareceu antes da primeira experiência');
});

let orderNumber = '';
await step('Encomenda paga ao levantar: o cliente vê o número e a hora; o painel mostra-a', async () => {
  await takeawayOrder(c);
  await until(async () => /Levantar às \d\d:\d\d/i.test(await text(c)), 'o cliente não vê "Levantar às"');
  orderNumber = tinker("echo App\\Models\\Order::where('kind','takeaway')->latest('id')->value('number');");
  shot = panel;
  await panel.goto(`${PANEL}/encomendas`, { waitUntil: 'networkidle0' });
  await until(async () => (await text(panel)).includes('Ana Ensaio'), 'a encomenda não aparece em Encomendas');
  await panel.goto(`${PANEL}/pedidos/cozinha`, { waitUntil: 'networkidle0' });
  await until(async () => /Levantar \d\d:\d\d/.test(await text(panel)), 'a Cozinha não mostra "Levantar hh:mm"');
});

await step('Depois da primeira encomenda, o iPhone vê como pôr no ecrã principal', async () => {
  shot = c;
  await until(() => c.$('[data-install]'), 'o convite para instalar não apareceu', 8000);
  await c.screenshot({ path: path.join(shots, 'encomendas-convite.png') });
  const t = await text(c);
  if (!t.includes('Adicionar ao ecrã principal')) throw new Error('o convite não explica os passos do iPhone');
  await clickText(c, /^Percebi$/);
  await c.reload({ waitUntil: 'networkidle0' });
  await wait(3500);
  if (await c.$('[data-install]')) throw new Error('o convite voltou depois de fechado');
});

await step('A cozinha marca "Está pronta": o cliente vê "Pronta a levantar"', async () => {
  shot = panel;
  await panel.goto(`${PANEL}/encomendas`, { waitUntil: 'networkidle0' });
  await clickText(panel, /^Começar$/);
  await wait(800);
  await clickText(panel, /^Está pronta$/);
  shot = c;
  await c.click('[data-nav=pedido]');
  await until(async () => (await text(c)).includes('Pronta a levantar'), 'o cliente não vê "Pronta a levantar"', 25_000);
});

await step('Encomenda paga online: só chega à cozinha depois de paga', async () => {
  tinker("App\\Models\\Restaurant::where('slug','taberna')->first()->update(['takeaway_payment'=>'online']); echo 'ok';");
  execFileSync('php', ['artisan', 'cache:clear'], { cwd: api });
  const c2 = await phone();
  shot = c2;
  await takeawayOrder(c2);
  await c2.waitForSelector('[data-pay-order]', { timeout: 8000 });
  if (tinker("echo App\\Models\\Order::where('status','awaiting_payment')->count();") !== '1') throw new Error('a encomenda não ficou por pagar');
  await c2.click('[data-pay-order]');
  await c2.waitForSelector('[data-simulate-ok]', { timeout: 8000 });
  await c2.click('[data-simulate-ok]');
  await until(async () => /Recebido|Levantar às/i.test(await text(c2)), 'depois de pagar o cliente não vê o estado da encomenda');
  if (tinker("echo App\\Models\\Order::where('kind','takeaway')->latest('id')->value('status')->value;") !== 'received') throw new Error('a encomenda paga não foi para a cozinha');
});

let reservationUrl = '';
await step('Reserva: o cliente pede mesa para amanhã e vê "Pedido enviado"', async () => {
  const c3 = await phone();
  shot = c3;
  await c3.goto(`${SITE}/reservar`, { waitUntil: 'networkidle0' });
  await clickText(c3, /^Amanhã$/);
  await c3.waitForSelector('input[name=hora]', { timeout: 8000 });
  await c3.evaluate(() => [...document.querySelectorAll('input[name=hora]')].find((i) => i.value === '20:00')?.click());
  await c3.type('#r-nome', 'Rui Ensaio');
  await c3.type('#r-tel', '913000111');
  await c3.click('[data-reserve]');
  await c3.waitForFunction(() => location.pathname.startsWith('/reserva/'), { timeout: 10_000 });
  reservationUrl = c3.url();
  if (!(await text(c3)).includes('Pedido enviado')) throw new Error('não mostra "Pedido enviado"');
});

await step('O restaurante aceita no painel e o cliente vê "Reserva confirmada"', async () => {
  shot = panel;
  await panel.goto(`${PANEL}/reservas`, { waitUntil: 'networkidle0' });
  await until(async () => (await text(panel)).includes('Rui Ensaio'), 'a reserva não aparece no painel');
  await clickText(panel, /^Aceitar$/);
  await until(async () => (await text(panel)).includes('Marcadas') && !(await text(panel)).includes('Por responder (1)'), 'a reserva não passou a marcada');
  const c4 = await phone();
  shot = c4;
  await c4.goto(reservationUrl, { waitUntil: 'networkidle0' });
  if (!(await text(c4)).includes('Reserva confirmada')) throw new Error('o cliente não vê "Reserva confirmada"');
});

await browser.close();
// Repor a demo como estava.
resetDemo();
console.log(errors.length ? `\n${errors.length} passo(s) falharam.` : '\nTudo certo.');
process.exit(errors.length ? 1 : 0);
