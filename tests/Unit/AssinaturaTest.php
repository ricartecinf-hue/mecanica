<?php

require_once APPPATH . 'libraries/Asaas_assinatura.php';
require_once APPPATH . 'models/Assinatura_model.php';
require_once APPPATH . 'controllers/Assinatura.php';

if (! function_exists('site_url')) {
    function site_url($uri = '')
    {
        return 'http://mapos.test/index.php/' . ltrim((string) $uri, '/');
    }
}

if (! function_exists('log_message')) {
    function log_message($nivel, $mensagem)
    {
    }
}

/**
 * Mensalidade da instalação (Mecanica): regras, cliente do Asaas com HTTP
 * falso, situação gravada em configuracoes, webhook (token errado, outro
 * cliente, cliente certo), bloqueio do painel e as telas. Dados fictícios.
 */
final class AssinaturaTest extends MaposTestCase
{
    private const ENV = ['ASSINATURA_ASAAS_API_KEY' => 'chave', 'ASSINATURA_ASAAS_WEBHOOK_TOKEN' => 'tok', 'ASSINATURA_ADMIN_SENHA' => 'senha'];

    private const DOC = '11144477735';

    protected function tearDown(): void
    {
        foreach (array_keys(self::ENV) as $chave) {
            unset($_ENV[$chave]);
        }
        parent::tearDown();
    }

    // --- Regras ----------------------------------------------------------

    public function testConfiguracaoEBloqueio(): void
    {
        $this->assertNull(assinaturaAsaas([]));
        $this->assertSame('https://api.asaas.com/v3', assinaturaAsaas(self::ENV)['url']);
        $this->assertSame('https://api-sandbox.asaas.com/v3', assinaturaAsaas(['ASSINATURA_ASAAS_SANDBOX' => 'true'] + self::ENV)['url']);

        $this->assertTrue(assinaturaBloqueia(['assinatura_situacao' => 'inadimplente'], self::ENV));
        $this->assertFalse(assinaturaBloqueia(['assinatura_situacao' => 'inadimplente'], []), 'Sem a chave do Asaas, nunca bloqueia.');
        foreach (['ativo', 'pendente', 'sem_assinatura', ''] as $situacao) {
            $this->assertFalse(assinaturaBloqueia(['assinatura_situacao' => $situacao], self::ENV), $situacao);
        }

        $env = ['ASSINATURA_ISENTOS' => ' Suporte@Exemplo.test , outro@exemplo.test'] + self::ENV;
        $this->assertTrue(assinaturaIsento('suporte@exemplo.test', $env));
        $this->assertTrue(assinaturaIsento('OUTRO@exemplo.test ', $env));
        $this->assertFalse(assinaturaIsento('cliente@exemplo.test', $env), 'Quem não está na lista continua bloqueado.');
        $this->assertFalse(assinaturaIsento('suporte@exemplo.test', self::ENV), 'Sem a lista, ninguém é isento.');
        $this->assertFalse(assinaturaIsento('', ['ASSINATURA_ISENTOS' => ','] + self::ENV));
        $this->assertFalse(assinaturaIsento(null, $env));

        $this->assertTrue(assinaturaConfere('tok', 'tok'));
        $this->assertFalse(assinaturaConfere('tok', 'TOK'));
        $this->assertFalse(assinaturaConfere('', ''), 'Segredo vazio nunca confere.');
        $this->assertFalse(assinaturaConfere('tok', null));
        $this->assertFalse(assinaturaConfere('tok', ['tok']));
    }

    public function testSituacaoPelasFaturas(): void
    {
        $this->assertSame('inadimplente', assinaturaSituacao(true, true, 'ativo'));
        $this->assertSame('ativo', assinaturaSituacao(false, true, 'inadimplente'));
        $this->assertSame('pendente', assinaturaSituacao(false, false, 'pendente'));
        $this->assertSame('pendente', assinaturaSituacao(false, false, 'inadimplente'), 'Vencida apagada ou estornada sem outra paga.');
        $this->assertSame('ativo', assinaturaSituacao(false, false, 'ativo'));
    }

