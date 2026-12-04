# STATUS

## 04/12/2026, branch master
- **Etapa 1 (veículos) pronta no código, commit local, sem push e sem deploy** (esperando ok do Ricardo).
- **O que entrou:** cadastro de veículos (placa, marca, modelo, ano, cor, combustível, km, observações) por cliente; aba Veículos na ficha do cliente; na OS, escolher o veículo do cliente ou cadastrar no modal, e km de entrada; veículo e km no resumo da OS, na impressão A4 e no cupom. Migration `20261204000000_create_veiculos` (roda sozinha no start). Assets com versão por build (`assets/build.txt`).
- **Testado:** PHPUnit 1730 ok (falha antiga do LoginViewTest corrigida), PHPStan ok, php-cs-fixer ok, checagens de escape e script inline ok, JS 204 ok. Cópia isolada no servidor com o banco de produção: migration no MySQL, cadastro com placa inválida e válida, lista e modal na OS, OS com km, veículo de outro cliente recusado, exclusão recusada com OS e aceita sem OS, impressão A4 e cupom. Ambiente de teste apagado.
- **Não testado:** em produção (falta deploy); celular; edição de veículo pela tela (só pelo teste automático do helper).
- **Próximo:** push + deploy com ok do Ricardo, depois etapa 2 (histórico por placa).
- Etapa 0 (anterior): deploy pelo fork no Easypanel, volume `dados` em `/var/mapos-data`. Anexo e logo no volume novo ainda não testados.
