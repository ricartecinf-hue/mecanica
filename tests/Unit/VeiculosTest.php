<?php

require_once APPPATH . 'helpers/veiculos_helper.php';
require_once APPPATH . 'helpers/os_helper.php';
require_once APPPATH . 'models/Clientes_model.php';
require_once APPPATH . 'models/Veiculos_model.php';
require_once APPPATH . 'controllers/Veiculos.php';

if (! function_exists('log_info')) {
    function log_info($task)
    {
    }
}

/**
 * Veículos dos clientes (Mecanica, etapa 1): regras do formulário, o veículo
 * e a km de entrada na OS, o model no SQLite e os endpoints JSON usados pelo
 * formulário da OS (com os casos negados: sem permissão, veículo de outro
 * cliente, placa inválida).
 */
final class VeiculosTest extends MaposTestCase
{
    private const POST = [
        'placa' => 'abc-1d23',
        'marca' => ' Fiat ',
        'modelo' => 'Uno',
        'ano' => '2015/2016',
        'cor' => 'Prata',
        'combustivel' => 'Flex',
        'km' => '45.000',
        'observacoes' => '',
        'clientes_id' => '1',
        'id' => '99',
    ];

    public function testPlacaNosDoisModelos(): void
    {
        $this->assertSame('ABC1234', veiculoPlaca('abc-1234'));
        $this->assertSame('ABC1D23', veiculoPlaca(' abc 1d23 '));
        $this->assertNull(veiculoPlaca('AB12345'));
        $this->assertNull(veiculoPlaca('ABC12D3'));
        $this->assertNull(veiculoPlaca(''));
        $this->assertNull(veiculoPlaca(['ABC1234']));

        $this->assertSame('ABC-1234', veiculoPlacaExibicao('ABC1234'));
        $this->assertSame('ABC1D23', veiculoPlacaExibicao('ABC1D23'));
    }

    public function testKmDigitadaComPontoOuEspaco(): void
    {
        $this->assertSame(45000, veiculoKm('45.000'));
        $this->assertSame(45000, veiculoKm('45 000'));
        $this->assertSame(0, veiculoKm('0'));
        $this->assertNull(veiculoKm(''));
        $this->assertNull(veiculoKm(null));
        $this->assertFalse(veiculoKm('45,5'));
        $this->assertFalse(veiculoKm('-10'));
        $this->assertFalse(veiculoKm('99999999'));
        $this->assertNull(veiculoKm(['1']));

        $this->assertSame('45.000 km', veiculoKmExibicao(45000));
        $this->assertSame('', veiculoKmExibicao(null));
    }

    public function testDadosDoFormularioSoComOsCamposDoVeiculo(): void
    {
        [$dados, $erros] = veiculoDadosDoFormulario(self::POST);

        $this->assertSame([], $erros);
        $this->assertSame([
            'placa' => 'ABC1D23',
            'marca' => 'Fiat',
            'modelo' => 'Uno',
            'ano' => '2015/2016',
            'cor' => 'Prata',
            'combustivel' => 'Flex',
            'km' => 45000,
            'observacoes' => null,
        ], $dados);
        // Cliente e id nunca vêm do POST pelo helper.
        $this->assertArrayNotHasKey('clientes_id', $dados);
        $this->assertArrayNotHasKey('id', $dados);
    }

    public function testErrosPorCampo(): void
    {
        [, $erros] = veiculoDadosDoFormulario(['placa' => '', 'ano' => '20', 'combustivel' => 'Querosene', 'km' => 'muito']);
        $this->assertSame(['placa', 'ano', 'combustivel', 'km'], array_keys($erros));
        $this->assertSame('Informe a placa.', $erros['placa']);

        [, $erros] = veiculoDadosDoFormulario(['placa' => '1234ABC']);
        $this->assertStringContainsString('Placa inválida', $erros['placa']);

        [, $erros] = veiculoDadosDoFormulario('não é array');
        $this->assertSame(['placa'], array_keys($erros));
    }

    public function testValoresDaTelaEDescricao(): void
    {
        $veiculo = (object) ['placa' => 'ABC1234', 'marca' => 'VW', 'modelo' => 'Gol', 'ano' => '2010', 'cor' => '', 'combustivel' => null, 'km' => 1000, 'observacoes' => null];

        $valores = veiculoValoresDoFormulario(null, $veiculo);
        $this->assertSame('ABC-1234', $valores['placa']);
        $this->assertSame('1000', $valores['km']);
        $this->assertSame('xyz', veiculoValoresDoFormulario(['placa' => 'xyz'], $veiculo)['placa']);
        $this->assertSame('', veiculoValoresDoFormulario(null, null)['placa']);

        $this->assertSame('ABC-1234 · VW Gol 2010', veiculoRotulo($veiculo));
        $this->assertSame(['id' => '7', 'rotulo' => 'ABC-1234 · VW Gol 2010', 'km' => '1000'], veiculoItemDeLista((object) (['id' => 7] + (array) $veiculo)));
    }