    public function testFormularioDaAssinatura(): void
    {
        [$dados, $erros] = assinaturaDadosDoFormulario(['nome' => ' Oficina ', 'email' => 'a@b.com', 'documento' => '111.444.777-35', 'valor' => '75,00', 'forma' => 'CREDIT_CARD', 'vencimento' => '2026-12-07'], '2026-12-06');
        $this->assertSame([], $erros);
        $this->assertSame(['nome' => 'Oficina', 'email' => 'a@b.com', 'documento' => self::DOC, 'valor' => '75.00', 'forma' => 'CREDIT_CARD', 'vencimento' => '2026-12-07'], $dados);
        $this->assertSame('1234.5', assinaturaDadosDoFormulario(['valor' => '1.234,5'])[0]['valor']);
        $this->assertSame('75.5', assinaturaDadosDoFormulario(['valor' => '75.5'])[0]['valor']);

        [, $erros] = assinaturaDadosDoFormulario(['email' => 'x', 'documento' => '123', 'valor' => '1', 'forma' => 'DINHEIRO', 'vencimento' => '2026-12-05'], '2026-12-06');
        $this->assertSame(['nome', 'email', 'documento', 'valor', 'forma', 'vencimento'], array_keys($erros));
        [, $erros] = assinaturaDadosDoFormulario(['vencimento' => '2026-02-30'], '2026-01-01');
        $this->assertArrayHasKey('vencimento', $erros);
    }

    // --- Asaas (HTTP falso) ----------------------------------------------

    private function asaas(array $respostas, array &$chamadas): Asaas_assinatura
    {
        return new Asaas_assinatura(assinaturaAsaas(self::ENV), function (string $metodo, string $url, array $cabecalhos, ?string $corpo) use (&$respostas, &$chamadas) {
            $chamadas[] = [$metodo, $url, $corpo === null ? null : json_decode($corpo, true)];
            $this->assertContains('access_token: chave', $cabecalhos);

            return array_shift($respostas) ?? [500, null];
        });
    }

    public function testAssinarCriaClienteEAssinatura(): void
    {
        $chamadas = [];
        $resultado = $this->asaas([
            [200, ['id' => 'cus_1']],
            [200, ['id' => 'sub_1']],
            [200, ['totalCount' => 0, 'data' => []]],
            [200, ['totalCount' => 1, 'data' => [['invoiceUrl' => 'https://www.asaas.com/i/abc']]]],
        ], $chamadas)->assinar(['nome' => 'Oficina', 'email' => 'a@b.com', 'documento' => self::DOC, 'valor' => '75.00', 'forma' => 'CREDIT_CARD', 'vencimento' => '2026-12-07'], 'Mensalidade Mecanica');

        $this->assertSame(['cliente' => 'cus_1', 'assinatura' => 'sub_1', 'link' => 'https://www.asaas.com/i/abc'], $resultado);
        $this->assertSame(['POST', 'https://api.asaas.com/v3/customers', ['name' => 'Oficina', 'email' => 'a@b.com', 'cpfCnpj' => self::DOC]], $chamadas[0]);
        $this->assertEquals(['customer' => 'cus_1', 'billingType' => 'CREDIT_CARD', 'value' => 75, 'nextDueDate' => '2026-12-07', 'cycle' => 'MONTHLY', 'description' => 'Mensalidade Mecanica'], $chamadas[1][2]);
        $this->assertStringContainsString('status=OVERDUE', $chamadas[2][1], 'A fatura vencida vem antes da próxima.');
        $this->assertStringContainsString('status=PENDING', $chamadas[3][1]);

        $chamadas = [];
        $recusado = $this->asaas([[400, ['errors' => [['description' => 'CPF inválido']]]]], $chamadas)->assinar(['nome' => 'x', 'email' => 'a@b.com', 'documento' => '1', 'valor' => '75', 'forma' => 'PIX', 'vencimento' => '2026-12-07'], 'd');
        $this->assertSame(['erro' => 'O Asaas recusou o cliente: CPF inválido'], $recusado);
    }

