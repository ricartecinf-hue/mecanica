// Tela Ajuda (views/ajuda/index.php, Mecanica).
//
// - Busca: esconde os tópicos (e os itens do índice) cujo texto não tem todas
//   as palavras digitadas, sem diferenciar acento nem maiúscula. Sem
//   resultado, mostra o estado vazio.
// - Botão "Imprimir ou salvar PDF": window.print().

/** Texto sem acento, em minúsculas e com espaços simples. */
export function normalizar(texto) {
    return String(texto ?? '')
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();
}

/** O texto tem todas as palavras da busca? Busca vazia aceita tudo. */
export function combina(texto, busca) {
    const palavras = normalizar(busca).split(' ').filter(Boolean);
    const alvo = normalizar(texto);

    return palavras.every((palavra) => alvo.includes(palavra));
}

export default function iniciar(raiz, { janela = window } = {}) {
    const campo = raiz.querySelector('[data-ajuda-busca]');
    const vazio = raiz.querySelector('[data-ajuda-vazio]');
    const topicos = [...raiz.querySelectorAll('[data-ajuda-topico]')];
    const itens = new Map([...raiz.querySelectorAll('[data-ajuda-item]')].map((item) => [item.dataset.ajudaItem, item]));
    const textos = new Map(topicos.map((topico) => [topico, topico.textContent]));

    const filtrar = () => {
        const busca = campo ? campo.value : '';
        let visiveis = 0;

        for (const topico of topicos) {
            const mostra = combina(textos.get(topico), busca);
            topico.hidden = !mostra;
            const item = itens.get(topico.dataset.ajudaTopico);
            if (item) {
                item.hidden = !mostra;
            }
            visiveis += mostra ? 1 : 0;
        }

        if (vazio) {
            vazio.hidden = visiveis > 0;
        }
    };

    campo?.addEventListener('input', filtrar);
    raiz.querySelector('[data-ajuda-imprimir]')?.addEventListener('click', () => janela.print());
}
