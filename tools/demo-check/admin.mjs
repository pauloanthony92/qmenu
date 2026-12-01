// Ensaio da área do super admin: segundo fator, resumo, pesquisa, suspender/reativar e bloquear/desbloquear.
//   node admin.mjs   (servidores locais ligados; corre depois de `node registo.mjs`, que cria o restaurante de ensaio)
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { authenticator } from 'otplib';
import puppeteer from 'puppeteer-core';

const here = path.dirname(fileURLToPath(import.meta.url));
const apiDir = path.resolve(here, '../../apps/api');
const shots = path.join(here, 'capturas');
fs.mkdirSync(shots, { recursive: true });
const CHROME = process.env.CHROME_PATH ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const PANEL = (process.env.DEMO_PANEL ?? 'http://localhost:8000').replace(/\/$/, '');
const EMAIL = 'admin-ensaio@qmenu.pt';
const PASSWORD = 'admin-ensaio-1';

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
const text = () => p.evaluate(() => document.body.innerText);
const clickText = (label) =>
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
  await p.screenshot({ path: path.join(shots, `admin-${String(n).padStart(2, '0')}.png`) }).catch(() => {});
}

// Só no ambiente local: este ensaio cria uma conta de super admin com palavra-passe conhecida.
const env = execFileSync('php', ['artisan', 'tinker', '--execute', 'echo app()->environment();'], { cwd: apiDir, encoding: 'utf8' }).trim().split('\n').pop();
if (env !== 'local') {
  console.error(`✗ Recusado: o ensaio do admin só corre com APP_ENV=local (está "${env}").`);
  process.exit(1);
}

// Conta de ensaio: super admin com o segundo fator por configurar (todas as vezes, para ensaiar o primeiro acesso).
const php = `
$u = App\\Models\\User::firstOrNew(['email' => '${EMAIL}']);
$u->forceFill(['name' => 'Admin de ensaio', 'password' => Illuminate\\Support\\Facades\\Hash::make('${PASSWORD}'), 'email_verified_at' => now(),
  'two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'blocked_at' => null])->save();
$r = App\\Models\\Restaurant::where('slug', 'like', 'cafe-ensaio-%')->latest('id')->first();
echo $r ? $r->slug : '';`;
let target;
try {
  target = execFileSync('php', ['artisan', 'tinker', '--execute', php], { cwd: apiDir, encoding: 'utf8' }).trim().split('\n').pop();
  execFileSync('php', ['artisan', 'qmenu:admin', EMAIL], { cwd: apiDir });
} catch (e) {
  console.error('✗ Não foi possível preparar a conta de ensaio:', e.message);
  process.exit(1);
}
if (!target) {
  console.error('✗ Não há restaurante de ensaio. Corra primeiro: node registo.mjs');
  process.exit(1);
}

const browser = await puppeteer.launch({ executablePath: CHROME, headless: true });
const p = await (await browser.createBrowserContext()).newPage();
await p.setViewport({ width: 1280, height: 900 });
await p.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: 'light' }]);
p.on('pageerror', (e) => errors.push(`JS: ${e.message}`));

await step('Entrar na área de admin', async () => {
  await p.goto(`${PANEL}/login`, { waitUntil: 'load' });
  await p.waitForSelector('#email');
  await p.type('#email', EMAIL);
  await p.type('#password', PASSWORD);
  await p.click('button[type=submit]');
  await until(() => !p.url().includes('/login'), 'não entrou');
  await p.goto(`${PANEL}/admin`, { waitUntil: 'load' });
  // Com o código do telemóvel ligado (QMENU_ADMIN_2FA=true), configura-o; desligado, entra direto.
  if (p.url().includes('/admin/2fa/configurar')) {
    const secret = await until(() => p.$eval('code', (c) => c.textContent.trim()), 'não mostrou a chave');
    await p.type('#code', authenticator.generate(secret));
    await clickText('Confirmar');
  }
  await until(async () => (await text()).includes('Por estado da mensalidade'), 'não abriu o resumo do admin');
});

await step('Resumo com contagens e receita', async () => {
  const t = await text();
  if (!t.includes('Receita mensal') || !t.includes('Por estado da mensalidade')) throw new Error('o resumo está incompleto');
});

await step('Encontrar o restaurante de ensaio pela pesquisa', async () => {
  await p.goto(`${PANEL}/admin/restaurantes?q=${target}`, { waitUntil: 'load' });
  await until(async () => (await text()).includes(target), `não encontrou ${target}`);
  await clickText('Café Ensaio');
  await until(() => /\/admin\/restaurantes\/\d+$/.test(p.url()), 'não abriu a ficha');
});

await step('Suspender com motivo: o site deixa de aceitar pedidos', async () => {
  await clickText('Suspender');
  await p.type('textarea', 'Ensaio automático');
  await clickText('Confirmar');
  await until(async () => (await text()).includes('Suspenso pela QMenu'), 'a ficha não mostra a suspensão');
  const site = await (await browser.createBrowserContext()).newPage();
  await site.goto(`http://${target}.localhost:4321/`, { waitUntil: 'load' });
  const ok = await until(() => site.evaluate(() => document.body.innerText.includes('Os pedidos estão fechados neste momento')), 'o site não diz que os pedidos estão fechados', 8000);
  await site.close();
  if (!ok) throw new Error('site');
});

await step('Reativar', async () => {
  await clickText('Reativar');
  await clickText('Confirmar');
  await until(async () => !(await text()).includes('Suspenso pela QMenu:'), 'não reativou');
});

await step('Bloquear e desbloquear o dono', async () => {
  await clickText('Bloquear acesso');
  await p.type('textarea', 'Ensaio automático');
  await clickText('Confirmar');
  await until(async () => (await text()).includes('Bloqueado'), 'não bloqueou');
  await clickText('Desbloquear');
  await clickText('Confirmar');
  await until(async () => !(await text()).includes('Bloqueado'), 'não desbloqueou');
});

await step('Registo de ações', async () => {
  await p.goto(`${PANEL}/admin/registo`, { waitUntil: 'load' });
  await until(async () => {
    const t = await text();
    return t.includes('suspendeu') && t.includes('reativou') && t.includes('bloqueou') && t.includes('Ensaio automático');
  }, 'o registo não mostra as ações');
});

await browser.close();
// A conta de ensaio deixa de ser super admin no fim.
execFileSync('php', ['artisan', 'qmenu:admin', EMAIL, '--remover'], { cwd: apiDir });
console.log(errors.length ? `\nFalhas: ${errors.join('; ')}` : '\nAdmin: todos os passos OK.');
process.exit(errors.length ? 1 : 0);
