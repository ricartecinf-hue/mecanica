<?php

/**
 * Mensalidade da instalação (Mecanica): o Ricardo cobra a oficina pelo
 * Asaas, como no Zuni. Funções puras para serem testadas.
 *
 * A situação fica em configuracoes (assinatura_*). Só "inadimplente"
 * bloqueia o painel; sem a chave do Asaas no .env nada é cobrado nem
 * bloqueado. Quem decide a situação é o próprio Asaas: há fatura vencida em
 * aberto = inadimplente (assinaturaSituacao()).
 */
if (! defined('ASSINATURA_SITUACOES')) {
    define('ASSINATURA_SITUACOES', [
        'sem_assinatura' => ['label' => 'Sem assinatura', 'variant' => 'neutral'],
        'pendente' => ['label' => 'Aguardando o 1º pagamento', 'variant' => 'info'],
        'ativo' => ['label' => 'Em dia', 'variant' => 'success'],
        'inadimplente' => ['label' => 'Pagamento atrasado', 'variant' => 'danger'],
    ]);
}

if (! defined('ASSINATURA_FORMAS')) {
    // billingType do Asaas: rótulo na tela de admin.
    define('ASSINATURA_FORMAS', [
        'CREDIT_CARD' => 'Cartão de crédito',
        'PIX' => 'PIX',
        'BOLETO' => 'Boleto',
        'UNDEFINED' => 'O cliente escolhe',
    ]);
}

if (! defined('ASSINATURA_CHAVES')) {
    // Linhas de configuracoes.
    define('ASSINATURA_CHAVES', ['assinatura_cliente', 'assinatura_id', 'assinatura_situacao', 'assinatura_valor', 'assinatura_forma', 'assinatura_conferida']);
}

if (! function_exists('assinaturaAsaas')) {
    /**
     * Endereço da API, chave, token do webhook e senha da tela de admin no
     * .env, ou null sem a chave (aí não há cobrança nem bloqueio).
     *
     * @return array{url: string, chave: string, token: string, senha: string}|null
     */
    function assinaturaAsaas(array $env): ?array
    {
        $chave = trim((string) ($env['ASSINATURA_ASAAS_API_KEY'] ?? ''));
        if ($chave === '') {
            return null;
        }
        $sandbox = filter_var($env['ASSINATURA_ASAAS_SANDBOX'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return [
            'url' => $sandbox ? 'https://api-sandbox.asaas.com/v3' : 'https://api.asaas.com/v3',
            'chave' => $chave,
            'token' => trim((string) ($env['ASSINATURA_ASAAS_WEBHOOK_TOKEN'] ?? '')),
            'senha' => trim((string) ($env['ASSINATURA_ADMIN_SENHA'] ?? '')),
        ];
    }
}

if (! function_exists('assinaturaConfere')) {
    /** Segredo recebido confere com o esperado? Esperado vazio nunca confere. */
    function assinaturaConfere(string $esperado, $recebido): bool
    {
        return $esperado !== '' && is_string($recebido) && hash_equals($esperado, $recebido);
    }
}

if (! function_exists('assinaturaBloqueia')) {
    /** A situação gravada bloqueia o painel? Só com o Asaas configurado. */
    function assinaturaBloqueia(array $configuracao, array $env): bool
    {
        return assinaturaAsaas($env) !== null && ($configuracao['assinatura_situacao'] ?? '') === 'inadimplente';
    }
}

if (! function_exists('assinaturaIsento')) {
    /**
     * O usuário entra mesmo com a mensalidade atrasada? Só os e-mails de
     * ASSINATURA_ISENTOS (o suporte), sem diferença de maiúsculas.
     */
    function assinaturaIsento($email, array $env): bool
    {
        $email = is_string($email) ? mb_strtolower(trim($email)) : '';
        if ($email === '') {
            return false;
        }
        $isentos = array_filter(array_map(static fn ($item) => mb_strtolower(trim($item)), explode(',', (string) ($env['ASSINATURA_ISENTOS'] ?? ''))));

        return in_array($email, $isentos, true);
    }
}

if (! function_exists('assinaturaSituacao')) {
    /**
     * Situação a partir das faturas: alguma vencida em aberto = inadimplente;
     * senão, alguma paga = ativo; senão continua a atual (pendente).
     */
    function assinaturaSituacao(bool $temVencida, bool $temPaga, string $atual): string
    {
        if ($temVencida) {
            return 'inadimplente';
        }
        if ($temPaga) {
            return 'ativo';
        }

        return $atual === 'inadimplente' ? 'pendente' : ($atual !== '' ? $atual : 'pendente');
    }
}

if (! function_exists('assinaturaDadosDoFormulario')) {
    /**
     * Confere o formulário de criar a assinatura.
     *
     * @return array{0: array<string, string>, 1: array<string, string>}  [dados, erros]
     */
    function assinaturaDadosDoFormulario(array $post, ?string $hoje = null): array
    {
        $texto = static fn ($chave) => is_scalar($post[$chave] ?? null) ? trim((string) $post[$chave]) : '';
        $dados = [
            'nome' => mb_substr($texto('nome'), 0, 100),
            'email' => $texto('email'),
            'documento' => (string) preg_replace('/\D/', '', $texto('documento')),
            // 1.234,56 (máscara de dinheiro) ou 1234.56.
            'valor' => str_contains($texto('valor'), ',') ? str_replace(',', '.', str_replace('.', '', $texto('valor'))) : $texto('valor'),
            'forma' => $texto('forma'),
            'vencimento' => $texto('vencimento'),
        ];
        $erros = [];

        if ($dados['nome'] === '') {
            $erros['nome'] = 'Informe o nome.';
        }
        if (! filter_var($dados['email'], FILTER_VALIDATE_EMAIL)) {
            $erros['email'] = 'E-mail inválido.';
        }
        if (! in_array(strlen($dados['documento']), [11, 14], true)) {
            $erros['documento'] = 'CPF ou CNPJ com 11 ou 14 dígitos.';
        }
        if (! preg_match('/^\d+(\.\d{1,2})?$/', $dados['valor']) || (float) $dados['valor'] < 5) {
            $erros['valor'] = 'Valor a partir de R$ 5,00.';
        }
        if (! isset(ASSINATURA_FORMAS[$dados['forma']])) {
            $erros['forma'] = 'Escolha a forma de pagamento.';
        }
        $data = DateTime::createFromFormat('!Y-m-d', $dados['vencimento']);
        if (! $data || $data->format('Y-m-d') !== $dados['vencimento'] || $dados['vencimento'] < ($hoje ?? date('Y-m-d'))) {
            $erros['vencimento'] = 'Data de hoje em diante.';
        }

        return [$dados, $erros];
    }
}
