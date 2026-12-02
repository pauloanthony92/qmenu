// "Primeira experiência" no menu deste restaurante: um pedido servido, uma conta paga,
// uma encomenda feita ou uma reserva pedida. Só depois disso se convida a instalar a app.
const KEY = 'qmenu:experienced';

export function markExperienced(): void {
  try {
    if (!localStorage.getItem(KEY)) localStorage.setItem(KEY, String(Date.now()));
  } catch {
    /* navegação privada: sem convite */
  }
  window.dispatchEvent(new CustomEvent('qmenu:experienced'));
}

export function isExperienced(): boolean {
  try {
    return !!localStorage.getItem(KEY);
  } catch {
    return false;
  }
}
