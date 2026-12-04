<?php
/**
 * Histórico do veículo (Mecanica, etapa 2): dados do carro e todas as OS
 * dele, da mais recente para a mais antiga. Cada linha mostra a entrada, a km,
 * o status, os serviços e peças e o total; o total gasto não soma as
 * canceladas. OS antigas sem veículo ligado não aparecem.
 *
 * @var object                $veiculo     Veiculos_model::comCliente()
 * @var list<object>          $os          Os_model::listar(['veiculo' => id])
 * @var array<int, array{servicos: list<string>, produtos: list<string>}> $itens
 * @var float                 $total_gasto
 */
$caixa = 'rounded-xl border border-border bg-surface p-4 sm:p-6';
$itensDa = static function (object $o) use ($itens): string {
    $da = $itens[(int) $o->idOs] ?? ['servicos' => [], 'produtos' => []];
    $partes = [];
    if ($da['servicos'] !== []) {
        $partes[] = 'Serviços: ' . implode(', ', $da['servicos']);
    }
    if ($da['produtos'] !== []) {
        $partes[] = 'Peças: ' . implode(', ', $da['produtos']);
    }

    return $partes !== [] ? implode(' · ', $partes) : (osTextoCurto($o->descricaoProduto, 90) ?: '—');
};
$dados = array_filter([
    'Cliente' => component('link', ['label' => (string) $veiculo->nomeCliente, 'href' => site_url('clientes/visualizar/' . (int) $veiculo->clientes_id) . listagemQuery(['aba' => 'veiculos'])]),
    'Combustível' => $veiculo->combustivel,
    'Km atual' => veiculoKmExibicao($veiculo->km),
    'Ordens de serviço' => (string) count($os),
    'Total gasto' => dinheiro($total_gasto),
], static fn ($v) => $v !== null && $v !== '');
?>
<div class="flex flex-col gap-4 pt-2 pb-8">
    <header>
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="font-display text-heading-xl text-text"><?= e(veiculoPlacaExibicao($veiculo->placa)) ?></h1>
        </div>
        <p class="text-caption text-muted"><?= e(veiculoDescricao($veiculo) ?: 'Veículo sem marca e modelo cadastrados') ?></p>
    </header>

    <section class="<?= e($caixa) ?>" aria-labelledby="secao-veiculo">
        <h2 id="secao-veiculo" class="text-heading-sm text-text">Resumo</h2>
        <dl class="mt-3 grid gap-4 sm:grid-cols-3 lg:grid-cols-5">
            <?php foreach ($dados as $rotulo => $valor) { ?>
                <div>
                    <dt class="text-caption text-muted"><?= e($rotulo) ?></dt>
                    <dd class="text-body-md [overflow-wrap:anywhere] text-text"><?= componenteConteudo($valor) ?></dd>
                </div>
            <?php } ?>
        </dl>
        <?php if (trim((string) $veiculo->observacoes) !== '') { ?>
            <p class="mt-3 text-body-md text-muted [overflow-wrap:anywhere]"><?= e($veiculo->observacoes) ?></p>
        <?php } ?>
    </section>

    <?= component('data-table', [
        'caption' => 'Ordens de serviço do veículo',
        'rows' => $os,
        'empty' => component('empty-state', ['title' => 'Nenhuma OS deste veículo', 'message' => 'As OS abertas com este veículo aparecem aqui.', 'icon' => 'history', 'class' => 'border-0']),
        'columns' => [
            ['label' => 'OS', 'nowrap' => true, 'render' => fn ($o) => component('link', ['label' => 'OS #' . (int) $o->idOs, 'href' => site_url('os/visualizar/' . (int) $o->idOs), 'class' => 'font-medium'])],
            ['label' => 'Entrada', 'align' => 'right', 'nowrap' => true, 'render' => fn ($o) => dataBr($o->dataInicial)],
            ['label' => 'Km', 'align' => 'right', 'nowrap' => true, 'render' => fn ($o) => veiculoKmExibicao($o->km_entrada) ?: '—'],
            ['label' => 'Status', 'nowrap' => true, 'render' => fn ($o) => component('pill-status', osStatusPill($o->status, $o->status_cor ?? null))],
            ['label' => 'O que foi feito', 'class' => 'min-w-48 [overflow-wrap:anywhere]', 'hide_until' => 'md', 'render' => $itensDa],
            ['label' => 'Total', 'align' => 'right', 'nowrap' => true, 'render' => fn ($o) => dinheiro($o->total)],
        ],
    ]) ?>
</div>
