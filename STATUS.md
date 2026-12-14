# STATUS

## 14/12/2026, branch master: Ajuda (manual com fotos) + correção do cadastro de cliente

- Objetivo (opção A aprovada): tela Ajuda dentro do sistema, menu Sistema, com passo a passo e fotos; link para mandar no WhatsApp. Pronto quando: aparece no menu, todos os assuntos com fotos, legível no celular, testes passam, Ricardo confere no ar.
- Feito: 18 tópicos (primeiro acesso, painel, cliente, veículo, OS, serviços/peças, checklist, aprovação por link, status, imprimir, faturar, financeiro, histórico por placa, cadastros, WhatsApp, usuários, oficina, dúvidas), 17 fotos WebP (472 KB), busca e "Imprimir ou salvar PDF". Cadastro de cliente: CPF/CNPJ e Cidade ocupam a linha toda (estavam espremidos no PC).
- Testes: PHPUnit 1808 ok, PHPStan ok, cs-fixer ok, checks ok, JS 211 ok. Conferido na cópia de teste (PC e 390px, sem rolagem lateral; busca e estado vazio). Cópia apagada.
- Não testado: a impressão em PDF da Ajuda; foto da aba WhatsApp (a cópia não tinha a Evolution, ficou só texto).
- Próximo: deploy com ok do Ricardo; mandar o link `/index.php/ajuda` para a SS.

## 11/12/2026, branch master: SS liberada, dados de teste zerados, cadastro de cliente compacto

- Fatura de dez/2026 da SS: vencimento ajustado pela API para 11/12, sem multa e juros; paga (CONFIRMED), sistema `ativo`. Fatura de jan/2027 ainda com multa/juros de 2%, vence 07/01; assinatura com próximo vencimento 11/02/2027.
- Produção zerada a pedido do Ricardo: TRUNCATE em clientes, veiculos, os, os_historico, lancamentos, logs (eram testes dele). Mantidos usuários, emitente, configurações, assinatura.
- Cadastro de cliente: no PC (lg) seções em 2 colunas; cliente novo abre com cidade/UF do emitente (`clienteValoresDoFormulario(..., $padrao)`). Testes: PHPUnit 1801 ok, PHPStan ok, CS ok, JS 208 ok. Deploy feito (login 200, /install 404, migrations ok). Layout não conferido no navegador.
- Logo do emitente no menu lateral e nas telas de entrada (`layoutLogoDoEmitente()`); deploy feito, conferida no login; menu não conferido (exige login).
- Decisão: produção é só da SS; vira SaaS ao vender a 2ª oficina.
- Pendente: WhatsApp da oficina; decisão do botão "Verificar atualização" (A tirar / B manter); consulta de placa/peças (Ricardo quer grátis, só pesquisado).

## 11/12/2026, branch master: suporte isento do bloqueio + celular
- **Em produção** (commits a903c229 e 06ea0fe8, deploy 11/12/2026). Conferido: código novo no container, migrations ok, cron, login 200, `/install` 404. Testes: PHPUnit 1801 ok, PHPStan ok, cs-fixer ok, escape ok, JS 208 ok.
- **O que entrou:** `ASSINATURA_ISENTOS` no `.env` (e-mails separados por vírgula; o do Ricardo já está em produção) entra no painel mesmo com a mensalidade atrasada. Cartões de resumo em 1 coluna no celular (Painel, resumo da OS, área do cliente). Textos sem "Map-OS".
- **Situação:** a 1ª fatura (07/12) venceu sem pagamento; o painel da oficina está bloqueado desde então.
- **Não testado:** entrar com o login do Ricardo em produção (precisa da senha dele).
- **Pendente (decisão do Ricardo):** botão "Verificar atualização" em Configurações baixa o Map-OS original e sobrescreve o código do fork. Recomendado tirar a seção e bloquear as rotas.
- **Do cliente:** Ricardo define a senha do 2º usuário (cadastrado em 07/12 como admin); a oficina conecta o WhatsApp.

