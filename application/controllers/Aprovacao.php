<?php

if (! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Página pública do orçamento (Mecanica, etapa 4): o cliente abre o link
 * mandado pela oficina (orcamento/<token>), vê serviços, peças, total e os
 * itens da revisão que pedem atenção, e aprova (assinando com o dedo) ou
 * recusa.
 *
 * Não estende MY_Controller: o cliente não tem login. Quem abre a página é
 * quem tem o token (64 caracteres aleatórios; o banco guarda só o hash).
 * Link inexistente, vencido, substituído ou já respondido não mostra nada da
 * OS. Não abre sessão (config/autoload.php) e o POST não usa o token CSRF
 * (config.php): o próprio token do link vai no POST.
 */
class Aprovacao extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->helper('os');
        $this->load->model('os_model');
        $this->load->model('os_aprovacao_model');
        $this->load->model('mapos_model');
    }

    public function index()
    {
        $this->naoEncontrado();
    }

    public function ver($token = null)
    {
        $this->cabecalhos();
        [$link, $os] = $this->linkEOs($token);

        $dados = $this->dadosDaPagina();

        if ($link === null) {
            $this->output->set_status_header(404);
            $this->load->view('aprovacao/ver', $dados + ['estado' => 'invalido']);

            return;
        }

        $situacao = aprovacaoSituacao($link);
        if ($situacao !== 'pendente' || $os === null || osFechada($os)) {
            $estado = in_array($situacao, ['aprovou', 'recusou'], true) ? $situacao : 'indisponivel';
            $this->load->view('aprovacao/ver', $dados + ['estado' => $estado, 'link' => $link]);

            return;
        }

        $this->mostrarOrcamento($link, $os, (string) $token);
    }

    public function responder()
    {
        $this->cabecalhos();
        if ($this->input->method() !== 'post') {
            $this->naoEncontrado();

            return;
        }

        $token = $this->input->post('token');
        [$link, $os] = $this->linkEOs($token);
        $decisao = $this->input->post('decisao');

        if ($link === null || $os === null || ! in_array($decisao, ['aprovar', 'recusar'], true)) {
            $this->naoEncontrado();

            return;
        }

        if (aprovacaoSituacao($link) === 'pendente' && ! osFechada($os)) {
            $observacao = aprovacaoObservacao($this->input->post('observacao'));
            $assinatura = null;
            if ($decisao === 'aprovar') {
                // Aprovar pede a assinatura feita no quadro; sem ela, a página volta com o aviso.
                $assinatura = checklistAssinatura($this->input->post('assinatura'));
                if (! is_string($assinatura)) {
                    $this->output->set_status_header(422);
                    $this->mostrarOrcamento($link, $os, (string) $token, $assinatura === false ? 'A assinatura não chegou certa. Limpe o quadro e assine de novo.' : 'Assine no quadro para aprovar.', $observacao);

                    return;
                }
            }

            $totais = $this->os_model->totais($os);
            $situacao = $decisao === 'aprovar' ? 'aprovou' : 'recusou';
            $gravou = $this->os_aprovacao_model->responder((int) $link->id, $situacao, (string) $this->input->ip_address(), $observacao, (float) $totais['total'], $assinatura);

            if ($gravou && $situacao === 'aprovou' && aprovacaoMudaStatus(osEtapa($os))) {
                $novo = osStatusAprovarId($this->configuracao('os_status_aprovado'));
                if ($novo > 0 && $novo !== (int) $os->status_id) {
                    $this->os_model->edit('os', ['status_id' => $novo], 'idOs', (int) $os->idOs);
                    $this->os_model->registrarStatus((int) $os->idOs, (int) $os->status_id, $novo, null, 'link');
                }
            }

            if ($gravou) {
                $this->avisarOficina($os, $situacao === 'aprovou', $observacao, (float) $totais['total']);
            }
        }

        // Depois do POST, a página do link mostra a resposta (ou que não vale mais).
        $this->voltar('orcamento/' . $token);
    }

    /** Mecanica: com o aviso ligado, a oficina recebe a resposta no WhatsApp. */
    protected function avisarOficina(object $os, bool $aprovou, string $observacao, float $total): void
    {
        require_once __DIR__ . '/../models/Whatsapp_model.php';
        $whatsapp = new Whatsapp_model($this->os_model->db);
        if (! $whatsapp->pode('aviso')) {
            return;
        }

        $idOs = (int) $os->idOs;
        $texto = whatsappTextoAviso($aprovou, (string) $os->nomeCliente, $idOs, dinheiro($total), $observacao, site_url('os/visualizar/' . $idOs));
        $whatsapp->enfileirar($idOs, 'aviso', $whatsapp->configuracao()['whats_numero_oficina'] ?? null, $texto);
    }

    /** O orçamento do link pendente, com o aviso da assinatura, se houver. */
    private function mostrarOrcamento(object $link, object $os, string $token, ?string $erro = null, string $observacao = ''): void
    {
        $idOs = (int) $os->idOs;
        $checklist = $this->os_model->getChecklist($idOs);
        $this->load->view('aprovacao/ver', $this->dadosDaPagina() + [
            'estado' => 'pendente',
            'link' => $link,
            'token' => $token,
            'os' => $os,
            'produtos' => $this->os_model->getProdutos($idOs),
            'servicos' => $this->os_model->getServicos($idOs),
            'totais' => $this->os_model->totais($os),
            'revisao' => array_filter(checklistItens($checklist->itens ?? null), static fn (array $item) => in_array($item['estado'], ['trocar', 'atencao'], true)),
            'erro' => $erro,
            'observacao' => $observacao,
        ]);
    }

    private function dadosDaPagina(): array
    {
        return ['emitente' => $this->mapos_model->getEmitente(), 'nome_sistema' => (string) ($this->config->item('app_name') ?: 'Mecanica')];
    }

    protected function naoEncontrado(): void
    {
        show_404();
    }

    protected function voltar(string $rota): void
    {
        redirect($rota);
    }

    /**
     * O link do token e a OS dele, ou [null, null] para token fora do
     * formato ou desconhecido.
     *
     * @return array{0: object|null, 1: object|null}
     */
    private function linkEOs($token): array
    {
        $hash = aprovacaoHash($token);
        $link = $hash === null ? null : $this->os_aprovacao_model->porHash($hash);
        if ($link === null) {
            return [null, null];
        }

        return [$link, $this->os_model->getById((int) $link->os_id) ?: null];
    }

    protected function configuracao(string $chave): ?string
    {
        $linha = $this->db->where('config', $chave)->limit(1)->get('configuracoes')->row();

        return $linha === null ? null : (string) $linha->valor;
    }

    /** O token vai na URL: nada de cache, de indexação nem de Referer com ele. */
    private function cabecalhos(): void
    {
        $this->output->set_header('Cache-Control: no-store');
        $this->output->set_header('X-Robots-Tag: noindex, nofollow');
        $this->output->set_header('Referrer-Policy: no-referrer');
    }
}
