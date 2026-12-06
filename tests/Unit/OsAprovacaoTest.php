<?php

require_once APPPATH . 'models/Os_model.php';
require_once APPPATH . 'models/Os_aprovacao_model.php';
require_once APPPATH . 'controllers/Os.php';
require_once APPPATH . 'controllers/Aprovacao.php';
require_once APPPATH . 'database/migrations/20261208000000_create_whatsapp_fila.php';

if (! function_exists('log_info')) {
    function log_info($task)
    {
    }
}

if (! function_exists('base_url')) {
    function base_url($uri = '')
    {
        return 'http://mapos.test/' . ltrim((string) $uri, '/');
    }
}

if (! function_exists('site_url')) {
    function site_url($uri = '')
    {
        return 'http://mapos.test/index.php/' . ltrim((string) $uri, '/');
    }
}

/**
 * Orçamento aprovado por link (Mecanica, etapa 4): token, situação do link,
 * o model no SQLite, o botão da OS (os/gerarAprovacao) e a página pública
 * (Aprovacao), com os casos negados: token desconhecido ou fora do formato,
 * link vencido, substituído ou já respondido, OS fechada e sem permissão.
 */
final class OsAprovacaoTest extends MaposTestCase
{
    // --- Regras (aprovacao_helper e os_status_helper) ------------------

    public function testTokenEHash(): void
    {
        $token = aprovacaoNovoToken();

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $this->assertNotSame($token, aprovacaoNovoToken());
        $this->assertSame(hash('sha256', $token), aprovacaoHash($token));
        $this->assertNull(aprovacaoHash(strtoupper($token)));
        $this->assertNull(aprovacaoHash(substr($token, 1)));
        $this->assertNull(aprovacaoHash("' OR 1=1 --"));
        $this->assertNull(aprovacaoHash(['x']));
    }

    public function testSituacaoDoLink(): void
    {
        $pendente = (object) ['situacao' => 'pendente', 'expira_em' => '2026-12-10 10:00:00'];

        $this->assertSame('pendente', aprovacaoSituacao($pendente, '2026-12-10 09:59:59'));
        $this->assertSame('expirado', aprovacaoSituacao($pendente, '2026-12-10 10:00:01'));
        $this->assertSame('aprovou', aprovacaoSituacao((object) ['situacao' => 'aprovou', 'expira_em' => '2000-01-01 00:00:00'], '2026-12-10 10:00:00'), 'Resposta dada continua valendo depois da validade.');
        $this->assertNull(aprovacaoSituacao((object) ['situacao' => 'outra', 'expira_em' => '2099-01-01 00:00:00']));
        $this->assertNull(aprovacaoSituacao(null));
    }

    public function testQuaisEtapasMudamEOStatusDaAprovacao(): void
    {
        $this->assertTrue(aprovacaoMudaStatus('orcamento'));
        $this->assertTrue(aprovacaoMudaStatus('aberta'));
        $this->assertFalse(aprovacaoMudaStatus('em_andamento'), 'OS já em andamento não volta para trás.');
        $this->assertFalse(aprovacaoMudaStatus('faturada'));
        $this->assertFalse(aprovacaoMudaStatus(null));

        $this->assertSame(OsStatusTabela::id('Aprovado'), osStatusAprovarId(OsStatusTabela::id('Aprovado')));
        $this->assertSame(OsStatusTabela::id('Em Andamento'), osStatusAprovarId((string) OsStatusTabela::id('Em Andamento')));
        $this->assertSame(osStatusInicialId(), osStatusAprovarId(OsStatusTabela::id('Orçamento')), 'Etapa orçamento não serve: cai no status de uma OS nova.');
        $this->assertSame(osStatusInicialId(), osStatusAprovarId(OsStatusTabela::id('Cancelado')));
        $this->assertSame(osStatusInicialId(), osStatusAprovarId(null));
    }

