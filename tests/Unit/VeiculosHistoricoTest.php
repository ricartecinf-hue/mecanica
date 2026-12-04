<?php

require_once APPPATH . 'helpers/veiculos_helper.php';
require_once APPPATH . 'models/Os_model.php';
require_once APPPATH . 'models/Veiculos_model.php';

/**
 * Histórico por placa (Mecanica, etapa 2): as OS de um veículo com km,
 * serviços e peças, a busca da topbar pela placa (com ou sem traço) e a
 * listagem de OS achando a OS pela placa. Sem a tabela veiculos (migration
 * pendente), nada quebra.
 */
final class VeiculosHistoricoTest extends MaposTestCase
{
    private function banco(): void
    {
        $this->db->query('CREATE TABLE clientes (idClientes INTEGER PRIMARY KEY AUTOINCREMENT, nomeCliente TEXT, documento TEXT)');
        $this->db->query('CREATE TABLE usuarios (idUsuarios INTEGER PRIMARY KEY AUTOINCREMENT, nome TEXT)');
        $this->db->query('CREATE TABLE os (idOs INTEGER PRIMARY KEY AUTOINCREMENT, dataInicial TEXT, dataFinal TEXT, descricaoProduto TEXT, defeito TEXT, laudoTecnico TEXT, status_id INTEGER, faturado INTEGER DEFAULT 0, desconto REAL, valor_desconto REAL, clientes_id INTEGER, usuarios_id INTEGER, lancamento INTEGER, veiculos_id INTEGER, km_entrada INTEGER)');
        OsStatusTabela::criar($this->db);
        $this->db->query('CREATE TABLE produtos (idProdutos INTEGER PRIMARY KEY AUTOINCREMENT, descricao TEXT)');
        $this->db->query('CREATE TABLE produtos_os (idProdutos_os INTEGER PRIMARY KEY AUTOINCREMENT, os_id INTEGER, produtos_id INTEGER, quantidade INTEGER, preco REAL, subTotal REAL, desconto REAL DEFAULT 0, tipo_desconto TEXT)');
        $this->db->query('CREATE TABLE servicos (idServicos INTEGER PRIMARY KEY AUTOINCREMENT, nome TEXT, preco REAL)');
        $this->db->query('CREATE TABLE servicos_os (idServicos_os INTEGER PRIMARY KEY AUTOINCREMENT, os_id INTEGER, servicos_id INTEGER, quantidade REAL, preco REAL, subTotal REAL, desconto REAL DEFAULT 0, tipo_desconto TEXT)');
        $this->db->query('CREATE TABLE veiculos (id INTEGER PRIMARY KEY AUTOINCREMENT, clientes_id INTEGER NOT NULL, placa VARCHAR(10) NOT NULL, marca TEXT, modelo TEXT, ano TEXT, cor TEXT, combustivel TEXT, km INTEGER, observacoes TEXT, criado_em TEXT, atualizado_em TEXT)');

        $this->db->query("INSERT INTO clientes (nomeCliente) VALUES ('Ana'), ('Bruno')");
        $this->db->query("INSERT INTO usuarios (nome) VALUES ('Técnico')");
        $this->db->query("INSERT INTO veiculos (clientes_id, placa, marca, modelo) VALUES (1, 'ABC1234', 'VW', 'Gol'), (2, 'XYZ1D23', 'Fiat', 'Uno')");
        $aberto = OsStatusTabela::id('Aberto');
        // OS 1 e 2 do Gol, a 3 do Uno, a 4 sem veículo.
        $this->db->query(
            'INSERT INTO os (dataInicial, dataFinal, status_id, clientes_id, usuarios_id, veiculos_id, km_entrada) VALUES
            (?, ?, ?, 1, 1, 1, 40000), (?, ?, ?, 1, 1, 1, 52300), (?, ?, ?, 2, 1, 2, 1000), (?, ?, ?, 1, 1, NULL, NULL)',
            ['2026-01-10', '2026-01-11', $aberto, '2026-06-10', '2026-06-11', $aberto, '2026-06-12', '2026-06-13', $aberto, '2026-07-01', '2026-07-02', $aberto]
        );
        $this->db->query("INSERT INTO servicos (nome, preco) VALUES ('Troca de óleo', 80), ('Alinhamento', 60)");
        $this->db->query('INSERT INTO servicos_os (os_id, servicos_id, quantidade, preco) VALUES (2, 1, 1, 80), (2, 2, 1, 60)');
        $this->db->query("INSERT INTO produtos (descricao) VALUES ('Filtro de óleo')");
        $this->db->query('INSERT INTO produtos_os (os_id, produtos_id, quantidade, preco, subTotal) VALUES (2, 1, 2, 25, 50)');
    }

