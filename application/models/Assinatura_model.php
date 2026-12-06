<?php

require_once __DIR__ . '/../helpers/assinatura_helper.php';

/**
 * Mensalidade da instalação (Mecanica): ids do Asaas e situação, nas linhas
 * assinatura_* de configuracoes. Recebe o banco no construtor para os testes.
 */
class Assinatura_model extends CI_Model
{
    /** @var object */
    public $db;

    public function __construct($db = null)
    {
        $this->db = $db ?? get_instance()->db;
    }

    /** @return array<string, string> */
    public function ler(): array
    {
        $valores = array_fill_keys(ASSINATURA_CHAVES, '');
        foreach ($this->db->where_in('config', ASSINATURA_CHAVES)->get('configuracoes')->result() as $linha) {
            $valores[$linha->config] = (string) $linha->valor;
        }
        $valores['assinatura_situacao'] = $valores['assinatura_situacao'] ?: 'sem_assinatura';

        return $valores;
    }

    /** @param array<string, string> $valores */
    public function gravar(array $valores): void
    {
        foreach (array_intersect_key($valores, array_flip(ASSINATURA_CHAVES)) as $chave => $valor) {
            if ($this->db->where('config', $chave)->count_all_results('configuracoes') > 0) {
                $this->db->where('config', $chave)->update('configuracoes', ['valor' => (string) $valor]);
            } else {
                $this->db->insert('configuracoes', ['config' => $chave, 'valor' => (string) $valor]);
            }
        }
    }

    /**
     * Pergunta ao Asaas e grava a situação. Devolve a situação nova, ou
     * null sem assinatura ou sem resposta (a gravada continua valendo).
     */
    public function conferir(Asaas_assinatura $asaas): ?string
    {
        $atual = $this->ler();
        if ($atual['assinatura_cliente'] === '') {
            return null;
        }

        $situacao = $asaas->situacao($atual['assinatura_cliente'], $atual['assinatura_situacao']);
        if ($situacao === null) {
            return null;
        }
        if ($situacao !== $atual['assinatura_situacao']) {
            log_message('info', 'Mensalidade: ' . $atual['assinatura_situacao'] . ' -> ' . $situacao);
        }
        $this->gravar(['assinatura_situacao' => $situacao, 'assinatura_conferida' => date('Y-m-d H:i:s')]);

        return $situacao;
    }
}
