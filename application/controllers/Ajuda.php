<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Ajuda (Mecanica): manual de uso do sistema, com passos e fotos das telas,
 * para qualquer usuário logado. O conteúdo fica em ajudaTopicos()
 * (helpers/ajuda_helper.php) e as fotos em assets/img/ajuda/.
 */
class Ajuda extends MY_Controller
{
    public function index()
    {
        $this->load->helper('ajuda');

        $this->data['topicos'] = ajudaTopicos();
        $this->data['status'] = array_map(
            static fn ($linha) => (string) $linha->nome,
            $this->db->select('nome')->where('ativo', 1)->order_by('ordem', 'ASC')->get('os_status')->result()
        );
        $this->data['view'] = 'ajuda/index';

        return $this->layout();
    }
}
