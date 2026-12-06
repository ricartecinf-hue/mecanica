<?php

require_once __DIR__ . '/../helpers/whatsapp_helper.php';

/**
 * Fila das mensagens automáticas por WhatsApp (Mecanica). Quem enfileira
 * confere se a mensagem está ligada; o cron (whatsapp_envio/processar)
 * envia pela Evolution API.
 *
 * Recebe o banco no construtor para poder ser usado de dentro do Os_model
 * (troca de status pelo painel, API, faturamento, link) e nos testes.
 */
class Whatsapp_model extends CI_Model
{
    /** @var object */
    public $db;

    private ?bool $disponivel = null;

    public function __construct($db = null)
    {
        $this->db = $db ?? get_instance()->db;
    }

    /** A tabela existe (migration aplicada)? */
    public function disponivel(): bool
    {
        return $this->disponivel ??= $this->db->table_exists('whatsapp_fila');
    }

    /** Valores das chaves do WhatsApp em configuracoes. */
    public function configuracao(): array
    {
        $linhas = $this->db->where_in('config', array_merge(array_values(WHATSAPP_CHAVES), ['whats_numero_oficina']))->get('configuracoes')->result();
        $valores = [];
        foreach ($linhas as $linha) {
            $valores[$linha->config] = (string) $linha->valor;
        }

        return $valores;
    }

    /** A mensagem deste tipo vai para a fila (tabela, Evolution no .env e ligada)? */
    public function pode(string $tipo, ?array $env = null): bool
    {
        return isset(WHATSAPP_TIPOS[$tipo]) && $this->disponivel() && whatsappEvolution($env ?? $_ENV) !== null && whatsappLigado($tipo, $this->configuracao());
    }

    /**
     * Põe a mensagem na fila, se o tipo estiver ligado e a Evolution
     * configurada. Sem número válido a mensagem fica registrada como não
     * enviada, para a OS mostrar o motivo. Devolve o id, ou null quando não
     * enfileirou.
     */
    public function enfileirar(?int $idOs, string $tipo, $telefone, string $texto, ?array $env = null): ?int
    {
        if (! $this->pode($tipo, $env)) {
            return null;
        }

        $numero = whatsappNumero($telefone);
        $agora = date('Y-m-d H:i:s');
        $this->db->insert('whatsapp_fila', [
            'os_id' => $idOs,
            'tipo' => $tipo,
            'numero' => $numero,
            'texto' => $texto,
            'situacao' => $numero === null ? 'erro' : 'pendente',
            'tentativas' => 0,
            'criado_em' => $agora,
            'proxima_em' => $agora,
            'erro' => $numero === null ? ($tipo === 'aviso' ? 'Número da oficina não configurado.' : 'Cliente sem celular válido.') : null,
        ]);

        return (int) $this->db->insert_id();
    }

    /**
     * Mudança de status (Os_model::registrarStatus): entrar na etapa
     * Finalizada manda o "carro pronto" para o cliente.
     */
    public function aoMudarStatus(int $idOs, ?int $anterior, int $novo, ?array $env = null): void
    {
        if ($anterior === null || ! $this->disponivel()) {
            return;
        }

        $etapas = [];
        foreach ($this->db->where_in('id', [$anterior, $novo])->get('os_status')->result() as $status) {
            $etapas[(int) $status->id] = (string) $status->etapa;
        }
        if (($etapas[$novo] ?? null) !== 'finalizada' || ($etapas[$anterior] ?? null) === 'finalizada') {
            return;
        }

        $os = $this->pode('pronto', $env) ? $this->dadosDaOs($idOs) : null;
        if ($os === null) {
            return;
        }

        $veiculo = trim(trim((string) ($os->veiculo_modelo ?? '')) . ($os->veiculo_placa ? ' (' . $os->veiculo_placa . ')' : ''));
        $texto = whatsappTextoPronto((string) $os->nomeCliente, $idOs, $veiculo, $this->nomeDaOficina());
        $this->enfileirar($idOs, 'pronto', $os->celular ?: $os->telefone, $texto, $env);
    }

