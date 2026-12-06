<?php

if (! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

require_once __DIR__ . '/../libraries/Asaas_assinatura.php';

/**
 * Mensalidade da instalação (Mecanica), como no Zuni:
 *
 * - admin: tela só do Ricardo, fora do login da oficina, protegida pela
 *   ASSINATURA_ADMIN_SENHA do .env (com o limite de tentativas do login).
 *   Cria o cliente e a assinatura mensal no Asaas e mostra o link da fatura.
 * - webhook: o Asaas avisa de cada pagamento; o token do cabeçalho
 *   asaas-access-token tem de bater com ASSINATURA_ASAAS_WEBHOOK_TOKEN. Evento
 *   de outro cliente da mesma conta é ignorado. A situação é sempre
 *   perguntada de novo ao Asaas (fatura vencida em aberto = inadimplente).
 * - conferir: botão "Já paguei" da tela de acesso suspenso.
 * - conferir_todas: pelo cron, a cada hora, caso algum aviso se perca.
 *
 * Não estende MY_Controller: precisa funcionar com o painel bloqueado.
 */
class Assinatura extends CI_Controller
{
    private const SESSAO_ADMIN = 'assinatura_admin_ate';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper('assinatura');
        $this->load->model('assinatura_model');
    }

    public function index()
    {
        show_404();
    }

    public function admin()
    {
        $asaas = assinaturaAsaas($_ENV);
        if ($asaas === null || $asaas['senha'] === '') {
            show_404();

            return;
        }

        $this->cabecalhos();
        $ip = (string) $this->input->ip_address();
        $limite = $this->limite();
        $logado = (int) $this->session->userdata(self::SESSAO_ADMIN) > time();
        $dados = ['erro' => null, 'erros' => [], 'link' => null, 'aviso' => null, 'post' => []];

        if ($this->input->method() === 'post') {
            $acao = $this->input->post('acao');

            if ($acao === 'entrar') {
                if ($limite->bloqueado('assinatura', null, $ip)) {
                    $dados['erro'] = 'Muitas tentativas. Espere alguns minutos.';
                } elseif (assinaturaConfere($asaas['senha'], $this->input->post('senha'))) {
                    $limite->registrarSucesso('assinatura', null);
                    $this->session->sess_regenerate(true);
                    $this->session->set_userdata(self::SESSAO_ADMIN, time() + 1800);
                    $logado = true;
                } else {
                    $limite->registrarFalha('assinatura', null, $ip);
                    $dados['erro'] = 'Senha incorreta.';
                }
            } elseif (! $logado) {
                $dados['erro'] = 'Entre de novo.';
            } elseif ($acao === 'sair') {
                $this->session->unset_userdata(self::SESSAO_ADMIN);
                $logado = false;
            } elseif ($acao === 'criar') {
                $dados = $this->criar($asaas) + $dados;
            } elseif ($acao === 'link' || $acao === 'conferir') {
                $atual = $this->assinaturas()->ler();
                $api = $this->asaas($asaas);
                if ($atual['assinatura_cliente'] !== '') {
                    $situacao = $this->assinaturas()->conferir($api);
                    $dados['link'] = $api->faturaEmAberto($atual['assinatura_cliente']);
                    $dados['aviso'] = $situacao === null ? 'O Asaas não respondeu. Tente de novo.' : ($dados['link'] === null ? 'Nenhuma fatura em aberto.' : null);
                }
            }
        }

        $emitente = $this->db->table_exists('emitente') ? $this->db->limit(1)->get('emitente')->row() : null;
        $this->load->view('assinatura/admin', $dados + [
            'logado' => $logado,
            'assinatura' => $this->assinaturas()->ler(),
            'emitente' => $emitente,
            'sandbox' => str_contains($asaas['url'], 'sandbox'),
            'webhook' => site_url('assinatura/webhook'),
        ]);
    }

    /** @return array<string, mixed> */
    private function criar(array $asaas): array
    {
        if ($this->assinaturas()->ler()['assinatura_id'] !== '') {
            return ['erro' => 'Esta instalação já tem assinatura. Para mudar valor ou forma, use o painel do Asaas.'];
        }

        [$form, $erros] = assinaturaDadosDoFormulario($this->input->post());
        if ($erros !== []) {
            return ['erros' => $erros, 'post' => $form];
        }

        $nome = (string) ($this->db->where('config', 'app_name')->get('configuracoes')->row()->valor ?? 'Mecanica');
        $resultado = $this->asaas($asaas)->assinar($form, 'Mensalidade ' . $nome . ' (' . $form['nome'] . ')');
        if (isset($resultado['erro'])) {
            return ['erro' => $resultado['erro'], 'post' => $form];
        }

        $this->assinaturas()->gravar([
            'assinatura_cliente' => $resultado['cliente'],
            'assinatura_id' => $resultado['assinatura'],
            'assinatura_situacao' => 'pendente',
            'assinatura_valor' => $form['valor'],
            'assinatura_forma' => $form['forma'],
        ]);
        log_message('info', 'Mensalidade criada no Asaas: ' . $resultado['assinatura']);

        return ['link' => $resultado['link'], 'aviso' => 'Assinatura criada. Mande o link para o cliente pagar.'];
    }

    public function webhook()
    {
        $this->output->set_content_type('application/json', 'utf-8');
        $asaas = assinaturaAsaas($_ENV);
        if ($this->input->method() !== 'post' || $asaas === null) {
            $this->output->set_status_header(404)->set_output('{"ok":false}');

            return;
        }
        if (! assinaturaConfere($asaas['token'], $this->input->get_request_header('asaas-access-token'))) {
            $this->output->set_status_header(401)->set_output('{"ok":false}');

            return;
        }

        $evento = json_decode((string) $this->input->raw_input_stream, true);
        $cliente = is_array($evento) ? ($evento['payment']['customer'] ?? null) : null;
        $atual = $this->assinaturas()->ler();

        // A mesma conta do Asaas cobra outros sistemas: só este cliente conta.
        if (! is_string($cliente) || $atual['assinatura_cliente'] === '' || ! hash_equals($atual['assinatura_cliente'], $cliente)) {
            $this->output->set_output('{"ok":true,"ignorado":true}');

            return;
        }

        $situacao = $this->assinaturas()->conferir($this->asaas($asaas));
        $this->output->set_output(json_encode(['ok' => true, 'situacao' => $situacao]));
    }

    /** "Já paguei" da tela de acesso suspenso: só para quem está logado no painel. */
    public function conferir()
    {
        $asaas = assinaturaAsaas($_ENV);
        if ($asaas !== null && $this->session->userdata('logado')) {
            $atual = $this->assinaturas()->ler();
            // Uma consulta por minuto basta.
            if (strtotime($atual['assinatura_conferida'] ?: '2000-01-01') < time() - 60) {
                $this->assinaturas()->conferir($this->asaas($asaas));
            }
        }

        redirect(base_url());
    }

    /** Cron, a cada hora: `php index.php assinatura/conferir_todas`. */
    public function conferir_todas()
    {
        if (! $this->input->is_cli_request()) {
            show_404();

            return;
        }

        $asaas = assinaturaAsaas($_ENV);
        if ($asaas !== null) {
            $this->assinaturas()->conferir($this->asaas($asaas));
        }
    }

    protected function assinaturas(): Assinatura_model
    {
        return $this->assinatura_model;
    }

    protected function asaas(array $config): Asaas_assinatura
    {
        return new Asaas_assinatura($config);
    }

    protected function limite(): object
    {
        $this->load->library('limite_login');

        return $this->limite_login;
    }

    private function cabecalhos(): void
    {
        $this->output->set_header('Cache-Control: no-store');
        $this->output->set_header('X-Robots-Tag: noindex, nofollow');
        $this->output->set_header('Referrer-Policy: no-referrer');
    }
}
