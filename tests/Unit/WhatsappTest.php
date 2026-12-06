<?php

require_once APPPATH . 'models/Os_model.php';
require_once APPPATH . 'models/Os_aprovacao_model.php';
require_once APPPATH . 'models/Whatsapp_model.php';
require_once APPPATH . 'libraries/Evolution.php';
require_once APPPATH . 'controllers/Whatsapp.php';
require_once APPPATH . 'database/migrations/20261208000000_create_whatsapp_fila.php';

if (! function_exists('log_info')) {
    function log_info($task)
    {
    }
}

if (! function_exists('site_url')) {
    function site_url($uri = '')
    {
        return 'http://mapos.test/index.php/' . ltrim((string) $uri, '/');
    }
}

/**
 * Mensagens automáticas por WhatsApp (Mecanica): regras, fila no SQLite
 * (ligada/desligada, número inválido, carro pronto só ao entrar em
 * Finalizada, envio com nova tentativa, desconectado, vencida), cliente da
 * Evolution com HTTP falso, a aba das configurações, a conexão negada e a
 * lista na OS.
 */
final class WhatsappTest extends MaposTestCase
{
    private const ENV = ['EVOLUTION_API_URL' => 'https://evo.test/', 'EVOLUTION_API_KEY' => 'chave', 'EVOLUTION_INSTANCIA' => 'mecanica'];

    // --- Regras ----------------------------------------------------------

    public function testNumeroDoCliente(): void
    {
        $this->assertSame('5554999990626', whatsappNumero('(54) 99999-0626'));
        $this->assertSame('555499112233', whatsappNumero('54 9911-2233'));
        $this->assertSame('5554999990626', whatsappNumero('0 54 99999-0626'), 'Tira o 0 do DDD.');
        $this->assertSame('5555999990626', whatsappNumero('55 99999-0626'), '55 também é DDD (Santa Maria).');
        $this->assertSame('5554999990626', whatsappNumero('+55 54 99999-0626'));
        $this->assertNull(whatsappNumero('9999-0626'), 'Sem DDD não envia.');
        $this->assertNull(whatsappNumero('4454999990626'), 'Outro país não.');
        $this->assertNull(whatsappNumero(''));
        $this->assertNull(whatsappNumero(null));
        $this->assertNull(whatsappNumero(['54999990626']));
    }

    public function testEvolutionNoEnv(): void
    {
        $this->assertSame(['url' => 'https://evo.test', 'chave' => 'chave', 'instancia' => 'mecanica'], whatsappEvolution(self::ENV));
        $this->assertNull(whatsappEvolution([]));
        $this->assertNull(whatsappEvolution(['EVOLUTION_API_KEY' => ''] + self::ENV));
        $this->assertNull(whatsappEvolution(['EVOLUTION_API_URL' => 'evo.test'] + self::ENV));
        $this->assertNull(whatsappEvolution(['EVOLUTION_INSTANCIA' => '../outra'] + self::ENV), 'A instância vai no caminho da URL.');
    }

    public function testTentativasETextos(): void
    {
        $this->assertSame(1060, whatsappProximaTentativa(1, 1000));
        $this->assertSame(4600, whatsappProximaTentativa(4, 1000));
        $this->assertNull(whatsappProximaTentativa(5, 1000));

        $this->assertSame("Olá Ana! Seu veículo Uno (ABC1D23) está pronto (OS #12).\n\nJá pode passar para retirar.\n\nSS Motores", whatsappTextoPronto('Ana Souza', 12, 'Uno (ABC1D23)', 'SS Motores'));
        $this->assertStringStartsWith('Olá! Seu veículo está pronto', whatsappTextoPronto('', 12, '', ''));
        $this->assertSame("Ana aprovou o orçamento da OS #12 (R$ 100,00).\n\nRecado: Pode fazer\n\nhttp://x/os/12", whatsappTextoAviso(true, 'Ana', 12, 'R$ 100,00', ' Pode fazer ', 'http://x/os/12'));
        $this->assertStringContainsString('recusou', whatsappTextoAviso(false, 'Ana', 12, 'R$ 1,00', '', 'l'));
        $this->assertStringNotContainsString('Recado', whatsappTextoAviso(false, 'Ana', 12, 'R$ 1,00', '', 'l'));
    }

    // --- Fila ------------------------------------------------------------

