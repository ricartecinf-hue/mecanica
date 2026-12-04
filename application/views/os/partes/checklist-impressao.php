<?php
/**
 * Checklist de revisão na impressão A4 da OS (Mecanica, etapa 5): os itens
 * preenchidos e as avarias. A assinatura vai no rodapé (imprimirOs.php).
 *
 * @var object|null $checklist
 */
if (! checklistPreenchido($checklist ?? null)) {
    return;
}
$itens = array_filter(checklistItens($checklist->itens ?? null), static fn (array $item) => $item['estado'] !== '' || $item['obs'] !== '');
$avarias = trim((string) ($checklist->avarias ?? ''));
?>
<?php if ($itens !== []) { ?>
    <table class="doc-tabela break-inside-avoid">
        <thead>
            <tr>
                <th class="text-left">CHECKLIST DE REVISÃO</th>
                <th class="w-[90px] text-center">ESTADO</th>
                <th class="text-left">OBSERVAÇÃO</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($itens as $chave => $item) { ?>
                <tr>
                    <td><?= e(OS_CHECKLIST_ITENS[$chave]) ?></td>
                    <td class="text-center"><b><?= e($item['estado'] !== '' ? OS_CHECKLIST_ESTADOS[$item['estado']]['label'] : '') ?></b></td>
                    <td><?= e($item['obs']) ?></td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
<?php } ?>
<?php if ($avarias !== '') { ?>
    <div class="doc-subtitulo">AVARIAS NA ENTRADA</div>
    <div class="doc-dados">
        <div class="font-normal whitespace-pre-line"><?= e($avarias) ?></div>
    </div>
<?php } ?>
