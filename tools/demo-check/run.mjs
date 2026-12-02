// Guião automático da demonstração da QMenu.
// Percorre os 13 passos do guião (docs/superpowers/specs/2026-11-30-demo-pronta-design.md) no Chrome,
// com dois "telemóveis" e o painel. Corre contra os servidores locais; começa por `php artisan qmenu:demo`.
//
//   npm start                         (CHROME_PATH=... para outro Chrome)
//   DEMO_PANEL=http://localhost:8000  (endereço do painel, por omissão este)

import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import jsQR from 'jsqr';
import { PNG } from 'pngjs';
import puppeteer from 'puppeteer-core';

const here = path.dirname(fileURLToPath(import.meta.url));
const apiDir = path.resolve(here, '../../apps/api');
const shots = path.join(here, 'capturas');
const CHROME = process.env.CHROME_PATH ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const PANEL = (process.env.DEMO_PANEL ?? 'http://localhost:8000').replace(/\/$/, '');
const LOGIN = { email: 'demo@qmenu.pt', password: 'qmenu-demo' };

const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const results = [];
const pageErrors = [];

// ---------- Ajudas
function check(cond, why) {
  if (!cond) throw new Error(why);
}

async function until(fn, why, timeout = 10_000) {
  const end = Date.now() + timeout;
  let last;
  while (Date.now() < end) {
    try {
      last = await fn();
      if (last) return last;
    } catch {
      /* a página pode estar a navegar */
    }
    await wait(250);
  }
  throw new Error(why);
}

const text = (page) => page.evaluate(() => document.body.textContent.replace(/\s+/g, ' '));

/** Carrega no último botão (ou ligação) visível cujo texto contém `label`. */
/** Carrega no botão (ou ligação) visível cujo texto começa por `label` (ou, não havendo, que o contém). Espera até 8 s que apareça. */
async function click(page, label) {
  await until(
    () =>
      page.evaluate((label) => {
        const els = [...document.querySelectorAll('button, a, [role=menuitem]')].filter((e) => e.offsetParent !== null && !e.disabled);
        const txt = (e) => e.innerText.replace(/\s+/g, ' ').trim();
        const el = els.find((e) => txt(e).startsWith(label)) ?? els.find((e) => txt(e).includes(label));
        el?.click();
        return !!el;
      }, label),
    `não encontrei o botão "${label}"`,
    8_000,
  );
  await wait(300);
}

async function phone(browser) {
  const ctx = await browser.createBrowserContext();
  const p = await ctx.newPage();
  await p.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
  await p.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: 'light' }]);
  p.on('pageerror', (e) => pageErrors.push(`telemóvel: ${e.message}`));
  return p;
}

async function openMenu(page, url) {
  await page.goto(url, { waitUntil: 'load', timeout: 20_000 });
  await until(() => page.evaluate(() => document.body.dataset.ordering === 'on'), 'o menu não ficou pronto para pedir');
  // O pedido de WhatsApp aparece por cima da barra inferior: os clientes da demo dizem "Agora não".
  await wait(1000);
  await page.evaluate(() => document.querySelector('[data-wa-dismiss]')?.click());
}

async function addDish(page, name, { option, extra = 0, note } = {}) {
  const opened = await page.evaluate((name) => {
    const b = [...document.querySelectorAll('[data-open]')].find((e) => (e.getAttribute('aria-label') ?? '').startsWith(name));
    b?.click();
    return !!b;
  }, name);
  check(opened, `não encontrei o prato "${name}" no menu`);
  await page.waitForSelector('dialog.sheet[open] form', { timeout: 5000 });
  await page.waitForFunction(() => !document.getAnimations().some((a) => a.playState === 'running' && a.animationName?.startsWith('sheet')), { timeout: 5000 }); // a folha acabou de subir
  if (option) {
    const picked = await page.evaluate((option) => {
      const l = [...document.querySelectorAll('dialog.sheet[open] label')].find((e) => e.innerText.includes(option));
      l?.querySelector('input')?.click();
      return l?.innerText ?? null;
    }, option);
    check(picked, `não encontrei a opção "${option}"`);
    check(picked.includes('+1,50'), `a opção "${option}" não mostra +1,50 €`);
  }
  for (let i = 0; i < extra; i++) await page.click('dialog.sheet[open] [aria-label="Mais um"]');
  if (note) await page.type('dialog.sheet[open] textarea', note);
  await page.click('dialog.sheet[open] button[type=submit]');
  await wait(400);
}