    public function testTextoDoWhatsAppEObservacao(): void
    {
        $texto = aprovacaoTextoWhatsApp('  Ana Souza ', 12, 'https://x.test/orcamento/abc', 'Oficina do Zé');

        $this->assertStringStartsWith('Olá Ana! O orçamento da OS #12 está pronto.', $texto);
        $this->assertStringContainsString('https://x.test/orcamento/abc', $texto);
        $this->assertStringEndsWith('Oficina do Zé', $texto);
        $this->assertStringStartsWith('Olá! ', aprovacaoTextoWhatsApp('', 1, 'l', ''));

        $this->assertSame('ok', aprovacaoObservacao('  ok '));
        $this->assertSame(OS_APROVACAO_OBS_MAX, mb_strlen(aprovacaoObservacao(str_repeat('é', OS_APROVACAO_OBS_MAX + 10))));
        $this->assertSame('', aprovacaoObservacao(['x']));
    }

    // --- Banco ---------------------------------------------------------

    private function criarBanco(): void
    {
        OsStatusTabela::criar($this->db);
        $this->db->query('CREATE TABLE os (idOs INTEGER PRIMARY KEY AUTOINCREMENT, clientes_id INTEGER, status_id INTEGER, faturado INTEGER DEFAULT 0, laudoTecnico TEXT, nomeCliente TEXT)');
        $this->db->query('CREATE TABLE os_historico (idHistorico INTEGER PRIMARY KEY AUTOINCREMENT, os_id INTEGER, status_anterior_id INTEGER, status_novo_id INTEGER, usuarios_id INTEGER, data_hora TEXT, origem TEXT)');
        $this->db->query('CREATE TABLE os_aprovacao (id INTEGER PRIMARY KEY AUTOINCREMENT, os_id INTEGER NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE,
            situacao VARCHAR(10) NOT NULL DEFAULT \'pendente\', criado_em DATETIME NOT NULL, expira_em DATETIME NOT NULL, usuarios_id INTEGER,
            respondido_em DATETIME, ip VARCHAR(45), observacao TEXT, total DECIMAL(10,2), assinatura TEXT)');
        // OS 1 em orçamento, 2 em andamento, 3 faturada.
        $this->db->query('INSERT INTO os (clientes_id, status_id, nomeCliente) VALUES (1, ?, ?), (1, ?, ?), (1, ?, ?)', [
            OsStatusTabela::id('Orçamento'), 'Ana', OsStatusTabela::id('Em Andamento'), 'Ana', OsStatusTabela::id('Faturado'), 'Ana',
        ]);
    }

    private function aprovacoes(): Os_aprovacao_model
    {
        $model = $this->makeInstance(Os_aprovacao_model::class);
        $this->setPrivateProperty($model, 'db', $this->db);

        return $model;
    }

    private function osModel(bool $editavel = true, float $total = 315.0): Os_model
    {
        $model = new class() extends Os_model {
            public bool $editavel = true;

            public float $total = 0.0;

            public function __construct()
            {
            }

            public function getById($id)
            {
                return $this->db->where('idOs', (int) $id)->get('os')->row() ?: null;
            }

            public function isEditable($id = null)
            {
                return $this->editavel;
            }

            public function totais(object $os): array
            {
                return ['total' => $this->total, 'bruto' => $this->total, 'desconto' => 0.0, 'produtos' => 0.0, 'servicos' => $this->total];
            }

            public function getProdutos($id = null)
            {
                return [];
            }

            public function getServicos($id = null)
            {
                return [(object) ['nome' => 'Troca de óleo', 'quantidade' => 1, 'preco' => $this->total, 'subTotal' => $this->total]];
            }
        };
        $model->db = $this->db;
        $model->editavel = $editavel;
        $model->total = $total;

        return $model;
    }

    /** Cria um link para a OS e devolve o token. */
    private function link(int $idOs, string $expira = '+1 day'): string
    {
        $token = aprovacaoNovoToken();
        $this->aprovacoes()->criar($idOs, (string) aprovacaoHash($token), 7);
        $this->db->query('UPDATE os_aprovacao SET expira_em = ? WHERE token_hash = ?', [date('Y-m-d H:i:s', strtotime($expira)), aprovacaoHash($token)]);

        return $token;
    }

