<?php

if (! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Conexão do WhatsApp das mensagens automáticas (Mecanica), usada pela aba
 * WhatsApp das configurações: estado, conectar (QR code ou código de
 * pareamento) e desconectar. Respostas em JSON. Pede cSistema.
 */
class Whatsapp extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->helper('whatsapp');
    }

    public function status()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'cSistema')) {
            $this->responder(403, ['result' => false, 'message' => 'Você não tem permissão para configurar o sistema.']);

            return;
        }

        $evolution = $this->evolution();
        if ($evolution === null) {
            return;
        }

        $estado = $evolution->estado();
        $this->responder(200, [
            'result' => $estado !== null,
            'estado' => $estado,
            'conectado' => $estado === 'open',
            'numero' => $estado === 'open' ? $evolution->numero() : null,
            'message' => $estado === null ? 'Não foi possível falar com o servidor do WhatsApp.' : null,
        ]);
    }

    public function conectar()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'cSistema')) {
            $this->responder(403, ['result' => false, 'message' => 'Você não tem permissão para configurar o sistema.']);

            return;
        }

        $evolution = $this->evolution();
        if ($evolution === null) {
            return;
        }

        $bruto = $this->input->post('numero');
        $numero = null;
        if (is_scalar($bruto) && trim((string) $bruto) !== '') {
            $numero = whatsappNumero($bruto);
            if ($numero === null) {
                $this->responder(422, ['result' => false, 'message' => 'Número inválido. Use DDD + número, ex.: (54) 99999-9999.', 'erros' => ['numero' => 'Use DDD + número.']]);

                return;
            }
        }

        $resposta = $evolution->conectar($numero);
        if (isset($resposta['erro'])) {
            $this->responder(502, ['result' => false, 'message' => $resposta['erro']]);

            return;
        }

        log_info('Pediu a conexão do WhatsApp' . ($numero !== null ? ' por código' : ' por QR code') . '.');
        $this->responder(200, ['result' => true] + $resposta);
    }

    public function desconectar()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'cSistema')) {
            $this->responder(403, ['result' => false, 'message' => 'Você não tem permissão para configurar o sistema.']);

            return;
        }

        $evolution = $this->evolution();
        if ($evolution === null) {
            return;
        }

        if (! $evolution->desconectar()) {
            $this->responder(502, ['result' => false, 'message' => 'Não foi possível desconectar agora. Tente de novo.']);

            return;
        }

        log_info('Desconectou o WhatsApp das mensagens automáticas.');
        $this->responder(200, ['result' => true, 'message' => 'WhatsApp desconectado.']);
    }

    /** Cliente da Evolution, ou null com a resposta de erro já montada. */
    protected function evolution(): ?Evolution
    {
        $config = whatsappEvolution($_ENV);
        if ($config === null) {
            $this->responder(503, ['result' => false, 'message' => 'O servidor do WhatsApp não está configurado nesta instalação. Fale com o suporte.']);

            return null;
        }

        require_once __DIR__ . '/../libraries/Evolution.php';

        return new Evolution($config);
    }

    protected function responder(int $status, array $corpo): void
    {
        $this->output
            ->set_status_header($status)
            ->set_content_type('application/json', 'utf-8')
            ->set_output(json_encode($corpo));
    }
}