async function sendOrder(page) {
  await click(page, 'Ver pedido');
  await click(page, 'Enviar');
}

const orderStatus = (page) => page.evaluate(() => document.querySelector('#estado-titulo')?.textContent?.trim() ?? '');

async function waitStatus(page, status, why) {
  await until(async () => (await orderStatus(page)).includes(status), `${why} (o telemóvel mostra "${await orderStatus(page)}")`, 12_000);
}

/** Lê o QR de uma imagem do ecrã. */
async function readQr(page, selector) {
  const el = await page.$(selector);
  check(el, `não encontrei ${selector}`);
  const png = PNG.sync.read(Buffer.from(await el.screenshot({ type: 'png' })));
  return jsQR(new Uint8ClampedArray(png.data), png.width, png.height)?.data ?? null;
}

// ---------- Preparar
fs.mkdirSync(shots, { recursive: true });
for (const f of fs.readdirSync(shots)) fs.unlinkSync(path.join(shots, f));

// Em local (SQLite) a base de dados pode estar ocupada pela fila por uns segundos: tenta até 3 vezes.
let out;
for (let attempt = 1; !out; attempt++) {
  try {
    out = execFileSync('php', ['artisan', 'qmenu:demo'], { cwd: apiDir, encoding: 'utf8' });
  } catch (e) {
    const msg = (e.stdout ?? '') + (e.stderr ?? e.message);
    if (attempt < 3 && /database is locked/.test(msg)) {
      await new Promise((r) => setTimeout(r, 3000));
      continue;
    }
    console.error('✗ php artisan qmenu:demo falhou:\n' + msg);
    process.exit(1);
  }
}
const line = (label) => out.match(new RegExp(`^${label}: (\\S+)`, 'm'))?.[1];
const urls = { mesa7: line('Mesa 7'), aurora: line('Aurora') };
if (!urls.mesa7 || !urls.aurora) {
  console.error('✗ qmenu:demo não imprimiu os endereços esperados:\n' + out);
  process.exit(1);
}
console.log('Demonstração reposta. A percorrer o guião…\n');

const browser = await puppeteer.launch({ executablePath: CHROME, headless: true, args: ['--no-first-run'] });
const panelCtx = await browser.createBrowserContext();
const panel = await panelCtx.newPage();
await panel.setViewport({ width: 1280, height: 900 });
await panel.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: 'light' }]);
panel.on('pageerror', (e) => pageErrors.push(`painel: ${e.message}`));
const a = await phone(browser); // 1.º cliente
const b = await phone(browser); // 2.º cliente

let shotPage = panel;
async function step(n, title, fn) {
  const name = `${String(n).padStart(2, '0')}-${title.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')}`;
  try {
    await fn();
    results.push({ n, title, ok: true });
    console.log(`✓ Passo ${n}: ${title}`);
  } catch (e) {
    results.push({ n, title, ok: false, why: e.message });
    console.log(`✗ Passo ${n}: ${title} — ${e.message}`);
  }
  await shotPage.screenshot({ path: path.join(shots, `${name}.png`) }).catch(() => {});
}

const tableLabel = (label) => panel.evaluate((label) => [...document.querySelectorAll('[aria-label^="Mesa "]')].map((e) => e.getAttribute('aria-label')).find((l) => l.startsWith(`Mesa ${label},`)) ?? '', label);

// ---------- Guião
await step(1, 'Restaurante entra no painel', async () => {
  shotPage = panel;
  await panel.goto(`${PANEL}/login`, { waitUntil: 'load' });
  await panel.waitForSelector('#email', { timeout: 10_000 });
  await panel.type('#email', LOGIN.email);
  await panel.type('#password', LOGIN.password);
  await panel.click('button[type=submit]');
  await until(() => panel.url().includes('/pedidos/sala'), 'depois de entrar não abriu a Sala');
  await until(() => tableLabel('3'), 'a Sala não mostra as mesas');
  check((await tableLabel('3')).includes('Em curso'), `mesa 3: "${await tableLabel('3')}"`);
  check((await tableLabel('5')).includes('Pronto a servir'), `mesa 5: "${await tableLabel('5')}"`);
  check((await tableLabel('9')).includes('Servida'), `mesa 9: "${await tableLabel('9')}"`);
  check((await tableLabel('7')).includes('Livre'), `mesa 7: "${await tableLabel('7')}"`);
});