    public function testModelSubstituiOPendenteERespondeUmaVezSo(): void
    {
        $this->criarBanco();
        $model = $this->aprovacoes();

        $primeiro = $this->link(1);
        $segundo = $this->link(1);
        $this->assertSame('substituido', $model->porHash((string) aprovacaoHash($primeiro))->situacao, 'Gerar outro link cancela o pendente.');
        $atual = $model->atual(1);
        $this->assertSame(aprovacaoHash($segundo), $atual->token_hash);
        $this->assertSame(7, (int) $atual->usuarios_id);
        $this->assertNull($model->atual(2));

        $this->assertTrue($model->responder((int) $atual->id, 'aprovou', '10.0.0.1', 'Pode fazer', 315.0));
        $this->assertFalse($model->responder((int) $atual->id, 'recusou', '10.0.0.2', '', 0.0), 'Segunda resposta não passa.');
        $gravado = $model->atual(1);
        $this->assertSame('aprovou', $gravado->situacao);
        $this->assertSame('10.0.0.1', $gravado->ip);
        $this->assertSame(315.0, (float) $gravado->total);
        $this->assertStringNotContainsString($segundo, json_encode($this->db->query('SELECT * FROM os_aprovacao')->result_array()), 'O token não fica no banco.');
    }

    // --- Página pública (controller Aprovacao) --------------------------

    private function pagina(Os_model $osModel, array $post = [], string $metodo = 'get'): object
    {
        $controller = new class() extends Aprovacao {
            public $os_model;

            public $os_aprovacao_model;

            public $mapos_model;

            public $input;

            public $output;

            public $load;

            public $config;

            public ?string $voltouPara = null;

            public bool $naoAchou = false;

            public ?string $statusAprovado = null;

            public function __construct()
            {
            }

            protected function naoEncontrado(): void
            {
                $this->naoAchou = true;
            }

            protected function voltar(string $rota): void
            {
                $this->voltouPara = $rota;
            }

            protected function configuracao(string $chave): ?string
            {
                return $chave === 'os_status_aprovado' ? $this->statusAprovado : null;
            }
        };
        $controller->os_model = $osModel;
        $controller->os_aprovacao_model = $this->aprovacoes();
        $controller->statusAprovado = (string) OsStatusTabela::id('Aprovado');
        $controller->mapos_model = new class() {
            public function getEmitente()
            {
                return (object) ['nome' => 'Oficina <b>', 'telefone' => '(54) 3333-4444'];
            }
        };
        $controller->config = new class() {
            public function item($nome)
            {
                return 'Mecanica';
            }
        };
        $controller->input = new class($post, $metodo) {
            public function __construct(private array $post, private string $metodo)
            {
            }

            public function method()
            {
                return $this->metodo;
            }

            public function post($chave = null)
            {
                return $chave === null ? $this->post : ($this->post[$chave] ?? null);
            }

            public function ip_address()
            {
                return '200.1.2.3';
            }
        };
        $controller->output = new class() {
            public int $status = 200;

            public array $cabecalhos = [];

            public function set_status_header($status)
            {
                $this->status = $status;

                return $this;
            }

            public function set_header($cabecalho)
            {
                $this->cabecalhos[] = $cabecalho;

                return $this;
            }
        };
        $controller->load = new class() {
            public ?string $view = null;

            public array $dados = [];

            public function view($nome, $dados = [], $retornar = false)
            {
                $this->view = $nome;
                $this->dados = $dados;
            }
        };

        return $controller;
    }

    public function testPaginaMostraOOrcamentoSoComLinkValido(): void
    {
        $this->criarBanco();
        $token = $this->link(1);

        $pagina = $this->pagina($this->osModel());
        $pagina->ver($token);
        $this->assertSame('aprovacao/ver', $pagina->load->view);
        $this->assertSame('pendente', $pagina->load->dados['estado']);
        $this->assertSame(1, (int) $pagina->load->dados['os']->idOs);
        $this->assertContains('Cache-Control: no-store', $pagina->output->cabecalhos);
        $this->assertContains('Referrer-Policy: no-referrer', $pagina->output->cabecalhos);

        // Outro token válido no formato: troca o 1º caractere por um diferente.
        foreach ([($token[0] === '0' ? '1' : '0') . substr($token, 1), 'nada', null] as $errado) {
            $invalido = $this->pagina($this->osModel());
            $invalido->ver($errado);
            $this->assertSame('invalido', $invalido->load->dados['estado']);
            $this->assertSame(404, $invalido->output->status);
            $this->assertArrayNotHasKey('os', $invalido->load->dados);
        }

        $vencido = $this->link(1, '-1 minute');
        $pagina = $this->pagina($this->osModel());
        $pagina->ver($vencido);
        $this->assertSame('indisponivel', $pagina->load->dados['estado']);
        $this->assertArrayNotHasKey('os', $pagina->load->dados, 'Link vencido não mostra nada da OS.');

        $pagina = $this->pagina($this->osModel());
        $pagina->ver($token);
        $this->assertSame('indisponivel', $pagina->load->dados['estado'], 'O link anterior foi substituído pelo vencido acima.');

        $fechada = $this->link(3);
        $pagina = $this->pagina($this->osModel());
        $pagina->ver($fechada);
        $this->assertSame('indisponivel', $pagina->load->dados['estado'], 'OS faturada não mostra o orçamento.');
    }

