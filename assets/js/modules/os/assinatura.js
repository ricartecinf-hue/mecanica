// Assinatura do cliente no checklist da OS (Mecanica, etapa 5;
// views/os/partes/checklist.php).
//
// O cliente assina com o dedo ou o mouse no <canvas data-assinatura-quadro>.
// A cada traço o PNG vai para o oculto [data-assinatura-valor], que segue no
// POST do checklist (os/tela). Sem traço, o oculto fica vazio e a assinatura
// gravada continua. "Assinar de novo" mostra o quadro no lugar da gravada;
// "Limpar" apaga o quadro.
//
// O quadro é sempre papel branco com tinta escura, em qualquer tema: o PNG
// vai para a impressão da OS e precisa ser legível no papel (por isso as
// cores fixas aqui, e não tokens).

const PAPEL = '#ffffff';
const TINTA = '#111111';

/** Ponto do evento em pixels do canvas (o canvas tem a resolução da tela). */
export function pontoNoQuadro(evento, retangulo, escala) {
    return {
        x: (evento.clientX - retangulo.left) * escala,
        y: (evento.clientY - retangulo.top) * escala,
    };
}

export default function iniciar(raiz, { janela = window } = {}) {
    const quadro = raiz.querySelector('[data-assinatura-quadro]');
    const area = raiz.querySelector('[data-assinatura-area]');
    const valor = raiz.querySelector('[data-assinatura-valor]');
    if (!quadro || !area || !valor || typeof quadro.getContext !== 'function') {
        return;
    }

    const contexto = quadro.getContext('2d');
    let escala = 1;
    let desenhando = false;
    let preparado = false;

    function preparar() {
        escala = janela.devicePixelRatio || 1;
        quadro.width = Math.max(1, Math.round(quadro.clientWidth * escala));
        quadro.height = Math.max(1, Math.round(quadro.clientHeight * escala));
        contexto.fillStyle = PAPEL;
        contexto.fillRect(0, 0, quadro.width, quadro.height);
        contexto.strokeStyle = TINTA;
        contexto.lineWidth = 2.5 * escala;
        contexto.lineCap = 'round';
        contexto.lineJoin = 'round';
        valor.value = '';
        preparado = true;
    }

    if (!area.hidden) {
        preparar();
    }

    quadro.addEventListener('pointerdown', (evento) => {
        if (!preparado) {
            preparar();
        }
        evento.preventDefault();
        quadro.setPointerCapture?.(evento.pointerId);
        const ponto = pontoNoQuadro(evento, quadro.getBoundingClientRect(), escala);
        contexto.beginPath();
        contexto.moveTo(ponto.x, ponto.y);
        // Um toque sem arrastar também marca (um ponto).
        contexto.lineTo(ponto.x + 0.1, ponto.y + 0.1);
        contexto.stroke();
        desenhando = true;
    });

    quadro.addEventListener('pointermove', (evento) => {
        if (!desenhando) {
            return;
        }
        const ponto = pontoNoQuadro(evento, quadro.getBoundingClientRect(), escala);
        contexto.lineTo(ponto.x, ponto.y);
        contexto.stroke();
    });

    const terminar = () => {
        if (!desenhando) {
            return;
        }
        desenhando = false;
        valor.value = quadro.toDataURL('image/png');
    };
    quadro.addEventListener('pointerup', terminar);
    quadro.addEventListener('pointercancel', terminar);
    quadro.addEventListener('pointerleave', terminar);

    raiz.querySelector('[data-assinatura-apagar]')?.addEventListener('click', () => preparar());

    raiz.querySelector('[data-assinatura-refazer]')?.addEventListener('click', () => {
        const salva = raiz.querySelector('[data-assinatura-salva]');
        if (salva) {
            salva.hidden = true;
        }
        area.hidden = false;
        preparar();
        quadro.focus?.();
    });
}
