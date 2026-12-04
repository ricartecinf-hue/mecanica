<?php

/**
 * Checklist de revisão da OS (Mecanica, etapa 5), fora do controller para
 * ser testado: os itens conferidos na revisão, o que vai para o banco e a
 * assinatura do cliente.
 */
if (! defined('OS_CHECKLIST_ITENS')) {
    // Itens da revisão, na ordem da tela. A chave vai para o banco: não mudar.
    define('OS_CHECKLIST_ITENS', [
        'oleo_motor' => 'Óleo do motor',
        'filtro_oleo' => 'Filtro de óleo',
        'filtro_ar' => 'Filtro de ar',
        'filtro_combustivel' => 'Filtro de combustível',
        'filtro_cabine' => 'Filtro de cabine',
        'fluido_freio' => 'Fluido de freio',
        'freios' => 'Pastilhas e discos de freio',
        'pneus' => 'Pneus e calibragem',
        'suspensao' => 'Suspensão',
        'bateria' => 'Bateria',
        'arrefecimento' => 'Arrefecimento',
        'correias' => 'Correias',
        'luzes' => 'Luzes',
        'palhetas' => 'Palhetas do limpador',
    ]);
}

if (! defined('OS_CHECKLIST_ESTADOS')) {
    // Estado de cada item: rótulo e variante do pill-status.
    define('OS_CHECKLIST_ESTADOS', [
        'ok' => ['label' => 'OK', 'variant' => 'success'],
        'atencao' => ['label' => 'Atenção', 'variant' => 'warning'],
        'trocar' => ['label' => 'Trocar', 'variant' => 'danger'],
    ]);
}

if (! defined('OS_CHECKLIST_NAO_VISTO')) {
    // Valor do rádio "Não visto" na tela: grava como estado vazio.
    define('OS_CHECKLIST_NAO_VISTO', 'nao');
}

if (! defined('OS_CHECKLIST_OBS_MAX')) {
    define('OS_CHECKLIST_OBS_MAX', 200);
    define('OS_CHECKLIST_AVARIAS_MAX', 2000);
    // A assinatura em PNG costuma ter 5 a 40 KB; acima disso não é um traço de dedo.
    define('OS_CHECKLIST_ASSINATURA_MAX', 300 * 1024);
}

if (! function_exists('checklistItens')) {
    /**
     * Itens gravados (JSON da coluna itens) com todos os itens da lista, na
     * ordem da tela: [chave => ['estado' => 'ok'|'atencao'|'trocar'|'', 'obs' => '']].
     * Chaves e estados fora da lista são ignorados.
     *
     * @return array<string, array{estado: string, obs: string}>
     */
    function checklistItens($json): array
    {
        $gravados = is_string($json) ? json_decode($json, true) : null;
        $gravados = is_array($gravados) ? $gravados : [];

        $itens = [];
        foreach (array_keys(OS_CHECKLIST_ITENS) as $chave) {
            $item = is_array($gravados[$chave] ?? null) ? $gravados[$chave] : [];
            $estado = is_string($item['estado'] ?? null) && isset(OS_CHECKLIST_ESTADOS[$item['estado']]) ? $item['estado'] : '';
            $obs = is_string($item['obs'] ?? null) ? $item['obs'] : '';
            $itens[$chave] = ['estado' => $estado, 'obs' => $obs];
        }

        return $itens;
    }
}

if (! function_exists('checklistAssinatura')) {
    /**
     * Assinatura vinda do navegador (data URL PNG do canvas). Vazia devolve
     * null; qualquer coisa que não seja um PNG de verdade, ou grande demais,
     * devolve false.
     *
     * @return string|null|false
     */
    function checklistAssinatura($valor)
    {
        $valor = is_string($valor) ? trim($valor) : '';
        if ($valor === '') {
            return null;
        }

        $prefixo = 'data:image/png;base64,';
        if (! str_starts_with($valor, $prefixo) || strlen($valor) > OS_CHECKLIST_ASSINATURA_MAX * 4 / 3 + strlen($prefixo) + 4) {
            return false;
        }

        $png = base64_decode(substr($valor, strlen($prefixo)), true);
        if ($png === false || ! str_starts_with($png, "\x89PNG\r\n\x1a\n") || strlen($png) > OS_CHECKLIST_ASSINATURA_MAX) {
            return false;
        }

        return $prefixo . base64_encode($png);
    }
}

