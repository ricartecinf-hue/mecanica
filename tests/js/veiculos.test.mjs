// Veículo no formulário da OS (Mecanica): opções do select montadas da resposta.
import test from 'node:test';
import assert from 'node:assert/strict';

import { opcoesDeVeiculos } from '../../assets/js/modules/os/formulario.js';

test('opção vazia primeiro e só itens com id', () => {
    assert.deepEqual(opcoesDeVeiculos([{ id: 3, rotulo: 'ABC-1234 · VW Gol' }, { rotulo: 'sem id' }, null]), [
        { value: '', label: 'Sem veículo' },
        { value: '3', label: 'ABC-1234 · VW Gol' },
    ]);
});

test('resposta inválida vira só a opção vazia', () => {
    assert.deepEqual(opcoesDeVeiculos(undefined, 'Nenhum'), [{ value: '', label: 'Nenhum' }]);
    assert.deepEqual(opcoesDeVeiculos('x'), [{ value: '', label: 'Sem veículo' }]);
});
