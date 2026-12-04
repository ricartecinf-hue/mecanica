# STATUS

## 04/12/2026, branch master
- **Objetivo:** etapa 0 do plano (fork, deploy pelo GitHub, volume de dados separado, marca Mecanica). Pronto quando o serviço `mecanica` subir pelo Dockerfile do fork, com login, dados e anexos preservados.
- **Feito:** fork criado; marca aplicada no código; `Dockerfile`, `.dockerignore`, `docker/easypanel/` (entrypoint e cron); imagem testada no servidor com cópia do banco (migrations ok, login 200, links do volume ok, cron ok). Detalhes de acesso em LOCAL.md.
- **Próximo:** trocar a fonte do serviço no Easypanel para o GitHub, trocar o volume `html` por `dados` em `/var/mapos-data`, copiar o `.env` (com `STORAGE_PATH=/var/mapos-data/storage`) e conferir. Depois, etapa 1 (veículos).
