<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
 * Conteúdo da tela Ajuda (controller Ajuda, view ajuda/index).
 *
 * Cada tópico tem passos curtos; **texto** sai em negrito (nome de botão,
 * menu ou campo). As fotos ficam em assets/img/ajuda/<arquivo>.webp e foram
 * tiradas numa cópia de teste com dados inventados: nunca usar foto da
 * produção (nomes, telefones e documentos de clientes reais). Os nomes dos
 * status da OS vêm do banco (são configuráveis), não daqui.
 */

if (! function_exists('ajudaTopicos')) {
    /**
     * @return list<array{id: string, titulo: string, icone: string, resumo: string, passos: list<string>, fotos: list<array{arquivo: string, legenda: string}>, dica?: string, status?: bool}>
     */
    function ajudaTopicos(): array
    {
        return [
            [
                'id' => 'primeiro-acesso',
                'titulo' => 'Primeiro acesso e celular',
                'icone' => 'circle-user',
                'resumo' => 'Entrar no sistema, trocar a senha e deixar o atalho no celular.',
                'passos' => [
                    'Abra o link do sistema e entre com o seu **e-mail** e a **senha** que recebeu.',
                    'Para trocar a senha, clique no seu nome no canto de baixo do menu (**Meu perfil**), preencha **Alterar minha senha** e clique em **Alterar senha**.',
                    'No celular Android (Chrome): toque nos **três pontinhos** e em **Adicionar à tela inicial** ou **Instalar app**.',
                    'No iPhone (Safari): toque em **Compartilhar** e em **Adicionar à Tela de Início**.',
                    'Pronto: o sistema abre pelo ícone, como um aplicativo. Tudo funciona no celular, no tablet e no computador.',
                ],
                'fotos' => [['arquivo' => 'celular-os', 'legenda' => 'O sistema no celular: os mesmos botões, um embaixo do outro.']],
            ],
            [
                'id' => 'painel',
                'titulo' => 'Tela inicial (Painel)',
                'icone' => 'chart-pie',
                'resumo' => 'O resumo do dia: OS em andamento, orçamentos, saldo e entregas.',
                'passos' => [
                    'Os cartões do topo mostram quantas OS estão em andamento, os orçamentos esperando resposta e o saldo do mês.',
                    'A **Agenda de entregas** mostra cada OS no dia da previsão de entrega. Clique numa OS para abrir.',
                    'O botão laranja **Nova OS**, no topo, abre uma ordem de serviço de qualquer tela.',
                    'A **busca do topo** acha cliente, OS, produto e também a **placa** do carro.',
                    '**Ocultar valores** esconde os números quando tiver alguém olhando a tela.',
                ],
                'fotos' => [['arquivo' => 'painel', 'legenda' => 'Painel com o botão Nova OS marcado.']],
            ],
            [
                'id' => 'clientes',
                'titulo' => 'Cadastrar cliente',
                'icone' => 'user',
                'resumo' => 'Só o nome é obrigatório. O resto ajuda a mandar orçamento e avisos.',
                'passos' => [
                    'No menu, clique em **Cliente / Fornecedor** e depois em **Novo cliente** (botão laranja no topo).',
                    'Preencha o **nome**. Coloque o **celular** com DDD: é para ele que vão o orçamento e o aviso de carro pronto pelo WhatsApp.',
                    'Empresa: digite o CNPJ e clique em **Buscar CNPJ** para preencher nome, telefone e endereço sozinhos.',
                    'Digite o **CEP** e o endereço se completa. Cidade e UF já vêm com as da oficina.',
                    'Clique em **Cadastrar cliente**.',
                ],
                'fotos' => [['arquivo' => 'clientes', 'legenda' => 'Lista de clientes com o botão Novo cliente marcado.']],
                'dica' => 'Fornecedor (loja de peças, por exemplo) é cadastrado na mesma tela: marque "Fornecedor" no Tipo.',
            ],
            [
                'id' => 'veiculos',
                'titulo' => 'Cadastrar veículo',
                'icone' => 'car',
                'resumo' => 'Cada carro fica ligado ao dono. A placa é o que importa.',
                'passos' => [
                    'Abra o cliente (ícone do **olho** na lista) e vá na aba **Veículos**.',
                    'Clique em **Novo veículo**, digite a **placa** (antiga ou Mercosul), marca, modelo, ano e a quilometragem.',
                    'Clique em **Cadastrar veículo**.',
                    'Também dá para cadastrar o carro direto na OS, pelo botão **Cadastrar veículo**.',
                ],
                'fotos' => [['arquivo' => 'veiculos', 'legenda' => 'Aba Veículos do cliente com o botão Novo veículo marcado.']],
                'dica' => 'A quilometragem sobe sozinha quando uma OS registra a km de entrada.',
            ],
            [
                'id' => 'os-nova',
                'titulo' => 'Abrir uma ordem de serviço (OS)',
                'icone' => 'file-text',
                'resumo' => 'Digite a placa e o sistema acha o cliente e o carro.',
                'passos' => [
                    'Clique em **Nova OS** (botão laranja no topo).',
                    'Digite a **placa**: se o carro já tem cadastro, o cliente e o veículo entram sozinhos.',
                    'Carro novo? Escolha o **cliente** e clique em **Cadastrar veículo**.',
                    'Escolha o **técnico responsável** e anote a **km de entrada** do painel do carro.',
                    'Deixe o status em orçamento enquanto o cliente não aprovar. A **data final** é a previsão de entrega (aparece na agenda do Painel).',
                    'Em **Defeito**, escreva o que o cliente relatou. Clique em **Criar OS**.',
                ],
                'fotos' => [['arquivo' => 'os-nova', 'legenda' => 'Nova OS: a placa digitada já achou o cliente e o carro.']],
            ],
            [
                'id' => 'os-itens',
                'titulo' => 'Lançar serviços e peças na OS',
                'icone' => 'wrench',
                'resumo' => 'Mão de obra na aba Serviços, peças na aba Produtos. O total se calcula sozinho.',
                'passos' => [
                    'Dentro da OS, abra a aba **Serviços**, comece a digitar o nome do serviço e escolha na lista.',
                    'Confira a **quantidade** e o **preço** (vem do cadastro, mas pode mudar) e clique em **Adicionar**.',
                    'Para as peças, faça igual na aba **Produtos**. A peça sai do estoque.',
                    'A aba **Resumo** mostra o total de peças, de serviços e o total da OS. O desconto também fica no Resumo.',
                ],
                'fotos' => [
                    ['arquivo' => 'os-servicos', 'legenda' => 'Aba Serviços: escolha o serviço e clique em Adicionar.'],
                    ['arquivo' => 'os-resumo', 'legenda' => 'Aba Resumo com os totais.'],
                ],
                'dica' => 'Serviço ou peça que ainda não existe? Cadastre em Serviços ou Produtos no menu (veja "Peças e serviços").',
            ],
            [
                'id' => 'checklist',
                'titulo' => 'Checklist de revisão e assinatura',
                'icone' => 'clipboard-check',
                'resumo' => 'Marque o estado de cada item, registre avarias e colha a assinatura do cliente.',
                'passos' => [
                    'Na OS, abra a aba **Checklist**.',
                    'Em cada item, marque **OK**, **Atenção** ou **Trocar** e escreva uma observação se precisar.',
                    'Em **Avarias na entrada**, anote riscos e amassados que o carro já tinha. As fotos vão na aba **Anexos** (no celular, dá para tirar na hora).',
                    'Peça para o cliente **assinar com o dedo** no quadro (no computador, com o mouse).',
                    'Clique em **Salvar checklist**. Ele sai na impressão da OS, com a assinatura.',
                ],
                'fotos' => [
                    ['arquivo' => 'checklist', 'legenda' => 'Checklist: OK, Atenção ou Trocar em cada item.'],
                    ['arquivo' => 'checklist-assinatura', 'legenda' => 'Assinatura do cliente e o botão Salvar checklist.'],
                ],
            ],
            [
                'id' => 'aprovacao',
                'titulo' => 'Orçamento aprovado pelo celular',
                'icone' => 'send',
                'resumo' => 'O cliente recebe um link, vê o orçamento, assina e aprova sem precisar ligar.',
                'passos' => [
                    'Com os serviços e peças lançados, vá na aba **Resumo** da OS e clique em **Gerar link de aprovação**.',
                    'Clique em **Mandar no WhatsApp** (ou **Copiar** e cole onde quiser).',
                    'O cliente abre o link no celular, vê serviços, peças e o total, **assina** e toca em **Aprovar orçamento** (ou **Recusar**).',
                    'Quando ele aprova, a OS muda sozinha de status e a resposta aparece no quadro **Aprovação do orçamento**.',
                    'O link vale 15 dias. Por segurança ele só aparece inteiro na hora; perdeu, é só gerar outro.',
                ],
                'fotos' => [
                    ['arquivo' => 'aprovacao-link', 'legenda' => 'Link gerado, pronto para copiar ou mandar no WhatsApp.'],
                    ['arquivo' => 'orcamento-cliente', 'legenda' => 'O que o cliente vê no celular.'],
                    ['arquivo' => 'orcamento-assinar', 'legenda' => 'O cliente assina e aprova.'],
                ],
            ],
            [
                'id' => 'status',
                'titulo' => 'Andamento da OS (status)',
                'icone' => 'history',
                'resumo' => 'O status diz em que pé está o serviço.',
                'passos' => [
                    'Na OS, clique em **Editar OS** (botão laranja no topo) e troque o **Status**.',
                    'Use os status na ordem do serviço, do orçamento até a entrega. Os desta oficina estão logo abaixo.',
                    'Ao **finalizar**, o cliente pode receber o aviso de carro pronto pelo WhatsApp (se estiver ligado).',
                    '**Cancelar** a OS devolve as peças ao estoque.',
                    'A aba **Histórico** da OS mostra quem mudou o status e quando.',
                ],
                'fotos' => [['arquivo' => 'os-status', 'legenda' => 'Campo Status na edição da OS.']],
                'status' => true,
            ],
            [
                'id' => 'imprimir',
                'titulo' => 'Imprimir e mandar a OS',
                'icone' => 'printer',
                'resumo' => 'Folha A4, cupom de 80 mm, WhatsApp ou e-mail.',
                'passos' => [
                    '**Imprimir** abre a OS em folha A4, com a logo, o checklist e a assinatura. Também dá para salvar em PDF.',
                    '**Cupom 80mm** é para impressora térmica de balcão.',
                    '**WhatsApp** abre uma conversa com o cliente já com o resumo da OS escrito.',
                    '**E-mail** manda a OS para o e-mail do cliente.',
                ],
                'fotos' => [],
            ],
            [
                'id' => 'faturar',
                'titulo' => 'Receber o pagamento (faturar)',
                'icone' => 'circle-dollar-sign',
                'resumo' => 'Faturar lança o valor no financeiro e fecha a OS.',
                'passos' => [
                    'Na OS, clique em **Faturar**.',
                    'Escolha a **forma de pagamento** (Pix, dinheiro, cartão...).',
                    'Se já recebeu, marque **Já foi recebido** e confira a data. Se vai receber depois, deixe desmarcado e coloque o vencimento.',
                    'Clique em **Faturar**. A receita vai para os **Lançamentos** e a OS fica fechada para mudanças.',
                ],
                'fotos' => [['arquivo' => 'faturar', 'legenda' => 'Faturar: forma de pagamento e "Já foi recebido".']],
                'dica' => 'Confira os serviços e as peças antes: depois de faturada, a OS não pode mais ser alterada.',
            ],
            [
                'id' => 'financeiro',
                'titulo' => 'Financeiro (entradas e saídas)',
                'icone' => 'chart-column',
                'resumo' => 'Quanto entrou, quanto saiu, o que falta receber e pagar.',
                'passos' => [
                    'No menu, clique em **Lançamentos**. Os cartões mostram receitas, despesas, saldo e o que está vencido.',
                    'Para registrar uma conta (luz, aluguel, peças compradas), clique em **Novo lançamento** e escolha **Despesa**.',
                    'Quando pagar ou receber, abra o lançamento e marque como pago.',
                    'Use o **Período** para ver outro mês. Em **Relatórios > Financeiro** dá para imprimir.',
                ],
                'fotos' => [['arquivo' => 'lancamentos', 'legenda' => 'Lançamentos do mês.']],
            ],
            [
                'id' => 'historico',
                'titulo' => 'Histórico do carro pela placa',
                'icone' => 'search',
                'resumo' => 'Tudo o que já foi feito no carro, com km e valores.',
                'passos' => [
                    'Digite a **placa** na **busca do topo** e escolha o carro no grupo **Veículos**.',
                    'Ou abra o cliente, aba **Veículos**, e clique no ícone do **relógio**.',
                    'Aparecem todas as OS do carro: data, km, status, o que foi feito e o total gasto.',
                ],
                'fotos' => [['arquivo' => 'historico', 'legenda' => 'Histórico do veículo pela placa.']],
            ],
            [
                'id' => 'cadastros',
                'titulo' => 'Peças e serviços (cadastro)',
                'icone' => 'shopping-cart',
                'resumo' => 'Cadastre uma vez e use em todas as OS.',
                'passos' => [
                    '**Produtos** (peças): descrição, preço de compra, preço de venda e estoque.',
                    'Coloque o **estoque mínimo**: quando a peça está acabando, ela aparece em **Estoque baixo** no Painel.',
                    '**Serviços** (mão de obra): nome e preço. O preço vem sugerido na OS, mas pode mudar em cada uma.',
                ],
                'fotos' => [],
            ],
            [
                'id' => 'whatsapp',
                'titulo' => 'WhatsApp automático',
                'icone' => 'message-circle',
                'resumo' => 'O sistema manda o orçamento e o aviso de carro pronto sozinho.',
                'passos' => [
                    'Vá em **Configurações > Sistema**, aba **WhatsApp**.',
                    'Clique para conectar e leia o **QR code** com o celular da oficina: no WhatsApp, **Aparelhos conectados > Conectar um aparelho**.',
                    'Ligue o que quiser: mandar o link do orçamento sozinho, avisar que o carro está pronto e avisar a oficina quando o cliente aprovar ou recusar.',
                    'Coloque o número que recebe os avisos (com DDD) e clique em **Salvar**.',
                ],
                'fotos' => [],
                'dica' => 'O celular da oficina precisa ficar com internet. Se ele desconectar, é só ler o QR code de novo.',
            ],
            [
                'id' => 'usuarios',
                'titulo' => 'Usuários e senhas',
                'icone' => 'users',
                'resumo' => 'Cada pessoa da oficina com o seu login.',
                'passos' => [
                    'Vá em **Configurações > Usuários** e clique em **Novo usuário**.',
                    'Preencha nome, CPF, telefone, **e-mail** (é o login) e uma **senha** de pelo menos 8 caracteres.',
                    'Escolha o **grupo de permissão** (Administrador vê tudo) e deixe **Ativo**.',
                    'Para trocar a senha de alguém, clique em **Editar** no usuário. Quem saiu da oficina: mude para **Inativo**.',
                ],
                'fotos' => [['arquivo' => 'usuario-novo', 'legenda' => 'Cadastro de usuário.']],
            ],
            [
                'id' => 'oficina',
                'titulo' => 'Dados e logo da oficina',
                'icone' => 'id-card',
                'resumo' => 'Nome, CNPJ, endereço e logo que saem nas impressões.',
                'passos' => [
                    'Vá em **Configurações > Emitente**.',
                    'Confira razão social, CNPJ, telefone, e-mail e endereço.',
                    'Em **Logo**, envie a imagem (PNG ou JPG, até 2 MB). Ela sai nas impressões, no menu e na tela de entrada.',
                    'Clique em **Salvar alterações**.',
                ],
                'fotos' => [],
            ],
            [
                'id' => 'duvidas',
                'titulo' => 'Dúvidas comuns',
                'icone' => 'circle-help',
                'resumo' => 'Respostas rápidas.',
                'passos' => [
                    '**Esqueci a senha:** peça para um administrador da oficina trocar em Configurações > Usuários.',
                    '**Não acho um cliente:** use a busca do topo com parte do nome, o telefone ou a placa.',
                    '**Faturei errado:** a OS faturada não muda; fale com o suporte.',
                    '**Apareceu "Acesso suspenso":** a mensalidade do sistema está em aberto. Pague pelo link da tela e clique em **Já paguei**: libera sozinho.',
                    '**Precisa de internet?** Sim, o sistema funciona pela internet, no computador e no celular.',
                ],
                'fotos' => [],
            ],
        ];
    }
}

