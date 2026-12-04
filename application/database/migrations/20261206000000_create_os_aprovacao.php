<?php

/**
 * Orçamento aprovado por link (Mecanica, etapa 4).
 *
 * - os_aprovacao: os links mandados ao cliente. Guarda só o hash do token
 *   (sha256); o link inteiro só aparece na tela de quem gerou. situacao:
 *   pendente, aprovou, recusou ou substituido (gerar outro link substitui o
 *   pendente). Na resposta ficam a data, o IP, a observação do cliente e o
 *   total que ele viu.
 * - Configuração os_status_aprovado: status que a OS ganha quando o cliente
 *   aprova. Começa no status "Aprovado", se ele existir.
 * - Apagar a OS apaga os links.
 *
 * Tabela nova sem nada que impeça receber empresa_id depois (SaaS).
 * Pode rodar de novo depois de uma falha no meio.
 */
class Migration_create_os_aprovacao extends CI_Migration
{
    public function up()
    {
        if ($this->db->dbdriver === 'mysqli') {
            $this->db->query('CREATE TABLE IF NOT EXISTS os_aprovacao (
                id INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                os_id INT(11) NOT NULL,
                token_hash CHAR(64) NOT NULL,
                situacao VARCHAR(10) NOT NULL DEFAULT \'pendente\',
                criado_em DATETIME NOT NULL,
                expira_em DATETIME NOT NULL,
                usuarios_id INT(11) NULL,
                respondido_em DATETIME NULL,
                ip VARCHAR(45) NULL,
                observacao TEXT NULL,
                total DECIMAL(10,2) NULL,
                PRIMARY KEY (id),
                UNIQUE KEY os_aprovacao_token (token_hash),
                KEY os_aprovacao_os_id (os_id),
                CONSTRAINT os_aprovacao_os FOREIGN KEY (os_id) REFERENCES os (idOs) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        } else {
            $this->db->query('CREATE TABLE IF NOT EXISTS os_aprovacao (id INTEGER PRIMARY KEY AUTOINCREMENT, os_id INTEGER NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE,
                situacao VARCHAR(10) NOT NULL DEFAULT \'pendente\', criado_em DATETIME NOT NULL, expira_em DATETIME NOT NULL, usuarios_id INTEGER,
                respondido_em DATETIME, ip VARCHAR(45), observacao TEXT, total DECIMAL(10,2))');
        }

        if ($this->db->table_exists('configuracoes') && $this->db->table_exists('os_status')
            && $this->db->where('config', 'os_status_aprovado')->count_all_results('configuracoes') === 0) {
            $aprovado = $this->db->where('nome', 'Aprovado')->get('os_status')->row();
            if ($aprovado !== null) {
                $this->db->insert('configuracoes', ['config' => 'os_status_aprovado', 'valor' => (string) $aprovado->id]);
            }
        }
    }

    public function down()
    {
        if ($this->db->table_exists('configuracoes')) {
            $this->db->where('config', 'os_status_aprovado')->delete('configuracoes');
        }
        $this->db->query('DROP TABLE IF EXISTS os_aprovacao');
    }
}
