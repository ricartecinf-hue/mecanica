// Busca da tela Ajuda (assets/js/modules/ajuda/ajuda.js).
import { test } from 'node:test';
import assert from 'node:assert/strict';

import iniciar, { combina, normalizar } from '../../assets/js/modules/ajuda/ajuda.js';

test('normalizar: sem acento, minúsculas e espaços simples', () => {
    assert.equal(normalizar('  Orçamento   APROVADO '), 'orcamento aprovado');
    assert.equal(normalizar(null), '');
});

test('combina: todas as palavras, em qualquer ordem, sem acento', () => {
    assert.equal(combina('Histórico do carro pela placa', 'placa historico'), true);
    assert.equal(combina('Histórico do carro pela placa', 'placa senha'), false);
    assert.equal(combina('Qualquer coisa', '   '), true);
});

test('iniciar: esconde tópicos e itens do índice que não batem e mostra o vazio', () => {
    const ouvintes = {};
    const campo = { value: '', addEventListener: (tipo, fn) => { ouvintes[tipo] = fn; } };
    const vazio = { hidden: true };
    const topico = (id, texto) => ({ dataset: { ajudaTopico: id }, textContent: texto, hidden: false });
    const item = (id) => ({ dataset: { ajudaItem: id }, hidden: false });
    const topicos = [topico('placa', 'Histórico pela placa'), topico('senha', 'Usuários e senhas')];
    const itens = [item('placa'), item('senha')];
    let imprimiu = false;
    const botao = { addEventListener: (_tipo, fn) => { botao.clicar = fn; } };

    const raiz = {
        querySelector: (seletor) => ({ '[data-ajuda-busca]': campo, '[data-ajuda-vazio]': vazio, '[data-ajuda-imprimir]': botao })[seletor] ?? null,
        querySelectorAll: (seletor) => ({ '[data-ajuda-topico]': topicos, '[data-ajuda-item]': itens })[seletor] ?? [],
    };

    iniciar(raiz, { janela: { print: () => { imprimiu = true; } } });

    campo.value = 'senha';
    ouvintes.input();
    assert.deepEqual(topicos.map((t) => t.hidden), [true, false]);
    assert.deepEqual(itens.map((i) => i.hidden), [true, false]);
    assert.equal(vazio.hidden, true);

    campo.value = 'xyz';
    ouvintes.input();
    assert.equal(vazio.hidden, false);

    campo.value = '';
    ouvintes.input();
    assert.deepEqual(topicos.map((t) => t.hidden), [false, false]);

    botao.clicar();
    assert.equal(imprimiu, true);
});
