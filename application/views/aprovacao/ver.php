<?php
/**
 * Página pública do orçamento (Mecanica, etapa 4; controller Aprovacao).
 * Feita para o celular do cliente: dados da oficina, a OS com o veículo,
 * serviços, peças, total, os itens da revisão que pedem atenção e os botões
 * Aprovar e Recusar. O formulário é um POST comum; aprovar pede a
 * assinatura do cliente no quadro (módulo aprovacao/assinar, que reaproveita
 * os/assinatura). Sem a assinatura o servidor volta a página com $erro.
 *
 * Estados: pendente (mostra o orçamento), aprovado e recusado (só a
 * resposta e a data), indisponivel (vencido, substituído ou OS fechada) e
 * invalido (link desconhecido). Fora do pendente, nada da OS aparece.
 *
 * @var string      $estado
 * @var object|null $emitente
 * @var string      $nome_sistema
 * @var object|null $link
 * @var string      $token
 * @var object      $os
 * @var list<object> $produtos
 * @var list<object> $servicos
 * @var array       $totais
 * @var array<string, array{estado: string, obs: string}> $revisao
 * @var string|null $erro
 * @var string      $observacao
 */
$oficina = trim((string) ($emitente->nome ?? '')) ?: $nome_sistema;
$caixa = 'rounded-xl border border-border bg-surface p-4 sm:p-6';
$mensagens = [
    'aprovou' => ['circle-check', 'Orçamento aprovado', 'Obrigado! A oficina já recebeu a sua aprovação' . (! empty($link->respondido_em) ? ' (' . date('d/m/Y \à\s H:i', strtotime((string) $link->respondido_em)) . ')' : '') . '.'],
    'recusou' => ['info', 'Orçamento recusado', 'A oficina recebeu a sua resposta' . (! empty($link->respondido_em) ? ' (' . date('d/m/Y \à\s H:i', strtotime((string) $link->respondido_em)) . ')' : '') . '. Se mudar de ideia, fale com ela.'],
    'indisponivel' => ['triangle-alert', 'Este link não vale mais', 'O orçamento venceu ou foi atualizado. Peça um link novo para a oficina.'],
    'invalido' => ['search-x', 'Link não encontrado', 'Confira se o endereço chegou inteiro ou peça um link novo para a oficina.'],
];
$erro ??= null;
$observacao ??= '';
$titulo = $estado === 'pendente' ? 'Orçamento da OS #' . (int) $os->idOs : $mensagens[$estado][1];
$itens = static fn (array $lista, string $nome) => array_map(static fn (object $item) => [
    'nome' => (string) ($item->{$nome} ?? ''),
    'quantidade' => rtrim(rtrim(number_format((float) ($item->quantidade ?? 0) ?: 1, 2, ',', ''), '0'), ','),
    'valor' => osValorDoItem($item),
], $lista);
?><!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title><?= e($titulo . ' — ' . $oficina) ?></title>
    <link rel="icon" type="image/png" href="<?= e(base_url('assets/img/favicon.png')) ?>">
    <link rel="stylesheet" href="<?= e(assetUrl('assets/dist/app.css')) ?>">
    <script type="module" src="<?= e(assetUrl('assets/js/app.js')) ?>"></script>
