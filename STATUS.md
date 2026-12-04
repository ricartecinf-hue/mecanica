# STATUS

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
