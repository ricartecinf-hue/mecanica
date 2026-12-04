// Cadastro rápido de veículo em modal (Mecanica), no formulário da OS.
//
// A view (views/veiculos/partes/cadastro-rapido.php) põe este módulo num
// wrapper em volta do <dialog id="veiculo-rapido"> e do <form> oculto a que
// os campos do modal se ligam por form="...".
//
// - O botão "Cadastrar veículo" da OS (data-veiculo-novo) abre o modal; aqui
//   o formulário é limpo.
// - Ao enviar, o cliente escolhido na OS (o oculto apontado pelo
//   data-cliente-alvo da seção [data-os-veiculo]) vai em clientes_id;
//   valida com as regras do HTML, faz o POST e: 422 mostra o erro de cada
//   campo; sucesso fecha o modal, mostra o toast e dispara "veiculo-criado"
//   ({veiculo: {id, rotulo, km}}) no documento.

import { post as postPadrao } from '../../lib/http.js';
import { marcarCarregando, mensagemDoCampo, mostrarErroDoCampo } from '../../lib/formulario.js';
import { mostrarToast } from '../../lib/toast.js';
import { errosDaResposta, mensagemDeErro } from '../clientes/cadastro-rapido.js';

const camposDoFormulario = (formulario) => [...formulario.elements].filter((campo) => campo.willValidate && campo.type !== 'hidden' && campo.id);

export default function iniciar(raiz, { post = postPadrao, doc = document } = {}) {
    const formulario = raiz.querySelector('form');
    const dialogo = raiz.querySelector('dialog');
    if (!formulario || !dialogo) {
        return;
    }

    const botao = raiz.querySelector(`[type=submit][form="${formulario.id}"]`);

    doc.addEventListener('click', (evento) => {
        if (!evento.target.closest?.('[data-veiculo-novo]')) {
            return;
        }
        for (const campo of camposDoFormulario(formulario)) {
            mostrarErroDoCampo(campo, '', doc);
        }
        formulario.reset();
        formulario.elements.namedItem('placa')?.focus();
    });

    formulario.addEventListener('submit', async (evento) => {
        evento.preventDefault();

        const alvo = doc.querySelector('[data-os-veiculo]')?.dataset.clienteAlvo ?? '';
        formulario.elements.namedItem('clientes_id').value = doc.getElementById(alvo)?.value ?? '';

        let primeiro = null;
        for (const campo of camposDoFormulario(formulario)) {
            const mensagem = mensagemDoCampo(campo);
            mostrarErroDoCampo(campo, mensagem, doc);
            primeiro ??= mensagem ? campo : null;
        }
        if (primeiro) {
            primeiro.focus();
            return;
        }

        marcarCarregando(botao, true);
        try {
            const resposta = await post(formulario.action, new FormData(formulario));

            dialogo.close();
            mostrarToast({ variante: 'success', mensagem: resposta.message || 'Veículo cadastrado.' });
            doc.dispatchEvent(new CustomEvent('veiculo-criado', { detail: { veiculo: resposta.veiculo } }));
        } catch (erro) {
            const erros = errosDaResposta(erro?.corpo);
            let focado = null;
            for (const [nome, mensagem] of Object.entries(erros)) {
                const campo = nome === '_geral' ? null : formulario.elements.namedItem(nome);
                if (campo?.id) {
                    mostrarErroDoCampo(campo, String(mensagem), doc);
                    focado ??= campo;
                }
            }

            if (focado) {
                focado.focus();
            } else {
                mostrarToast({ variante: 'danger', mensagem: mensagemDeErro(erro, erros) });
            }
        } finally {
            marcarCarregando(botao, false);
        }
    });
}
