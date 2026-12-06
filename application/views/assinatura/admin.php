<?php
/**
 * Mensalidade da instalação, tela do Ricardo (Mecanica; controller
 * Assinatura::admin). Pede a ASSINATURA_ADMIN_SENHA; depois mostra a
 * situação, cria a assinatura no Asaas (uma vez por instalação) e traz o
 * link da fatura em aberto.
 *
 * @var bool                  $logado
 * @var array<string, string> $assinatura  Linhas assinatura_* de configuracoes
 * @var object|null           $emitente
 * @var string|null           $erro
 * @var array<string, string> $erros
 * @var array<string, string> $post
 * @var string|null           $link
 * @var string|null           $aviso
 * @var bool                  $sandbox
 * @var string                $webhook
 */
$caixa = 'rounded-xl border border-border bg-surface p-4 sm:p-6';
$csrfNome = $this->security->get_csrf_token_name();
$csrfValor = $this->security->get_csrf_hash();
$situacao = ASSINATURA_SITUACOES[$assinatura['assinatura_situacao']] ?? ASSINATURA_SITUACOES['sem_assinatura'];
$valor = static fn (string $campo, string $padrao = '') => $post[$campo] ?? $padrao;
?><!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Mensalidade — admin</title>
    <link rel="stylesheet" href="<?= e(assetUrl('assets/dist/app.css')) ?>">
