<?php
/**
 * Aprovação do orçamento pelo link (Mecanica, etapa 4), no resumo da OS:
 * a situação do último link (aguardando, aprovado, recusado, vencido), a
 * resposta do cliente (com a assinatura, se aprovou) e o botão que gera um link novo. O link inteiro só
 * aparece logo depois de gerado ($aprovacao_link), com copiar e WhatsApp.
 * Volta renderizado por os/gerarAprovacao.
 *
 * @var object      $os
 * @var array<string, bool> $pode
 * @var object|null $aprovacao
 * @var string|null $aprovacao_link
 * @var array|null  $whatsapp
 * @var object|null $emitente
 */
$idOs = (int) $os->idOs;
$situacao = aprovacaoSituacao($aprovacao);
$quando = static fn ($data) => date('d/m/Y \à\s H:i', strtotime((string) $data));

if ($situacao === null && ! $pode['editar']) {
    return;
}
?>
<section class="rounded-xl border border-border bg-surface p-4 sm:p-6" aria-labelledby="secao-aprovacao">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="secao-aprovacao" class="text-heading-sm text-text">Aprovação do orçamento</h2>
        <?php if ($situacao !== null) { ?>
            <?= component('pill-status', OS_APROVACAO_SITUACOES[$situacao]) ?>
        <?php } ?>
    </div>

    <?php if ($aprovacao_link !== null) { ?>
        <div class="mt-3 flex flex-col gap-2">
            <label for="aprovacao-link" class="text-label-md text-text">Link para o cliente</label>
            <div class="flex flex-col gap-2 sm:flex-row">
                <input id="aprovacao-link" type="text" readonly value="<?= e($aprovacao_link) ?>" class="block w-full min-w-0 rounded-sm border border-input bg-field px-3 py-2 text-body-md text-text">
                <?= component('button', ['label' => 'Copiar', 'icon' => 'copy', 'variant' => 'outline', 'attrs' => ['data-copiar' => 'aprovacao-link', 'data-copiar-mensagem' => 'Link copiado.']]) ?>
                <?= component('button', [
                    'label' => 'Mandar no WhatsApp',
                    'icon' => 'message-circle',
                    'variant' => 'outline',
                    'href' => 'https://wa.me/' . ($whatsapp['telefone'] ?? '') . '?text=' . rawurlencode(aprovacaoTextoWhatsApp((string) $os->nomeCliente, $idOs, $aprovacao_link, (string) ($emitente->nome ?? ''))),
                    'attrs' => ['target' => '_blank', 'rel' => 'noopener'],
                ]) ?>
            </div>
            <p class="text-caption text-muted"><?= e('Vale até ' . date('d/m/Y', strtotime((string) $aprovacao->expira_em)) . '. Copie agora: por segurança, o link inteiro não fica salvo; depois só dá para gerar outro.') ?></p>
        </div>
    <?php } elseif ($situacao === 'pendente') { ?>
        <p class="mt-2 text-body-md text-text"><?= e('Link enviado em ' . $quando($aprovacao->criado_em) . '. Vale até ' . date('d/m/Y', strtotime((string) $aprovacao->expira_em)) . '.') ?></p>
    <?php } elseif (in_array($situacao, ['aprovou', 'recusou'], true)) { ?>
        <p class="mt-2 text-body-md text-text"><?= e(($situacao === 'aprovou' ? 'O cliente aprovou' : 'O cliente recusou') . ' em ' . $quando($aprovacao->respondido_em) . ($aprovacao->total !== null ? ', no valor de ' . dinheiro($aprovacao->total) : '') . '.') ?></p>
        <?php if (trim((string) $aprovacao->observacao) !== '') { ?>
            <p class="mt-1 text-body-md whitespace-pre-line [overflow-wrap:anywhere] text-muted"><?= e('Recado: ' . $aprovacao->observacao) ?></p>
        <?php } ?>
        <?php if (trim((string) ($aprovacao->assinatura ?? '')) !== '') { ?>
            <img src="<?= e($aprovacao->assinatura) ?>" alt="Assinatura do cliente na aprovação" class="mt-2 h-24 w-auto max-w-full rounded-sm border border-border bg-field">
        <?php } ?>
        <p class="mt-1 text-caption text-muted"><?= e('IP: ' . $aprovacao->ip) ?></p>
    <?php } elseif ($situacao === 'expirado') { ?>
        <p class="mt-2 text-body-md text-muted"><?= e('O link mandado em ' . $quando($aprovacao->criado_em) . ' venceu sem resposta.') ?></p>
    <?php } elseif ($situacao === null) { ?>
        <p class="mt-2 text-body-md text-muted">Mande um link para o cliente ver serviços, peças e total no celular e aprovar sem precisar ligar.</p>
    <?php } ?>

    <?php if ($pode['editar']) { ?>
        <form method="post" action="<?= e(site_url('os/gerarAprovacao')) ?>" novalidate class="mt-3" data-os-acao="aprovacao">
            <input type="hidden" name="idOs" value="<?= e($idOs) ?>">
            <?= component('button', [
                'label' => $situacao === null ? 'Gerar link de aprovação' : 'Gerar novo link',
                'icon' => 'send',
                'variant' => 'outline',
                'type' => 'submit',
                'attrs' => ['data-rotulo-carregando' => 'Gerando…'],
            ]) ?>
            <?php if ($situacao === 'pendente' && $aprovacao_link === null) { ?>
                <p class="mt-1 text-caption text-muted">O link anterior deixa de valer.</p>
            <?php } ?>
        </form>
    <?php } ?>
</section>
