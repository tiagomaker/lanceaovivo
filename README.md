# Lance ao Vivo

Narração de futebol em tempo real: escalações, lance a lance e placar que atualizam sozinhos quando o narrador edita no painel. Laravel 13 + Inertia/Vue 3 + Reverb.

## Rodando com Docker

```bash
docker compose up -d --build
```

- Site: http://localhost:8000 (ex.: http://localhost:8000/jogos/1)
- Painel do narrador: http://localhost:8000/admin/jogos
- Login: `admin@lanceaovivo.test` / `password`

São dois containers da mesma imagem: `app` (FrankenPHP na 8000) e `reverb` (WebSocket na 8090). O SQLite fica no volume `data`, com migrações e seed rodando no primeiro boot.

```bash
docker compose down      # para tudo (mantém o banco)
docker compose down -v   # para e apaga o banco (o próximo up recria com os dados de exemplo)
```

Portas e host podem ser trocados por variáveis: `APP_PORT`, `REVERB_PUBLIC_PORT` e `PUBLIC_HOST`. As duas últimas vão para o bundle do front, então pedem `--build`.