await step(2, 'Cliente lê o QR da mesa 7 e troca de idioma', async () => {
  shotPage = a;
  await openMenu(a, urls.mesa7);
  check((await text(a)).includes('Mesa 7'), 'o menu não diz "Mesa 7"');
  check(await a.$('[data-social] a[data-google]'), 'não aparece "Avalie-nos no Google" no rodapé');
  // Ao ler o QR, o restaurante pede o WhatsApp (opcional): o cliente da demo diz "Agora não".
  check(await a.evaluate(() => localStorage.getItem(Object.keys(localStorage).find((k) => k.startsWith('qmenu:wa:')) ?? '')) === 'dismissed', 'o pedido de WhatsApp não apareceu (ou não foi recusado)');
  await click(a, 'English');
  await until(() => a.evaluate(() => document.documentElement.lang === 'en'), 'não mudou para inglês');
  await until(() => a.evaluate(() => document.body.dataset.ordering === 'on'), 'em inglês deixou de se poder pedir (perdeu a mesa?)');
  check((await text(a)).includes('Table 7'), 'em inglês não diz "Table 7"');
  await click(a, 'Português');
  await until(() => a.evaluate(() => document.documentElement.lang.startsWith('pt')), 'não voltou a português');
  await until(() => a.evaluate(() => document.body.dataset.ordering === 'on'), 'em português deixou de se poder pedir');
  check((await text(a)).includes('Mesa 7'), 'de volta a PT não diz "Mesa 7"');
});

// A Cozinha fica aberta antes do pedido: o talão tem de chegar sem recarregar.
await panel.goto(`${PANEL}/pedidos/cozinha`, { waitUntil: 'load' });
await wait(1500);

await step(3, 'Cliente pede polvo com legumes e um bacalhau', async () => {
  shotPage = a;
  await addDish(a, 'Polvo à lagareiro', { option: 'Legumes salteados', extra: 1, note: 'sem alho' });
  await addDish(a, 'Bacalhau à Brás');
  await sendOrder(a);
  // Sala → Balcão → Cozinha: o pedido espera pelo balcão.
  await waitStatus(a, 'À espera de confirmação', 'o pedido não ficou "À espera de confirmação"');
  const counter = await panel.browserContext().newPage();
  await counter.setViewport({ width: 1280, height: 900 });
  await counter.goto(`${PANEL}/pedidos/balcao`, { waitUntil: 'load' });
  await until(() => counter.evaluate(() => document.body.innerText.includes('Mesa 7')), 'o pedido da mesa 7 não apareceu no Balcão');
  await counter.evaluate(() => [...document.querySelectorAll('button')].find((b) => b.innerText.trim() === 'Aceitar')?.click());
  await waitStatus(a, 'Recebido', 'depois de aceite no balcão o pedido não ficou "Recebido"');
  await counter.close();
});

const kitchenTicket = (who) => `article[aria-label^="${who},"]`;
await step(4, 'Cozinha recebe o talão, começa e marca pronto', async () => {
  shotPage = panel;
  await until(() => panel.$(kitchenTicket('Mesa 7')), 'o talão da mesa 7 não chegou à Cozinha sem recarregar');
  const ticket = await panel.$eval(kitchenTicket('Mesa 7'), (e) => e.innerText);
  check(/2\s*[×x]\s*Polvo/.test(ticket) || ticket.includes('Polvo'), 'o talão não tem o polvo');
  check(ticket.toLowerCase().includes('sem alho'), 'o talão não mostra a nota "sem alho"');
  await panel.evaluate((sel) => [...document.querySelector(sel).querySelectorAll('button')].find((x) => x.innerText.includes('Começar'))?.click(), kitchenTicket('Mesa 7'));
  await waitStatus(a, 'Em preparação', 'o telemóvel não passou a "Em preparação" sozinho');
  await until(() => panel.evaluate((sel) => [...document.querySelector(sel).querySelectorAll('button')].some((x) => x.innerText.includes('Pronto')), kitchenTicket('Mesa 7')), 'o botão "Pronto" não apareceu');
  await panel.evaluate((sel) => [...document.querySelector(sel).querySelectorAll('button')].find((x) => x.innerText.includes('Pronto'))?.click(), kitchenTicket('Mesa 7'));
  await waitStatus(a, 'A caminho', 'o telemóvel não passou a "A caminho" sozinho');
});