</head>
<body class="min-h-screen bg-bg font-sans text-text antialiased">
    <header class="bg-canvas-dark text-on-dark">
        <div class="mx-auto flex h-16 w-full max-w-2xl items-center gap-3 px-4">
            <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-md bg-primary text-on-primary"><?= icon('wrench', ['class' => 'size-5']) ?></span>
            <span class="min-w-0 truncate font-display text-[1.25rem] leading-none font-bold"><?= e($oficina) ?></span>
        </div>
    </header>

    <main class="mx-auto flex w-full max-w-2xl flex-col gap-4 px-4 py-6">
        <?php if ($estado !== 'pendente') { ?>
            <section class="<?= e($caixa) ?> flex flex-col items-center gap-3 text-center">
                <span class="inline-flex size-12 items-center justify-center rounded-full bg-surface-subtle text-muted"><?= icon($mensagens[$estado][0], ['class' => 'size-6']) ?></span>
                <h1 class="font-display text-heading-lg text-text"><?= e($mensagens[$estado][1]) ?></h1>
                <p class="text-body-md text-muted"><?= e($mensagens[$estado][2]) ?></p>
                <?php if (! empty($emitente->telefone)) { ?>
                    <p class="text-body-md text-text"><?= e('Telefone da oficina: ' . $emitente->telefone) ?></p>
                <?php } ?>
            </section>
        <?php } else { ?>
            <?php $veiculo = veiculoDaOs($os); ?>
            <header>
                <h1 class="font-display text-heading-xl text-text"><?= e($titulo) ?></h1>
                <p class="text-body-md text-muted"><?= e(implode(' · ', array_filter([(string) $os->nomeCliente, $veiculo ? veiculoRotulo($veiculo) : null]))) ?></p>
            </header>

            <?php foreach ([['Serviços', $itens($servicos, 'nome')], ['Peças', $itens($produtos, 'descricao')]] as [$rotulo, $lista]) { ?>
                <?php if ($lista === []) {
                    continue;
                } ?>
                <section class="<?= e($caixa) ?>" aria-label="<?= e($rotulo) ?>">
                    <h2 class="text-heading-sm text-text"><?= e($rotulo) ?></h2>
                    <ul class="mt-2 divide-y divide-border">
                        <?php foreach ($lista as $item) { ?>
                            <li class="flex items-start justify-between gap-3 py-2.5">
                                <span class="min-w-0 text-body-md [overflow-wrap:anywhere] text-text"><?= e(($item['quantidade'] !== '1' ? $item['quantidade'] . ' × ' : '') . $item['nome']) ?></span>
                                <span class="shrink-0 text-body-md text-text tabular-nums"><?= e(dinheiro($item['valor'])) ?></span>
                            </li>
                        <?php } ?>
                    </ul>
                </section>
            <?php } ?>

            <section class="<?= e($caixa) ?>" aria-label="Total">
                <?php if ($totais['desconto'] > 0) { ?>
                    <div class="flex justify-between text-body-md text-muted"><span>Subtotal</span><span class="tabular-nums"><?= e(dinheiro($totais['bruto'])) ?></span></div>
                    <div class="mt-1 flex justify-between text-body-md text-muted"><span>Desconto</span><span class="tabular-nums"><?= e('− ' . dinheiro($totais['desconto'])) ?></span></div>
                <?php } ?>
                <div class="mt-1 flex items-baseline justify-between">
                    <span class="text-label-md text-text">Total</span>
                    <span class="font-display text-heading-xl text-text tabular-nums"><?= e(dinheiro($totais['total'])) ?></span>
                </div>
            </section>

            <?php if ($revisao !== []) { ?>
                <section class="<?= e($caixa) ?>" aria-label="O que a revisão encontrou">
                    <h2 class="text-heading-sm text-text">O que a revisão encontrou</h2>
                    <ul class="mt-2 divide-y divide-border">
                        <?php foreach ($revisao as $chave => $item) { ?>
                            <li class="flex items-start justify-between gap-3 py-2.5">
                                <span class="min-w-0">
                                    <span class="block text-label-md text-text"><?= e(OS_CHECKLIST_ITENS[$chave]) ?></span>
                                    <?php if ($item['obs'] !== '') { ?>
                                        <span class="block text-caption [overflow-wrap:anywhere] text-muted"><?= e($item['obs']) ?></span>
                                    <?php } ?>
                                </span>
                                <?= component('pill-status', OS_CHECKLIST_ESTADOS[$item['estado']]) ?>
                            </li>
                        <?php } ?>
                    </ul>
                </section>
            <?php } ?>

            <?php if (trim(strip_tags((string) $os->laudoTecnico)) !== '') { ?>
                <section class="<?= e($caixa) ?>" aria-label="Laudo técnico">
                    <h2 class="text-heading-sm text-text">Laudo técnico</h2>
                    <div class="mt-2 text-body-md [overflow-wrap:anywhere] text-text"><?= componenteConteudo(osTextoExibicao($os->laudoTecnico)) ?></div>
                </section>
            <?php } ?>

            <form method="post" action="<?= e(site_url('aprovacao/responder')) ?>" class="<?= e($caixa) ?> flex flex-col gap-4" <?= js_module('aprovacao/assinar') ?>>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <?= component('textarea', [
                    'name' => 'observacao',
                    'id' => 'aprovacao-observacao',
                    'label' => 'Quer deixar algum recado? (opcional)',
                    'rows' => 2,
                    'value' => $observacao,
                    'attrs' => ['maxlength' => (string) OS_APROVACAO_OBS_MAX],
                ]) ?>
                <div data-assinatura-area>
                    <p class="text-label-md text-text">Sua assinatura</p>
                    <p id="aprovacao-assinatura-ajuda" class="text-caption text-muted">Para aprovar, assine com o dedo no quadro abaixo.</p>
                    <input type="hidden" name="assinatura" value="" data-assinatura-valor>
                    <canvas class="mt-2 block h-44 w-full touch-none rounded-sm border border-input bg-field" aria-label="Quadro da assinatura" aria-describedby="aprovacao-assinatura-ajuda aprovacao-assinatura-erro" role="img" data-assinatura-quadro></canvas>
                    <p id="aprovacao-assinatura-erro" class="mt-1 text-caption text-danger-ink" role="alert" data-assinatura-erro<?= $erro === null ? ' hidden' : '' ?>><?= e($erro ?? '') ?></p>
                    <div class="mt-1 flex justify-end">
                        <?= component('button', ['label' => 'Limpar', 'icon' => 'eraser', 'variant' => 'ghost', 'size' => 'sm', 'attrs' => ['data-assinatura-apagar' => true]]) ?>
                    </div>
                </div>
                <div class="flex flex-col gap-2 sm:flex-row-reverse">
                    <?= component('button', ['label' => 'Aprovar orçamento', 'icon' => 'check', 'type' => 'submit', 'class' => 'w-full sm:w-auto', 'name' => 'decisao', 'value' => 'aprovar']) ?>
                    <?= component('button', ['label' => 'Recusar', 'variant' => 'outline', 'type' => 'submit', 'class' => 'w-full sm:w-auto', 'name' => 'decisao', 'value' => 'recusar']) ?>
                </div>
                <p class="text-caption text-muted"><?= e('Este link vale até ' . date('d/m/Y', strtotime((string) $link->expira_em)) . '. Dúvidas? Fale com a oficina' . (! empty($emitente->telefone) ? ' pelo ' . $emitente->telefone : '') . '.') ?></p>
            </form>
        <?php } ?>
    </main>
</body>
</html>