    public function testAprovarMudaOStatusERegistraNoHistorico(): void
    {
        $this->criarBanco();
        $token = $this->link(1);

        $pagina = $this->pagina($this->osModel(), ['token' => $token, 'decisao' => 'aprovar', 'observacao' => ' Pode fazer ', 'assinatura' => $this->assinatura()], 'post');
        $pagina->responder();

        $this->assertSame('orcamento/' . $token, $pagina->voltouPara);
        $this->assertSame(OsStatusTabela::id('Aprovado'), (int) $this->db->query('SELECT status_id FROM os WHERE idOs = 1')->row()->status_id);
        $historico = $this->db->query('SELECT * FROM os_historico')->row();
        $this->assertSame('link', $historico->origem);
        $this->assertNull($historico->usuarios_id);
        $link = $this->aprovacoes()->atual(1);
        $this->assertSame('aprovou', $link->situacao);
        $this->assertSame('Pode fazer', $link->observacao);
        $this->assertSame('200.1.2.3', $link->ip);
        $this->assertSame($this->assinatura(), $link->assinatura);

        // A página agora mostra só a resposta.
        $depois = $this->pagina($this->osModel());
        $depois->ver($token);
        $this->assertSame('aprovou', $depois->load->dados['estado']);
        $this->assertArrayNotHasKey('os', $depois->load->dados);

        // Responder de novo (outra aba, botão voltar) não muda nada.
        $this->db->query('UPDATE os SET status_id = ? WHERE idOs = 1', [OsStatusTabela::id('Em Andamento')]);
        $outra = $this->pagina($this->osModel(), ['token' => $token, 'decisao' => 'recusar'], 'post');
        $outra->responder();
        $this->assertSame('aprovou', $this->aprovacoes()->atual(1)->situacao);
        $this->assertSame(OsStatusTabela::id('Em Andamento'), (int) $this->db->query('SELECT status_id FROM os WHERE idOs = 1')->row()->status_id);
        $this->assertSame(1, (int) $this->db->query('SELECT COUNT(*) AS n FROM os_historico')->row()->n);
    }

    public function testRecusarOuOsEmAndamentoNaoMudamOStatus(): void
    {
        $this->criarBanco();

        $recusa = $this->link(1);
        $pagina = $this->pagina($this->osModel(), ['token' => $recusa, 'decisao' => 'recusar'], 'post');
        $pagina->responder();
        $this->assertSame('recusou', $this->aprovacoes()->atual(1)->situacao);
        $this->assertNull($this->aprovacoes()->atual(1)->assinatura, 'Recusar não pede assinatura.');
        $this->assertSame(OsStatusTabela::id('Orçamento'), (int) $this->db->query('SELECT status_id FROM os WHERE idOs = 1')->row()->status_id);

        $andamento = $this->link(2);
        $pagina = $this->pagina($this->osModel(), ['token' => $andamento, 'decisao' => 'aprovar', 'assinatura' => $this->assinatura()], 'post');
        $pagina->responder();
        $this->assertSame('aprovou', $this->aprovacoes()->atual(2)->situacao);
        $this->assertSame(OsStatusTabela::id('Em Andamento'), (int) $this->db->query('SELECT status_id FROM os WHERE idOs = 2')->row()->status_id, 'OS em andamento não volta para Aprovado.');
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS n FROM os_historico')->row()->n);
    }

