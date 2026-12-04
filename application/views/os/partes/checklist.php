<?php
/**
 * Checklist de revisão da OS (Mecanica, etapa 5): estado de cada item
 * (OK / Atenção / Trocar) com observação, avarias na entrada e a assinatura
 * do cliente feita com o dedo (módulo os/assinatura). As fotos das avarias
 * ficam nos anexos da OS. Volta renderizado por os/checklist depois de salvar.
 *
 * @var object      $os
 * @var array<string, bool> $pode
 * @var object|null $checklist
 * @var array<string, array{estado: string, obs: string}> $checklist_itens
 * @var list<object> $anexos
 */
$idOs = (int) $os->idOs;
$caixa = 'rounded-xl border border-border bg-surface p-4 sm:p-6';
$avarias = (string) ($checklist->avarias ?? '');
$assinatura = (string) ($checklist->assinatura ?? '');
$assinadoEm = ! empty($checklist->assinado_em) ? date('d/m/Y H:i', strtotime((string) $checklist->assinado_em)) : '';
$resumo = checklistResumo($checklist_itens);
$urlAnexos = site_url('os/visualizar/' . $idOs) . listagemQuery(['aba' => 'anexos']);
$fotos = count($anexos);
?>
<?php if (! $pode['editar']) { ?>
    <?php if (! checklistPreenchido($checklist)) { ?>
        <?= component('empty-state', ['title' => 'Sem checklist', 'message' => 'Esta OS não tem checklist de revisão.', 'icon' => 'clipboard-check']) ?>
    <?php return;
    } ?>
    <section class="<?= e($caixa) ?>" aria-labelledby="secao-checklist">
        <h2 id="secao-checklist" class="text-heading-sm text-text">Checklist de revisão</h2>
        <ul class="mt-3 divide-y divide-border">
            <?php foreach ($checklist_itens as $chave => $item) { ?>
                <?php if ($item['estado'] === '' && $item['obs'] === '') {
                    continue;
                } ?>
                <li class="flex flex-wrap items-center justify-between gap-2 py-2.5">
                    <div class="min-w-0">
                        <p class="text-label-md text-text"><?= e(OS_CHECKLIST_ITENS[$chave]) ?></p>
                        <?php if ($item['obs'] !== '') { ?>
                            <p class="text-caption [overflow-wrap:anywhere] text-muted"><?= e($item['obs']) ?></p>
                        <?php } ?>
                    </div>
                    <?php if ($item['estado'] !== '') { ?>
                        <?= component('pill-status', OS_CHECKLIST_ESTADOS[$item['estado']]) ?>
                    <?php } ?>
                </li>
            <?php } ?>
        </ul>
        <?php if ($avarias !== '') { ?>
            <h3 class="mt-4 text-label-md text-text">Avarias na entrada</h3>
            <p class="mt-1 text-body-md whitespace-pre-line [overflow-wrap:anywhere] text-text"><?= e($avarias) ?></p>
        <?php } ?>
        <?php if ($assinatura !== '') { ?>
            <h3 class="mt-4 text-label-md text-text">Assinatura do cliente</h3>
            <img src="<?= e($assinatura) ?>" alt="Assinatura do cliente" class="mt-1 h-28 w-auto max-w-full rounded-sm border border-border bg-field">
            <p class="mt-1 text-caption text-muted"><?= e('Assinado em ' . $assinadoEm) ?></p>
        <?php } ?>
    </section>
<?php return;
} ?>
<form method="post" action="<?= e(site_url('os/checklist')) ?>" novalidate class="flex flex-col gap-4" data-os-acao="checklist">
    <input type="hidden" name="idOs" value="<?= e($idOs) ?>">

    <section class="<?= e($caixa) ?>" aria-labelledby="secao-checklist">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="secao-checklist" class="text-heading-sm text-text">Checklist de revisão</h2>
            <p class="text-caption text-muted"><?= e($resumo['ok'] . ' OK · ' . $resumo['atencao'] . ' atenção · ' . $resumo['trocar'] . ' trocar') ?></p>
        </div>
        <ul class="mt-2 divide-y divide-border">
            <?php foreach (OS_CHECKLIST_ITENS as $chave => $rotulo) { ?>
                <?php $item = $checklist_itens[$chave]; ?>
                <li class="grid gap-2 py-3 md:grid-cols-[12rem_auto_minmax(0,1fr)] md:items-center md:gap-4">
                    <p id="<?= e('ck-' . $chave . '-rotulo') ?>" class="text-label-md text-text"><?= e($rotulo) ?></p>
                    <div class="flex flex-wrap gap-x-4 gap-y-2" role="radiogroup" aria-labelledby="<?= e('ck-' . $chave . '-rotulo') ?>">
                        <?php foreach ([OS_CHECKLIST_NAO_VISTO => 'Não visto'] + array_map(static fn (array $estado) => $estado['label'], OS_CHECKLIST_ESTADOS) as $valor => $nome) { ?>
                            <?= component('radio', [
                                'name' => 'estado[' . $chave . ']',
                                'value' => $valor,
                                'label' => $nome,
                                'id' => 'ck-' . $chave . '-' . $valor,
                                'checked' => ($item['estado'] === '' ? OS_CHECKLIST_NAO_VISTO : $item['estado']) === $valor,
                            ]) ?>
                        <?php } ?>
                    </div>
                    <?= component('input', [
                        'name' => 'obs[' . $chave . ']',
                        'id' => 'ck-' . $chave . '-obs',
                        'label' => 'Observação: ' . $rotulo,
                        'hide_label' => true,
                        'value' => $item['obs'],
                        'placeholder' => 'Observação',
                        'attrs' => ['maxlength' => (string) OS_CHECKLIST_OBS_MAX],
                    ]) ?>
                </li>
            <?php } ?>
        </ul>
    </section>

    <section class="<?= e($caixa) ?>" aria-labelledby="secao-avarias">
        <h2 id="secao-avarias" class="text-heading-sm text-text">Avarias na entrada</h2>
        <div class="mt-3">
            <?= component('textarea', [
                'name' => 'avarias',
                'id' => 'ck-avarias',
                'label' => 'Riscos, amassados e peças danificadas',
                'rows' => 3,
                'value' => $avarias,
                'help' => 'As fotos vão na aba Anexos (no celular dá para tirar na hora).',
                'attrs' => ['maxlength' => (string) OS_CHECKLIST_AVARIAS_MAX],
            ]) ?>
        </div>
        <p class="mt-2 text-caption text-muted">
            <?= component('link', ['label' => $fotos > 0 ? 'Ver anexos (' . $fotos . ')' : 'Enviar fotos', 'href' => $urlAnexos]) ?>
        </p>
    </section>

    <section class="<?= e($caixa) ?>" aria-labelledby="secao-assinatura" <?= js_module('os/assinatura') ?>>
        <h2 id="secao-assinatura" class="text-heading-sm text-text">Assinatura do cliente</h2>
        <input type="hidden" name="assinatura" value="" data-assinatura-valor>
        <?php if ($assinatura !== '') { ?>
            <div class="mt-3" data-assinatura-salva>
                <img src="<?= e($assinatura) ?>" alt="Assinatura do cliente" class="h-28 w-auto max-w-full rounded-sm border border-border bg-field">
                <p class="mt-1 text-caption text-muted"><?= e('Assinado em ' . $assinadoEm) ?></p>
                <div class="mt-2">
                    <?= component('button', ['label' => 'Assinar de novo', 'icon' => 'signature', 'variant' => 'ghost', 'size' => 'sm', 'attrs' => ['data-assinatura-refazer' => true]]) ?>
                </div>
            </div>
        <?php } ?>
        <div class="mt-3" data-assinatura-area<?= $assinatura !== '' ? ' hidden' : '' ?>>
            <p id="assinatura-ajuda" class="text-caption text-muted">O cliente assina com o dedo (ou o mouse) no quadro abaixo.</p>
            <canvas class="mt-2 block h-44 w-full touch-none rounded-sm border border-input bg-field" aria-label="Quadro da assinatura" aria-describedby="assinatura-ajuda" role="img" data-assinatura-quadro></canvas>
            <div class="mt-2">
                <?= component('button', ['label' => 'Limpar', 'icon' => 'eraser', 'variant' => 'ghost', 'size' => 'sm', 'attrs' => ['data-assinatura-apagar' => true]]) ?>
            </div>
        </div>
    </section>

    <div>
        <?= component('button', ['label' => 'Salvar checklist', 'icon' => 'save', 'variant' => 'outline', 'type' => 'submit', 'attrs' => ['data-rotulo-carregando' => 'Salvando…']]) ?>
    </div>
</form>
