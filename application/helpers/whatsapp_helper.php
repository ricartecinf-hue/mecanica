<?php

/**
 * Mensagens automáticas por WhatsApp (Mecanica), em funções puras para
 * serem testadas: textos, número do cliente, quando tentar de novo e se a
 * Evolution API está configurada no .env.
 */
if (! defined('WHATSAPP_TIPOS')) {
    // Tipo da mensagem: rótulo na OS.
    define('WHATSAPP_TIPOS', [
        'orcamento' => 'Link do orçamento',
        'pronto' => 'Carro pronto',
        'aviso' => 'Aviso para a oficina',
    ]);
}

if (! defined('WHATSAPP_SITUACOES')) {
    // Situação na fila: rótulo e variante do pill-status.
    define('WHATSAPP_SITUACOES', [
        'pendente' => ['label' => 'Na fila', 'variant' => 'info'],
        'enviada' => ['label' => 'Enviada', 'variant' => 'success'],
        'erro' => ['label' => 'Não enviada', 'variant' => 'danger'],
    ]);
}

if (! defined('WHATSAPP_ESPERAS')) {
    // Segundos até a próxima tentativa depois de cada falha. Acabou a
    // lista, a mensagem fica como não enviada.
    define('WHATSAPP_ESPERAS', [60, 300, 900, 3600]);
}

if (! defined('WHATSAPP_VALIDADE')) {
    // Mensagem que não saiu em 12 horas (WhatsApp desconectado) não sai
    // mais: avisar que o carro está pronto um dia depois só confunde.
    define('WHATSAPP_VALIDADE', 12 * 3600);
}

if (! defined('WHATSAPP_CHAVES')) {
    // Chaves em configuracoes (aba WhatsApp). Ligadas só com valor 1.
    define('WHATSAPP_CHAVES', [
        'orcamento' => 'whats_auto_orcamento',
        'pronto' => 'whats_auto_pronto',
        'aviso' => 'whats_aviso_oficina',
    ]);
}

if (! function_exists('whatsappEvolution')) {
    /**
     * Endereço, chave e instância da Evolution API no .env, ou null se
     * faltar algum (aí nada é enfileirado nem enviado).
     *
     * @return array{url: string, chave: string, instancia: string}|null
     */
    function whatsappEvolution(array $env): ?array
    {
        $url = rtrim(trim((string) ($env['EVOLUTION_API_URL'] ?? '')), '/');
        $chave = trim((string) ($env['EVOLUTION_API_KEY'] ?? ''));
        $instancia = trim((string) ($env['EVOLUTION_INSTANCIA'] ?? ''));

        if (! preg_match('#^https?://#', $url) || $chave === '' || preg_match('/^[A-Za-z0-9_-]{1,60}$/', $instancia) !== 1) {
            return null;
        }

        return ['url' => $url, 'chave' => $chave, 'instancia' => $instancia];
    }
}

if (! function_exists('whatsappNumero')) {
    /**
     * Número no formato da Evolution (55 + DDD + número), ou null. Tira o 0
     * da frente (jeito antigo de discar o DDD). Tamanho fora do esperado é
     * número errado: não envia para não cair em outra pessoa.
     */
    function whatsappNumero($telefone): ?string
    {
        $digitos = ltrim((string) preg_replace('/\D/', '', is_scalar($telefone) ? (string) $telefone : ''), '0');
        // DDD + número vem antes do teste do 55, que também é DDD (RS).
        if (strlen($digitos) === 10 || strlen($digitos) === 11) {
            return '55' . $digitos;
        }

        return (strlen($digitos) === 12 || strlen($digitos) === 13) && str_starts_with($digitos, '55') ? $digitos : null;
    }
}

if (! function_exists('whatsappLigado')) {
    /** A mensagem deste tipo está ligada na configuração? */
    function whatsappLigado(string $tipo, array $configuracao): bool
    {
        $chave = WHATSAPP_CHAVES[$tipo] ?? null;

        return $chave !== null && (string) ($configuracao[$chave] ?? '') === '1';
    }
}

if (! function_exists('whatsappProximaTentativa')) {
    /**
     * Quando tentar de novo depois da falha número $tentativas (1 = a
     * primeira), em timestamp, ou null quando não tenta mais.
     */
    function whatsappProximaTentativa(int $tentativas, int $agora): ?int
    {
        $espera = WHATSAPP_ESPERAS[$tentativas - 1] ?? null;

        return $espera === null ? null : $agora + $espera;
    }
}

if (! function_exists('whatsappPrimeiroNome')) {
    function whatsappPrimeiroNome(string $nome): string
    {
        return explode(' ', trim($nome))[0];
    }
}

if (! function_exists('whatsappTextoPronto')) {
    /** Mensagem do carro pronto para o cliente. */
    function whatsappTextoPronto(string $cliente, int $idOs, string $veiculo, string $oficina): string
    {
        $nome = whatsappPrimeiroNome($cliente);
        $carro = trim($veiculo) !== '' ? 'Seu veículo ' . trim($veiculo) : 'Seu veículo';

        return trim(implode("\n\n", array_filter([
            'Olá' . ($nome !== '' ? ' ' . $nome : '') . '! ' . $carro . ' está pronto (OS #' . $idOs . ').',
            'Já pode passar para retirar.',
            trim($oficina),
        ])));
    }
}

if (! function_exists('whatsappTextoAviso')) {
    /** Aviso para a oficina de que o cliente respondeu o orçamento pelo link. */
    function whatsappTextoAviso(bool $aprovou, string $cliente, int $idOs, string $total, string $observacao, string $linkOs): string
    {
        return trim(implode("\n\n", array_filter([
            trim($cliente) . ($aprovou ? ' aprovou' : ' recusou') . ' o orçamento da OS #' . $idOs . ' (' . $total . ').',
            trim($observacao) !== '' ? 'Recado: ' . trim($observacao) : '',
            $linkOs,
        ])));
    }
}
