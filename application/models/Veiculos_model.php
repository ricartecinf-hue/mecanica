<?php

/**
 * Veículos dos clientes (Mecanica, etapa 1). Toda leitura de um veículo pelo
 * id de outra tela confere o cliente dono, para a OS nunca apontar para o
 * carro de outro cliente.
 */
class Veiculos_model extends CI_Model
{
    public function getById(int $id): ?object
    {
        return $this->db->where('id', $id)->limit(1)->get('veiculos')->row() ?: null;
    }

    /** O veículo, só se for do cliente. */
    public function doCliente(int $id, int $clienteId): ?object
    {
        return $this->db->where('id', $id)->where('clientes_id', $clienteId)->limit(1)->get('veiculos')->row() ?: null;
    }

    /** Veículos do cliente, os cadastrados por último primeiro. */
    public function listarDoCliente(int $clienteId): array
    {
        return $this->db->where('clientes_id', $clienteId)->order_by('id', 'desc')->get('veiculos')->result();
    }

    public function contarDoCliente(int $clienteId): int
    {
        return (int) $this->db->where('clientes_id', $clienteId)->count_all_results('veiculos');
    }

    /** O cliente já tem um veículo com esta placa (fora o editado)? */
    public function placaDoClienteExiste(int $clienteId, string $placa, ?int $ignorar = null): bool
    {
        $this->db->where('clientes_id', $clienteId)->where('placa', $placa);
        if ($ignorar !== null) {
            $this->db->where('id !=', $ignorar);
        }

        return $this->db->count_all_results('veiculos') > 0;
    }

    public function adicionar(array $dados): ?int
    {
        $agora = date('Y-m-d H:i:s');
        if (! $this->db->insert('veiculos', $dados + ['criado_em' => $agora, 'atualizado_em' => $agora])) {
            return null;
        }

        return (int) $this->db->insert_id();
    }

    public function editar(int $id, array $dados): bool
    {
        return (bool) $this->db->where('id', $id)->update('veiculos', $dados + ['atualizado_em' => date('Y-m-d H:i:s')]);
    }

    public function excluir(int $id): bool
    {
        return (bool) $this->db->where('id', $id)->delete('veiculos');
    }

    public function contarOs(int $id): int
    {
        return (int) $this->db->where('veiculos_id', $id)->count_all_results('os');
    }

    /** Sobe a km do veículo para a km de entrada da OS, nunca desce. */
    public function atualizarKm(int $id, int $km): void
    {
        $this->db->where('id', $id)
            ->group_start()->where('km IS NULL', null, false)->or_where('km <', $km)->group_end()
            ->update('veiculos', ['km' => $km, 'atualizado_em' => date('Y-m-d H:i:s')]);
    }
}