## 06/12/2026, branch master: mensalidade pelo Asaas com bloqueio
- **Em produção** (commit 0c3bf28e, deploy 06/12/2026; backup `db-20261206-1423-antes-assinatura.sql.gz`). Conferido: `.env` do volume com as 4 variáveis `ASSINATURA_*` (chave = a mesma conta Asaas do Zuni; senha do admin e token do webhook em `LOCAL.md`), `assinatura/admin` 200, webhook sem token 401, cron em `/etc/cron.d/mecanica`, migrations ok, login 200, `/install` 404. Decisão do Ricardo: todo sistema vendido cobra pelo Asaas e bloqueia sozinho sem pagamento.
- **O que entrou:** tela `assinatura/admin` (senha própria) para criar a assinatura mensal no Asaas e pegar o link; webhook; conferência de hora em hora; "Acesso suspenso" no painel inteiro com o link da fatura e "Já paguei"; WhatsApp para quando bloqueado. Sem migration (usa `configuracoes`).
- **Testado:** PHPUnit 1801 ok, PHPStan ok, cs-fixer ok, escape/inline/status ok, JS 208 ok. Cópia isolada com o banco de produção e chave falsa no sandbox do Asaas: senha errada/certa, validação, Asaas recusando a chave falsa com a mensagem dele, webhook sem token 401 e de outro cliente ignorado, painel e AJAX 402 com inadimplente, "Já paguei" sem confirmação mantém bloqueado, login e área do cliente abertos, volta ao normal em dia. Corrigido no teste: chave de config com mais de 20 caracteres; teste antigo instável do link (token começando com 0).
- **Não testado:** criação real no Asaas (vai ser a do primeiro cliente), webhook real do Asaas.
- **Assinatura do 1º cliente criada** em 06/12/2026 (R$ 75,00, cartão, 1º vencimento 07/12/2026), situação `pendente` conferida no banco.
- **Webhook cadastrado no Asaas** em 06/12/2026 (eventos de cobrança). Endpoint com o token do `.env` respondeu 200 e ignorou cliente de fora. Falta ver o 1º aviso real chegar (Asaas > Integrações > Logs de Webhooks).

## 06/12/2026, branch master: mensagens automáticas por WhatsApp
- **Em produção** (commit ba8a927a, deploy 06/12/2026; backup `db-20261206-1357-antes-whatsapp.sql.gz`). Conferido: migration 20261208000000, tabela `whatsapp_fila`, cron instalado e rodando sem erro, login 200, `/install` 404, `.env` do volume com as 3 variáveis (instância `mecanica-ssmotores`, ainda não criada: nasce ao conectar), Evolution responde de dentro do container.
- **O que entrou:** aba Configurações > WhatsApp (conectar o número por QR code ou código, estado, desconectar; ligar cada mensagem e o número que recebe os avisos). Mensagens: link do orçamento sai sozinho ao gerar; "carro pronto" quando a OS entra na etapa Finalizada; aviso para a oficina quando o cliente aprova ou recusa pelo link. Fila com novas tentativas, cron a cada minuto, lista na OS. Migration `20261208000000_create_whatsapp_fila`. Novas variáveis `EVOLUTION_API_URL`, `EVOLUTION_API_KEY`, `EVOLUTION_INSTANCIA`.
- **Testado:** PHPUnit 1792 ok (uma rodada teve 1 falha que não se repetiu em mais 5; não achei qual), PHPStan ok, php-cs-fixer ok, escape/inline-script/status ok, JS 208 ok. Cópia isolada com o banco de produção e a Evolution real: estado "Desconectado", QR code gerado, chaves salvas, link gerado entrou na fila, Finalizado enfileirou o "carro pronto", recusa pelo link enfileirou o aviso com o recado, cron com WhatsApp desconectado não gastou tentativa, lista na OS. Instância de teste apagada da Evolution, ambiente apagado.
- **Não testado:** envio de verdade (precisa escanear o QR com um celular); código de pareamento contra a Evolution real (só no teste automático).
- **Falta (oficina):** conectar o WhatsApp da oficina em Configurações > WhatsApp e ligar as mensagens.
- **Próximo:** mensalidade pelo Asaas (plano esperando ok).