    /** PNG de 1x1 em data URL, como o canvas manda. */
    private function assinatura(): string
    {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
    }

    public function testAprovarSemAssinaturaVoltaComOAviso(): void
    {
        $this->criarBanco();
        $token = $this->link(1);

        foreach ([[null, 'Assine no quadro para aprovar.'], ['data:image/png;base64,bmFvLWUtcG5n', 'A assinatura não chegou certa. Limpe o quadro e assine de novo.']] as [$valor, $aviso]) {
            $pagina = $this->pagina($this->osModel(), ['token' => $token, 'decisao' => 'aprovar', 'observacao' => 'Pode fazer', 'assinatura' => $valor], 'post');
            $pagina->responder();
            $this->assertSame(422, $pagina->output->status);
            $this->assertNull($pagina->voltouPara);
            $this->assertSame('pendente', $pagina->load->dados['estado']);
            $this->assertSame($aviso, $pagina->load->dados['erro']);
            $this->assertSame('Pode fazer', $pagina->load->dados['observacao'], 'O recado não se perde.');
        }

        $this->assertSame('pendente', $this->aprovacoes()->atual(1)->situacao);
        $this->assertSame(OsStatusTabela::id('Orçamento'), (int) $this->db->query('SELECT status_id FROM os WHERE idOs = 1')->row()->status_id);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS n FROM os_historico')->row()->n);
    }

    public function testRespostaNegada(): void
    {
        $this->criarBanco();
        $token = $this->link(1);

        $get = $this->pagina($this->osModel(), ['token' => $token, 'decisao' => 'aprovar']);
        $get->responder();
        $this->assertTrue($get->naoAchou, 'Só POST.');

        $decisaoRuim = $this->pagina($this->osModel(), ['token' => $token, 'decisao' => 'talvez'], 'post');
        $decisaoRuim->responder();
        $this->assertTrue($decisaoRuim->naoAchou);

        $tokenRuim = $this->pagina($this->osModel(), ['token' => str_repeat('a', 64), 'decisao' => 'aprovar'], 'post');
        $tokenRuim->responder();
        $this->assertTrue($tokenRuim->naoAchou);

        $vencido = $this->link(1, '-1 minute');
        $pagina = $this->pagina($this->osModel(), ['token' => $vencido, 'decisao' => 'aprovar'], 'post');
        $pagina->responder();
        $this->assertSame('pendente', $this->aprovacoes()->atual(1)->situacao, 'Link vencido não grava resposta.');

        $fechada = $this->link(3);
        $pagina = $this->pagina($this->osModel(), ['token' => $fechada, 'decisao' => 'aprovar'], 'post');
        $pagina->responder();
        $this->assertSame('pendente', $this->aprovacoes()->atual(3)->situacao, 'OS faturada não grava resposta.');

        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS n FROM os_historico')->row()->n);
        $this->assertSame(OsStatusTabela::id('Orçamento'), (int) $this->db->query('SELECT status_id FROM os WHERE idOs = 1')->row()->status_id);
    }

    // --- Botão da OS (os/gerarAprovacao) --------------------------------

    private function os(Os_model $model, array $post, bool $permitido = true): object
    {
        $controller = new class() extends Os {
            public $os_model;

            public $os_aprovacao_model;

            public $input;

            public $output;

            public $permission;

            public $session;

            public array $partes = [];

            public function __construct()
            {
            }

            protected function partesDaTela(int $idOs, array $partes): array
            {
                $this->partes = $partes;

                return array_fill_keys($partes, '<p>trecho</p>');
            }
        };
        $controller->os_model = $model;
        $controller->os_aprovacao_model = $this->aprovacoes();
        $controller->input = new class($post) {
            public function __construct(private array $post)
            {
            }

            public function post($chave = null)
            {
                return $chave === null ? $this->post : ($this->post[$chave] ?? null);
            }
        };
        $controller->output = new class() {
            public int $status = 200;

            public string $corpo = '';

            public function set_status_header($status)
            {
                $this->status = $status;

                return $this;
            }

            public function set_content_type($tipo, $charset = null)
            {
                return $this;
            }

            public function set_output($corpo)
            {
                $this->corpo = $corpo;

                return $this;
            }
        };
        $controller->permission = new class($permitido) {
            public array $pedidas = [];

            public function __construct(private bool $permitido)
            {
            }

            public function checkPermission($grupo, $permissao)
            {
                $this->pedidas[] = $permissao;

                return $this->permitido;
            }
        };
        $controller->session = new class() {
            public function userdata($chave)
            {
                return ['id_admin' => '7', 'permissao' => '1'][$chave] ?? null;
            }
        };

        return $controller;
    }