    public function testVeiculoDaOs(): void
    {
        $this->assertNull(veiculoDaOs((object) ['veiculo_placa' => null]));
        $veiculo = veiculoDaOs((object) ['veiculo_placa' => 'ABC1D23', 'veiculo_marca' => 'Fiat', 'veiculo_modelo' => 'Uno']);
        $this->assertSame('ABC1D23 · Fiat Uno', veiculoRotulo($veiculo));
    }

    public function testVeiculoEKmDeEntradaNaOs(): void
    {
        $post = [
            'clientes_id' => '3', 'usuarios_id' => '1', 'status_id' => '1',
            'dataInicial' => '2026-12-04', 'dataFinal' => '2026-12-05',
        ];

        [$dados, $erros] = osDadosDoFormulario($post + ['veiculos_id' => '5', 'km_entrada' => '50.100'], 1);
        $this->assertArrayNotHasKey('veiculos_id', $erros);
        $this->assertArrayNotHasKey('km_entrada', $erros);
        $this->assertSame(5, $dados['veiculos_id']);
        $this->assertSame(50100, $dados['km_entrada']);

        [$dados, $erros] = osDadosDoFormulario($post, 1);
        $this->assertNull($dados['veiculos_id']);
        $this->assertNull($dados['km_entrada']);
        $this->assertArrayNotHasKey('veiculos_id', $erros);

        [, $erros] = osDadosDoFormulario($post + ['veiculos_id' => 'x', 'km_entrada' => 'abc'], 1);
        $this->assertSame('Escolha um veículo da lista.', $erros['veiculos_id']);
        $this->assertSame('Informe a quilometragem só com números.', $erros['km_entrada']);

        [, $erros] = osDadosDoFormulario($post + ['km_entrada' => '1000'], 1);
        $this->assertSame('Escolha o veículo da km de entrada.', $erros['veiculos_id']);

        $valores = osValoresDoFormulario(null, (object) ['veiculos_id' => 5, 'km_entrada' => 50100]);
        $this->assertSame('5', $valores['veiculos_id']);
        $this->assertSame('50100', $valores['km_entrada']);
    }

    private function criarBanco(): void
    {
        $this->db->query('CREATE TABLE clientes (idClientes INTEGER PRIMARY KEY AUTOINCREMENT, nomeCliente TEXT)');
        $this->db->query('CREATE TABLE os (idOs INTEGER PRIMARY KEY AUTOINCREMENT, clientes_id INTEGER, veiculos_id INTEGER, km_entrada INTEGER)');
        $this->db->query('CREATE TABLE IF NOT EXISTS veiculos (id INTEGER PRIMARY KEY AUTOINCREMENT, clientes_id INTEGER NOT NULL, placa VARCHAR(10) NOT NULL,
                marca VARCHAR(50), modelo VARCHAR(80), ano VARCHAR(9), cor VARCHAR(30), combustivel VARCHAR(20), km INTEGER, observacoes TEXT,
                criado_em DATETIME NOT NULL, atualizado_em DATETIME NOT NULL)');
        $this->db->query("INSERT INTO clientes (nomeCliente) VALUES ('Ana'), ('Bruno')");
    }

    private function model(): Veiculos_model
    {
        $model = $this->makeInstance(Veiculos_model::class);
        $this->setPrivateProperty($model, 'db', $this->db);

        return $model;
    }

    public function testModelConfereODonoEKmSoSobe(): void
    {
        $this->criarBanco();
        $model = $this->model();
        $id = $model->adicionar(['clientes_id' => 1, 'placa' => 'ABC1234', 'km' => 1000]);

        $this->assertSame(1, $id);
        $this->assertNotNull($model->doCliente($id, 1));
        $this->assertNull($model->doCliente($id, 2), 'O veículo de outro cliente não serve para a OS.');
        $this->assertTrue($model->placaDoClienteExiste(1, 'ABC1234'));
        $this->assertFalse($model->placaDoClienteExiste(1, 'ABC1234', $id));
        $this->assertFalse($model->placaDoClienteExiste(2, 'ABC1234'));

        $model->atualizarKm($id, 5000);
        $this->assertSame(5000, (int) $model->getById($id)->km);
        $model->atualizarKm($id, 3000);
        $this->assertSame(5000, (int) $model->getById($id)->km, 'Uma OS com km menor não faz a km do veículo descer.');

        $this->db->query('INSERT INTO os (clientes_id, veiculos_id) VALUES (1, ?)', [$id]);
        $this->assertSame(1, $model->contarOs($id));
        $this->assertSame(1, $model->contarDoCliente(1));
        $this->assertSame(0, $model->contarDoCliente(2));
    }

    private function controller(array $post, bool $permitido = true, string $segmento = '', string $metodo = 'post'): object
    {
        $clientes = $this->makeInstance(Clientes_model::class);
        $this->setPrivateProperty($clientes, 'db', $this->db);

        $controller = new class() extends Veiculos {
            public $veiculos_model;

            public $clientes_model;

            public $input;

            public $output;

            public $permission;

            public $session;

            public $uri;

            public function __construct()
            {
            }
        };
        $controller->veiculos_model = $this->model();
        $controller->clientes_model = $clientes;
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
        };
        $controller->uri = new class($segmento) {
            public function __construct(private string $segmento)
            {
            }

            public function segment($n)
            {
                return $n === 3 ? $this->segmento : null;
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
                return ['permissao' => '1'][$chave] ?? null;
            }
        };