    private function criarBanco(array $ligadas = ['orcamento', 'pronto', 'aviso']): void
    {
        OsStatusTabela::criar($this->db);
        $this->db->query('CREATE TABLE configuracoes (idConfig INTEGER PRIMARY KEY AUTOINCREMENT, config VARCHAR(20), valor TEXT)');
        $this->db->query('CREATE TABLE clientes (idClientes INTEGER PRIMARY KEY AUTOINCREMENT, nomeCliente TEXT, celular TEXT, telefone TEXT)');
        $this->db->query('CREATE TABLE veiculos (id INTEGER PRIMARY KEY AUTOINCREMENT, placa TEXT, modelo TEXT)');
        $this->db->query('CREATE TABLE emitente (id INTEGER PRIMARY KEY AUTOINCREMENT, nome TEXT)');
        $this->db->query('CREATE TABLE os (idOs INTEGER PRIMARY KEY AUTOINCREMENT, clientes_id INTEGER, veiculos_id INTEGER, status_id INTEGER)');
        $this->db->query('CREATE TABLE os_historico (idHistorico INTEGER PRIMARY KEY AUTOINCREMENT, os_id INTEGER, status_anterior_id INTEGER, status_novo_id INTEGER, usuarios_id INTEGER, data_hora TEXT, origem TEXT)');
        $migration = new Migration_create_whatsapp_fila();
        $migration->db = $this->db;
        $migration->up();

        $this->db->insert('emitente', ['nome' => 'SS Motores']);
        $this->db->insert('clientes', ['nomeCliente' => 'Ana Souza', 'celular' => '(54) 99999-0626', 'telefone' => '']);
        $this->db->insert('clientes', ['nomeCliente' => 'Beto', 'celular' => '', 'telefone' => '3333-4444']);
        $this->db->insert('veiculos', ['placa' => 'ABC1D23', 'modelo' => 'Uno']);
        $this->db->insert('os', ['clientes_id' => 1, 'veiculos_id' => 1, 'status_id' => OsStatusTabela::id('Em Andamento')]);
        $this->db->insert('os', ['clientes_id' => 2, 'veiculos_id' => null, 'status_id' => OsStatusTabela::id('Em Andamento')]);
        foreach (WHATSAPP_CHAVES as $tipo => $chave) {
            $this->db->insert('configuracoes', ['config' => $chave, 'valor' => in_array($tipo, $ligadas, true) ? '1' : '0']);
        }
        $this->db->insert('configuracoes', ['config' => 'whats_numero_oficina', 'valor' => '(54) 9911-2233']);
    }

    private function fila(): Whatsapp_model
    {
        return new Whatsapp_model($this->db);
    }

    private function mensagens(): array
    {
        return $this->db->order_by('id', 'asc')->get('whatsapp_fila')->result();
    }

    public function testEnfileiraSoLigadaEConfigurada(): void
    {
        $this->criarBanco(['orcamento']);

        $this->assertNull($this->fila()->enfileirar(1, 'orcamento', '54999990626', 'oi', []), 'Sem Evolution no .env.');
        $this->assertNull($this->fila()->enfileirar(1, 'pronto', '54999990626', 'oi', self::ENV), 'Desligada.');
        $this->assertNull($this->fila()->enfileirar(1, 'outro', '54999990626', 'oi', self::ENV));
        $this->assertSame([], $this->mensagens());

        $id = $this->fila()->enfileirar(1, 'orcamento', '(54) 99999-0626', 'oi', self::ENV);
        $this->assertSame(1, $id);
        $mensagem = $this->mensagens()[0];
        $this->assertSame('pendente', $mensagem->situacao);
        $this->assertSame('5554999990626', $mensagem->numero);

        $this->fila()->enfileirar(1, 'orcamento', '3333-4444', 'oi', self::ENV);
        $this->assertSame('erro', $this->mensagens()[1]->situacao, 'Sem celular fica registrado como não enviada.');
        $this->assertSame('Cliente sem celular válido.', $this->mensagens()[1]->erro);
    }