    public function testGerarLinkNaOs(): void
    {
        $this->criarBanco();

        $controller = $this->os($this->osModel(), ['idOs' => '1']);
        $controller->gerarAprovacao();
        $this->assertSame(200, $controller->output->status);
        $this->assertSame(['aprovacao', 'whatsapp'], $controller->partes);
        $this->assertSame(['eOs'], $controller->permission->pedidas);
        $link = $this->aprovacoes()->atual(1);
        $this->assertSame('pendente', $link->situacao);
        $this->assertSame(7, (int) $link->usuarios_id);
        $this->assertSame(date('Y-m-d', strtotime('+' . OS_APROVACAO_DIAS . ' days')), substr((string) $link->expira_em, 0, 10));
    }

    public function testGerarLinkNegado(): void
    {
        $this->criarBanco();

        $semPermissao = $this->os($this->osModel(), ['idOs' => '1'], false);
        $semPermissao->gerarAprovacao();
        $this->assertSame(403, $semPermissao->output->status);

        $fechada = $this->os($this->osModel(false), ['idOs' => '3']);
        $fechada->gerarAprovacao();
        $this->assertSame(403, $fechada->output->status);

        $semItens = $this->os($this->osModel(true, 0.0), ['idOs' => '1']);
        $semItens->gerarAprovacao();
        $this->assertSame(422, $semItens->output->status);

        $inexistente = $this->os($this->osModel(), ['idOs' => '99']);
        $inexistente->gerarAprovacao();
        $this->assertSame(404, $inexistente->output->status);

        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS n FROM os_aprovacao')->row()->n);
    }

    // --- Telas ---------------------------------------------------------

    private function renderizar(string $view, array $variaveis): string
    {
        $html = (function () use ($view, $variaveis) {
            extract($variaveis);
            ob_start();
            include APPPATH . 'views' . DIRECTORY_SEPARATOR . $view . '.php';

            return (string) ob_get_clean();
        })->call(new class() {
            public object $load;

            public function __construct()
            {
                $this->load = $this;
            }

            public function view($nome)
            {
            }
        });

        return $html;
    }

