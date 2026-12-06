// Assinatura do cliente na página pública do orçamento (Mecanica;
// views/aprovacao/ver.php). Reaproveita o quadro do checklist da OS
// (os/assinatura) e só deixa enviar "Aprovar" com o quadro assinado.
// "Recusar" não pede assinatura. O servidor confere de novo.

import iniciarQuadro from '../os/assinatura.js';

export const AVISO_SEM_ASSINATURA = 'Assine no quadro para aprovar.';

/** Falta a assinatura para esta decisão? */
export function faltaAssinatura(decisao, valor) {
    return decisao === 'aprovar' && !String(valor || '').startsWith('data:image/png');
}

export default function iniciar(formulario, opcoes = {}) {
    iniciarQuadro(formulario, opcoes);

    const valor = formulario.querySelector('[data-assinatura-valor]');
    const erro = formulario.querySelector('[data-assinatura-erro]');
    const quadro = formulario.querySelector('[data-assinatura-quadro]');
    if (!valor || !erro) {
        return;
    }

    formulario.addEventListener('submit', (evento) => {
        if (!faltaAssinatura(evento.submitter?.value, valor.value)) {
            return;
        }
        evento.preventDefault();
        erro.textContent = AVISO_SEM_ASSINATURA;
        erro.hidden = false;
        quadro?.scrollIntoView?.({ block: 'center' });
    });

    // Assinou: o aviso some.
    quadro?.addEventListener('pointerup', () => {
        erro.hidden = true;
    });
}