    public function testCarroProntoSoAoEntrarEmFinalizada(): void
    {
        $this->criarBanco();
        $fila = $this->fila();
        $andamento = OsStatusTabela::id('Em Andamento');
        $finalizado = OsStatusTabela::id('Finalizado');

        $fila->aoMudarStatus(1, OsStatusTabela::id('Orçamento'), $andamento, self::ENV);
        $fila->aoMudarStatus(1, null, $finalizado, self::ENV);
        $this->assertSame([], $this->mensagens(), 'Só a entrada em Finalizada; OS criada já finalizada não avisa.');

        $fila->aoMudarStatus(1, $andamento, $finalizado, self::ENV);
        $fila->aoMudarStatus(1, $finalizado, OsStatusTabela::id('Faturado'), self::ENV);
        $mensagens = $this->mensagens();
        $this->assertCount(1, $mensagens);
        $this->assertSame('pronto', $mensagens[0]->tipo);
        $this->assertSame(1, (int) $mensagens[0]->os_id);
        $this->assertSame("Olá Ana! Seu veículo Uno (ABC1D23) está pronto (OS #1).\n\nJá pode passar para retirar.\n\nSS Motores", $mensagens[0]->texto);

        $fila->aoMudarStatus(2, $andamento, $finalizado, self::ENV);
        $this->assertSame('erro', $this->mensagens()[1]->situacao, 'Cliente só com fixo de 8 dígitos.');
    }

    public function testCarroProntoDesligadoOuSemTabela(): void
    {
        $this->criarBanco(['orcamento', 'aviso']);
        $this->fila()->aoMudarStatus(1, OsStatusTabela::id('Em Andamento'), OsStatusTabela::id('Finalizado'), self::ENV);
        $this->assertSame([], $this->mensagens());

        $this->db->query('DROP TABLE whatsapp_fila');
        $this->db->data_cache = [];
        $this->fila()->aoMudarStatus(1, OsStatusTabela::id('Em Andamento'), OsStatusTabela::id('Finalizado'), self::ENV);
        $this->assertSame([], $this->fila()->daOs(1), 'Sem a migration, nada quebra.');
    }

    public function testRegistrarStatusDoOsModelAvisa(): void
    {
        $this->criarBanco();
        $_ENV += self::ENV;
        $model = new class() extends Os_model {
            public function __construct()
            {
            }
        };
        $model->db = $this->db;

        try {
            $model->registrarStatus(1, OsStatusTabela::id('Em Andamento'), OsStatusTabela::id('Finalizado'), 7);
        } finally {
            foreach (array_keys(self::ENV) as $chave) {
                unset($_ENV[$chave]);
            }
        }

        $this->assertSame(1, (int) $this->db->query('SELECT COUNT(*) AS n FROM os_historico')->row()->n);
        $this->assertSame(['pronto'], array_column($this->mensagens(), 'tipo'));
    }

    public function testProcessarEnviaETentaDeNovo(): void
    {
        $this->criarBanco();
        $fila = $this->fila();
        $fila->enfileirar(1, 'orcamento', '54999990626', 'primeira', self::ENV);
        $fila->enfileirar(1, 'pronto', '54999990626', 'segunda', self::ENV);
        $agora = time();

        $enviadas = [];
        $resultado = $fila->processar(function (string $numero, string $texto) use (&$enviadas) {
            $enviadas[] = [$numero, $texto];

            return $texto === 'primeira' ? null : 'Erro 500 do servidor do WhatsApp.';
        }, static fn () => true, 20, $agora);

        $this->assertSame(['enviadas' => 1, 'falhas' => 1, 'vencidas' => 0], $resultado);
        $this->assertSame([['5554999990626', 'primeira'], ['5554999990626', 'segunda']], $enviadas);
        [$primeira, $segunda] = $this->mensagens();
        $this->assertSame('enviada', $primeira->situacao);
        $this->assertSame('pendente', $segunda->situacao);
        $this->assertSame(1, (int) $segunda->tentativas);
        $this->assertSame(date('Y-m-d H:i:s', $agora + 60), $segunda->proxima_em);

        $nada = $fila->processar(static fn () => 'não devia chamar', static fn () => true, 20, $agora + 30);
        $this->assertSame(0, $nada['falhas'], 'Antes da hora da nova tentativa, não tenta.');

        // Falha até acabar a lista de esperas: vira não enviada.
        $momento = $agora;
        foreach (WHATSAPP_ESPERAS as $espera) {
            $momento += $espera;
            $fila->processar(static fn () => 'Erro', static fn () => true, 20, $momento);
        }
        $segunda = $this->mensagens()[1];
        $this->assertSame('erro', $segunda->situacao);
        $this->assertSame(5, (int) $segunda->tentativas);
    }