    public function testPaginaPublicaEscapaEMostraSoOQueDeve(): void
    {
        $xss = '<script>alert(1)</script>';
        $base = ['emitente' => (object) ['nome' => 'Oficina ' . $xss, 'telefone' => '(54) 3333-4444'], 'nome_sistema' => 'Mecanica'];
        $link = (object) ['situacao' => 'pendente', 'expira_em' => '2026-12-20 10:00:00', 'respondido_em' => null];

        $pendente = $this->renderizar('aprovacao/ver', $pendenteDados = $base + [
            'estado' => 'pendente',
            'link' => $link,
            'token' => str_repeat('a', 64),
            'os' => (object) ['idOs' => 5, 'nomeCliente' => 'Ana ' . $xss, 'laudoTecnico' => '<p>Pastilha <b>gasta</b></p>' . $xss, 'veiculo_placa' => 'ABC1D23', 'veiculo_marca' => 'Fiat', 'veiculo_modelo' => 'Uno'],
            'produtos' => [(object) ['descricao' => 'Filtro ' . $xss, 'quantidade' => '2', 'preco' => '25', 'subTotal' => '50']],
            'servicos' => [(object) ['nome' => 'Troca de óleo', 'quantidade' => '1', 'preco' => '80', 'subTotal' => '80']],
            'totais' => ['total' => 120.0, 'bruto' => 130.0, 'desconto' => 10.0],
            'revisao' => ['pneus' => ['estado' => 'trocar', 'obs' => 'Careca ' . $xss]],
        ]);

        $this->assertStringNotContainsString('<script>', $pendente);
        $this->assertStringContainsString('Orçamento da OS #5', $pendente);
        $this->assertStringContainsString('2 × Filtro &lt;script&gt;', $pendente);
        $this->assertStringContainsString('R$ 120,00', $pendente);
        $this->assertStringContainsString('Pneus e calibragem', $pendente);
        $this->assertStringContainsString('<b>gasta</b>', $pendente, 'Laudo passa pelo HTMLPurifier.');
        $this->assertStringContainsString('name="decisao" value="aprovar"', $pendente);
        $this->assertStringContainsString('name="token" value="' . str_repeat('a', 64) . '"', $pendente);
        $this->assertStringContainsString('ABC1D23', $pendente);
        $this->assertStringContainsString('data-assinatura-quadro', $pendente);
        $this->assertStringContainsString('data-module="aprovacao/assinar"', $pendente);
        $this->assertMatchesRegularExpression('/data-assinatura-erro hidden/', $pendente, 'Sem erro, o aviso fica escondido.');

        $comErro = $this->renderizar('aprovacao/ver', ['erro' => 'Assine ' . $xss, 'observacao' => 'Recado ' . $xss] + $pendenteDados);
        $this->assertStringNotContainsString('<script>alert', $comErro);
        $this->assertStringContainsString('Assine &lt;script&gt;', $comErro);
        $this->assertStringContainsString('Recado &lt;script&gt;', $comErro);
        $this->assertDoesNotMatchRegularExpression('/data-assinatura-erro hidden/', $comErro);

        foreach (['aprovou', 'recusou', 'indisponivel', 'invalido'] as $estado) {
            $html = $this->renderizar('aprovacao/ver', $base + ['estado' => $estado, 'link' => (object) ['respondido_em' => '2026-12-05 10:00:00']]);
            $this->assertStringNotContainsString('<script>', $html, $estado);
            $this->assertStringNotContainsString('name="decisao"', $html, $estado);
        }
    }

    public function testQuadroDaOsMostraOLinkSoLogoDepoisDeGerar(): void
    {
        $xss = '<script>alert(1)</script>';
        $dados = [
            'os' => (object) ['idOs' => 5, 'nomeCliente' => 'Ana ' . $xss],
            'pode' => ['editar' => true],
            'aprovacao' => (object) ['situacao' => 'pendente', 'criado_em' => '2026-12-04 10:00:00', 'expira_em' => '2099-12-19 10:00:00'],
            'aprovacao_link' => 'http://mapos.test/index.php/orcamento/' . str_repeat('b', 64),
            'whatsapp' => ['telefone' => '5554999998888'],
            'emitente' => (object) ['nome' => 'Oficina'],
        ];

        $novo = $this->renderizar('os/partes/aprovacao', $dados);
        $this->assertStringNotContainsString('<script', $novo);
        $this->assertStringContainsString('value="http://mapos.test/index.php/orcamento/' . str_repeat('b', 64) . '"', $novo);
        $this->assertStringContainsString('https://wa.me/5554999998888?text=', $novo);
        $this->assertStringContainsString('Gerar novo link', $novo);

        $depois = $this->renderizar('os/partes/aprovacao', ['aprovacao_link' => null] + $dados);
        $this->assertStringNotContainsString('orcamento/', $depois, 'Sem o link inteiro depois de recarregar.');
        $this->assertStringContainsString('Aguardando o cliente', $depois);

        $respondido = $this->renderizar('os/partes/aprovacao', ['aprovacao_link' => null, 'pode' => ['editar' => false], 'aprovacao' => (object) ['situacao' => 'recusou', 'criado_em' => '2026-12-04 10:00:00', 'expira_em' => '2099-12-19 10:00:00', 'respondido_em' => '2026-12-05 11:00:00', 'ip' => '1.2.3.4', 'observacao' => 'Caro ' . $xss, 'total' => '120.00', 'assinatura' => 'data:image/png;base64,AAAA"' . $xss]] + $dados);
        $this->assertStringContainsString('O cliente recusou em 05/12/2026', $respondido);
        $this->assertStringContainsString('Caro &lt;script&gt;', $respondido);
        $this->assertStringContainsString('alt="Assinatura do cliente na aprovação"', $respondido);
        $this->assertStringNotContainsString('<script', $respondido);
        $this->assertStringNotContainsString('os/gerarAprovacao', $respondido, 'Sem o botão com a OS fechada.');

        $nada = $this->renderizar('os/partes/aprovacao', ['aprovacao' => null, 'aprovacao_link' => null, 'pode' => ['editar' => false]] + $dados);
        $this->assertSame('', trim($nada));
    }

