<?php

if (! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Envio da fila de WhatsApp (Mecanica), só pela linha de comando: o cron
 * roda `php index.php whatsapp_envio processar` a cada minuto.
 */
class Whatsapp_envio extends CI_Controller
{
    public function processar()
    {
        if (! $this->input->is_cli_request()) {
            show_404();
        }

        $this->load->model('whatsapp_model');
        $config = whatsappEvolution($_ENV);
        if ($config === null) {
            return;
        }

        // Mensalidade atrasada também para as mensagens (como no Zuni).
        $this->load->helper('assinatura');
        $situacao = $this->db->where('config', 'assinatura_situacao')->get('configuracoes')->row();
        if (assinaturaBloqueia(['assinatura_situacao' => (string) ($situacao->valor ?? '')], $_ENV)) {
            return;
        }

        require_once __DIR__ . '/../libraries/Evolution.php';
        $evolution = new Evolution($config);
        $primeira = true;

        $resultado = $this->whatsapp_model->processar(
            static function (string $numero, string $texto) use ($evolution, &$primeira) {
                // Um intervalo entre as mensagens, como faria uma pessoa.
                if (! $primeira) {
                    sleep(random_int(2, 5));
                }
                $primeira = false;

                return $evolution->enviarTexto($numero, $texto);
            },
            static fn () => $evolution->conectado(),
        );

        if (array_sum($resultado) > 0) {
            echo 'WhatsApp: ' . $resultado['enviadas'] . ' enviadas, ' . $resultado['falhas'] . ' falhas, ' . $resultado['vencidas'] . " vencidas\n";
        }
    }
}