</head>
<body class="min-h-screen bg-bg font-sans text-text antialiased">
    <main class="mx-auto flex w-full max-w-2xl flex-col gap-4 px-4 py-8">
        <header>
            <h1 class="font-display text-heading-xl text-text">Mensalidade da instalação</h1>
            <p class="text-caption text-muted">Cobrança do sistema pelo Asaas<?= $sandbox ? ' (sandbox)' : '' ?>. Só para o suporte.</p>
        </header>

        <?php if ($erro !== null) { ?>
            <?= component('alert', ['variant' => 'danger', 'message' => $erro]) ?>
        <?php } ?>
        <?php if ($aviso !== null) { ?>
            <?= component('alert', ['variant' => 'success', 'message' => $aviso]) ?>
        <?php } ?>

        <?php if (! $logado) { ?>
            <form method="post" class="<?= e($caixa) ?> flex flex-col gap-4">
                <input type="hidden" name="<?= e($csrfNome) ?>" value="<?= e($csrfValor) ?>">
                <input type="hidden" name="acao" value="entrar">
                <?= component('input', ['name' => 'senha', 'label' => 'Senha de admin', 'type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?>
                <div><?= component('button', ['label' => 'Entrar', 'type' => 'submit']) ?></div>
            </form>
        <?php } else { ?>
            <section class="<?= e($caixa) ?>" aria-labelledby="secao-situacao">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="secao-situacao" class="text-heading-sm text-text">Situação</h2>
                    <?= component('pill-status', $situacao) ?>
                </div>
                <?php if ($assinatura['assinatura_id'] !== '') { ?>
                    <dl class="mt-3 grid gap-2 text-body-md sm:grid-cols-2">
                        <div><dt class="text-caption text-muted">Valor</dt><dd><?= e(dinheiro($assinatura['assinatura_valor']) . ' por mês') ?></dd></div>
                        <div><dt class="text-caption text-muted">Forma</dt><dd><?= e(ASSINATURA_FORMAS[$assinatura['assinatura_forma']] ?? $assinatura['assinatura_forma']) ?></dd></div>
                        <div><dt class="text-caption text-muted">Assinatura no Asaas</dt><dd class="font-mono text-caption"><?= e($assinatura['assinatura_id']) ?></dd></div>
                        <div><dt class="text-caption text-muted">Conferida em</dt><dd><?= e($assinatura['assinatura_conferida'] !== '' ? date('d/m/Y H:i', strtotime($assinatura['assinatura_conferida'])) : 'Ainda não') ?></dd></div>
                    </dl>
                    <form method="post" class="mt-4 flex flex-wrap gap-2">
                        <input type="hidden" name="<?= e($csrfNome) ?>" value="<?= e($csrfValor) ?>">
                        <?= component('button', ['label' => 'Link da fatura em aberto', 'icon' => 'external-link', 'variant' => 'outline', 'type' => 'submit', 'attrs' => ['name' => 'acao', 'value' => 'link']]) ?>
                    </form>
                <?php } else { ?>
                    <p class="mt-2 text-body-md text-muted">Ainda sem assinatura: a instalação não é cobrada nem bloqueada.</p>
                <?php } ?>

                <?php if ($link !== null) { ?>
                    <div class="mt-4 flex flex-col gap-2">
                        <?= component('input', ['name' => 'link', 'id' => 'assinatura-link', 'label' => 'Link para o cliente pagar', 'value' => $link, 'readonly' => true, 'class' => 'font-mono text-caption']) ?>
                        <div><?= component('button', ['label' => 'Abrir a fatura', 'icon' => 'external-link', 'variant' => 'ghost', 'href' => $link, 'attrs' => ['target' => '_blank', 'rel' => 'noopener']]) ?></div>
                    </div>
                <?php } ?>
            </section>

            <?php if ($assinatura['assinatura_id'] === '') { ?>
                <form method="post" class="<?= e($caixa) ?> flex flex-col gap-4" aria-labelledby="secao-criar">
                    <input type="hidden" name="<?= e($csrfNome) ?>" value="<?= e($csrfValor) ?>">
                    <input type="hidden" name="acao" value="criar">
                    <h2 id="secao-criar" class="text-heading-sm text-text">Criar a assinatura</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2"><?= component('input', ['name' => 'nome', 'label' => 'Nome do cliente', 'value' => $valor('nome', (string) ($emitente->nome ?? '')), 'required' => true, 'error' => $erros['nome'] ?? null]) ?></div>
                        <?= component('input', ['name' => 'email', 'label' => 'E-mail', 'type' => 'email', 'value' => $valor('email', (string) ($emitente->email ?? '')), 'required' => true, 'error' => $erros['email'] ?? null]) ?>
                        <?= component('input', ['name' => 'documento', 'label' => 'CPF ou CNPJ', 'value' => $valor('documento', (string) ($emitente->cnpj ?? '')), 'required' => true, 'error' => $erros['documento'] ?? null]) ?>
                        <?= component('input', ['name' => 'valor', 'label' => 'Mensalidade (R$)', 'value' => $valor('valor'), 'placeholder' => '75,00', 'required' => true, 'error' => $erros['valor'] ?? null, 'attrs' => ['inputmode' => 'decimal']]) ?>
                        <?= component('select', ['name' => 'forma', 'label' => 'Forma de pagamento', 'options' => ASSINATURA_FORMAS, 'selected' => $valor('forma', 'CREDIT_CARD'), 'error' => $erros['forma'] ?? null]) ?>
                        <?= component('input', ['name' => 'vencimento', 'label' => '1º vencimento', 'type' => 'date', 'value' => $valor('vencimento', date('Y-m-d', strtotime('+1 day'))), 'required' => true, 'error' => $erros['vencimento'] ?? null, 'help' => 'Depois, todo mês no mesmo dia.']) ?>
                    </div>
                    <p class="text-caption text-muted">Fatura vencida e não paga suspende o painel na hora; o pagamento libera sozinho.</p>
                    <div><?= component('button', ['label' => 'Criar assinatura', 'icon' => 'credit-card', 'type' => 'submit']) ?></div>
                </form>
            <?php } ?>

            <section class="<?= e($caixa) ?>" aria-labelledby="secao-webhook">
                <h2 id="secao-webhook" class="text-heading-sm text-text">Aviso do Asaas (webhook)</h2>
                <p class="mt-1 text-caption text-muted">No Asaas: Integrações &gt; Webhooks, eventos de cobrança, com o mesmo token de ASSINATURA_ASAAS_WEBHOOK_TOKEN.</p>
                <p class="mt-2 font-mono text-caption [overflow-wrap:anywhere] text-text"><?= e($webhook) ?></p>
            </section>

            <form method="post">
                <input type="hidden" name="<?= e($csrfNome) ?>" value="<?= e($csrfValor) ?>">
                <?= component('button', ['label' => 'Sair', 'variant' => 'ghost', 'type' => 'submit', 'attrs' => ['name' => 'acao', 'value' => 'sair']]) ?>
            </form>
        <?php } ?>
    </main>
</body>
</html>