await step(5, 'Sala marca como servido', async () => {
  shotPage = panel;
  await panel.goto(`${PANEL}/pedidos/sala`, { waitUntil: 'load' });
  const served = await until(
    () =>
      panel.evaluate(() => {
        const row = [...document.querySelectorAll('[aria-labelledby="h-pr"] div')].find((d) => d.innerText.startsWith('Mesa 7'));
        const btn = row && [...row.querySelectorAll('button')].find((x) => x.innerText.includes('Servido'));
        btn?.click();
        return !!btn;
      }),
    'a mesa 7 não aparece em "Pronto a servir" na Sala',
  );
  check(served, 'não consegui carregar em "Servido"');
  shotPage = a;
  await waitStatus(a, 'Servido', 'o telemóvel não mostra "Servido"');
});

await step(6, 'Cliente paga metade com MB WAY e NIF', async () => {
  shotPage = a;
  await click(a, 'Pedir a conta');
  await a.waitForSelector('#conta-titulo', { timeout: 10_000 });
  await wait(600);
  await click(a, 'Partes iguais');
  await click(a, '10%');
  await a.evaluate(() => [...document.querySelectorAll('input[name=metodo]')].find((x) => x.value === 'mbway')?.click());
  await a.type('#nif', '503504564');
  await click(a, 'Pagar');
  await click(a, 'simular confirmação');
  const receipt = await until(async () => {
    const t = await text(a);
    return t.includes('ATCUD') && t.includes('Ainda faltam') ? t : null;
  }, 'não apareceu o recibo com ATCUD e "Ainda faltam … da mesa"', 15_000);
  check(receipt.includes('503504564'), 'o recibo não mostra o NIF');
  check(/FR|Fatura|N\.º|nº/i.test(receipt), 'o recibo não mostra o número da fatura');
  check(/demo|sem validade fiscal/i.test(receipt), 'o recibo não indica que é uma demonstração');
});

await step(7, 'Segundo cliente paga o resto com cartão', async () => {
  shotPage = b;
  await openMenu(b, urls.mesa7);
  // Quem ainda não pediu neste telemóvel abre a conta da mesa pelo menu inferior.
  await b.waitForSelector('[data-nav="conta"]:not([disabled])', { timeout: 10_000 });
  await b.click('[data-nav="conta"]');
  await b.waitForSelector('#conta-titulo', { timeout: 10_000 });
  await wait(600);
  await b.evaluate(() => [...document.querySelectorAll('input[name=metodo]')].find((x) => x.value === 'card')?.click());
  await wait(200);
  await click(b, 'Pagar');
  await click(b, 'simular confirmação');
  await until(async () => (await text(b)).includes('A conta desta mesa está paga'), 'não apareceu "A conta desta mesa está paga"', 15_000);
  check(await b.$('[data-review] a[href*="google.com/maps"]'), 'depois de pagar não pede a avaliação no Google');
  await panel.goto(`${PANEL}/pedidos/sala`, { waitUntil: 'load' });
  await until(async () => (await tableLabel('7')).includes('Livre'), `a mesa 7 não ficou livre na Sala ("${await tableLabel('7')}")`);
});

await step(8, 'Cliente volta a ler o QR: visita nova', async () => {
  shotPage = a;
  await openMenu(a, urls.mesa7);
  await wait(800);
  const t = await text(a);
  check(!(await a.$('#estado-titulo')), 'ainda mostra o estado do pedido antigo');
  check(!t.includes('Pedir a conta') && !t.includes('A conta da mesa'), 'ainda mostra a conta antiga');
  const stored = await a.evaluate(() => Object.keys(localStorage).filter((k) => k.endsWith(':orders')).map((k) => JSON.parse(localStorage.getItem(k) ?? '[]').length));
  check(stored.every((n) => n === 0), 'o telemóvel ainda guarda pedidos da visita anterior');
});

