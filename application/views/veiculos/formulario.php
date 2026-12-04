<?php
/**
 * Formulário de veículo (Mecanica, etapa 1), no padrão de
 * views/clientes/formulario.php: POST comum com CSRF, validação no navegador
 * pelo módulo formulario/padrao e de novo no servidor
 * (veiculoDadosDoFormulario()), erros em cada campo.
 *
 * @var object                 $cliente  Dono do veículo
 * @var object|null            $veiculo  null ao cadastrar
 * @var array<string, string>  $valores  veiculoValoresDoFormulario()
 * @var array<string, string>  $erros    Por campo; _geral para falha ao salvar
 */
$editando = $veiculo !== null;
$erroGeral = $erros['_geral'] ?? null;
$errosDeCampo = array_diff_key($erros, ['_geral' => true]);
$voltar = site_url('clientes/visualizar/' . (int) $cliente->idClientes) . listagemQuery(['aba' => 'veiculos']);

$campo = static fn (string $nome, array $props) => $props + [
    'name' => $nome,
    'value' => ($valores[$nome] ?? '') !== '' ? $valores[$nome] : null,
    'error' => $errosDeCampo[$nome] ?? null,
];

$caixa = 'rounded-xl border border-border bg-surface p-4 sm:p-6';
$grade = 'mt-4 grid gap-4 sm:grid-cols-2';
?>
<div class="flex max-w-4xl flex-col gap-4 pt-2 pb-8">
    <header>
        <h1 class="font-display text-heading-xl text-text"><?= e($editando ? 'Editar veículo' : 'Novo veículo') ?></h1>
        <p class="text-caption text-muted"><?= e('Cliente: ' . $cliente->nomeCliente) ?></p>
    </header>

    <?php if ($erroGeral !== null) { ?>
        <?= component('alert', ['variant' => 'danger', 'message' => $erroGeral]) ?>
    <?php } elseif ($errosDeCampo !== []) { ?>
        <?= component('alert', ['variant' => 'danger', 'message' => count($errosDeCampo) === 1 ? 'Confira o campo destacado.' : 'Confira os ' . count($errosDeCampo) . ' campos destacados.']) ?>
    <?php } ?>

    <form method="post" action="<?= e(current_url()) ?>" novalidate class="flex flex-col gap-4" <?= js_module('formulario/padrao') ?>>
        <input type="hidden" name="<?= e($this->security->get_csrf_token_name()) ?>" value="<?= e($this->security->get_csrf_hash()) ?>">

        <section class="<?= e($caixa) ?>" aria-labelledby="secao-veiculo">
            <h2 id="secao-veiculo" class="text-heading-sm text-text">Veículo</h2>
            <div class="<?= e($grade) ?>">
                <?= component('input', $campo('placa', [
                    'label' => 'Placa',
                    'required' => true,
                    'help' => 'ABC-1234 ou ABC1D23 (Mercosul).',
                    'attrs' => ['maxlength' => 8, 'autocapitalize' => 'characters', 'autocomplete' => 'off', 'autofocus' => ! $editando, 'data-msg-vazio' => 'Informe a placa.'],
                ])) ?>
                <?= component('input', $campo('marca', ['label' => 'Marca', 'placeholder' => 'Fiat, VW, Chevrolet…', 'attrs' => ['maxlength' => 50]])) ?>
                <?= component('input', $campo('modelo', ['label' => 'Modelo', 'placeholder' => 'Uno 1.0, Gol G5…', 'attrs' => ['maxlength' => 80]])) ?>
                <?= component('input', $campo('ano', ['label' => 'Ano', 'placeholder' => '2019/2020', 'attrs' => ['maxlength' => 9, 'inputmode' => 'numeric']])) ?>
                <?= component('input', $campo('cor', ['label' => 'Cor', 'attrs' => ['maxlength' => 30]])) ?>
                <?= component('select', [
                    'name' => 'combustivel',
                    'label' => 'Combustível',
                    'placeholder' => '—',
                    'options' => array_combine(VEICULO_COMBUSTIVEIS, VEICULO_COMBUSTIVEIS),
                    'selected' => $valores['combustivel'] !== '' ? $valores['combustivel'] : null,
                    'error' => $errosDeCampo['combustivel'] ?? null,
                ]) ?>
                <?= component('input', $campo('km', [
                    'label' => 'Quilometragem atual',
                    'help' => 'Sobe sozinha quando uma OS registra a km de entrada.',
                    'attrs' => ['maxlength' => 10, 'inputmode' => 'numeric'],
                ])) ?>
                <div class="sm:col-span-2">
                    <?= component('textarea', $campo('observacoes', ['label' => 'Observações', 'rows' => 3, 'attrs' => ['maxlength' => 2000]])) ?>
                </div>
            </div>
        </section>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <?= component('button', ['label' => 'Cancelar', 'variant' => 'ghost', 'href' => $voltar]) ?>
            <?= component('button', ['label' => $editando ? 'Salvar alterações' : 'Cadastrar veículo', 'icon' => 'save', 'type' => 'submit', 'attrs' => ['data-rotulo-carregando' => 'Salvando…']]) ?>
        </div>
    </form>
</div>