    public function testLinhaDoTempoDizQueFoiOClienteNoLink(): void
    {
        $mudanca = static fn (?string $origem, ?int $usuario) => (object) ['status_novo' => 'Aprovado', 'status_novo_cor' => null, 'status_anterior' => 'Orçamento', 'autor' => null, 'usuarios_id' => $usuario, 'data_hora' => '2026-12-04 14:16:00', 'origem' => $origem];

        $html = $this->renderizar('os/partes/historico', ['historico_disponivel' => true, 'historico' => [$mudanca('link', null), $mudanca('cliente', null), $mudanca(null, null), $mudanca('painel', 7)]]);

        $this->assertStringContainsString('Cliente no link de aprovação · 04/12/2026', $html);
        $this->assertStringContainsString('Cliente pela área do cliente · 04/12/2026', $html);
        $this->assertStringContainsString('Cliente, pela área do cliente · 04/12/2026', $html, 'Linha antiga, sem origem.');
        $this->assertStringContainsString('Usuário removido · 04/12/2026', $html);
        $this->assertStringNotContainsString('área do cliente pela', $html);
    }

    // --- WhatsApp automático (Mecanica) ----------------------------------

    public function testComWhatsAppLigadoOLinkEOAvisoVaoParaAFila(): void
    {
        $this->criarBanco();
        $this->db->query('CREATE TABLE configuracoes (idConfig INTEGER PRIMARY KEY AUTOINCREMENT, config VARCHAR(20), valor TEXT)');
        $this->db->query('CREATE TABLE clientes (idClientes INTEGER PRIMARY KEY AUTOINCREMENT, nomeCliente TEXT, celular TEXT, telefone TEXT)');
        $migration = new Migration_create_whatsapp_fila();
        $migration->db = $this->db;
        $migration->up();
        foreach (['whats_auto_orcamento' => '1', 'whats_aviso_oficina' => '1', 'whats_numero_oficina' => '(54) 9911-2233'] as $chave => $valor) {
            $this->db->insert('configuracoes', ['config' => $chave, 'valor' => $valor]);
        }
        $env = ['EVOLUTION_API_URL' => 'https://evo.test', 'EVOLUTION_API_KEY' => 'chave', 'EVOLUTION_INSTANCIA' => 'mecanica'];
        $_ENV += $env;

        try {
            $model = $this->osModel();
            $this->db->query("UPDATE os SET nomeCliente = 'Ana Souza' WHERE idOs = 1");
            $controller = $this->os($model, ['idOs' => '1']);
            $controller->gerarAprovacao();
            $this->assertSame(['aprovacao', 'whatsapp'], $controller->partes);
            $this->assertStringContainsString('não tem celular válido', json_decode($controller->output->corpo, true)['message'], 'A OS do teste não tem celular.');

            $token = $this->link(1);
            $pagina = $this->pagina($model, ['token' => $token, 'decisao' => 'recusar', 'observacao' => 'Caro'], 'post');
            $pagina->responder();
        } finally {
            foreach (array_keys($env) as $chave) {
                unset($_ENV[$chave]);
            }
        }

        $fila = $this->db->order_by('id', 'asc')->get('whatsapp_fila')->result();
        $this->assertSame(['orcamento', 'aviso'], array_column($fila, 'tipo'));
        $this->assertSame('erro', $fila[0]->situacao);
        $this->assertStringContainsString('Olá Ana! O orçamento da OS #1 está pronto.', $fila[0]->texto);
        $this->assertSame('pendente', $fila[1]->situacao);
        $this->assertSame('555499112233', $fila[1]->numero);
        $this->assertSame("Ana Souza recusou o orçamento da OS #1 (R$ 315,00).\n\nRecado: Caro\n\nhttp://mapos.test/index.php/os/visualizar/1", $fila[1]->texto);
    }
}
