<?php

require_once __DIR__ . '/../helpers/assinatura_helper.php';

/**
 * Cliente da API do Asaas para a mensalidade da instalação (Mecanica). Não
 * é o gateway do Map-OS (libraries/Gateways/Asaas.php), que a oficina usa
 * para cobrar os clientes dela: este usa a conta do Ricardo.
 *
 * O transporte HTTP é injetável para os testes: fn(metodo, url, cabecalhos,
 * corpo) => [status, corpo decodificado ou null].
 */
class Asaas_assinatura
{
    /** @var callable */
    private $http;

    /** @param array{url: string, chave: string} $config */
    public function __construct(private array $config, ?callable $http = null)
    {
        $this->http = $http ?? [$this, 'curl'];
    }

    /**
     * Cria o cliente e a assinatura mensal. Devolve os ids e o link da
     * primeira fatura, ou o erro.
     *
     * @param  array{nome: string, email: string, documento: string, valor: string, forma: string, vencimento: string}  $dados
     * @return array{cliente?: string, assinatura?: string, link?: string|null, erro?: string}
     */
    public function assinar(array $dados, string $descricao): array
    {
        [$status, $cliente] = $this->chamar('POST', '/customers', ['name' => $dados['nome'], 'email' => $dados['email'], 'cpfCnpj' => $dados['documento']]);
        if ($status !== 200 || ! is_string($cliente['id'] ?? null)) {
            return ['erro' => 'O Asaas recusou o cliente: ' . $this->motivo($status, $cliente)];
        }

        [$status, $assinatura] = $this->chamar('POST', '/subscriptions', [
            'customer' => $cliente['id'],
            'billingType' => $dados['forma'],
            'value' => (float) $dados['valor'],
            'nextDueDate' => $dados['vencimento'],
            'cycle' => 'MONTHLY',
            'description' => $descricao,
        ]);
        if ($status !== 200 || ! is_string($assinatura['id'] ?? null)) {
            return ['erro' => 'O Asaas recusou a assinatura: ' . $this->motivo($status, $assinatura), 'cliente' => $cliente['id']];
        }

        return ['cliente' => $cliente['id'], 'assinatura' => $assinatura['id'], 'link' => $this->faturaEmAberto($cliente['id'])];
    }

    /** Link da fatura a pagar: a vencida mais antiga, senão a próxima. */
    public function faturaEmAberto(string $cliente): ?string
    {
        foreach (['OVERDUE', 'PENDING'] as $situacao) {
            [$status, $dados] = $this->chamar('GET', '/payments?customer=' . rawurlencode($cliente) . '&status=' . $situacao . '&limit=1');
            $link = $dados['data'][0]['invoiceUrl'] ?? null;
            if ($status === 200 && is_string($link) && str_starts_with($link, 'https://')) {
                return $link;
            }
        }

        return null;
    }

    /**
     * Situação do cliente pelas faturas (assinaturaSituacao()), ou null se o
     * Asaas não respondeu.
     */
    public function situacao(string $cliente, string $atual): ?string
    {
        $contar = function (string $situacao) use ($cliente): ?int {
            [$status, $dados] = $this->chamar('GET', '/payments?customer=' . rawurlencode($cliente) . '&status=' . $situacao . '&limit=1');

            return $status === 200 && is_int($dados['totalCount'] ?? null) ? $dados['totalCount'] : null;
        };

        $vencidas = $contar('OVERDUE');
        if ($vencidas === null) {
            return null;
        }
        $pagas = $vencidas > 0 ? 0 : (int) $contar('RECEIVED') + (int) $contar('CONFIRMED');

        return assinaturaSituacao($vencidas > 0, $pagas > 0, $atual);
    }

    private function motivo(int $status, $dados): string
    {
        $erro = $dados['errors'][0]['description'] ?? null;

        return is_string($erro) && $erro !== '' ? mb_substr($erro, 0, 200) : ($status === 0 ? 'sem resposta.' : 'erro ' . $status . '.');
    }

    /** @return array{0: int, 1: mixed} */
    private function chamar(string $metodo, string $caminho, ?array $corpo = null): array
    {
        return ($this->http)($metodo, $this->config['url'] . $caminho, ['access_token: ' . $this->config['chave'], 'Content-Type: application/json', 'User-Agent: Mecanica'], $corpo === null ? null : json_encode($corpo));
    }

    /** @return array{0: int, 1: mixed} */
    private function curl(string $metodo, string $url, array $cabecalhos, ?string $corpo): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $metodo,
            CURLOPT_HTTPHEADER => $cabecalhos,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
        ]);
        if ($corpo !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $corpo);
        }
        $resposta = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        return [$resposta === false ? 0 : $status, is_string($resposta) ? json_decode($resposta, true) : null];
    }
}