await step(9, 'Restaurante muda o menu e o site atualiza logo', async () => {
  shotPage = panel;
  await panel.goto(`${PANEL}/menu`, { waitUntil: 'load' });
  await wait(1000);
  const toggle = (name) =>
    panel.evaluate((name) => {
      const sw = [...document.querySelectorAll('input[role=switch]')].find((i) => i.closest('label')?.innerText.includes(`${name} esgotado`));
      sw?.click();
      return sw ? !sw.checked : null; // estado antes do clique
    }, name);
  check((await toggle('Arroz de pato')) === true, 'o arroz de pato não estava esgotado');
  await wait(1200);
  check((await toggle('Bacalhau à Brás')) === false, 'o bacalhau já estava esgotado');
  await wait(1200);
  await panel.evaluate(() => [...document.querySelectorAll('button')].find((b) => b.innerText.includes('Polvo à lagareiro'))?.click());
  await wait(500);
  await panel.evaluate(() => {
    const i = document.querySelector('#f-preco');
    i.value = '19,50';
    i.dispatchEvent(new Event('input'));
  });
  await click(panel, 'Guardar alterações');
  await until(async () => (await text(panel)).includes('19,50'), 'o painel não guardou o preço novo');

  shotPage = a;
  const dishLabel = (name) => a.evaluate((name) => [...document.querySelectorAll('[data-open]')].map((e) => e.getAttribute('aria-label')).find((l) => l?.startsWith(name)) ?? '', name);
  await until(
    async () => {
      await a.goto(urls.mesa7, { waitUntil: 'load' });
      const [polvo, bac, arroz] = [await dishLabel('Polvo'), await dishLabel('Bacalhau'), await dishLabel('Arroz de pato')];
      return polvo.includes('19,50') && bac.includes('Esgotado') && arroz && !arroz.includes('Esgotado');
    },
    'o site público não mostra as mudanças (preço 19,50 €, bacalhau esgotado, arroz de pato disponível)',
    15_000,
  );
});

await step(10, 'Mesas e QR: cartões para imprimir', async () => {
  shotPage = panel;
  await panel.goto(`${PANEL}/mesas/imprimir`, { waitUntil: 'load' });
  await wait(1200);
  const cards = await panel.$$eval('article.card', (c) => c.length);
  check(cards === 12, `a folha tem ${cards} cartões em vez de 12`);
  const url = await readQr(panel, 'img[alt="QR da mesa 7"]');
  check(url, 'não consegui ler o QR da mesa 7');
  shotPage = b;
  await openMenu(b, url);
  check((await text(b)).includes('Mesa 7'), `o QR lido (${url}) não abre a mesa 7`);
});

await step(11, 'Pagamentos e faturação em modo de demonstração', async () => {
  shotPage = panel;
  await panel.goto(`${PANEL}/pagamentos`, { waitUntil: 'load' });
  await until(async () => (await text(panel)).includes('Modo de demonstração'), 'a página não indica o modo de demonstração');
});

await step(12, 'Restaurante troca para a Pastelaria Aurora', async () => {
  shotPage = panel;
  await panel.goto(`${PANEL}/pedidos/sala`, { waitUntil: 'load' });
  await wait(800);
  await panel.click('[aria-label="Trocar de restaurante"]');
  await until(() => panel.$('[role=menuitem]'), 'a lista de restaurantes não abriu');
  await click(panel, 'Pastelaria Aurora');
  await until(async () => (await text(panel)).includes('Pastelaria Aurora') && panel.url().includes('/pedidos/sala'), 'o painel não mudou para a Aurora');
  await panel.goto(`${PANEL}/pedidos/cozinha`, { waitUntil: 'load' });
  await until(() => panel.$('article[aria-label^="Nº "]'), 'a Cozinha da Aurora não mostra o pedido ao balcão da reposição');
});

await step(13, 'Cliente pede um galão na Aurora', async () => {
  shotPage = b;
  await openMenu(b, urls.aurora);
  await addDish(b, 'Galão');
  await sendOrder(b);
  const number = await until(() => b.evaluate(() => document.querySelector('.display.tnum')?.textContent?.trim()), 'o número do pedido não aparece em destaque');
  shotPage = panel;
  await until(() => panel.$(kitchenTicket(`Nº ${number}`)), `o pedido Nº ${number} não apareceu na Cozinha da Aurora`);
});

await browser.close();

// ---------- Resumo
const failed = results.filter((r) => !r.ok);
console.log(`\n${results.length - failed.length}/${results.length} passos OK. Capturas em ${path.relative(process.cwd(), shots) || shots}`);
if (pageErrors.length) console.log(`Erros de JavaScript nas páginas:\n- ${[...new Set(pageErrors)].join('\n- ')}`);
process.exit(failed.length || pageErrors.length ? 1 : 0);
