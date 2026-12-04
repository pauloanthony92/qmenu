import { ref } from 'vue';

/**
 * Avisos por voz no painel: o tablet diz em voz alta o que chegou ("Mesa sete. Está a chamar.").
 * Toca gravações feitas uma vez com uma voz natural (public/voz, geradas por tools/voz/gerar.mjs);
 * o que não tem gravação (pratos, nomes, mesas que não são números) é dito pela voz do aparelho.
 * Liga-se e desliga-se em cada ecrã (fica guardado neste browser).
 */
const KEY = 'qmenu:voz';
const read = () => {
    try {
        return localStorage.getItem(KEY) === 'on';
    } catch {
        return false;
    }
};

const ttsSupported = typeof window !== 'undefined' && 'speechSynthesis' in window;
export const voiceSupported = typeof window !== 'undefined' && (ttsSupported || 'Audio' in window);
export const voiceOn = ref(voiceSupported && read());

/** Uma parte do aviso: uma gravação (com o texto de reserva) ou só texto. */
export type Part = { clip?: string; text: string };

// ---- Gravações -------------------------------------------------------------------------------

let clips: Set<string> | null = null;
let loading: Promise<Set<string>> | null = null;
function loadClips(): Promise<Set<string>> {
    if (clips) return Promise.resolve(clips);
    loading ??= fetch('/voz/index.json', { cache: 'no-cache' })
        .then((r) => (r.ok ? r.json() : { clips: [] }))
        .then((d: { clips?: string[] }) => (clips = new Set(d.clips ?? [])))
        .catch(() => (clips = new Set()));
    return loading;
}

// Um só leitor de áudio, desbloqueado no primeiro toque (os browsers não deixam tocar antes).
let player: HTMLAudioElement | null = null;
const audio = () => (player ??= new Audio());

function playClip(id: string): Promise<void> {
    return new Promise((resolve) => {
        const a = audio();
        a.src = `/voz/${id}.mp3`;
        a.onended = a.onerror = () => resolve();
        a.play().catch(() => resolve());
    });
}

// ---- Voz do aparelho (reserva) -----------------------------------------------------------------

let voice: SpeechSynthesisVoice | null = null;
function pickVoice() {
    if (!ttsSupported) return;
    const all = speechSynthesis.getVoices();
    voice = all.find((v) => v.lang.toLowerCase() === 'pt-pt') ?? all.find((v) => v.lang.toLowerCase().startsWith('pt')) ?? null;
}
if (ttsSupported) {
    pickVoice();
    speechSynthesis.addEventListener?.('voiceschanged', pickVoice);
}

function speak(text: string): Promise<void> {
    if (!ttsSupported || !text) return Promise.resolve();
    return new Promise((resolve) => {
        const u = new SpeechSynthesisUtterance(text);
        u.lang = voice?.lang ?? 'pt-PT';
        if (voice) u.voice = voice;
        u.onend = u.onerror = () => resolve();
        speechSynthesis.speak(u);
        setTimeout(resolve, 8000); // alguns browsers não avisam o fim
    });
}

// ---- Fila de avisos ----------------------------------------------------------------------------

let chain = Promise.resolve();
let waiting = 0;

/**
 * Diz o aviso depois do sino (delay em ms). Se se acumularem 3 ou mais avisos à espera,
 * os mais antigos são saltados, para a voz não ficar minutos atrasada.
 */
export function announce(parts: Part[], delay = 900) {
    if (!voiceOn.value || !voiceSupported || !parts.length) return;
    const ticket = ++waiting;
    chain = chain.then(async () => {
        await new Promise((r) => setTimeout(r, delay));
        if (waiting - ticket >= 2 || !voiceOn.value) return; // ficou para trás: salta
        const have = await loadClips();
        for (const p of parts) {
            if (p.clip && have.has(p.clip)) await playClip(p.clip);
            else await speak(p.text);
        }
    });
}

export function unlockVoiceOnFirstGesture() {
    if (!voiceSupported) return;
    const unlock = () => {
        audio().play().catch(() => {});
        audio().pause();
        if (ttsSupported) speechSynthesis.speak(new SpeechSynthesisUtterance(''));
        void loadClips();
        window.removeEventListener('pointerdown', unlock, true);
        window.removeEventListener('keydown', unlock, true);
    };
    window.addEventListener('pointerdown', unlock, true);
    window.addEventListener('keydown', unlock, true);
}

export function setVoice(on: boolean) {
    voiceOn.value = on;
    try {
        localStorage.setItem(KEY, on ? 'on' : 'off');
    } catch {}
    if (on) announce([{ clip: 'voz-ligada', text: 'Avisos por voz ligados.' }, { clip: 'bom-servico', text: 'Bom serviço!' }], 0);
    else {
        player?.pause();
        if (ttsSupported) speechSynthesis.cancel();
    }
}

// ---- Frases ------------------------------------------------------------------------------------

type Item = { name: string | Record<string, string>; quantity: number };
const label = (n: Item['name']) => (typeof n === 'string' ? n : (n.pt ?? Object.values(n)[0] ?? ''));

/** "2 Bacalhau à Brás, 1 Polvo à lagareiro e mais 3 pratos" (no máximo 3 linhas ditas). */
export function itemsPhrase(items: Item[] | undefined): string {
    if (!items?.length) return '';
    const said = items.slice(0, 3).map((i) => `${i.quantity} ${label(i.name)}`);
    const rest = items.slice(3).reduce((n, i) => n + i.quantity, 0);
    if (rest) said.push(`mais ${rest} ${rest === 1 ? 'prato' : 'pratos'}`);
    return said.length > 1 ? `${said.slice(0, -1).join(', ')} e ${said.at(-1)}` : said[0];
}

/** "Mesa sete." gravada (mesas de 1 a 99); outras mesas pela voz do aparelho. */
export function tablePart(table: string | null | undefined): Part {
    if (!table) return { clip: 'balcao', text: 'Balcão.' };
    const n = /^\d{1,2}$/.test(table.trim()) ? Number(table) : 0;
    return n >= 1 && n <= 99 ? { clip: `mesa-${n}`, text: `Mesa ${n}.` } : { text: `Mesa ${table}.` };
}

/** "Para quatro pessoas." gravada até 20; acima disso, pela voz do aparelho. */
export function peoplePart(n: number): Part {
    return { clip: n >= 1 && n <= 20 ? `pessoas-${n}` : undefined, text: `Para ${n} ${n === 1 ? 'pessoa' : 'pessoas'}.` };
}

// ---- Chamadas sem resposta: lembra uma vez, 2 minutos depois ---------------------------------

const calls = new Map<string, ReturnType<typeof setTimeout>>();
export function remindCall(id: string | number, table: string) {
    const key = String(id);
    clearTimeout(calls.get(key));
    calls.set(
        key,
        setTimeout(() => {
            calls.delete(key);
            announce([tablePart(table), { clip: 'continua-a-espera', text: 'Continua à espera.' }], 0);
        }, 120_000),
    );
}
export function callAnswered(id: string | number) {
    clearTimeout(calls.get(String(id)));
    calls.delete(String(id));
}

type Who = { table?: string | null; kind?: string; pickup_name?: string | null; pickup?: { name?: string | null } | null };

/** Quem fez o pedido: "Mesa sete.", "Encomenda de Ana." ou "Balcão." */
export function whoPart(p: Who): Part {
    if (p.kind === 'takeaway') {
        const name = p.pickup_name ?? p.pickup?.name;
        return { text: name ? `Encomenda de ${name}.` : 'Encomenda para levantar.' };
    }
    return tablePart(p.table);
}
