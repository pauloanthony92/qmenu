import { ref } from 'vue';

/**
 * Avisos por voz no painel: o tablet diz em voz alta o que chegou ("Mesa 7 está a chamar.").
 * Usa as vozes do próprio aparelho (Web Speech API): grátis, sem internet extra, em português.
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

export const voiceSupported = typeof window !== 'undefined' && 'speechSynthesis' in window;
export const voiceOn = ref(voiceSupported && read());

let voice: SpeechSynthesisVoice | null = null;
function pickVoice() {
    if (!voiceSupported) return;
    const all = speechSynthesis.getVoices();
    // Português de Portugal primeiro; depois qualquer português.
    voice = all.find((v) => v.lang.toLowerCase() === 'pt-pt') ?? all.find((v) => v.lang.toLowerCase().startsWith('pt')) ?? null;
}
if (voiceSupported) {
    pickVoice();
    speechSynthesis.addEventListener?.('voiceschanged', pickVoice);
}

/** Os browsers só deixam falar depois de um toque: o primeiro toque desbloqueia (frase vazia). */
export function unlockVoiceOnFirstGesture() {
    if (!voiceSupported) return;
    const unlock = () => {
        speechSynthesis.speak(new SpeechSynthesisUtterance(''));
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
    if (on) say('Avisos por voz ligados.', 0);
    else if (voiceSupported) speechSynthesis.cancel();
}

/**
 * Diz a frase depois do sino (delay em ms). Se se acumularem muitos avisos, a fila é limpa
 * e fica só o mais recente, para a voz não ficar minutos atrasada.
 */
let waiting = 0;
export function say(text: string, delay = 900) {
    if (!voiceOn.value || !voiceSupported || !text) return;
    waiting++;
    setTimeout(() => {
        waiting--;
        if (waiting >= 3) speechSynthesis.cancel();
        const u = new SpeechSynthesisUtterance(text);
        u.lang = voice?.lang ?? 'pt-PT';
        if (voice) u.voice = voice;
        u.rate = 1;
        u.volume = 1;
        speechSynthesis.speak(u);
    }, delay);
}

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

/** Quem fez o pedido: "Mesa 7", "Encomenda da Ana" ou "Balcão". */
export function whoPhrase(p: { table?: string | null; kind?: string; pickup_name?: string | null; pickup?: { name?: string | null } | null }): string {
    if (p.kind === 'takeaway') {
        const name = p.pickup_name ?? p.pickup?.name;
        return name ? `Encomenda de ${name}` : 'Encomenda para levantar';
    }
    return p.table ? `Mesa ${p.table}` : 'Balcão';
}
