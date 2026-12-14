<?php

// A tela usa os helpers de URL do CodeIgniter, que o harness não carrega.
if (! function_exists('base_url')) {
    function base_url($uri = '')
    {
        return 'http://mapos.test/' . ltrim((string) $uri, '/');
    }
}

require_once APPPATH . 'helpers/ajuda_helper.php';

use PHPUnit\Framework\TestCase;

/**
 * Tela Ajuda (Mecanica): conteúdo, fotos, rota liberada a todo usuário logado
 * e a view renderizada.
 */
final class AjudaTest extends TestCase
{
    public function testTopicosTemIdUnicoIconeConhecidoEFotosQueExistem(): void
    {
        $ids = [];
        foreach (ajudaTopicos() as $topico) {
            $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $topico['id']);
            $this->assertNotContains($topico['id'], $ids, 'id repetido: ' . $topico['id']);
            $ids[] = $topico['id'];
            $this->assertContains($topico['icone'], iconesDisponiveis(), 'ícone fora do sprite: ' . $topico['icone']);
            $this->assertNotEmpty($topico['passos']);

            foreach ($topico['fotos'] as $foto) {
                $this->assertNotNull(ajudaFoto($foto['arquivo'], FCPATH . 'assets/img/ajuda', 'http://x/'), 'foto faltando: ' . $foto['arquivo']);
                $this->assertNotSame('', trim($foto['legenda']));
            }
        }

        $this->assertGreaterThanOrEqual(15, count($ids));
    }

    public function testPartesSeparaONegritoEFotoRecusaNomeEstranho(): void
    {
        $this->assertSame([
            ['texto' => 'Clique em ', 'negrito' => false],
            ['texto' => 'Nova OS', 'negrito' => true],
            ['texto' => ' no topo.', 'negrito' => false],
        ], ajudaPartes('Clique em **Nova OS** no topo.'));
        $this->assertSame([['texto' => 'Sem negrito', 'negrito' => false]], ajudaPartes('Sem negrito'));

        $foto = ajudaFoto('painel', FCPATH . 'assets/img/ajuda', 'http://x/');
        $this->assertSame('http://x/assets/img/ajuda/painel.webp', $foto['url'] ?? null);
        $this->assertGreaterThan(0, $foto['largura'] ?? 0);
        $this->assertNull(ajudaFoto('../painel', FCPATH . 'assets/img/ajuda', 'http://x/'));
        $this->assertNull(ajudaFoto('nao-existe', FCPATH . 'assets/img/ajuda', 'http://x/'));
    }

    public function testRotaLiberadaParaQualquerLogadoENoMenuSistema(): void
    {
        $config = [];
        include APPPATH . 'config/permissions_map.php';
        $this->assertSame('*', $config['permissions_map']['Ajuda']['index'] ?? null);

        $item = array_values(array_filter(layoutMenu(), static fn ($item) => ($item['url'] ?? null) === 'ajuda'));
        $this->assertCount(1, $item);
        $this->assertSame('Sistema', $item[0]['grupo']);
    }

    public function testViewEscapaOTextoEMostraNegritoFotosEStatus(): void
    {
        $topicos = [[
            'id' => 'teste',
            'titulo' => 'Título <b>',
            'icone' => 'wrench',
            'resumo' => 'Resumo',
            'passos' => ['Clique em **Salvar <x>** agora'],
            'fotos' => [['arquivo' => 'painel', 'legenda' => 'Legenda "da" foto'], ['arquivo' => 'sumiu', 'legenda' => 'Some']],
            'dica' => 'Dica útil',
            'status' => true,
        ]];

        $html = (function () use ($topicos) {
            $status = ['Orçamento <script>', 'Em Andamento'];
            ob_start();
            include APPPATH . 'views/ajuda/index.php';

            return (string) ob_get_clean();
        })();

        $this->assertStringContainsString('data-module="ajuda/ajuda"', $html);
        $this->assertStringContainsString('Título &lt;b&gt;', $html);
        $this->assertStringContainsString('<strong class="font-semibold">Salvar &lt;x&gt;</strong>', $html);
        $this->assertStringContainsString('src="http://mapos.test/assets/img/ajuda/painel.webp"', $html);
        $this->assertStringContainsString('alt="Legenda &quot;da&quot; foto"', $html);
        $this->assertStringNotContainsString('sumiu', $html, 'Foto que não existe não vira <img> quebrada.');
        $this->assertStringContainsString('Orçamento &lt;script&gt;', $html);
        $this->assertStringContainsString('Dica útil', $html);
        $this->assertStringContainsString('href="#teste"', $html);
    }
}
