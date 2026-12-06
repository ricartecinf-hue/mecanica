<?php

/**
 * Mensagens automáticas por WhatsApp (Mecanica).
 *
 * - whatsapp_fila: cada mensagem a mandar. O cron (whatsapp_envio/processar)
 *   envia as pendentes pela Evolution API e tenta de novo quando falha.
 *   tipo: orcamento, pronto ou aviso (para a oficina). situacao: pendente,
 *   enviada ou erro. os_id pode ficar vazio; apagar a OS apaga as mensagens.
 * - As chaves (liga/desliga e número da oficina) ficam em configuracoes,
 *   gravadas pela aba WhatsApp; sem a linha, a mensagem fica desligada.
 *
 * Tabela nova sem nada que impeça receber empresa_id depois (SaaS).
 */
class Migration_create_whatsapp_fila extends CI_Migration
{
    public function up()
    {
        if ($this->db->dbdriver === 'mysqli') {
            $this->db->query('CREATE TABLE IF NOT EXISTS whatsapp_fila (
                id INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                os_id INT(11) NULL,
                tipo VARCHAR(10) NOT NULL,
                numero VARCHAR(13) NULL,
                texto TEXT NOT NULL,
                situacao VARCHAR(10) NOT NULL DEFAULT \'pendente\',
                tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0,
                criado_em DATETIME NOT NULL,
                proxima_em DATETIME NOT NULL,
                enviado_em DATETIME NULL,
                erro VARCHAR(255) NULL,
                PRIMARY KEY (id),
                KEY whatsapp_fila_envio (situacao, proxima_em),
                KEY whatsapp_fila_os_id (os_id),
                CONSTRAINT whatsapp_fila_os FOREIGN KEY (os_id) REFERENCES os (idOs) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        } else {
            $this->db->query('CREATE TABLE IF NOT EXISTS whatsapp_fila (id INTEGER PRIMARY KEY AUTOINCREMENT, os_id INTEGER, tipo VARCHAR(10) NOT NULL,
                numero VARCHAR(13), texto TEXT NOT NULL, situacao VARCHAR(10) NOT NULL DEFAULT \'pendente\', tentativas INTEGER NOT NULL DEFAULT 0,
                criado_em DATETIME NOT NULL, proxima_em DATETIME NOT NULL, enviado_em DATETIME, erro VARCHAR(255))');
        }
    }

    public function down()
    {
        $this->db->query('DROP TABLE IF EXISTS whatsapp_fila');
    }
}
