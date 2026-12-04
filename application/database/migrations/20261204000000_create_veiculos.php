<?php

/**
 * Veículos dos clientes (Mecanica, etapa 1).
 *
 * - veiculos: placa, marca, modelo, ano, cor, combustível, km e observações,
 *   vários por cliente. Apagar o cliente apaga os veículos dele.
 * - os.veiculos_id (opcional) e os.km_entrada: o veículo da OS e a km com
 *   que entrou na oficina. Um veículo com OS não pode ser apagado (o
 *   controller confere); a FK com SET NULL só protege contra apagar direto
 *   no banco.
 *
 * Tabela nova sem nada que impeça receber empresa_id depois (SaaS).
 * Pode rodar de novo depois de uma falha no meio.
 */
class Migration_create_veiculos extends CI_Migration
{
    public function up()
    {
        if ($this->mysql()) {
            $this->db->query('CREATE TABLE IF NOT EXISTS veiculos (
                id INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                clientes_id INT(11) NOT NULL,
                placa VARCHAR(10) NOT NULL,
                marca VARCHAR(50) NULL,
                modelo VARCHAR(80) NULL,
                ano VARCHAR(9) NULL,
                cor VARCHAR(30) NULL,
                combustivel VARCHAR(20) NULL,
                km INT(11) UNSIGNED NULL,
                observacoes TEXT NULL,
                criado_em DATETIME NOT NULL,
                atualizado_em DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY veiculos_clientes_id (clientes_id),
                KEY veiculos_placa (placa),
                CONSTRAINT veiculos_cliente FOREIGN KEY (clientes_id) REFERENCES clientes (idClientes) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        } else {
            $this->db->query('CREATE TABLE IF NOT EXISTS veiculos (id INTEGER PRIMARY KEY AUTOINCREMENT, clientes_id INTEGER NOT NULL, placa VARCHAR(10) NOT NULL,
                marca VARCHAR(50), modelo VARCHAR(80), ano VARCHAR(9), cor VARCHAR(30), combustivel VARCHAR(20), km INTEGER, observacoes TEXT,
                criado_em DATETIME NOT NULL, atualizado_em DATETIME NOT NULL)');
        }

        $this->db->data_cache = [];
        if (! $this->db->field_exists('veiculos_id', 'os')) {
            $this->dbforge->add_column('os', [
                'veiculos_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            ]);
        }
        if (! $this->db->field_exists('km_entrada', 'os')) {
            $this->dbforge->add_column('os', [
                'km_entrada' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            ]);
        }

        if ($this->mysql() && ! $this->temFk('os', 'os_veiculo')) {
            $this->db->query('ALTER TABLE os ADD CONSTRAINT os_veiculo FOREIGN KEY (veiculos_id) REFERENCES veiculos (id) ON DELETE SET NULL');
        }
    }

    public function down()
    {
        if ($this->mysql() && $this->temFk('os', 'os_veiculo')) {
            $this->db->query('ALTER TABLE os DROP FOREIGN KEY os_veiculo');
        }
        foreach (['veiculos_id', 'km_entrada'] as $coluna) {
            if ($this->db->field_exists($coluna, 'os')) {
                $this->dbforge->drop_column('os', $coluna);
            }
        }
        $this->db->query('DROP TABLE IF EXISTS veiculos');
    }

    private function mysql(): bool
    {
        return $this->db->dbdriver === 'mysqli';
    }

    private function temFk(string $tabela, string $nome): bool
    {
        return $this->db->query(
            'SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = ?',
            [$tabela, $nome, 'FOREIGN KEY']
        )->num_rows() > 0;
    }
}
