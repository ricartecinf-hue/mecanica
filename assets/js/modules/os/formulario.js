// Formulário de OS (views/os/formulario.php, #2842): liga os autocompletes de
// cliente, técnico e termo de garantia (lib/autocomplete.js). A validação, o
// carregamento do botão e o envio ficam com o módulo formulario/padrao, no
// <form>.
//
// Veículo (Mecanica): ao trocar o cliente (o oculto apontado por
// data-cliente-alvo dispara change), o select de veículos é recarregado com os do novo cliente
// (veiculos/doCliente/<id>) e o botão "Cadastrar veículo" só fica ativo com
// cliente escolhido. Um veículo criado no modal ("veiculo-criado") entra no
// select já escolhido.

import { iniciarAutocompletes } from '../../lib/autocomplete.js';
import { get as getPadrao } from '../../lib/http.js';

/** Opções do select de veículos: a vazia ("Sem veículo") e as do cliente. */
export function opcoesDeVeiculos(veiculos, rotuloVazio = 'Sem veículo') {
    const lista = Array.isArray(veiculos) ? veiculos : [];

    return [
        { value: '', label: rotuloVazio },
        ...lista
            .filter((v) => v && v.id !== undefined && v.id !== null && String(v.id) !== '')
            .map((v) => ({ value: String(v.id), label: String(v.rotulo ?? '') })),
    ];
}

function preencherSelect(select, opcoes, escolhido, doc) {
    select.replaceChildren(...opcoes.map(({ value, label }) => {
        const opcao = doc.createElement('option');
        opcao.value = value;
        opcao.textContent = label;
        return opcao;
    }));
    select.value = opcoes.some((o) => o.value === escolhido) ? escolhido : '';
}

export function iniciarVeiculo(raiz, { buscar = getPadrao, doc = document } = {}) {
    const secao = raiz.querySelector('[data-os-veiculo]');
    const select = secao?.querySelector('select[name=veiculos_id]');
    const cliente = doc.getElementById(secao?.dataset.clienteAlvo ?? '');
    if (!secao || !select || !cliente) {
        return;
    }

    const botaoNovo = secao.querySelector('[data-veiculo-novo]');
    const vazio = select.querySelector('option[value=""]')?.textContent || 'Sem veículo';
    let clienteAtual = cliente.value;
    let pedido = 0;

    const ajustarBotao = () => {
        if (botaoNovo) {
            botaoNovo.disabled = cliente.value === '';
        }
    };

    cliente.addEventListener('change', async () => {
        ajustarBotao();
        if (cliente.value === clienteAtual) {
            return;
        }
        clienteAtual = cliente.value;
        const meu = ++pedido;

        if (cliente.value === '') {
            preencherSelect(select, opcoesDeVeiculos([], vazio), '', doc);
            return;
        }

        try {
            const resposta = await buscar(`${secao.dataset.veiculosUrl}/${encodeURIComponent(cliente.value)}`);
            if (meu === pedido) {
                preencherSelect(select, opcoesDeVeiculos(resposta?.veiculos, vazio), '', doc);
            }
        } catch {
            if (meu === pedido) {
                preencherSelect(select, opcoesDeVeiculos([], vazio), '', doc);
            }
        }
    });

    doc.addEventListener('veiculo-criado', (evento) => {
        const veiculo = evento.detail?.veiculo;
        if (!veiculo?.id) {
            return;
        }
        const opcoes = [...select.options].map((o) => ({ value: o.value, label: o.textContent }));
        opcoes.push({ value: String(veiculo.id), label: String(veiculo.rotulo ?? '') });
        preencherSelect(select, opcoes, String(veiculo.id), doc);
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });

    ajustarBotao();
}

export default function iniciar(elemento) {
    iniciarAutocompletes(elemento);
    iniciarVeiculo(elemento);
}
