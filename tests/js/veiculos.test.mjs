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

test('placa normalizada e completa (antiga ou Mercosul)', async () => {
    const { placaNormalizada, placaCompleta } = await import('../../assets/js/modules/os/formulario.js');
    assert.equal(placaNormalizada(' abc-1d23 '), 'ABC1D23');
    assert.equal(placaNormalizada(null), '');
    assert.ok(placaCompleta('ABC1234'));
    assert.ok(placaCompleta('ABC1D23'));
    assert.ok(!placaCompleta('ABC12'));
    assert.ok(!placaCompleta('1BC1234'));
});

test('ponto da assinatura na resolução do quadro', async () => {
    const { pontoNoQuadro } = await import('../../assets/js/modules/os/assinatura.js');
    assert.deepEqual(pontoNoQuadro({ clientX: 110, clientY: 60 }, { left: 10, top: 20 }, 2), { x: 200, y: 80 });
});

test('aprovar pelo link pede a assinatura; recusar não', async () => {
    const { faltaAssinatura } = await import('../../assets/js/modules/aprovacao/assinar.js');
    assert.equal(faltaAssinatura('aprovar', ''), true);
    assert.equal(faltaAssinatura('aprovar', 'lixo'), true);
    assert.equal(faltaAssinatura('aprovar', 'data:image/png;base64,iVBOR'), false);
    assert.equal(faltaAssinatura('recusar', ''), false);
    assert.equal(faltaAssinatura(undefined, ''), false);
});