    public function testDesconectadoNaoGastaTentativaEMensagemVence(): void
    {
        $this->criarBanco();
        $fila = $this->fila();
        $fila->enfileirar(1, 'pronto', '54999990626', 'oi', self::ENV);

        $resultado = $fila->processar(static fn () => 'não devia chamar', static fn () => false);
        $this->assertSame(0, $resultado['falhas']);
        $this->assertSame(0, (int) $this->mensagens()[0]->tentativas);
        $this->assertSame('pendente', $this->mensagens()[0]->situacao);

        $resultado = $fila->processar(static fn () => 'não devia chamar', static fn () => false, 20, time() + WHATSAPP_VALIDADE + 1);
        $this->assertSame(1, $resultado['vencidas']);
        $this->assertSame('erro', $this->mensagens()[0]->situacao);
    }

    public function testListaDaOsSemOAvisoDaOficina(): void
    {
        $this->criarBanco();
        $this->fila()->enfileirar(1, 'orcamento', '54999990626', 'a', self::ENV);
        $this->fila()->enfileirar(1, 'aviso', '5499112233', 'b', self::ENV);
        $this->fila()->enfileirar(2, 'pronto', '54999990626', 'c', self::ENV);

        $this->assertSame(['orcamento'], array_column($this->fila()->daOs(1), 'tipo'));
        $this->assertSame('SS Motores', $this->fila()->nomeDaOficina());
    }

    // --- Evolution (HTTP falso) -----------------------------------------

    private function evolution(array $respostas, array &$chamadas): Evolution
    {
        return new Evolution(whatsappEvolution(self::ENV), function (string $metodo, string $url, array $cabecalhos, ?string $corpo) use (&$respostas, &$chamadas) {
            $chamadas[] = [$metodo, $url, $corpo];
            $this->assertContains('apikey: chave', $cabecalhos);

            return array_shift($respostas) ?? [500, null];
        });
    }

    public function testConectarNaoPedeQrComSessaoAberta(): void
    {
        $chamadas = [];
        $resposta = $this->evolution([[200, ['instance' => ['state' => 'open']]]], $chamadas)->conectar();

        $this->assertSame(['conectado' => true], $resposta);
        $this->assertCount(1, $chamadas);
        $this->assertSame(['GET', 'https://evo.test/instance/connectionState/mecanica', null], $chamadas[0]);
    }

    public function testConectarCriaOuReconectaAInstancia(): void
    {
        $chamadas = [];
        $nova = $this->evolution([[404, null], [201, ['qrcode' => ['base64' => 'data:image/png;base64,QR']]]], $chamadas)->conectar();
        $this->assertSame(['qrcode' => 'data:image/png;base64,QR'], $nova);
        $this->assertSame('POST', $chamadas[1][0]);
        $this->assertSame(['instanceName' => 'mecanica', 'integration' => 'WHATSAPP-BAILEYS', 'qrcode' => true], json_decode($chamadas[1][2], true));

        $chamadas = [];
        $existente = $this->evolution([[200, ['instance' => ['state' => 'close']]], [403, ['response' => ['message' => ['This name "mecanica" is already in use.']]]], [200, ['pairingCode' => 'ABCD1234']]], $chamadas)->conectar('5554999990626');
        $this->assertSame(['codigo' => 'ABCD1234'], $existente);
        $this->assertSame(['GET', 'https://evo.test/instance/connect/mecanica?number=5554999990626', null], $chamadas[2]);

        $chamadas = [];
        $falha = $this->evolution([[200, ['instance' => ['state' => 'close']]], [500, ['message' => 'boom']]], $chamadas)->conectar();
        $this->assertArrayHasKey('erro', $falha);

        $chamadas = [];
        $qrEstranho = $this->evolution([[404, null], [201, ['qrcode' => ['base64' => 'javascript:alert(1)']]]], $chamadas)->conectar();
        $this->assertArrayHasKey('erro', $qrEstranho, 'Só aceita imagem em data URL.');
    }

    public function testEnviarTextoEMotivoDaFalha(): void
    {
        $chamadas = [];
        $evolution = $this->evolution([
            [201, ['key' => ['id' => 'x']]],
            [400, ['response' => ['message' => [['exists' => false, 'number' => '5554999990626']]]]],
            [0, null],
            [500, ['message' => 'Internal']],
        ], $chamadas);

        $this->assertNull($evolution->enviarTexto('5554999990626', 'Olá'));
        $this->assertSame(['POST', 'https://evo.test/message/sendText/mecanica', json_encode(['number' => '5554999990626', 'text' => 'Olá'])], $chamadas[0]);
        $this->assertSame('Este número não tem WhatsApp.', $evolution->enviarTexto('5554999990626', 'Olá'));
        $this->assertSame('Sem resposta do servidor do WhatsApp.', $evolution->enviarTexto('5554999990626', 'Olá'));
        $this->assertSame('Erro 500 do servidor do WhatsApp: Internal', $evolution->enviarTexto('5554999990626', 'Olá'));
    }

