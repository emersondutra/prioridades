# Prioridades

Aplicação para organizar processos prioritários do SEI. A extensão do Chrome/Edge mostra a interface nas páginas do SEI; a API Laravel na VPS armazena os dados da equipe e consulta a WSSEI somente para leitura.

> **Importante:** este MVP não escreve marcadores, anotações ou prioridade no SEI. Não coloque senhas, tokens ou o arquivo `.env` no Git.

## O que está incluído

- Cadastro compartilhado de processos prioritários, prazos, responsáveis, situação e impedimentos.
- Concessionárias, diretorias relatoras/assessores e reuniões da diretoria vinculadas aos processos.
- Contas e equipes, histórico de alterações e avisos de prazo.
- Extensão Chrome/Edge Manifest V3 e API PHP/Laravel com PostgreSQL.

## Estrutura

- `extension/`: fonte TypeScript e manifesto da extensão.
- `backend/`: API Laravel, migrations e testes.
- `deploy/`: configuração do Nginx para o Docker Compose.
- `docs/`: instruções para desenvolvimento e implantação.

## Desenvolvimento

Requisitos: Docker Engine e Docker Compose; alternativamente PHP 8.3+, Composer, PostgreSQL 16+, Node.js 22+ e npm.

1. Copie `.env.example` para `.env` e configure domínio, senha única do PostgreSQL e os dados de acesso à WSSEI. No primeiro início, deixe `APP_KEY` vazio.
2. Inicie os serviços com `docker compose up -d --build`.
3. Gere a chave Laravel: `docker compose exec app php artisan key:generate`. Depois recrie os processos PHP para carregar a chave: `docker compose up -d --force-recreate app scheduler`.
4. Aplique o banco de dados: `docker compose exec app php artisan migrate --force`.
5. Crie o primeiro usuário e a equipe: `docker compose exec app php artisan app:create-admin`.
6. Compile a extensão: `cd extension && npm install && npm run build`.
7. Abra `chrome://extensions` ou `edge://extensions`, habilite o modo de desenvolvedor e selecione **Carregar sem compactação**, apontando para `extension/dist`.
8. Abra as opções da extensão, informe o endereço HTTPS da API, entre com sua conta e escolha a equipe. Depois, abra uma página do SEI e clique no ícone da extensão.

Consulte [Implantação na VPS Ubuntu](docs/DEPLOY-VPS-UBUNTU.md) para os passos completos. A URL e as credenciais da WSSEI dependem da instalação da sua instituição e precisam ser fornecidas pelo administrador do SEI.

## Referência SEI

A integração usa a API REST do [mod-wssei](https://github.com/pengovbr/mod-wssei), com token enviado pelo backend no cabeçalho `token`. O endpoint de busca de processos é `/processo/pesquisar`. A extensão nunca recebe o token da WSSEI.

