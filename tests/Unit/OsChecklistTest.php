<?php

require_once APPPATH . 'models/Os_model.php';
require_once APPPATH . 'controllers/Os.php';

if (! function_exists('log_info')) {
    function log_info($task)
    {
    }
}

/**
 * Checklist de revisão da OS (Mecanica, etapa 5): regras do formulário e da
 * assinatura, o model no SQLite e o endpoint os/checklist (com os casos
 * negados: sem permissão, OS fechada, OS inexistente, assinatura falsa).
 */
final class OsChecklistTest extends MaposTestCase
{
    /** PNG 1×1 de verdade, em data URL. */
    private function png(): string
    {
        $imagem = imagecreatetruecolor(1, 1);
        ob_start();
        imagepng($imagem);

        return 'data:image/png;base64,' . base64_encode((string) ob_get_clean());
    }

    public function testItensGravadosViramAListaCompleta(): void
    {
        $itens = checklistItens(json_encode(['pneus' => ['estado' => 'atencao', 'obs' => 'Dianteiro gasto'], 'inventado' => ['estado' => 'ok'], 'bateria' => ['estado' => 'quebrado']]));

        $this->assertSame(array_keys(OS_CHECKLIST_ITENS), array_keys($itens));
        $this->assertSame(['estado' => 'atencao', 'obs' => 'Dianteiro gasto'], $itens['pneus']);
        $this->assertSame(['estado' => '', 'obs' => ''], $itens['bateria'], 'Estado fora da lista é ignorado.');
        $this->assertSame(['estado' => '', 'obs' => ''], checklistItens(null)['oleo_motor']);
        $this->assertSame(['estado' => '', 'obs' => ''], checklistItens('{lixo')['oleo_motor']);
        $this->assertSame(['ok' => 0, 'atencao' => 1, 'trocar' => 0], checklistResumo($itens));
    }

    public function testAssinaturaSoPngDeVerdade(): void
    {
        $png = $this->png();

        $this->assertSame($png, checklistAssinatura($png));
        $this->assertNull(checklistAssinatura(''));
        $this->assertNull(checklistAssinatura(null));
        $this->assertFalse(checklistAssinatura('data:image/svg+xml;base64,' . base64_encode('<svg onload="x"/>')));
        $this->assertFalse(checklistAssinatura('data:image/png;base64,' . base64_encode('<?php echo 1;')), 'Conteúdo que não é PNG.');
        $this->assertFalse(checklistAssinatura('data:image/png;base64,@@@'));
        $this->assertFalse(checklistAssinatura('javascript:alert(1)'));
        $this->assertFalse(checklistAssinatura('data:image/png;base64,' . base64_encode("\x89PNG\r\n\x1a\n" . str_repeat('a', OS_CHECKLIST_ASSINATURA_MAX))), 'Grande demais.');
        $this->assertNull(checklistAssinatura(['data:image/png;base64,']), 'Valor que não é texto conta como sem assinatura.');
    }

    public function testDadosDoFormulario(): void
    {
        $png = $this->png();
        [$dados, $erros] = checklistDadosDoFormulario([
            'estado' => ['oleo_motor' => 'trocar', 'filtro_ar' => 'nao', 'pneus' => 'ok', 'inventado' => 'ok'],
            'obs' => ['oleo_motor' => '  Vencido  ', 'luzes' => 'Placa queimada'],
            'avarias' => ' Risco na porta ',
            'assinatura' => $png,
            'idOs' => '99',
        ]);

        $this->assertSame([], $erros);
        $this->assertSame([
            'oleo_motor' => ['estado' => 'trocar', 'obs' => 'Vencido'],
            'pneus' => ['estado' => 'ok', 'obs' => ''],
            'luzes' => ['estado' => '', 'obs' => 'Placa queimada'],
        ], json_decode($dados['itens'], true));
        $this->assertSame('Risco na porta', $dados['avarias']);
        $this->assertSame($png, $dados['assinatura']);

        [$semNada] = checklistDadosDoFormulario([]);
        $this->assertSame(['itens' => null, 'avarias' => null], $semNada, 'Sem assinatura no POST, a gravada fica.');

        [$limpar] = checklistDadosDoFormulario(['limpar_assinatura' => '1']);
        $this->assertArrayHasKey('assinatura', $limpar);
        $this->assertNull($limpar['assinatura']);
    }

    public function testErrosDoFormulario(): void
    {
        [, $erros] = checklistDadosDoFormulario([
            'estado' => ['oleo_motor' => 'otimo', 'pneus' => ['ok']],
            'obs' => ['bateria' => str_repeat('x', OS_CHECKLIST_OBS_MAX + 1)],
            'avarias' => str_repeat('x', OS_CHECKLIST_AVARIAS_MAX + 1),
            'assinatura' => 'data:image/png;base64,' . base64_encode('não é png'),
        ]);

        $this->assertSame('Escolha OK, Atenção ou Trocar.', $erros['estado[oleo_motor]']);
        $this->assertArrayNotHasKey('estado[pneus]', $erros, 'Valor que não é texto vira "não visto".');
        $this->assertArrayHasKey('obs[bateria]', $erros);
        $this->assertArrayHasKey('avarias', $erros);
        $this->assertArrayHasKey('assinatura', $erros);
    }