    public function testEstadoENumero(): void
    {
        $chamadas = [];
        $evolution = $this->evolution([[200, ['instance' => ['state' => 'connecting']]], [500, null], [200, ['instance' => ['instanceName' => 'mecanica']]], [200, [['ownerJid' => '5554999990626@s.whatsapp.net']]]], $chamadas);

        $this->assertSame('connecting', $evolution->estado());
        $this->assertNull($evolution->estado(), 'Servidor fora: não sabe.');
        $this->assertSame('close', $evolution->estado(), 'Instância apagada responde 200 sem estado.');
        $this->assertSame('5554999990626', $evolution->numero());
    }

    // --- Configurações e conexão -----------------------------------------

    public function testAbaDoWhatsApp(): void
    {
        $this->assertArrayHasKey('whatsapp', CONFIG_ABAS);

        [$config, $env, $erros] = configuracaoDadosDoFormulario('whatsapp', ['whats_auto_orcamento' => '1', 'whats_aviso_oficina' => '1', 'whats_numero_oficina' => '(54) 9911-2233']);
        $this->assertSame(['whats_auto_orcamento' => '1', 'whats_auto_pronto' => '0', 'whats_aviso_oficina' => '1', 'whats_numero_oficina' => '(54) 9911-2233'], $config);
        $this->assertSame([], $env, 'A chave da Evolution não passa pela tela.');
        $this->assertSame([], $erros);

        [, , $erros] = configuracaoDadosDoFormulario('whatsapp', ['whats_numero_oficina' => '123']);
        $this->assertArrayHasKey('whats_numero_oficina', $erros);

        [, , $erros] = configuracaoDadosDoFormulario('whatsapp', ['whats_aviso_oficina' => '1', 'whats_numero_oficina' => '']);
        $this->assertSame('Informe o número para receber os avisos.', $erros['whats_numero_oficina']);
    }

    private function controller(bool $permitido): object
    {
        $controller = new class() extends Whatsapp {
            public $permission;

            public $session;

            public $output;

            public $input;

            public function __construct()
            {
            }
        };
        $controller->permission = new class($permitido) {
            public function __construct(private bool $permitido)
            {
            }

            public function checkPermission($grupo, $permissao)
            {
                return $this->permitido && $permissao === 'cSistema';
            }
        };
        $controller->session = new class() {
            public function userdata($chave)
            {
                return '1';
            }
        };
        $controller->input = new class() {
            public function post($chave = null)
            {
                return null;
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

        return $controller;
    }

    public function testConexaoNegadaSemPermissaoOuSemConfiguracao(): void
    {
        foreach (['status', 'conectar', 'desconectar'] as $metodo) {
            $sem = $this->controller(false);
            $sem->{$metodo}();
            $this->assertSame(403, $sem->output->status, $metodo);

            $semEnv = $this->controller(true);
            $semEnv->{$metodo}();
            $this->assertSame(503, $semEnv->output->status, $metodo . ' sem a Evolution no .env');
            $this->assertStringContainsString('não está configurado', json_decode($semEnv->output->corpo, true)['message']);
        }
    }

    // --- Tela da OS ------------------------------------------------------

    public function testListaNaOsEscapaOMotivo(): void
    {
        $vazio = $this->renderizar('os/partes/whatsapp', ['mensagens_whatsapp' => []]);
        $this->assertSame('', trim($vazio));

        $html = $this->renderizar('os/partes/whatsapp', ['mensagens_whatsapp' => [
            (object) ['tipo' => 'pronto', 'situacao' => 'erro', 'criado_em' => '2026-12-06 10:00:00', 'enviado_em' => null, 'erro' => '<script>alert(1)</script>'],
            (object) ['tipo' => 'orcamento', 'situacao' => 'enviada', 'criado_em' => '2026-12-06 09:00:00', 'enviado_em' => '2026-12-06 09:01:00', 'erro' => null],
        ]]);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('Carro pronto', $html);
        $this->assertStringContainsString('Não enviada', $html);
        $this->assertStringContainsString('06/12/2026 às 09:01', $html);
    }

    private function renderizar(string $view, array $variaveis): string
    {
        return (function () use ($view, $variaveis) {
            extract($variaveis);
            ob_start();
            include APPPATH . 'views' . DIRECTORY_SEPARATOR . $view . '.php';

            return (string) ob_get_clean();
        })->call(new class() {
        });
    }
}