## 06/12/2026: produção virou a instalação do primeiro cliente
- Decisão: uma instalação por oficina por enquanto (SaaS depois). A instalação atual passa a ser da Retífica & Mecânica SS Motores.
- Feito em produção: dados de teste apagados sem backup, a pedido (clientes, veículos, OS, checklist, histórico, logs, sessões; numeração zerada). Emitente cadastrado (nome, telefone, e-mail, logo em `uploads/`). Usuário do dono criado como Administrador, com senha aleatória: Ricardo define a senha no painel.
- CPF do dono gravado no emitente e no usuário dele. Falta do cliente: endereço, segundo usuário (nome e e-mail).
- Próximo: ver a seção do WhatsApp acima.

## 06/12/2026, branch master: assinatura no link de aprovação
- **Em produção** (commit 91b86bf0, deploy 06/12/2026; backup `db-20261206-1226-antes-assinatura-link.sql.gz`). Conferido: migration 20261207000000, coluna `os_aprovacao.assinatura`, login 200, `/install` 404, módulo JS 200.
- **O que entrou:** na página pública do orçamento, quadro "Sua assinatura": aprovar só vai com o quadro assinado (o navegador avisa e o servidor confere de novo, voltando a página com o aviso e o recado preservado); recusar não pede. A assinatura fica em `os_aprovacao.assinatura` e aparece no quadro "Aprovação do orçamento" da OS. Migration `20261207000000_add_assinatura_os_aprovacao` (limpa o cache de tabelas para rodar junto com a da etapa 4).
- **Testado:** PHPUnit 1768 ok, PHPStan ok, php-cs-fixer ok, escape/inline-script/status ok, JS 207 ok. Cópia isolada com o banco de produção (backup de antes da etapa 4, as duas migrations juntas): aprovar sem assinar bloqueia com aviso, assinar e aprovar grava, OS virou Aprovado, histórico "Cliente no link de aprovação", assinatura no quadro da OS. Ambiente apagado.
- **Não testado:** celular de verdade (toque); assinatura na impressão da OS (não entrou: a impressão segue com a do checklist).
- **Próximo:** plano das mensagens automáticas por WhatsApp e esperar ok.

## 04/12/2026, branch master: etapa 4
- **Etapa 4 (orçamento aprovado por link): em produção** (commit 7e5131da, deploy 04/12/2026; backup `db-20261204-1420-antes-etapa4.sql.gz`). Conferido: migration 20261206000000, tabela `os_aprovacao`, `os_status_aprovado`=4, login 200, `/install` 404, link inválido 404.
- **O que entrou:** no resumo da OS, quadro "Aprovação do orçamento" com "Gerar link de aprovação" (link único de 15 dias, copiar e mandar no WhatsApp; o banco guarda só o hash). Página pública `orcamento/{token}` sem login: serviços, peças, total, laudo e itens do checklist em Atenção/Trocar, com Aprovar/Recusar e recado. Aprovar muda a OS (só em Orçamento ou Aberta) para o status de Configurações > Status da OS ("Status ao aprovar pelo link", padrão Aprovado) e grava no histórico "Cliente no link de aprovação". Link respondido, vencido, substituído ou de OS fechada não mostra a OS. Migration `20261206000000_create_os_aprovacao`. Corrigido também o autor repetido na linha do tempo ("Cliente, pela área do cliente pela área do cliente").
- **Testado:** PHPUnit 1767 ok, PHPStan ok, php-cs-fixer ok, escape/inline-script ok, JS 206 ok. Cópia isolada com o banco de produção: gerar link, WhatsApp com o texto, página pública, aprovar com recado (status virou Aprovado, histórico, IP e valor no quadro), link respondido só agradece, token inválido 404, configuração com o select novo. Ambiente apagado.
- **Não testado:** celular de verdade; Recusar pelo navegador (coberto pelo teste automático).
- **Próximo:** plano das mensagens automáticas por WhatsApp (Evolution do Zuni) e esperar ok.

