<?php
/**
 * Ajuda (Mecanica): manual de uso com passos e fotos (controller Ajuda).
 *
 * Índice de assuntos no topo, busca que esconde os tópicos que não batem
 * (módulo ajuda/ajuda) e um card por tópico. Fotos de telas largas ocupam a
 * largura do card; as de celular (mais altas que largas) ficam estreitas.
 * Na impressão somem a busca e o índice.
 *
 * @var list<array<string, mixed>> $topicos  ajudaTopicos()
 * @var list<string>               $status   Nomes dos status de OS ativos, na ordem
 */
$caixa = 'rounded-xl border border-border bg-surface p-4 sm:p-6';
$pastaFotos = FCPATH . 'assets/img/ajuda';
?>
<div id="ajuda-topo" class="flex max-w-5xl flex-col gap-6 pt-2 pb-8" <?= js_module('ajuda/ajuda') ?>>
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="font-display text-heading-xl text-text">Ajuda</h1>
            <p class="text-caption text-muted">Passo a passo para usar o sistema. Escolha um assunto ou busque.</p>
        </div>
        <?= component('button', ['label' => 'Imprimir ou salvar PDF', 'icon' => 'printer', 'variant' => 'ghost', 'class' => 'print:hidden', 'attrs' => ['data-ajuda-imprimir' => true]]) ?>
    </header>

    <div class="max-w-xl print:hidden">
        <?= component('input', [
            'name' => 'ajuda_busca',
            'label' => 'Buscar na ajuda',
            'type' => 'search',
            'placeholder' => 'Ex.: placa, assinatura, faturar, senha',
            'autocomplete' => 'off',
            'attrs' => ['data-ajuda-busca' => true],
        ]) ?>
    </div>

    <nav aria-label="Assuntos da ajuda" class="print:hidden" data-ajuda-indice>
        <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <?php foreach ($topicos as $topico) { ?>
                <li data-ajuda-item="<?= e($topico['id']) ?>">
                    <a href="#<?= e($topico['id']) ?>" class="flex h-full items-start gap-3 rounded-xl border border-border bg-surface p-4 transition-colors hover:bg-surface-subtle focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-ring">
                        <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-surface-subtle text-text"><?= icon($topico['icone'], ['class' => 'size-5']) ?></span>
                        <span class="flex min-w-0 flex-col">
                            <span class="text-label-md font-semibold text-text"><?= e($topico['titulo']) ?></span>
                            <span class="text-caption text-muted"><?= e($topico['resumo']) ?></span>
                        </span>
                    </a>
                </li>
            <?php } ?>
        </ul>
    </nav>

    <div hidden data-ajuda-vazio>
        <?= component('empty-state', ['icon' => 'search-x', 'title' => 'Nada encontrado', 'message' => 'Tente outra palavra, como "OS", "cliente" ou "WhatsApp".']) ?>
    </div>

    <?php foreach ($topicos as $topico) { ?>
        <section id="<?= e($topico['id']) ?>" class="<?= e($caixa) ?> scroll-mt-24 break-inside-avoid-page" aria-labelledby="titulo-<?= e($topico['id']) ?>" data-ajuda-topico="<?= e($topico['id']) ?>">
            <div class="flex items-start gap-3">
                <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-surface-subtle text-text"><?= icon($topico['icone'], ['class' => 'size-5']) ?></span>
                <div class="min-w-0">
                    <h2 id="titulo-<?= e($topico['id']) ?>" class="text-heading-sm text-text"><?= e($topico['titulo']) ?></h2>
                    <p class="text-caption text-muted"><?= e($topico['resumo']) ?></p>
                </div>
            </div>

            <ol class="mt-4 flex flex-col gap-3">
                <?php foreach ($topico['passos'] as $numero => $passo) { ?>
                    <li class="flex items-start gap-3 text-body-md text-text">
                        <span class="inline-flex size-7 shrink-0 items-center justify-center rounded-full border border-border bg-surface-subtle text-caption font-semibold text-text" aria-hidden="true"><?= e((string) ($numero + 1)) ?></span>
                        <span class="min-w-0 pt-0.5"><?php foreach (ajudaPartes($passo) as $parte) { ?><?php if ($parte['negrito']) { ?><strong class="font-semibold"><?= e($parte['texto']) ?></strong><?php } else { ?><?= e($parte['texto']) ?><?php } ?><?php } ?></span>
                    </li>
                <?php } ?>
            </ol>

            <?php if (! empty($topico['status']) && $status !== []) { ?>
                <div class="mt-4">
                    <p class="text-label-md text-text">Status desta oficina, na ordem:</p>
                    <ol class="mt-2 flex flex-wrap gap-2">
                        <?php foreach ($status as $nome) { ?>
                            <li class="rounded-full border border-border px-3 py-1 text-caption text-text"><?= e($nome) ?></li>
                        <?php } ?>
                    </ol>
                </div>
            <?php } ?>

            <?php if (! empty($topico['dica'])) { ?>
                <div class="mt-4"><?= component('alert', ['variant' => 'info', 'message' => $topico['dica']]) ?></div>
            <?php } ?>

            <?php $fotos = array_values(array_filter(array_map(static fn ($foto) => ($dados = ajudaFoto($foto['arquivo'], $pastaFotos, base_url())) === null ? null : $dados + ['legenda' => $foto['legenda']], $topico['fotos']))); ?>
            <?php if ($fotos !== []) { ?>
                <?php $largas = count(array_filter($fotos, static fn ($foto) => $foto['altura'] <= $foto['largura'])); ?>
                <div class="mt-5 flex flex-wrap items-start gap-4">
                    <?php foreach ($fotos as $foto) { ?>
                        <?php $celular = $foto['altura'] > $foto['largura']; ?>
                        <figure class="<?= e($celular ? 'w-[220px] sm:w-[260px]' : ($largas > 1 ? 'w-full lg:w-[calc(50%-0.5rem)]' : 'w-full')) ?> break-inside-avoid">
                            <a href="<?= e($foto['url']) ?>" target="_blank" rel="noopener" class="block rounded-lg focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-ring" title="Abrir a foto em tamanho maior">
                                <img src="<?= e($foto['url']) ?>" width="<?= e((string) $foto['largura']) ?>" height="<?= e((string) $foto['altura']) ?>" alt="<?= e($foto['legenda']) ?>" loading="lazy" decoding="async" class="h-auto w-full rounded-lg border border-border">
                            </a>
                            <figcaption class="mt-1.5 text-caption text-muted"><?= e($foto['legenda']) ?></figcaption>
                        </figure>
                    <?php } ?>
                </div>
            <?php } ?>

            <p class="mt-4 print:hidden"><a href="#ajuda-topo" class="text-caption text-muted underline underline-offset-2 hover:text-text">Voltar aos assuntos</a></p>
        </section>
    <?php } ?>

    <p class="text-caption text-muted">Ainda com dúvida? Fale com o suporte.</p>
</div>
