<?php

if (! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Veículos dos clientes (Mecanica, etapa 1). Usam as permissões de cliente:
 * ver o veículo é ver o cliente, cadastrar/editar/excluir segue o mesmo.
 *
 * - adicionar/{cliente} e editar/{veículo}: formulário completo, no padrão de
 *   Clientes::formulario(); volta para a aba Veículos da ficha do cliente.
 * - excluir: POST, recusado se o veículo já tem OS (o histórico some).
 * - doCliente/{cliente}: JSON para o select de veículo do formulário da OS.
 * - cadastroRapido: POST JSON do modal do formulário da OS.
 */
class Veiculos extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();

        $this->load->model('veiculos_model');
        $this->load->model('clientes_model');
        $this->load->helper('veiculos');
        $this->data['menuClientes'] = 'clientes';
    }

    /** O breadcrumb "Veículos" leva aqui: os veículos ficam na ficha de cada cliente. */
    public function index()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vCliente')) {
            $this->session->set_flashdata('error', 'Você não tem permissão para visualizar clientes.');
            redirect(base_url());
        }

        redirect('clientes');
    }

    public function adicionar()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'aCliente')) {
            $this->session->set_flashdata('error', 'Você não tem permissão para cadastrar veículos.');
            redirect(base_url());
        }

        $cliente = is_numeric($this->uri->segment(3)) ? $this->clientes_model->getById((int) $this->uri->segment(3)) : null;
        if (! $cliente) {
            $this->session->set_flashdata('error', 'Cliente não encontrado.');
            redirect('clientes/gerenciar');
        }

        return $this->formulario($cliente, null);
    }

    public function editar()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'eCliente')) {
            $this->session->set_flashdata('error', 'Você não tem permissão para editar veículos.');
            redirect(base_url());
        }

        $veiculo = is_numeric($this->uri->segment(3)) ? $this->veiculos_model->getById((int) $this->uri->segment(3)) : null;
        $cliente = $veiculo ? $this->clientes_model->getById((int) $veiculo->clientes_id) : null;
        if (! $veiculo || ! $cliente) {
            $this->session->set_flashdata('error', 'Veículo não encontrado.');
            redirect('clientes/gerenciar');
        }

        return $this->formulario($cliente, $veiculo);
    }

    /** O veículo é sempre o da URL e o cliente, o dono dele (nunca do POST). */
    private function formulario(object $cliente, ?object $veiculo)
    {
        $erros = [];
        $idCliente = (int) $cliente->idClientes;

        if ($this->input->method() === 'post') {
            [$erros, $id] = $this->salvar($idCliente, $veiculo);
            if ($erros === []) {
                $this->session->set_flashdata('success', $veiculo === null ? 'Veículo cadastrado.' : 'Alterações do veículo salvas.');

                return redirect(site_url('clientes/visualizar/' . $idCliente) . listagemQuery(['aba' => 'veiculos']));
            }
        }

        $this->data['cliente'] = $cliente;
        $this->data['veiculo'] = $veiculo;
        $this->data['valores'] = veiculoValoresDoFormulario($this->input->method() === 'post' ? $this->input->post() : null, $veiculo);
        $this->data['erros'] = $erros;
        $this->data['view'] = 'veiculos/formulario';

        return $this->layout();
    }

    /**
     * Confere e grava o veículo do cliente (novo, ou o editado).
     *
     * @return array{0: array<string, string>, 1: int|null}
     */
    private function salvar(int $idCliente, ?object $veiculo): array
    {
        [$dados, $erros] = veiculoDadosDoFormulario($this->input->post());
        if ($erros === [] && $this->veiculos_model->placaDoClienteExiste($idCliente, $dados['placa'], $veiculo ? (int) $veiculo->id : null)) {
            $erros['placa'] = 'Este cliente já tem um veículo com esta placa.';
        }
        if ($erros !== []) {
            return [$erros, null];
        }

        if ($veiculo === null) {
            $id = $this->veiculos_model->adicionar($dados + ['clientes_id' => $idCliente]);
        } else {
            $id = $this->veiculos_model->editar((int) $veiculo->id, $dados) ? (int) $veiculo->id : null;
        }

        if ($id === null) {
            return [['_geral' => 'Não foi possível salvar. Tente de novo.'], null];
        }

        log_info(($veiculo === null ? 'Cadastrou o veículo ' : 'Alterou o veículo ') . $dados['placa'] . '. ID ' . $id);

        return [[], $id];
    }

    public function excluir()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'dCliente')) {
            $this->session->set_flashdata('error', 'Você não tem permissão para excluir veículos.');
            redirect(base_url());
        }

        $veiculo = is_numeric($this->input->post('id')) ? $this->veiculos_model->getById((int) $this->input->post('id')) : null;
        if (! $veiculo) {
            $this->session->set_flashdata('error', 'Veículo não encontrado.');
            redirect('clientes/gerenciar');
        }

        $voltar = site_url('clientes/visualizar/' . (int) $veiculo->clientes_id) . listagemQuery(['aba' => 'veiculos']);
        if ($this->veiculos_model->contarOs((int) $veiculo->id) > 0) {
            $this->session->set_flashdata('error', 'Este veículo tem ordens de serviço e não pode ser excluído.');
            redirect($voltar);
        }

        $this->veiculos_model->excluir((int) $veiculo->id);
        log_info('Excluiu o veículo ' . $veiculo->placa . '. ID ' . $veiculo->id);
        $this->session->set_flashdata('success', 'Veículo excluído.');
        redirect($voltar);
    }

    /**
     * Histórico do veículo (etapa 2): os dados do carro e todas as OS dele, da
     * mais recente para a mais antiga, com km, status, serviços, peças e total.
     * Pede ver cliente e ver OS.
     */
    public function historico()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vCliente')) {
            $this->session->set_flashdata('error', 'Você não tem permissão para visualizar clientes.');
            redirect(base_url());
        }
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vOs')) {
            $this->session->set_flashdata('error', 'Você não tem permissão para visualizar O.S.');
            redirect(base_url());
        }

        $veiculo = is_numeric($this->uri->segment(3)) ? $this->veiculos_model->comCliente((int) $this->uri->segment(3)) : null;
        if (! $veiculo) {
            $this->session->set_flashdata('error', 'Veículo não encontrado.');
            redirect('clientes/gerenciar');
        }

        $this->load->model('os_model');
        $this->load->helper('os');
        $os = $this->os_model->listar(['veiculo' => (string) $veiculo->id], 500, 0);

        $this->data['veiculo'] = $veiculo;
        $this->data['os'] = $os;
        $this->data['itens'] = $this->os_model->itensDasOs(array_map(static fn ($o) => (int) $o->idOs, $os));
        $this->data['total_gasto'] = array_sum(array_map(static fn ($o) => osCancelada($o) ? 0 : (float) $o->total, $os));
        $this->data['pode'] = ['editar' => $this->permite('eCliente')];
        if ($this->data['pode']['editar']) {
            $this->data['topbar_acao'] = ['label' => 'Editar veículo', 'icon' => 'pencil', 'href' => site_url('veiculos/editar/' . (int) $veiculo->id)];
        }
        $this->data['view'] = 'veiculos/historico';

        return $this->layout();
    }

    /** Veículos do cliente para o formulário da OS: {result, veiculos: [{id, rotulo, km}]}. */
    public function doCliente()
    {
        if (! $this->hasAnyPermission(['aOs', 'eOs'])) {
            $this->responderJson(403, ['result' => false, 'message' => 'Você não tem permissão para isso.']);

            return;
        }

        $idCliente = (int) $this->uri->segment(3);
        $veiculos = $idCliente > 0 ? $this->veiculos_model->listarDoCliente($idCliente) : [];

        $this->responderJson(200, ['result' => true, 'veiculos' => array_map('veiculoItemDeLista', $veiculos)]);
    }

    /**
     * Abrir a OS pela placa: os veículos com a placa digitada (veiculos/porPlaca/ABC1D23),
     * com o cliente dono. 200 {result, veiculos: [{id, rotulo, km, cliente_id, cliente_nome}]};
     * placa inválida devolve lista vazia.
     */
    public function porPlaca()
    {
        if (! $this->hasAnyPermission(['aOs', 'eOs'])) {
            $this->responderJson(403, ['result' => false, 'message' => 'Você não tem permissão para isso.']);

            return;
        }

        $placa = veiculoPlaca(rawurldecode((string) $this->uri->segment(3)));
        $veiculos = $placa === null ? [] : $this->veiculos_model->porPlaca($placa);

        $this->responderJson(200, ['result' => true, 'veiculos' => array_map(static fn (object $v) => veiculoItemDeLista($v) + [
            'cliente_id' => (string) $v->clientes_id,
            'cliente_nome' => (string) $v->nomeCliente,
        ], $veiculos)]);
    }

    /**
     * Cadastro rápido no modal do formulário da OS. 201 {result, message,
     * veiculo: {id, rotulo, km}}, 422 {result: false, erros} ou 403.
     */
    public function cadastroRapido()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'aCliente')) {
            $this->responderJson(403, ['result' => false, 'message' => 'Você não tem permissão para cadastrar veículos.']);

            return;
        }

        if ($this->input->method() !== 'post') {
            $this->responderJson(405, ['result' => false, 'message' => 'Método não permitido.']);

            return;
        }

        $idCliente = (int) $this->input->post('clientes_id');
        if ($idCliente <= 0 || ! $this->clientes_model->getById($idCliente)) {
            $this->responderJson(422, ['result' => false, 'message' => 'Escolha o cliente da OS antes de cadastrar o veículo.', 'erros' => ['_geral' => 'Escolha o cliente da OS antes de cadastrar o veículo.']]);

            return;
        }

        [$erros, $id] = $this->salvar($idCliente, null);
        if ($erros !== []) {
            $this->responderJson(422, ['result' => false, 'message' => 'Confira os campos destacados.', 'erros' => $erros]);

            return;
        }

        $this->responderJson(201, [
            'result' => true,
            'message' => 'Veículo cadastrado e escolhido.',
            'veiculo' => veiculoItemDeLista($this->veiculos_model->getById($id)),
        ]);
    }

    private function responderJson(int $status, array $corpo): void
    {
        $this->output
            ->set_status_header($status)
            ->set_content_type('application/json', 'utf-8')
            ->set_output(json_encode($corpo));
    }
}