        return $controller;
    }

    private function resposta(object $controller): array
    {
        return [$controller->output->status, json_decode($controller->output->corpo, true)];
    }

    public function testCadastroRapidoGravaNoClienteDoPost(): void
    {
        $this->criarBanco();
        $controller = $this->controller(self::POST);

        $controller->cadastroRapido();

        [$status, $corpo] = $this->resposta($controller);
        $this->assertSame(201, $status);
        $this->assertSame(['id' => '1', 'rotulo' => 'ABC1D23 · Fiat Uno 2015/2016 · Prata', 'km' => '45000'], $corpo['veiculo']);
        $this->assertSame(['aCliente'], $controller->permission->pedidas);
        $gravado = $this->db->query('SELECT * FROM veiculos WHERE id = 1')->row();
        $this->assertSame(1, (int) $gravado->clientes_id);
        $this->assertNotSame('99', (string) $gravado->id);
    }

    public function testCadastroRapidoNegado(): void
    {
        $this->criarBanco();

        $semPermissao = $this->controller(self::POST, false);
        $semPermissao->cadastroRapido();
        $this->assertSame(403, $this->resposta($semPermissao)[0]);

        $semCliente = $this->controller(['clientes_id' => '50'] + self::POST);
        $semCliente->cadastroRapido();
        [$status, $corpo] = $this->resposta($semCliente);
        $this->assertSame(422, $status);
        $this->assertArrayHasKey('_geral', $corpo['erros']);

        $placaRuim = $this->controller(['placa' => '12'] + self::POST);
        $placaRuim->cadastroRapido();
        [$status, $corpo] = $this->resposta($placaRuim);
        $this->assertSame(422, $status);
        $this->assertArrayHasKey('placa', $corpo['erros']);

        $repetida = $this->controller(self::POST);
        $repetida->cadastroRapido();
        $outra = $this->controller(self::POST);
        $outra->cadastroRapido();
        [$status, $corpo] = $this->resposta($outra);
        $this->assertSame(422, $status);
        $this->assertSame('Este cliente já tem um veículo com esta placa.', $corpo['erros']['placa']);

        $get = $this->controller(self::POST, true, '', 'get');
        $get->cadastroRapido();
        $this->assertSame(405, $this->resposta($get)[0]);

        $this->assertSame(1, (int) $this->db->query('SELECT COUNT(*) AS n FROM veiculos')->row()->n);
    }

    public function testDoClienteListaSoOsDoCliente(): void
    {
        $this->criarBanco();
        $model = $this->model();
        $model->adicionar(['clientes_id' => 1, 'placa' => 'ABC1234']);
        $model->adicionar(['clientes_id' => 2, 'placa' => 'XYZ9876']);

        $controller = $this->controller([], true, '1');
        $controller->doCliente();
        [$status, $corpo] = $this->resposta($controller);
        $this->assertSame(200, $status);
        $this->assertSame(['ABC-1234'], array_column($corpo['veiculos'], 'rotulo'));

        $negado = $this->controller([], false, '1');
        $negado->doCliente();
        [$status, $corpo] = $this->resposta($negado);
        $this->assertSame(403, $status);
        $this->assertArrayNotHasKey('veiculos', $corpo);
    }

    public function testPorPlacaAchaOVeiculoEOCliente(): void
    {
        $this->criarBanco();
        $model = $this->model();
        $model->adicionar(['clientes_id' => 1, 'placa' => 'ABC1D23', 'marca' => 'Fiat', 'modelo' => 'Uno']);
        $model->adicionar(['clientes_id' => 2, 'placa' => 'XYZ9876']);

        $controller = $this->controller([], true, 'abc-1d23');
        $controller->porPlaca();
        [$status, $corpo] = $this->resposta($controller);
        $this->assertSame(200, $status);
        $this->assertSame([['id' => '1', 'rotulo' => 'ABC1D23 · Fiat Uno', 'km' => '', 'cliente_id' => '1', 'cliente_nome' => 'Ana']], $corpo['veiculos']);

        // A mesma placa em dois clientes (carro vendido): os dois voltam.
        $model->adicionar(['clientes_id' => 2, 'placa' => 'ABC1D23']);
        $dois = $this->controller([], true, 'ABC1D23');
        $dois->porPlaca();
        $this->assertSame(['Bruno', 'Ana'], array_column($this->resposta($dois)[1]['veiculos'], 'cliente_nome'));

        $invalida = $this->controller([], true, 'ABC');
        $invalida->porPlaca();
        $this->assertSame([], $this->resposta($invalida)[1]['veiculos']);

        $negado = $this->controller([], false, 'ABC1D23');
        $negado->porPlaca();
        [$status, $corpo] = $this->resposta($negado);
        $this->assertSame(403, $status);
        $this->assertArrayNotHasKey('veiculos', $corpo);
    }
}