if (! function_exists('ajudaPartes')) {
    /**
     * Divide um passo em trechos de texto comum e negrito (**assim**), para a
     * view escapar cada um.
     *
     * @return list<array{texto: string, negrito: bool}>
     */
    function ajudaPartes(string $texto): array
    {
        $partes = [];
        foreach (preg_split('/\*\*(.+?)\*\*/u', $texto, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $i => $parte) {
            if ($parte !== '') {
                $partes[] = ['texto' => $parte, 'negrito' => $i % 2 === 1];
            }
        }

        return $partes;
    }
}

if (! function_exists('ajudaFoto')) {
    /**
     * URL e tamanho de uma foto da ajuda; null se o arquivo não existe.
     *
     * @return array{url: string, largura: int, altura: int}|null
     */
    function ajudaFoto(string $arquivo, string $pasta, string $baseUrl): ?array
    {
        if (preg_match('/^[a-z0-9-]+$/', $arquivo) !== 1) {
            return null;
        }

        $caminho = rtrim($pasta, '/\\') . DIRECTORY_SEPARATOR . $arquivo . '.webp';
        $tamanho = is_file($caminho) ? @getimagesize($caminho) : false;
        if ($tamanho === false) {
            return null;
        }

        return ['url' => $baseUrl . 'assets/img/ajuda/' . $arquivo . '.webp', 'largura' => (int) $tamanho[0], 'altura' => (int) $tamanho[1]];
    }
}
