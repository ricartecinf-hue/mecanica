<?php

/**
 * Orçamento aprovado por link (Mecanica, etapa 4), fora dos controllers para
 * ser testado: o token do link, a situação de cada link e o que a aprovação
 * faz com o status da OS.
 */
if (! defined('OS_APROVACAO_DIAS')) {
    // Quantos dias o link vale.
    define('OS_APROVACAO_DIAS', 15);
}

if (! defined('OS_APROVACAO_OBS_MAX')) {
    define('OS_APROVACAO_OBS_MAX', 500);
}

if (! defined('OS_APROVACAO_SITUACOES')) {
    // Situação do link: rótulo e variante do pill-status.
    define('OS_APROVACAO_SITUACOES', [
        'pendente' => ['label' => 'Aguardando o cliente', 'variant' => 'info'],
        'aprovou' => ['label' => 'Cliente aprovou', 'variant' => 'success'],
        'recusou' => ['label' => 'Cliente recusou', 'variant' => 'danger'],
        'expirado' => ['label' => 'Link vencido', 'variant' => 'neutral'],
        'substituido' => ['label' => 'Link substituído', 'variant' => 'neutral'],
    ]);
}

if (! defined('OS_APROVACAO_ETAPAS_QUE_MUDAM')) {
    // Só OS nestas etapas mudam de status ao ser aprovadas: uma OS já em
    // andamento ou pronta não volta para trás.
    define('OS_APROVACAO_ETAPAS_QUE_MUDAM', ['orcamento', 'aberta']);
}

if (! function_exists('aprovacaoNovoToken')) {
    /** Token do link: 32 bytes aleatórios em hexadecimal (64 caracteres). */
    function aprovacaoNovoToken(): string
    {
        return bin2hex(random_bytes(32));
    }
}

if (! function_exists('aprovacaoHash')) {
    /**
     * Hash guardado no banco para um token do link. Token fora do formato
     * (64 caracteres hexadecimais) devolve null, sem consultar o banco.
     */
    function aprovacaoHash($token): ?string
    {
        if (! is_string($token) || preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return null;
        }

        return hash('sha256', $token);
    }
}

if (! function_exists('aprovacaoSituacao')) {
    /**
     * Situação do link para a tela: a gravada, ou "expirado" para um
     * pendente que passou da validade.
     */
    function aprovacaoSituacao(?object $linha, ?string $agora = null): ?string
    {
        if ($linha === null) {
            return null;
        }

        $situacao = (string) ($linha->situacao ?? '');
        if ($situacao === 'pendente' && (string) $linha->expira_em < ($agora ?? date('Y-m-d H:i:s'))) {
            return 'expirado';
        }

        return isset(OS_APROVACAO_SITUACOES[$situacao]) ? $situacao : null;
    }
}

if (! function_exists('aprovacaoMudaStatus')) {
    /** A aprovação muda o status de uma OS nesta etapa? */
    function aprovacaoMudaStatus(?string $etapa): bool
    {
        return in_array($etapa, OS_APROVACAO_ETAPAS_QUE_MUDAM, true);
    }
}

if (! function_exists('aprovacaoObservacao')) {
    /** Observação do cliente: texto sem espaços nas pontas, até o limite. */
    function aprovacaoObservacao($valor): string
    {
        $texto = is_scalar($valor) ? trim((string) $valor) : '';

        return mb_substr($texto, 0, OS_APROVACAO_OBS_MAX, 'UTF-8');
    }
}

if (! function_exists('aprovacaoTextoWhatsApp')) {
    /** Mensagem pronta para mandar o link pelo WhatsApp. */
    function aprovacaoTextoWhatsApp(string $cliente, int $idOs, string $link, string $oficina): string
    {
        $nome = explode(' ', trim($cliente))[0];

        return trim(implode("\n\n", array_filter([
            'Olá' . ($nome !== '' ? ' ' . $nome : '') . '! O orçamento da OS #' . $idOs . ' está pronto.',
            'Veja os serviços e o valor e aprove por aqui: ' . $link,
            trim($oficina),
        ])));
    }
}
