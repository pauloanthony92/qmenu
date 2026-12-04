// Gera as gravações dos avisos por voz com a ElevenLabs, uma vez, para apps/api/public/voz/.
//
// Uso (na pasta C:\QMenu):  node tools/voz/gerar.mjs
// Precisa de ELEVENLABS_API_KEY e ELEVENLABS_VOICE_ID, no ambiente ou em apps/api/.env (nunca no Git).
// Só gera as frases que ainda não existem; para refazer uma, apague o ficheiro .mp3.
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { FRASES } from './frases.mjs';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const OUT = join(ROOT, 'apps', 'api', 'public', 'voz');

function fromEnvFile(name) {
  try {
    const line = readFileSync(join(ROOT, 'apps', 'api', '.env'), 'utf8')
      .split(/\r?\n/)
      .find((l) => l.startsWith(`${name}=`));
    return line?.slice(name.length + 1).trim().replace(/^["']|["']$/g, '') || undefined;
  } catch {
    return undefined;
  }
}

const key = process.env.ELEVENLABS_API_KEY ?? fromEnvFile('ELEVENLABS_API_KEY');
const voice = process.env.ELEVENLABS_VOICE_ID ?? fromEnvFile('ELEVENLABS_VOICE_ID');
if (!key || !voice) {
  console.error('Falta ELEVENLABS_API_KEY ou ELEVENLABS_VOICE_ID (em apps/api/.env).');
  process.exit(1);
}

mkdirSync(OUT, { recursive: true });
let made = 0;
for (const [id, text] of Object.entries(FRASES)) {
  const file = join(OUT, `${id}.mp3`);
  if (existsSync(file)) continue;
  const res = await fetch(`https://api.elevenlabs.io/v1/text-to-speech/${voice}?output_format=mp3_44100_64`, {
    method: 'POST',
    headers: { 'xi-api-key': key, 'Content-Type': 'application/json', Accept: 'audio/mpeg' },
    body: JSON.stringify({
      text,
      model_id: 'eleven_multilingual_v2',
      language_code: 'pt',
      voice_settings: { stability: 0.6, similarity_boost: 0.8, style: 0.1, use_speaker_boost: true },
    }),
  });
  if (!res.ok) {
    console.error(`Falhou "${id}": ${res.status} ${(await res.text()).slice(0, 200)}`);
    process.exit(1);
  }
  writeFileSync(file, Buffer.from(await res.arrayBuffer()));
  made++;
  process.stdout.write(`${id} `);
}

// Lista do que existe: o painel só usa gravações que estejam aqui.
const ids = Object.keys(FRASES).filter((id) => existsSync(join(OUT, `${id}.mp3`)));
writeFileSync(join(OUT, 'index.json'), JSON.stringify({ voice, clips: ids }) + '\n');
console.log(`\n${made} gravações novas, ${ids.length} no total.`);