    public function testSituacaoNoAsaasELinkSeguro(): void
    {
        $chamadas = [];
        $this->assertSame('inadimplente', $this->asaas([[200, ['totalCount' => 1]]], $chamadas)->situacao('cus_1', 'ativo'));
        $this->assertSame('ativo', $this->asaas([[200, ['totalCount' => 0]], [200, ['totalCount' => 1]], [200, ['totalCount' => 0]]], $chamadas)->situacao('cus_1', 'inadimplente'));
        $this->assertNull($this->asaas([[500, null]], $chamadas)->situacao('cus_1', 'ativo'), 'Asaas fora: não muda nada.');

        $this->assertNull($this->asaas([[200, ['data' => [['invoiceUrl' => 'javascript:alert(1)']]]], [200, ['data' => []]]], $chamadas)->faturaEmAberto('cus_1'));
    }

    // --- Situação gravada --------------------------------------------------

    private function criarBanco(array $valores = []): Assinatura_model
    {
        $this->db->query('CREATE TABLE configuracoes (idConfig INTEGER PRIMARY KEY AUTOINCREMENT, config VARCHAR(30), valor TEXT)');
        $this->db->insert('configuracoes', ['config' => 'app_name', 'valor' => 'Mecanica']);
        $model = new Assinatura_model($this->db);
        $model->gravar($valores);

        return $model;
    }

    public function testLerGravarEConferir(): void
    {
        $model = $this->criarBanco();
        $this->assertSame('sem_assinatura', $model->ler()['assinatura_situacao']);
        $chamadas = [];
        $this->assertNull($model->conferir($this->asaas([], $chamadas)), 'Sem assinatura não pergunta ao Asaas.');
        $this->assertSame([], $chamadas);

        $model->gravar(['assinatura_cliente' => 'cus_1', 'assinatura_situacao' => 'ativo', 'outra' => 'x']);
        $model->gravar(['assinatura_situacao' => 'pendente']);
        $this->assertSame(1, (int) $this->db->where('config', 'assinatura_situacao')->count_all_results('configuracoes'), 'Grava por cima.');
        $this->assertSame(0, (int) $this->db->where('config', 'outra')->count_all_results('configuracoes'));

        $this->assertSame('inadimplente', $model->conferir($this->asaas([[200, ['totalCount' => 2]]], $chamadas)));
        $this->assertSame('inadimplente', $model->ler()['assinatura_situacao']);
        $this->assertNotSame('', $model->ler()['assinatura_conferida']);

        $this->assertNull($model->conferir($this->asaas([[0, null]], $chamadas)));
        $this->assertSame('inadimplente', $model->ler()['assinatura_situacao'], 'Sem resposta, mantém.');
    }

    // --- Webhook -----------------------------------------------------------

    private function webhook(Assinatura_model $model, ?string $token, array $evento, array $respostasAsaas = []): object
    {
        $_ENV += self::ENV;
        $controller = new class($model, $respostasAsaas) extends Assinatura {
            public $input;

            public $output;

            public function __construct(private Assinatura_model $model, private array $respostas)
            {
            }

            protected function assinaturas(): Assinatura_model
            {
                return $this->model;
            }

            protected function asaas(array $config): Asaas_assinatura
            {
                $respostas = $this->respostas;

                return new Asaas_assinatura($config, static function () use (&$respostas) {
                    return array_shift($respostas) ?? [500, null];
                });
            }
        };
        $controller->input = new class($token, (string) json_encode($evento)) {
            public string $raw_input_stream;

            public function __construct(private ?string $token, string $corpo)
            {
                $this->raw_input_stream = $corpo;
            }

            public function method()
            {
                return 'post';
            }

            public function get_request_header($nome)
            {
                return $nome === 'asaas-access-token' ? $this->token : null;
            }
        };
        $controller->output = $this->saida();
        $controller->webhook();

        return $controller->output;
    }