    private function os(): Os_model
    {
        $model = $this->makeInstance(Os_model::class);
        $this->setPrivateProperty($model, 'db', $this->db);

        return $model;
    }

    private function veiculos(): Veiculos_model
    {
        $model = $this->makeInstance(Veiculos_model::class);
        $this->setPrivateProperty($model, 'db', $this->db);

        return $model;
    }

    public function testHistoricoTrazSoAsOsDoVeiculoComKmETotal(): void
    {
        $this->banco();
        $linhas = $this->os()->listar(['veiculo' => '1'], 100, 0);

        $this->assertSame([2, 1], array_map('intval', array_column($linhas, 'idOs')), 'Da mais recente para a mais antiga, só as do Gol.');
        $this->assertSame(52300, (int) $linhas[0]->km_entrada);
        $this->assertEqualsWithDelta(190.0, $linhas[0]->total, 0.001);
        $this->assertSame(2, $this->os()->contar(['veiculo' => '1']));
    }

    public function testItensDasOsComQuantidade(): void
    {
        $this->banco();
        $itens = $this->os()->itensDasOs([2, 1, 2]);

        $this->assertSame(['Troca de óleo', 'Alinhamento'], $itens[2]['servicos']);
        $this->assertSame(['2x Filtro de óleo'], $itens[2]['produtos']);
        $this->assertSame(['servicos' => [], 'produtos' => []], $itens[1]);
        $this->assertSame([], $this->os()->itensDasOs([]));
    }

    public function testListagemDeOsAchaPelaPlaca(): void
    {
        $this->banco();

        $this->assertSame([2, 1], array_map('intval', array_column($this->os()->listar(['pesquisa' => 'abc-1234'], 10, 0), 'idOs')));
        $this->assertSame([3], array_map('intval', array_column($this->os()->listar(['pesquisa' => 'xyz1d'], 10, 0), 'idOs')));
    }

    public function testBuscaDaTopbarPorPlacaOuModelo(): void
    {
        $this->banco();
        $model = $this->veiculos();

        $this->assertSame(['ABC1234'], array_column($model->buscar('abc-12'), 'placa'));
        $this->assertSame(['XYZ1D23'], array_column($model->buscar('uno'), 'placa'));
        $this->assertSame('Bruno', $model->buscar('uno')[0]->nomeCliente);
        $this->assertSame([], $model->buscar('  '));
        // % e _ do termo não viram curinga.
        $this->assertSame([], $model->buscar('%'));

        $comCliente = $model->comCliente(1);
        $this->assertSame('Ana', $comCliente->nomeCliente);
        $this->assertNull($model->comCliente(99));
    }

    public function testSemATabelaVeiculosNadaQuebra(): void
    {
        $this->db->query('CREATE TABLE clientes (idClientes INTEGER PRIMARY KEY AUTOINCREMENT, nomeCliente TEXT, documento TEXT)');
        $this->db->query('CREATE TABLE usuarios (idUsuarios INTEGER PRIMARY KEY AUTOINCREMENT, nome TEXT)');
        $this->db->query('CREATE TABLE os (idOs INTEGER PRIMARY KEY AUTOINCREMENT, dataInicial TEXT, dataFinal TEXT, descricaoProduto TEXT, status_id INTEGER, faturado INTEGER DEFAULT 0, desconto REAL, valor_desconto REAL, clientes_id INTEGER, usuarios_id INTEGER, lancamento INTEGER)');
        OsStatusTabela::criar($this->db);
        $this->db->query('CREATE TABLE produtos_os (idProdutos_os INTEGER PRIMARY KEY AUTOINCREMENT, os_id INTEGER, subTotal REAL)');
        $this->db->query('CREATE TABLE servicos (idServicos INTEGER PRIMARY KEY AUTOINCREMENT, nome TEXT, preco REAL)');
        $this->db->query('CREATE TABLE servicos_os (idServicos_os INTEGER PRIMARY KEY AUTOINCREMENT, os_id INTEGER, servicos_id INTEGER, quantidade REAL, preco REAL, subTotal REAL, desconto REAL DEFAULT 0)');

        $this->assertSame([], $this->veiculos()->buscar('abc1234'));
        $this->assertSame([], $this->os()->listar(['pesquisa' => 'abc1234'], 10, 0));
    }
}
