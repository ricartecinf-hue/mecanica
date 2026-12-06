<?php

/**
 * Cliente da Evolution API (WhatsApp) para as mensagens automáticas
 * (Mecanica). Endereço, chave e instância vêm do .env (whatsappEvolution()).
 * Cada instalação usa a própria instância (EVOLUTION_INSTANCIA).
 *
 * O transporte HTTP é injetável para os testes: fn(metodo, url, cabecalhos,
 * corpo) => [status, corpo decodificado ou null].
 */
class Evolution
{
    /** @var callable */
    private $http;

    public function __construct(private array $config, ?callable $http = null)
    {
        $this->http = $http ?? [$this, 'curl'];
    }

    /** Estado da conexão: open (conectado), connecting, close, ou null se não deu para saber. */
    public function estado(): ?string
    {
        [$status, $dados] = $this->chamar('GET', '/instance/connectionState/' . $this->config['instancia']);
        if ($status === 404) {
            return 'close';
        }
        if ($status !== 200) {
            return null;
        }

        // Instância apagada ainda pode responder 200 sem o estado.
        return is_string($dados['instance']['state'] ?? null) ? $dados['instance']['state'] : 'close';
    }

    public function conectado(): bool
    {
        return $this->estado() === 'open';
    }

    /** Número conectado (só dígitos), ou null. */
    public function numero(): ?string
    {
        [$status, $dados] = $this->chamar('GET', '/instance/fetchInstances?instanceName=' . rawurlencode($this->config['instancia']));
        if ($status !== 200 || ! is_array($dados)) {
            return null;
        }
        $item = array_is_list($dados) ? ($dados[0] ?? []) : $dados;
        $dono = $item['ownerJid'] ?? $item['instance']['owner'] ?? $item['owner'] ?? '';
        $digitos = (string) preg_replace('/\D/', '', strstr((string) $dono, '@', true) ?: (string) $dono);

        return $digitos !== '' ? $digitos : null;
    }

    /**
     * Pede a conexão: com $numero, o código de pareamento (digitado no
     * celular); sem, o QR code (imagem em data URL). Já conectado não pede
     * nada: um QR novo para um número logado derruba a sessão do celular.
     *
     * @return array{conectado?: true, qrcode?: string, codigo?: string, erro?: string}
     */
    public function conectar(?string $numero = null): array
    {
        if ($this->estado() === 'open') {
            return ['conectado' => true];
        }

        [$status, $dados] = $this->chamar('POST', '/instance/create', array_filter([
            'instanceName' => $this->config['instancia'],
            'integration' => 'WHATSAPP-BAILEYS',
            'qrcode' => true,
            'number' => $numero,
        ], static fn ($valor) => $valor !== null));

        $criou = $status >= 200 && $status < 300;
        if (! $criou && ! str_contains(strtolower((string) json_encode($dados)), 'already in use')) {
            return ['erro' => 'Não foi possível criar a conexão no servidor do WhatsApp.'];
        }

        if (! $criou) {
            [$status, $dados] = $this->chamar('GET', '/instance/connect/' . $this->config['instancia'] . ($numero !== null ? '?number=' . $numero : ''));
        }

        if ($numero !== null) {
            $codigo = $dados['pairingCode'] ?? $dados['qrcode']['pairingCode'] ?? null;

            return is_string($codigo) && $codigo !== '' ? ['codigo' => $codigo] : ['erro' => 'Não foi possível gerar o código. Tente de novo em alguns segundos.'];
        }

        $qr = $dados['base64'] ?? $dados['qrcode']['base64'] ?? null;

        return is_string($qr) && str_starts_with($qr, 'data:image/') ? ['qrcode' => $qr] : ['erro' => 'Não foi possível gerar o QR code. Tente de novo em alguns segundos.'];
    }

    /** Desconecta o número. Já desconectado também conta como certo. */
    public function desconectar(): bool
    {
        [$status] = $this->chamar('DELETE', '/instance/logout/' . $this->config['instancia']);

        return ($status >= 200 && $status < 300) || $this->estado() !== 'open';
    }

    /** Envia um texto. Devolve null quando foi, ou o motivo da falha. */
    public function enviarTexto(string $numero, string $texto): ?string
    {
        [$status, $dados] = $this->chamar('POST', '/message/sendText/' . $this->config['instancia'], ['number' => $numero, 'text' => $texto]);
        if ($status >= 200 && $status < 300) {
            return null;
        }
        if ($status === 0) {
            return 'Sem resposta do servidor do WhatsApp.';
        }
        $detalhe = $dados['response']['message'] ?? $dados['message'] ?? null;
        if (is_array($detalhe)) {
            $detalhe = json_encode($detalhe, JSON_UNESCAPED_UNICODE);
        }
        // "exists": false é número sem WhatsApp.
        if (str_contains((string) $detalhe, '"exists":false')) {
            return 'Este número não tem WhatsApp.';
        }

        return 'Erro ' . $status . ' do servidor do WhatsApp' . (is_string($detalhe) && $detalhe !== '' ? ': ' . mb_substr($detalhe, 0, 150) : '.');
    }

    /** @return array{0: int, 1: mixed} */
    private function chamar(string $metodo, string $caminho, ?array $corpo = null): array
    {
        return ($this->http)($metodo, $this->config['url'] . $caminho, ['apikey: ' . $this->config['chave'], 'Content-Type: application/json'], $corpo === null ? null : json_encode($corpo));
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