if (! function_exists('checklistDadosDoFormulario')) {
    /**
     * Confere o POST do checklist e devolve o que vai para os_checklist.
     * A assinatura só entra em dados quando muda: 'assinatura' com o PNG
     * novo, ou null com limpar_assinatura=1. Sem nenhuma das duas, a
     * gravada fica.
     *
     * @param  mixed  $post  $this->input->post()
     * @return array{0: array<string, mixed>, 1: array<string, string>}  [dados, erros por campo]
     */
    function checklistDadosDoFormulario($post): array
    {
        $post = is_array($post) ? $post : [];
        $estados = is_array($post['estado'] ?? null) ? $post['estado'] : [];
        $observacoes = is_array($post['obs'] ?? null) ? $post['obs'] : [];
        $erros = [];

        $itens = [];
        foreach (array_keys(OS_CHECKLIST_ITENS) as $chave) {
            $estado = is_scalar($estados[$chave] ?? null) ? (string) $estados[$chave] : '';
            $estado = $estado === OS_CHECKLIST_NAO_VISTO ? '' : $estado;
            if ($estado !== '' && ! isset(OS_CHECKLIST_ESTADOS[$estado])) {
                $erros['estado[' . $chave . ']'] = 'Escolha OK, Atenção ou Trocar.';
                $estado = '';
            }

            $obs = is_scalar($observacoes[$chave] ?? null) ? trim((string) $observacoes[$chave]) : '';
            if (mb_strlen($obs, 'UTF-8') > OS_CHECKLIST_OBS_MAX) {
                $erros['obs[' . $chave . ']'] = 'Use até ' . OS_CHECKLIST_OBS_MAX . ' caracteres.';
                $obs = mb_substr($obs, 0, OS_CHECKLIST_OBS_MAX, 'UTF-8');
            }

            if ($estado !== '' || $obs !== '') {
                $itens[$chave] = ['estado' => $estado, 'obs' => $obs];
            }
        }

        $avarias = is_scalar($post['avarias'] ?? null) ? trim((string) $post['avarias']) : '';
        if (mb_strlen($avarias, 'UTF-8') > OS_CHECKLIST_AVARIAS_MAX) {
            $erros['avarias'] = 'Use até ' . OS_CHECKLIST_AVARIAS_MAX . ' caracteres.';
        }

        $dados = [
            'itens' => $itens === [] ? null : json_encode($itens, JSON_UNESCAPED_UNICODE),
            'avarias' => $avarias === '' ? null : mb_substr($avarias, 0, OS_CHECKLIST_AVARIAS_MAX, 'UTF-8'),
        ];

        $assinatura = checklistAssinatura($post['assinatura'] ?? null);
        if ($assinatura === false) {
            $erros['assinatura'] = 'A assinatura não chegou certa. Limpe e assine de novo.';
        } elseif ($assinatura !== null) {
            $dados['assinatura'] = $assinatura;
        } elseif (($post['limpar_assinatura'] ?? '') === '1') {
            $dados['assinatura'] = null;
        }

        return [$dados, $erros];
    }
}

if (! function_exists('checklistResumo')) {
    /**
     * Quantos itens em cada estado: ['ok' => 3, 'atencao' => 1, 'trocar' => 0].
     *
     * @param  array<string, array{estado: string, obs: string}>  $itens
     * @return array<string, int>
     */
    function checklistResumo(array $itens): array
    {
        $resumo = array_fill_keys(array_keys(OS_CHECKLIST_ESTADOS), 0);
        foreach ($itens as $item) {
            if (isset($resumo[$item['estado']])) {
                $resumo[$item['estado']]++;
            }
        }

        return $resumo;
    }
}

if (! function_exists('checklistPreenchido')) {
    /** O checklist tem algo além de vazio (item, avaria ou assinatura)? */
    function checklistPreenchido(?object $checklist): bool
    {
        if ($checklist === null) {
            return false;
        }

        $itens = array_filter(checklistItens($checklist->itens ?? null), static fn (array $item) => $item['estado'] !== '' || $item['obs'] !== '');

        return $itens !== [] || trim((string) ($checklist->avarias ?? '')) !== '' || ! empty($checklist->assinatura);
    }
}
