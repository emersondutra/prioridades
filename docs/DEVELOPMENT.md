# Desenvolvimento local

## Serviços da API

Instale Docker Engine + Compose ou, alternativamente, PHP 8.3 com Composer e PostgreSQL 16.

1. Na raiz do projeto, copie `.env.example` para `.env`. Defina uma senha para o banco e deixe `APP_KEY=` vazio na primeira vez.
2. Inicie com `docker compose up -d --build`.
3. Gere a chave e recrie os processos PHP: `docker compose exec app php artisan key:generate`, seguido de `docker compose up -d --force-recreate app scheduler`.
4. Rode `docker compose exec app php artisan migrate --force`.
5. Rode `docker compose exec app php artisan app:create-admin` para criar uma conta de teste.
6. A API fica disponível localmente em `http://localhost:8080/api/health`.

Sem credenciais WSSEI, a pesquisa responde `503` explicitamente. Os testes usam respostas simuladas locais e não acessam uma instalação institucional.

## Extensão

Use Node.js 22.18 ou superior:

```bash
cd extension
npm install
npm run typecheck
npm run build
```

Carregue `extension/dist` como extensão sem compactação no Chrome/Edge. Em desenvolvimento, configure `http://localhost:8080` como URL da API; para uma instalação real, use sempre HTTPS.

## Testes

```bash
docker compose exec app vendor/bin/phpunit
docker compose exec app vendor/bin/pint --test
```

O fluxo WSSEI é coberto por teste HTTP simulado. Para conferir com a instituição, configure o URL/token no `.env` de um ambiente autorizado e teste a busca após o administrador confirmar as permissões e a versão compatível do mod-wssei.

