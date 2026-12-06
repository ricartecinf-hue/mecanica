<?php

/**
 * Assinatura do cliente no link de aprovação do orçamento (Mecanica): o PNG
 * (data URL) que ele desenha com o dedo ao aprovar. Pode rodar de novo.
 */
class Migration_add_assinatura_os_aprovacao extends CI_Migration
{
    public function up()
    {
        // A lista de tabelas fica em cache: rodando junto com a migration que
        // cria os_aprovacao, table_exists() ainda não a enxergaria.
        unset($this->db->data_cache['table_names']);
        if ($this->db->table_exists('os_aprovacao') && ! $this->db->field_exists('assinatura', 'os_aprovacao')) {
            $tipo = $this->db->dbdriver === 'mysqli' ? 'MEDIUMTEXT' : 'TEXT';
            $this->db->query('ALTER TABLE os_aprovacao ADD COLUMN assinatura ' . $tipo . ' NULL');
        }
    }

    public function down()
    {
        if ($this->db->table_exists('os_aprovacao') && $this->db->field_exists('assinatura', 'os_aprovacao')) {
            $this->db->query('ALTER TABLE os_aprovacao DROP COLUMN assinatura');
        }
    }
}
