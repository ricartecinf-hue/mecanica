<?php
/**
 * Acesso suspenso (Mecanica): mostrada no lugar de qualquer tela do painel
 * quando a mensalidade está atrasada (MY_Controller::exigirMensalidadeEmDia).
 * Leva à fatura do Asaas; "Já paguei" pergunta ao Asaas de novo.
 *
 * @var string|null $link          Fatura em aberto (invoiceUrl do Asaas)
 * @var string      $nome_sistema
 * @var string      $nome_usuario
 */
?><!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e('Acesso suspenso — ' . $nome_sistema) ?></title>
    <link rel="icon" type="image/png" href="<?= e(base_url('assets/img/favicon.png')) ?>">
    <link rel="stylesheet" href="<?= e(assetUrl('assets/dist/app.css')) ?>">
</head>
<body class="min-h-screen bg-bg font-sans text-text antialiased">
    <main class="mx-auto flex min-h-screen w-full max-w-lg flex-col justify-center px-4 py-10">
        <section class="flex flex-col items-center gap-3 rounded-xl border border-border bg-surface p-6 text-center sm:p-8">
            <span class="inline-flex size-12 items-center justify-center rounded-full bg-danger-soft text-danger-ink"><?= icon('lock', ['class' => 'size-6']) ?></span>
            <h1 class="font-display text-heading-lg text-text">Acesso suspenso</h1>
            <p class="text-body-md text-muted"><?= e(($nome_usuario !== '' ? 'Olá, ' . explode(' ', trim($nome_usuario))[0] . '. ' : '') . 'A mensalidade do ' . $nome_sistema . ' está em atraso. Assim que o pagamento cair, o acesso volta sozinho.') ?></p>
            <div class="mt-2 flex w-full flex-col gap-2">
                <?php if ($link !== null) { ?>
                    <?= component('button', ['label' => 'Pagar a mensalidade', 'icon' => 'credit-card', 'href' => $link, 'class' => 'w-full justify-center', 'attrs' => ['target' => '_blank', 'rel' => 'noopener']]) ?>
                <?php } else { ?>
                    <p class="text-body-md text-text">Fale com o suporte para receber o link de pagamento.</p>
                <?php } ?>
                <?= component('button', ['label' => 'Já paguei', 'icon' => 'refresh-cw', 'variant' => 'outline', 'href' => site_url('assinatura/conferir'), 'class' => 'w-full justify-center']) ?>
                <?= component('button', ['label' => 'Sair', 'variant' => 'ghost', 'href' => site_url('login/sair'), 'class' => 'w-full justify-center']) ?>
            </div>
            <p class="text-caption text-muted">Cartão e PIX liberam na hora; boleto, em até 1 dia útil.</p>
        </section>
    </main>
</body>
</html>