    private function saida(): object
    {
        return new class() {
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

            public function _display()
            {
            }
        };
    }

    public function testWebhook(): void
    {
        $model = $this->criarBanco(['assinatura_cliente' => 'cus_1', 'assinatura_situacao' => 'ativo']);
        $vencida = ['event' => 'PAYMENT_OVERDUE', 'payment' => ['customer' => 'cus_1']];

        $this->assertSame(401, $this->webhook($model, 'errado', $vencida, [[200, ['totalCount' => 1]]])->status);
        $this->assertSame(401, $this->webhook($model, null, $vencida)->status);
        $this->assertSame('ativo', $model->ler()['assinatura_situacao']);

        $outro = $this->webhook($model, 'tok', ['event' => 'PAYMENT_OVERDUE', 'payment' => ['customer' => 'cus_de_outro_sistema']], [[200, ['totalCount' => 1]]]);
        $this->assertSame(200, $outro->status, 'O Asaas não pode receber erro, senão para a fila.');
        $this->assertStringContainsString('ignorado', $outro->corpo);
        $this->assertSame('ativo', $model->ler()['assinatura_situacao']);

        $this->assertSame(200, $this->webhook($model, 'tok', $vencida, [[200, ['totalCount' => 1]]])->status);
        $this->assertSame('inadimplente', $model->ler()['assinatura_situacao']);

        $this->webhook($model, 'tok', ['event' => 'PAYMENT_RECEIVED', 'payment' => ['customer' => 'cus_1']], [[200, ['totalCount' => 0]], [200, ['totalCount' => 1]], [200, ['totalCount' => 0]]]);
        $this->assertSame('ativo', $model->ler()['assinatura_situacao'], 'Pagou: libera.');
    }

    // --- Bloqueio do painel --------------------------------------------------

    private function painel(string $situacao, bool $ajax, ?string $email = null): object
    {
        $controller = new class() extends MY_Controller {
            public $input;

            public $output;

            public $load;

            public $session;

            public bool $encerrou = false;

            public function __construct()
            {
            }

            public function exigir(): void
            {
                $this->exigirMensalidadeEmDia();
            }

            protected function encerrar()
            {
                $this->encerrou = true;
            }
        };
        $controller->data['configuration'] = ['assinatura_situacao' => $situacao, 'assinatura_cliente' => '', 'app_name' => 'Mecanica'];
        $controller->input = new class($ajax) {
            public function __construct(private bool $ajax)
            {
            }

            public function is_ajax_request()
            {
                return $this->ajax;
            }
        };
        $controller->output = $this->saida();
        $controller->load = new class() {
            public ?string $view = null;

            public array $dados = [];

            public function helper($nome)
            {
            }

            public function view($nome, $dados = [], $retornar = false)
            {
                $this->view = $nome;
                $this->dados = $dados;

                return '<p>suspensa</p>';
            }
        };
        $controller->session = new class($email) {
            public function __construct(private ?string $email)
            {
            }

            public function userdata($chave)
            {
                return match ($chave) {
                    'nome_admin' => 'Fulano de Tal',
                    'email_admin' => $this->email,
                    default => null,
                };
            }
        };
        $controller->exigir();

        return $controller;
    }

