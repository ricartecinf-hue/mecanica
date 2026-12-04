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
//
// Placa (OS nova): a placa digitada é procurada em veiculos/porPlaca/<placa>.
// Achou um veículo: o cliente é escolhido no autocomplete (o mesmo evento do
// cadastro rápido, "autocomplete-novo-criado") e o veículo fica escolhido
// quando a lista do cliente chega (data-veiculo-pendente). Achou em mais de
// um cliente: um botão por cliente. O campo da placa não tem formulário
// (form= aponta para um id que não existe): não vai no POST da OS e o Enter
// não envia a OS.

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

/** Placa só com letras e números, em maiúsculas: "abc-1d23" vira "ABC1D23". */
export function placaNormalizada(texto) {
    return String(texto ?? '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
}

/** A placa está completa (antiga ou Mercosul) e pode ser procurada? */
export function placaCompleta(placa) {
    return /^[A-Z]{3}[0-9][A-Z0-9][0-9]{2}$/.test(placa);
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
                preencherSelect(select, opcoesDeVeiculos(resposta?.veiculos, vazio), secao.dataset.veiculoPendente ?? '', doc);
                delete secao.dataset.veiculoPendente;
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

export function iniciarPlaca(raiz, { buscar = getPadrao, doc = document } = {}) {
    const campo = raiz.querySelector('[data-os-placa]');
    const aviso = raiz.querySelector('[data-os-placa-aviso]');
    const secao = raiz.querySelector('[data-os-veiculo]');
    const select = secao?.querySelector('select[name=veiculos_id]');
    const cliente = doc.getElementById(secao?.dataset.clienteAlvo ?? '');
    const wrapper = cliente?.closest('[data-autocomplete]');
    if (!campo || !aviso || !select || !cliente || !wrapper) {
        return;
    }

    let procurada = '';
    let pedido = 0;

    const avisar = (texto) => {
        aviso.replaceChildren(texto);
    };

    const escolher = (veiculo) => {
        avisar(`Encontrado: ${veiculo.rotulo} · ${veiculo.cliente_nome}`);
        if (cliente.value === String(veiculo.cliente_id)) {
            select.value = String(veiculo.id);
            return;
        }
        secao.dataset.veiculoPendente = String(veiculo.id);
        wrapper.dispatchEvent(new CustomEvent('autocomplete-novo-criado', {
            bubbles: true,
            detail: { item: { id: veiculo.cliente_id, label: veiculo.cliente_nome } },
        }));
    };

    const procurar = async () => {
        const placa = placaNormalizada(campo.value);
        if (!placaCompleta(placa)) {
            procurada = '';
            avisar('');
            return;
        }
        if (placa === procurada) {
            return;
        }
        procurada = placa;
        const meu = ++pedido;
        avisar('Procurando a placa…');

        try {
            const resposta = await buscar(`${campo.dataset.osPlaca}/${encodeURIComponent(placa)}`);
            if (meu !== pedido) {
                return;
            }
            const veiculos = Array.isArray(resposta?.veiculos) ? resposta.veiculos : [];
            if (veiculos.length === 0) {
                avisar('Placa não cadastrada. Escolha o cliente e use "Cadastrar veículo".');
            } else if (veiculos.length === 1) {
                escolher(veiculos[0]);
            } else {
                const lista = doc.createElement('span');
                lista.className = 'flex flex-wrap items-center gap-2';
                lista.append('Placa em mais de um cliente:');
                for (const veiculo of veiculos) {
                    const botao = doc.createElement('button');
                    botao.type = 'button';
                    botao.className = 'rounded-sm border border-input px-2 py-1 text-label-md text-text hover:bg-surface-subtle';
                    botao.textContent = veiculo.cliente_nome;
                    botao.addEventListener('click', () => escolher(veiculo));
                    lista.append(botao);
                }
                aviso.replaceChildren(lista);
            }
        } catch {
            if (meu === pedido) {
                procurada = '';
                avisar('Não foi possível procurar a placa agora. Escolha o cliente abaixo.');
            }
        }
    };

    campo.addEventListener('input', () => {
        if (placaCompleta(placaNormalizada(campo.value))) {
            procurar();
        }
    });
    campo.addEventListener('change', procurar);
    campo.addEventListener('keydown', (evento) => {
        if (evento.key === 'Enter') {
            evento.preventDefault();
            procurar();
        }
    });
}

export default function iniciar(elemento) {
    iniciarAutocompletes(elemento);
    iniciarVeiculo(elemento);
    iniciarPlaca(elemento);
}
