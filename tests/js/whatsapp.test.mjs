// Configurações > WhatsApp (Mecanica): texto do estado da conexão.
import test from 'node:test';
import assert from 'node:assert/strict';

import { textoDoEstado } from '../../assets/js/modules/configuracoes/whatsapp.js';

test('estado da conexão em texto', () => {
    assert.equal(textoDoEstado({ estado: 'open', conectado: true, numero: '5554999990626' }), 'Conectado ao número +5554999990626.');
    assert.equal(textoDoEstado({ estado: 'open', conectado: true, numero: null }), 'Conectado.');
    assert.equal(textoDoEstado({ estado: 'connecting', conectado: false }), 'Esperando o celular conectar…');
    assert.match(textoDoEstado({ estado: 'close', conectado: false }), /^Desconectado/);
    assert.match(textoDoEstado({ estado: null }), /Não foi possível/);
    assert.match(textoDoEstado(null), /Não foi possível/);
});
