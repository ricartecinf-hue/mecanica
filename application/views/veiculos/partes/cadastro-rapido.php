<?php
/**
 * Modal de cadastro rápido de veículo (Mecanica), no formulário da OS, no
 * mesmo molde do cadastro rápido de cliente (clientes/partes/cadastro-rapido):
 * fica depois do </form> da tela e os campos apontam para o formulário oculto
 * pelo atributo form.
 *
 * O módulo veiculos/cadastro-rapido põe o cliente escolhido na OS no campo
 * clientes_id, envia sem recarregar (Veiculos::cadastroRapido()) e dispara
 * "veiculo-criado" ({veiculo}) no documento; o módulo os/formulario põe o
 * veículo no select e o escolhe.
 */
$idForm = 'form-veiculo-rapido';
$campo = static fn (string $nome, array $props) => $props + [
    'name' => $nome,
    'id' => 'veiculo-rapido-' . $nome,
];
$comForm = static fn (array $attrs) => ['form' => $idForm] + $attrs;
?>
<div <?= js_module('veiculos/cadastro-rapido') ?>>
    <form id="<?= e($idForm) ?>" method="post" action="<?= e(site_url('veiculos/cadastroRapido')) ?>" novalidate hidden>
        <input type="hidden" name="<?= e($this->security->get_csrf_token_name()) ?>" value="<?= e($this->security->get_csrf_hash()) ?>">
        <input type="hidden" name="clientes_id" value="">
    </form>
    <?= component('modal', [
        'id' => 'veiculo-rapido',
        'title' => 'Novo veículo',
        'size' => 'lg',
        'body' => [
            new HtmlSeguro('<div class="grid gap-4 sm:grid-cols-2">'),
            component('input', $campo('placa', [
                'label' => 'Placa',
                'required' => true,
                'help' => 'ABC-1234 ou ABC1D23.',
                'attrs' => $comForm(['maxlength' => 8, 'autocapitalize' => 'characters', 'autocomplete' => 'off', 'data-msg-vazio' => 'Informe a placa.']),
            ])),
            component('input', $campo('marca', ['label' => 'Marca', 'attrs' => $comForm(['maxlength' => 50])])),
            component('input', $campo('modelo', ['label' => 'Modelo', 'attrs' => $comForm(['maxlength' => 80])])),
            component('input', $campo('ano', ['label' => 'Ano', 'placeholder' => '2019/2020', 'attrs' => $comForm(['maxlength' => 9, 'inputmode' => 'numeric'])])),
            component('input', $campo('cor', ['label' => 'Cor', 'attrs' => $comForm(['maxlength' => 30])])),
            component('select', [
                'name' => 'combustivel',
                'id' => 'veiculo-rapido-combustivel',
                'label' => 'Combustível',
                'placeholder' => '—',
                'options' => array_combine(VEICULO_COMBUSTIVEIS, VEICULO_COMBUSTIVEIS),
                'attrs' => $comForm([]),
            ]),
            component('input', $campo('km', ['label' => 'Quilometragem atual', 'attrs' => $comForm(['maxlength' => 10, 'inputmode' => 'numeric'])])),
            new HtmlSeguro('<p class="text-caption text-muted sm:col-span-2">O veículo fica no cadastro do cliente da OS. Só a placa é obrigatória.</p>'),
            new HtmlSeguro('</div>'),
        ],
        'footer' => [
            component('button', ['label' => 'Cancelar', 'variant' => 'ghost', 'attrs' => ['data-modal-fechar' => true]]),
            component('button', ['label' => 'Cadastrar veículo', 'icon' => 'save', 'type' => 'submit', 'attrs' => ['form' => $idForm, 'data-rotulo-carregando' => 'Salvando…']]),
        ],
    ]) ?>
</div>