## 04/12/2026, branch master: etapa 5
- **Etapa 2 em produção** (push 4b2f71c1 e deploy hoje; backup `db-20261204-1157-antes-etapa2.sql.gz`). Conferido: migrations ok, login 200, `/install` 404, rota do histórico respondendo.
- **Etapa 5 (checklist de revisão) + abrir OS pela placa: em produção** (commit 73f4ed97, deploy 04/12/2026; backup `db-20261204-1305-antes-etapa5.sql.gz`). Conferido: migration 20261205000000 e tabela `os_checklist` no banco, login 200, `/install` 404, campo Placa na OS nova.
- **O que entrou:** aba Checklist na OS com 14 itens fixos (OK/Atenção/Trocar + observação), avarias na entrada (fotos pelos Anexos), assinatura do cliente com o dedo, contagem na aba, impressão A4 com itens, avarias e assinatura. Na OS nova, digitar a placa preenche cliente e veículo. Migration `20261205000000_create_os_checklist`.
- **Testado:** PHPUnit 1751 ok, PHPStan ok, php-cs-fixer ok, escape ok, JS 206 ok. Cópia isolada com o banco de produção: migration no MySQL, OS criada pela placa, checklist salvo (itens, observação, avarias, assinatura), "Assinar de novo", impressão com checklist e assinatura, tela em 390 px. Ambiente apagado.
- **Não testado:** celular de verdade (toque e câmera); usuário sem permissão de editar OS pelo navegador (coberto pelo teste automático).
- **Decisão:** consulta de placa em serviço pago externo está fora (Ricardo, 04/12/2026). Busca de placa nos carros já cadastrados continua.
- **Próximo:** etapa 4 (feita, ver acima).

## 04/12/2026, branch master: etapa 2
- **Etapa 2 (histórico por placa) pronta no código, commit local, sem push e sem deploy** (esperando ok do Ricardo).
- **O que entrou:** tela de histórico do veículo (resumo, total gasto, OS com entrada, km, status, serviços e peças, total); links na aba Veículos do cliente e no resumo da OS; busca do topo (Ctrl+K e completa) acha placa com ou sem traço e modelo; listagem de OS acha pela placa.
- **Testado:** PHPUnit 1737 ok, PHPStan ok, php-cs-fixer ok, escape ok, JS 204 ok. Cópia isolada com o banco de produção: histórico, busca rápida, busca completa, listagem de OS pela placa e links. Ambiente apagado.
- **Não testado:** celular; usuário sem permissão de OS pelo navegador (só pelo mapa de permissões).
- **Próximo:** push + deploy com ok, depois etapa 5 (checklist de entrada com fotos e assinatura).

## 04/12/2026, branch master
- **Etapa 1 (veículos) em produção** (04/12/2026, commits 3a600b00 e 9d42931a). Backup antes: `db-20261204-1102-antes-etapa1.sql.gz`. Em produção: migration aplicada, login 200, `/install` 404, aba Veículos e seção Veículo da OS abrindo, ícone novo carregando.
- **O que entrou:** cadastro de veículos (placa, marca, modelo, ano, cor, combustível, km, observações) por cliente; aba Veículos na ficha do cliente; na OS, escolher o veículo do cliente ou cadastrar no modal, e km de entrada; veículo e km no resumo da OS, na impressão A4 e no cupom. Migration `20261204000000_create_veiculos` (roda sozinha no start). Assets com versão por build (`assets/build.txt`).
- **Testado:** PHPUnit 1730 ok (falha antiga do LoginViewTest corrigida), PHPStan ok, php-cs-fixer ok, checagens de escape e script inline ok, JS 204 ok. Cópia isolada no servidor com o banco de produção: migration no MySQL, cadastro com placa inválida e válida, lista e modal na OS, OS com km, veículo de outro cliente recusado, exclusão recusada com OS e aceita sem OS, impressão A4 e cupom. Ambiente de teste apagado.
- **Não testado:** cadastro real em produção (só abri as telas); celular; edição de veículo pela tela (só pelo teste automático do helper).
- Etapa 1 já em produção.
- Etapa 0 (anterior): deploy pelo fork no Easypanel, volume `dados` em `/var/mapos-data`. Anexo e logo no volume novo ainda não testados.