    public function testPainelBloqueadoSoComMensalidadeAtrasada(): void
    {
        $_ENV += self::ENV;

        $this->assertFalse($this->painel('ativo', false)->encerrou);
        $this->assertFalse($this->painel('pendente', false)->encerrou);

        $tela = $this->painel('inadimplente', false);
        $this->assertTrue($tela->encerrou);
        $this->assertSame(402, $tela->output->status);
        $this->assertSame('assinatura/suspensa', $tela->load->view);
        $this->assertNull($tela->load->dados['link'], 'Sem cliente no Asaas, sem link.');

        $ajax = $this->painel('inadimplente', true);
        $this->assertSame(402, $ajax->output->status);
        $this->assertStringContainsString('suspenso', json_decode($ajax->output->corpo, true)['message']);

        $_ENV['ASSINATURA_ISENTOS'] = 'suporte@exemplo.test';
        $this->assertFalse($this->painel('inadimplente', false, 'Suporte@Exemplo.test')->encerrou, 'O suporte entra mesmo com a mensalidade atrasada.');
        $this->assertTrue($this->painel('inadimplente', false, 'dono@exemplo.test')->encerrou, 'Quem não está na lista continua bloqueado.');
        unset($_ENV['ASSINATURA_ISENTOS']);

        unset($_ENV['ASSINATURA_ASAAS_API_KEY']);
        $this->assertFalse($this->painel('inadimplente', false)->encerrou, 'Sem o Asaas configurado, não bloqueia.');
    }

    // --- Telas ---------------------------------------------------------------

    private function renderizar(string $view, array $variaveis): string
    {
        return (function () use ($view, $variaveis) {
            extract($variaveis);
            ob_start();
            include APPPATH . 'views' . DIRECTORY_SEPARATOR . $view . '.php';

            return (string) ob_get_clean();
        })->call(new class() {
            public object $security;

            public function __construct()
            {
                $this->security = new class() {
                    public function get_csrf_token_name()
                    {
                        return 'csrf';
                    }

                    public function get_csrf_hash()
                    {
                        return 'h';
                    }
                };
            }
        });
    }

    public function testTelas(): void
    {
        $xss = '<script>alert(1)</script>';
        $suspensa = $this->renderizar('assinatura/suspensa', ['link' => 'https://www.asaas.com/i/abc"' . $xss, 'nome_sistema' => 'Mecanica', 'nome_usuario' => 'Fulano ' . $xss]);
        $this->assertStringNotContainsString('<script>', $suspensa);
        $this->assertStringContainsString('Acesso suspenso', $suspensa);
        $this->assertStringContainsString('Pagar a mensalidade', $suspensa);
        $this->assertStringContainsString('assinatura/conferir', $suspensa);

        $base = ['erro' => null, 'erros' => [], 'post' => [], 'link' => null, 'aviso' => null, 'sandbox' => false, 'webhook' => 'http://x/assinatura/webhook',
            'assinatura' => ['assinatura_cliente' => '', 'assinatura_id' => '', 'assinatura_situacao' => 'sem_assinatura', 'assinatura_valor' => '', 'assinatura_forma' => '', 'assinatura_conferida' => ''],
            'emitente' => (object) ['nome' => 'Oficina ' . $xss, 'email' => 'a@b.com', 'cnpj' => '1']];

        $fora = $this->renderizar('assinatura/admin', ['logado' => false] + $base);
        $this->assertStringContainsString('name="senha"', $fora);
        $this->assertStringNotContainsString('Criar a assinatura', $fora, 'Sem a senha, nada da assinatura.');
        $this->assertStringNotContainsString('assinatura/webhook', $fora);

        $dentro = $this->renderizar('assinatura/admin', ['logado' => true] + $base);
        $this->assertStringNotContainsString('<script>', $dentro);
        $this->assertStringContainsString('Criar a assinatura', $dentro);
        $this->assertMatchesRegularExpression('/value="CREDIT_CARD"[^>]*selected/', $dentro);

        $criada = $this->renderizar('assinatura/admin', ['logado' => true, 'link' => 'https://www.asaas.com/i/abc', 'assinatura' => ['assinatura_id' => 'sub_1', 'assinatura_situacao' => 'pendente', 'assinatura_valor' => '75.00', 'assinatura_forma' => 'CREDIT_CARD'] + $base['assinatura']] + $base);
        $this->assertStringNotContainsString('Criar a assinatura', $criada, 'Uma assinatura por instalação.');
        $this->assertStringContainsString('R$ 75,00 por mês', $criada);
        $this->assertStringContainsString('Aguardando o 1º pagamento', $criada);
    }
}
