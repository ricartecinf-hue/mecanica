<?php

/**
 * Links de aprovação do orçamento (Mecanica, etapa 4). O banco guarda só o
 * hash do token (aprovacaoHash()).
 */
class Os_aprovacao_model extends CI_Model
{
    /** A tabela existe (migration aplicada)? */
    public function disponivel(): bool
    {
        return $this->db->table_exists('os_aprovacao');
    }

    /**
     * Cria um link para a OS. O link pendente anterior, se houver, deixa de
     * valer (situação substituido).
     */
    public function criar(int $idOs, string $hash, ?int $usuarioId, int $dias = OS_APROVACAO_DIAS): ?int
    {
        $this->db->where('os_id', $idOs)->where('situacao', 'pendente')->update('os_aprovacao', ['situacao' => 'substituido']);

        $agora = time();
        $ok = $this->db->insert('os_aprovacao', [
            'os_id' => $idOs,
            'token_hash' => $hash,
            'situacao' => 'pendente',
            'criado_em' => date('Y-m-d H:i:s', $agora),
            'expira_em' => date('Y-m-d H:i:s', $agora + $dias * 86400),
            'usuarios_id' => $usuarioId,
        ]);

        return $ok ? (int) $this->db->insert_id() : null;
    }

    /** O link mais recente da OS, ou null. Sem a tabela, null. */
    public function atual(int $idOs): ?object
    {
        if (! $this->disponivel()) {
            return null;
        }

        return $this->db->where('os_id', $idOs)->order_by('id', 'desc')->limit(1)->get('os_aprovacao')->row() ?: null;
    }

    /** O link deste hash, ou null. */
    public function porHash(string $hash): ?object
    {
        if (! $this->disponivel()) {
            return null;
        }

        return $this->db->where('token_hash', $hash)->limit(1)->get('os_aprovacao')->row() ?: null;
    }

    /**
     * Grava a resposta do cliente. Só um link ainda pendente muda: duas
     * respostas ao mesmo tempo não passam as duas. A assinatura (PNG já
     * conferido por checklistAssinatura()) vem só na aprovação.
     */
    public function responder(int $id, string $situacao, string $ip, string $observacao, float $total, ?string $assinatura = null): bool
    {
        $dados = [
            'situacao' => $situacao,
            'respondido_em' => date('Y-m-d H:i:s'),
            'ip' => mb_substr($ip, 0, 45),
            'observacao' => $observacao === '' ? null : $observacao,
            'total' => round($total, 2),
        ];
        if ($assinatura !== null) {
            $dados['assinatura'] = $assinatura;
        }
        $this->db->where('id', $id)->where('situacao', 'pendente')->update('os_aprovacao', $dados);

        return $this->db->affected_rows() === 1;
    }
}
