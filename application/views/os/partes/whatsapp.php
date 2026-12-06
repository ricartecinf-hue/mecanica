<?php
/**
 * Mensagens automáticas de WhatsApp da OS (Mecanica): o que foi para o
 * cliente (link do orçamento, carro pronto), com a situação na fila e o
 * motivo quando não saiu. Sem mensagens, não mostra nada. Volta
 * renderizado por os/gerarAprovacao.
 *
 * @var list<object> $mensagens_whatsapp
 */
$mensagens_whatsapp ??= [];
if ($mensagens_whatsapp === []) {
    return;
}
?>
<section class="rounded-xl border border-border bg-surface p-4 sm:p-6" aria-labelledby="secao-whatsapp">
    <h2 id="secao-whatsapp" class="text-heading-sm text-text">Mensagens no WhatsApp</h2>
    <ul class="mt-3 flex flex-col divide-y divide-border">
        <?php foreach ($mensagens_whatsapp as $mensagem) { ?>
            <?php $situacao = WHATSAPP_SITUACOES[$mensagem->situacao] ?? WHATSAPP_SITUACOES['erro']; ?>
            <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                <div class="min-w-0">
                    <p class="text-body-md text-text"><?= e(WHATSAPP_TIPOS[$mensagem->tipo] ?? $mensagem->tipo) ?></p>
                    <p class="text-caption text-muted"><?= e(date('d/m/Y \à\s H:i', strtotime((string) ($mensagem->enviado_em ?: $mensagem->criado_em))) . ($mensagem->situacao !== 'enviada' && trim((string) $mensagem->erro) !== '' ? ' · ' . $mensagem->erro : '')) ?></p>
                </div>
                <?= component('pill-status', $situacao) ?>
            </li>
        <?php } ?>
    </ul>
</section>
