# STATUS

## 04/12/2026, branch master
- **Etapa 0 concluída:** fork no ar. Serviço `mecanica` construído pelo `Dockerfile` do GitHub (fonte Git, ramo master), volume `dados` em `/var/mapos-data` com o `.env` (`STORAGE_PATH=/var/mapos-data/storage`). Volume antigo `html` desmontado.
- **Testado:** imagem em cópia isolada com o banco de produção (migrations, login, links, cron) e depois em produção: login 200, painel logado abre, `/install` 404, cron rodando, migrations no start.
- **Não testado:** upload de anexo e logo no volume novo (nenhum cadastrado ainda).
- **Próximo:** etapa 1, veículos (placa, marca, modelo, ano, cor, km) ligados ao cliente e à OS, com km de entrada. Esperar ok do Ricardo para começar.
