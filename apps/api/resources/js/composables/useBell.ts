import { ref } from 'vue';

/**
 * Sinos do painel, gerados no browser (sem ficheiros de som).
 * Os browsers só deixam tocar depois de um toque/tecla: o primeiro toque em qualquer sítio desbloqueia.
 */
export type BellKind = 'order' | 'waiter' | 'ready' | 'paid' | 'test';

const KEY = 'qmenu:som';
const read = () => {
    try {
        return localStorage.getItem(KEY) !== 'off';
    } catch {
        return true;
    }
};

export const bellOn = ref(read());
let ctx: AudioContext | null = null;

function context(): AudioContext | null {
    if (typeof window === 'undefined' || !('AudioContext' in window)) return null;
    ctx ??= new AudioContext();
    return ctx;
}

/** Desbloqueia o som no primeiro gesto do utilizador (chamar uma vez ao montar o painel). */
export function unlockBellOnFirstGesture() {
    const unlock = () => {
        context()?.resume().catch(() => {});
        window.removeEventListener('pointerdown', unlock, true);
        window.removeEventListener('keydown', unlock, true);
    };
    window.addEventListener('pointerdown', unlock, true);
    window.addEventListener('keydown', unlock, true);
}

export function setBell(on: boolean) {
    bellOn.value = on;
    try {
        localStorage.setItem(KEY, on ? 'on' : 'off');
    } catch {}
    if (on) {
        context()?.resume().catch(() => {});
        playBell('test');
    }
}

/** Uma badalada de sino: fundamental + parciais inarmónicas, com decaimento longo. */
function strike(ac: AudioContext, at: number, freq: number, volume = 0.22) {
    const out = ac.createGain();
    out.gain.setValueAtTime(0.0001, at);
    out.gain.exponentialRampToValueAtTime(volume, at + 0.008);
    out.gain.exponentialRampToValueAtTime(0.0001, at + 1.6);
    out.connect(ac.destination);
    for (const [ratio, level] of [
        [1, 1],
        [2.76, 0.45],
        [5.4, 0.22],
        [8.93, 0.1],
    ] as const) {
        const osc = ac.createOscillator();
        const g = ac.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(freq * ratio, at);
        g.gain.setValueAtTime(level, at);
        g.gain.exponentialRampToValueAtTime(0.0001, at + 1.6 / ratio ** 0.5);
        osc.connect(g).connect(out);
        osc.start(at);
        osc.stop(at + 1.7);
    }
}

const PATTERNS: Record<BellKind, [delay: number, freq: number][]> = {
    order: [[0, 988], [0.22, 784]], // "ding-dong": pedido novo
    waiter: [[0, 1175], [0.18, 1175], [0.36, 1175]], // três toques: chamam o empregado
    ready: [[0, 1319]], // um toque agudo: pronto a servir
    paid: [[0, 784], [0.12, 1047]], // a subir: pagamento recebido
    test: [[0, 988]],
};

export function playBell(kind: BellKind) {
    if (!bellOn.value) return;
    const ac = context();
    if (!ac || ac.state !== 'running') return;
    const now = ac.currentTime + 0.02;
    for (const [delay, freq] of PATTERNS[kind]) strike(ac, now + delay, freq);
    if (kind === 'waiter') navigator.vibrate?.([200, 100, 200]);
}
