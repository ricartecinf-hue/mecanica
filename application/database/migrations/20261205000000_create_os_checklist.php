<?php

/**
 * Checklist de revisão da OS (Mecanica, etapa 5).
 *
 * - os_checklist: um por OS. itens é JSON {chave: {estado, obs}} com as
 *   chaves de OS_CHECKLIST_ITENS (checklist_helper); avarias é o texto das
 *   avarias na entrada (as fotos ficam nos anexos da OS); assinatura é o PNG
 *   da assinatura do cliente em data URL, com a data em assinado_em.
 * - Apagar a OS apaga o checklist.
 *
 * Tabela nova sem nada que impeça receber empresa_id depois (SaaS).
 * Pode rodar de novo depois de uma falha no meio.
 */
class Migration_create_os_checklist extends CI_Migration
{
    public function up()
    {
        if ($this->db->dbdriver === 'mysqli') {
            $this->db->query('CREATE TABLE IF NOT EXISTS os_checklist (
                id INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                os_id INT(11) NOT NULL,
                itens TEXT NULL,
                avarias TEXT NULL,
                assinatura MEDIUMTEXT NULL,
                assinado_em DATETIME NULL,
                usuarios_id INT(11) NULL,
                atualizado_em DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY os_checklist_os_id (os_id),
                CONSTRAINT os_checklist_os FOREIGN KEY (os_id) REFERENCES os (idOs) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        } else {
            $this->db->query('CREATE TABLE IF NOT EXISTS os_checklist (id INTEGER PRIMARY KEY AUTOINCREMENT, os_id INTEGER NOT NULL UNIQUE,
                itens TEXT, avarias TEXT, assinatura TEXT, assinado_em DATETIME, usuarios_id INTEGER, atualizado_em DATETIME NOT NULL)');
        }
    }

    public function down()
    {
        $this->db->query('DROP TABLE IF EXISTS os_checklist');
    }
}
