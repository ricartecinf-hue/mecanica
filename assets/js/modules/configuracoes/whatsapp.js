// Configurações > WhatsApp (Mecanica): conexão do número das mensagens
// automáticas (controller Whatsapp). Mostra o estado, pede o QR code ou o
// código de pareamento e acompanha até o celular conectar.

import { get, post } from '../../lib/http.js';
import { mostrarToast } from '../../lib/toast.js';

const INTERVALO = 3000;
// O QR code da Evolution vence em ~40 s; depois de 2 min para de olhar.
const ESPERA_MAXIMA = 120000;

/** Texto do estado para a tela. */
export function textoDoEstado(resposta) {
    if (!resposta || resposta.estado === null || resposta.estado === undefined) {
        return 'Não foi possível falar com o servidor do WhatsApp. Tente recarregar a página.';
    }
    if (resposta.conectado) {
        return resposta.numero ? `Conectado ao número +${resposta.numero}.` : 'Conectado.';
    }
    if (resposta.estado === 'connecting') {
        return 'Esperando o celular conectar…';
    }

    return 'Desconectado. As mensagens automáticas ficam paradas até conectar.';
}

export default function iniciar(raiz, { doc = document, agendar = setTimeout } = {}) {
    const parte = (nome) => raiz.querySelector(`[data-whats-${nome}]`);
    const estado = parte('estado');
    let acompanhando = 0;

    function mostrar(resposta) {
        estado.textContent = textoDoEstado(resposta);
        const conectado = Boolean(resposta?.conectado);
        parte('conectar').hidden = conectado || resposta?.estado === null;
        parte('desconectar').hidden = !conectado;
        if (conectado) {
            parte('qr').hidden = true;
            parte('codigo').hidden = true;
        }
    }

    async function atualizar() {
        try {
            const resposta = await get(raiz.dataset.urlStatus);
            mostrar(resposta);

            return resposta;
        } catch (erro) {
            mostrar({ estado: null });

            return null;
        }
    }

    // Depois de pedir o QR ou o código, confere até conectar.
    function acompanhar() {
        const inicio = Date.now();
        const rodada = ++acompanhando;
        const passo = async () => {
            if (rodada !== acompanhando) return;
            const resposta = await atualizar();
            if (resposta?.conectado) {
                mostrarToast({ mensagem: 'WhatsApp conectado.', variante: 'success' }, doc);
                return;
            }
            if (Date.now() - inicio < ESPERA_MAXIMA) {
                agendar(passo, INTERVALO);
            } else {
                parte('qr').hidden = true;
                parte('codigo').hidden = true;
                estado.textContent = 'O código venceu. Peça outro para conectar.';
            }
        };
        agendar(passo, INTERVALO);
    }

    async function conectar(botao, dados) {
        botao.disabled = true;
        try {
            const resposta = await post(raiz.dataset.urlConectar, dados);
            if (resposta.conectado) {
                await atualizar();
                return;
            }
            parte('qr').hidden = !resposta.qrcode;
            parte('codigo').hidden = !resposta.codigo;
            if (resposta.qrcode) parte('qr-img').src = resposta.qrcode;
            if (resposta.codigo) parte('codigo-texto').textContent = resposta.codigo;
            estado.textContent = 'Esperando o celular conectar…';
            acompanhar();
        } catch (erro) {
            mostrarToast({ mensagem: erro.message, variante: 'danger' }, doc);
        } finally {
            botao.disabled = false;
        }
    }

    raiz.addEventListener('click', async (evento) => {
        const alvo = evento.target.closest?.('button');
        if (!alvo) return;

        if (alvo.matches('[data-whats-qr-pedir]')) {
            await conectar(alvo, {});
        } else if (alvo.matches('[data-whats-codigo-pedir]')) {
            const numero = raiz.querySelector('#whats-numero')?.value ?? '';
            if (numero.replace(/\D/g, '').length < 10) {
                mostrarToast({ mensagem: 'Digite o número com DDD.', variante: 'warning' }, doc);
                return;
            }
            await conectar(alvo, { numero });
        } else if (alvo.matches('[data-whats-desconectar-confirmar]')) {
            evento.preventDefault();
            alvo.closest('dialog')?.close();
            try {
                const resposta = await post(raiz.dataset.urlDesconectar, {});
                mostrarToast({ mensagem: resposta.message, variante: 'success' }, doc);
            } catch (erro) {
                mostrarToast({ mensagem: erro.message, variante: 'danger' }, doc);
            }
            acompanhando++;
            await atualizar();
        }
    });

    return atualizar();
}