    public function testPreenchido(): void
    {
        $this->assertFalse(checklistPreenchido(null));
        $this->assertFalse(checklistPreenchido((object) ['itens' => '{}', 'avarias' => ' ', 'assinatura' => null]));
        $this->assertTrue(checklistPreenchido((object) ['itens' => json_encode(['luzes' => ['estado' => 'ok', 'obs' => '']]), 'avarias' => null, 'assinatura' => null]));
        $this->assertTrue(checklistPreenchido((object) ['itens' => null, 'avarias' => 'Risco', 'assinatura' => null]));
        $this->assertTrue(checklistPreenchido((object) ['itens' => null, 'avarias' => null, 'assinatura' => 'data:image/png;base64,AA']));
    }

    // --- Model e endpoint ----------------------------------------------

    private function criarBanco(bool $checklist = true): void
    {
        $this->db->query('CREATE TABLE os (idOs INTEGER PRIMARY KEY AUTOINCREMENT, clientes_id INTEGER, faturado INTEGER DEFAULT 0)');
        $this->db->query('INSERT INTO os (clientes_id) VALUES (1), (1)');
        if ($checklist) {
            $this->db->query('CREATE TABLE os_checklist (id INTEGER PRIMARY KEY AUTOINCREMENT, os_id INTEGER NOT NULL UNIQUE,
                itens TEXT, avarias TEXT, assinatura TEXT, assinado_em DATETIME, usuarios_id INTEGER, atualizado_em DATETIME NOT NULL)');
        }
    }

    private function model(bool $editavel = true): Os_model
    {
        $model = new class() extends Os_model {
            public bool $editavel = true;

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
                return ['total' => 0.0];
            }
        };
        $model->db = $this->db;
        $model->editavel = $editavel;

        return $model;
    }

    public function testModelCriaAtualizaEMantemAAssinatura(): void
    {
        $this->criarBanco();
        $model = $this->model();
        $png = $this->png();

        $this->assertNull($model->getChecklist(1));
        $this->assertTrue($model->salvarChecklist(1, ['itens' => '{"luzes":{"estado":"ok","obs":""}}', 'avarias' => null, 'assinatura' => $png], 7));
        $gravado = $model->getChecklist(1);
        $this->assertSame($png, $gravado->assinatura);
        $this->assertNotNull($gravado->assinado_em);
        $this->assertSame(7, (int) $gravado->usuarios_id);

        // Salvar de novo sem assinatura no POST mantém a gravada.
        $this->assertTrue($model->salvarChecklist(1, ['itens' => null, 'avarias' => 'Risco'], 7));
        $gravado = $model->getChecklist(1);
        $this->assertSame('Risco', $gravado->avarias);
        $this->assertNull($gravado->itens);
        $this->assertSame($png, $gravado->assinatura);
        $this->assertSame(1, (int) $this->db->query('SELECT COUNT(*) AS n FROM os_checklist')->row()->n, 'Um checklist por OS.');

        $model->salvarChecklist(1, ['itens' => null, 'avarias' => null, 'assinatura' => null], 7);
        $this->assertNull($model->getChecklist(1)->assinatura);
        $this->assertNull($model->getChecklist(1)->assinado_em);
        $this->assertNull($model->getChecklist(2), 'Não mexe na outra OS.');
    }

    public function testSemATabelaNadaQuebra(): void
    {
        $this->criarBanco(false);

        $this->assertNull($this->model()->getChecklist(1));
    }

    private function controller(Os_model $model, array $post, bool $permitido = true): object
    {
        $controller = new class() extends Os {
            public $os_model;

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

    private function resposta(object $controller): array
    {
        return [$controller->output->status, json_decode($controller->output->corpo, true)];
    }

    public function testEndpointGravaEDevolveOsTrechos(): void
    {
        $this->criarBanco();
        $controller = $this->controller($this->model(), ['idOs' => '2', 'estado' => ['bateria' => 'atencao'], 'avarias' => 'Amassado', 'assinatura' => $this->png()]);

        $controller->checklist();

        [$status, $corpo] = $this->resposta($controller);
        $this->assertSame(200, $status);
        $this->assertSame('Checklist salvo.', $corpo['message']);
        $this->assertSame(['abas', 'checklist'], array_keys($corpo['html']));
        $this->assertSame(['eOs'], $controller->permission->pedidas);
        $gravado = $this->db->query('SELECT * FROM os_checklist WHERE os_id = 2')->row();
        $this->assertSame('Amassado', $gravado->avarias);
        $this->assertSame(7, (int) $gravado->usuarios_id);
    }

    public function testEndpointNegado(): void
    {
        $this->criarBanco();
        $post = ['idOs' => '1', 'avarias' => 'Risco'];

        $semPermissao = $this->controller($this->model(), $post, false);
        $semPermissao->checklist();
        $this->assertSame(403, $this->resposta($semPermissao)[0]);

        $fechada = $this->controller($this->model(false), $post);
        $fechada->checklist();
        $this->assertSame(403, $this->resposta($fechada)[0], 'OS faturada ou cancelada não muda.');

        $inexistente = $this->controller($this->model(), ['idOs' => '99'] + $post);
        $inexistente->checklist();
        $this->assertSame(404, $this->resposta($inexistente)[0]);

        $assinaturaFalsa = $this->controller($this->model(), ['assinatura' => 'data:image/png;base64,' . base64_encode('<svg/>')] + $post);
        $assinaturaFalsa->checklist();
        [$status, $corpo] = $this->resposta($assinaturaFalsa);
        $this->assertSame(422, $status);
        $this->assertArrayHasKey('assinatura', $corpo['erros']);

        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) AS n FROM os_checklist')->row()->n, 'Nada gravado nos casos negados.');
    }
}