    /** Cliente e veículo da OS, só o que as mensagens usam. */
    private function dadosDaOs(int $idOs): ?object
    {
        $this->db->select('os.idOs, clientes.nomeCliente, clientes.celular, clientes.telefone')
            ->from('os')
            ->join('clientes', 'clientes.idClientes = os.clientes_id');
        if ($this->db->table_exists('veiculos')) {
            $this->db->select('veiculos.modelo AS veiculo_modelo, veiculos.placa AS veiculo_placa')->join('veiculos', 'veiculos.id = os.veiculos_id', 'left');
        }

        return $this->db->where('os.idOs', $idOs)->limit(1)->get()->row() ?: null;
    }

    /** Nome do emitente; sem ele, o nome do sistema. */
    public function nomeDaOficina(): string
    {
        $emitente = $this->db->table_exists('emitente') ? $this->db->limit(1)->get('emitente')->row() : null;
        if ($emitente !== null && trim((string) $emitente->nome) !== '') {
            return trim((string) $emitente->nome);
        }
        $linha = $this->db->where('config', 'app_name')->limit(1)->get('configuracoes')->row();

        return trim((string) ($linha->valor ?? ''));
    }

    /** Mensagens da OS, da mais nova para a mais antiga. */
    public function daOs(int $idOs): array
    {
        if (! $this->disponivel()) {
            return [];
        }

        return $this->db->where('os_id', $idOs)->where('tipo !=', 'aviso')->order_by('id', 'desc')->get('whatsapp_fila')->result();
    }

    /**
     * Envia as pendentes que já podem sair. $enviar(numero, texto) devolve
     * null quando enviou ou o motivo da falha. $conectado() diz se o
     * WhatsApp está conectado: desconectado, nada é tentado (nem conta
     * tentativa). Mensagem pendente além de WHATSAPP_VALIDADE vira erro.
     *
     * @return array{enviadas: int, falhas: int, vencidas: int}
     */
    public function processar(callable $enviar, callable $conectado, int $limite = 20, ?int $agora = null): array
    {
        $agora ??= time();
        $resultado = ['enviadas' => 0, 'falhas' => 0, 'vencidas' => 0];
        if (! $this->disponivel()) {
            return $resultado;
        }

        $this->db->where('situacao', 'pendente')->where('criado_em <', date('Y-m-d H:i:s', $agora - WHATSAPP_VALIDADE))
            ->update('whatsapp_fila', ['situacao' => 'erro', 'erro' => 'Não saiu em 12 horas (WhatsApp desconectado?).']);
        $resultado['vencidas'] = (int) $this->db->affected_rows();

        $pendentes = $this->db->where('situacao', 'pendente')->where('proxima_em <=', date('Y-m-d H:i:s', $agora))
            ->order_by('id', 'asc')->limit($limite)->get('whatsapp_fila')->result();
        if ($pendentes === [] || ! $conectado()) {
            return $resultado;
        }

        foreach ($pendentes as $mensagem) {
            $erro = $enviar((string) $mensagem->numero, (string) $mensagem->texto);
            $tentativas = (int) $mensagem->tentativas + 1;

            if ($erro === null) {
                $this->db->where('id', (int) $mensagem->id)->update('whatsapp_fila', ['situacao' => 'enviada', 'tentativas' => $tentativas, 'enviado_em' => date('Y-m-d H:i:s', $agora), 'erro' => null]);
                $resultado['enviadas']++;

                continue;
            }

            $proxima = whatsappProximaTentativa($tentativas, $agora);
            $this->db->where('id', (int) $mensagem->id)->update('whatsapp_fila', [
                'situacao' => $proxima === null ? 'erro' : 'pendente',
                'tentativas' => $tentativas,
                'proxima_em' => date('Y-m-d H:i:s', $proxima ?? $agora),
                'erro' => mb_substr((string) $erro, 0, 255),
            ]);
            $resultado['falhas']++;
        }

        return $resultado;
    }
}
