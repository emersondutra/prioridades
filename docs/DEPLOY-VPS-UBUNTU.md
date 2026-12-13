# Instalar na VPS Ubuntu

Este guia não exige instalar PHP ou PostgreSQL diretamente no servidor. O Docker executará a API, o banco de dados, o servidor web e o agendador. **Não compartilhe os valores do arquivo `.env`**: ele contém senhas e o token WSSEI.

## 1. Preparar domínio e VPS

Você precisa de uma VPS Ubuntu 22.04/24.04, acesso SSH com permissão `sudo` e um domínio (por exemplo, `prioridades.sua-instituicao.gov.br`).

1. No painel do seu domínio, crie um registro DNS `A` apontando para o IPv4 da VPS. Se houver IPv6 publicado, crie também o registro `AAAA`.
2. No firewall da VPS e no painel do provedor, permita entrada nas portas TCP 22, 80 e 443. A porta 22 é para SSH; as portas 80/443 serão usadas pelo HTTPS automático.
3. Conecte-se à VPS por SSH. Instale o Docker Engine e o plugin Compose seguindo o [guia oficial de instalação do Docker para Ubuntu](https://docs.docker.com/engine/install/ubuntu/). O Docker Compose precisa responder a `docker compose version`.
4. Se decidir usar `sudo` sem senha, faça isso somente com um usuário confiável; o grupo `docker` concede permissões equivalentes a administrador. Não é necessário adicionar esse usuário ao grupo: os exemplos abaixo podem usar `sudo docker compose`.

## 2. Copiar o projeto para a VPS

O projeto é criado localmente e ainda não está associado a um repositório remoto. Você pode:

- Publicar o repositório em um GitHub privado e cloná-lo na VPS; ou
- Copiar a pasta `prioridades` por SCP/SFTP. Não copie `.env`, `node_modules` ou `backend/vendor`.

Exemplo de cópia por SCP, executado no seu computador:

```bash
scp -r /Users/SEU_USUARIO/Documents/GitHub/prioridades USUARIO_DA_VPS@IP_DA_VPS:~/prioridades
```

Depois, conecte-se à VPS e acesse a pasta:

```bash
cd ~/prioridades
```

## 3. Configurar segredos e endereço

Crie o arquivo local da configuração:

```bash
cp .env.example .env
nano .env
```

No editor `nano`, substitua:

- `APP_URL` e `CADDY_DOMAIN` pelo domínio configurado no DNS, sem caminho adicional.
- `DB_PASSWORD` por uma senha longa e exclusiva. Para gerar uma senha aleatória, use `openssl rand -hex 32` e cole o resultado. Não reutilize sua senha pessoal.
- `WSSEI_BASE_URL` pela URL base da API v2 da instituição, que deve terminar em `/api/v2`.
- `WSSEI_TOKEN` pelo token autorizado para consulta. Peça a URL/token ao administrador do SEI; não envie esses dados por e-mail sem proteção ou para o repositório.
- `WSSEI_UNIT_ID` somente se o administrador do SEI informar que a busca precisa do identificador de uma unidade. Se não for necessário, deixe vazio.

Mantenha `APP_KEY=` vazio na primeira inicialização. Salve no nano com `Ctrl+O`, `Enter` e saia com `Ctrl+X`. O `.env` é ignorado pelo Git.

## 4. Iniciar e preparar a aplicação

Na VPS, execute:

```bash
sudo docker compose --profile production up -d --build
sudo docker compose exec app php artisan key:generate
sudo docker compose --profile production up -d --force-recreate app scheduler
sudo docker compose exec app php artisan migrate --force
sudo docker compose exec app php artisan app:create-admin
```

O último comando pergunta seu nome, e-mail, nome da equipe e uma senha de pelo menos 12 caracteres. A senha não aparece na tela enquanto você digita. Guarde-a com segurança.

O Caddy solicitará e renovará o certificado TLS automaticamente. Isso pode levar alguns instantes; o DNS precisa apontar para a VPS e as portas 80/443 precisam estar acessíveis.

Verifique a API:

```bash
curl --fail https://SEU_DOMINIO/api/health
```

O resultado esperado é `{"status":"ok"}`. Se não funcionar, veja os logs:

```bash
sudo docker compose logs --tail=100 app web proxy scheduler
```

## 5. Conectar o navegador

No computador de cada pessoa:

1. Na pasta `prioridades/extension`, execute `npm install` e `npm run build` (requer Node.js 22.18 ou superior).
2. No Chrome/Edge, abra `chrome://extensions` ou `edge://extensions`; habilite o modo de desenvolvedor; escolha **Carregar sem compactação** e selecione `extension/dist`.
3. Abra as opções da extensão. Informe `https://SEU_DOMINIO`, e-mail e senha do usuário; permita o acesso ao domínio da API e escolha a equipe.
4. Abra uma página do SEI e clique no ícone da extensão para abrir o painel.

O administrador pode criar contas da equipe pelo formulário **Adicionar pessoa à equipe**. Use uma senha temporária forte e envie-a à pessoa por um canal seguro; ela deve alterá-la nas opções da extensão ao entrar pela primeira vez.

## 6. Rotina básica

- Atualizações: faça uma cópia de segurança, atualize os arquivos do projeto, então execute `sudo docker compose --profile production up -d --build` e `sudo docker compose exec app php artisan migrate --force`.
- Backup do banco: `sudo docker compose exec -T db pg_dump -U prioridades prioridades > prioridades-backup.sql`. Se você alterou o nome do usuário ou banco no `.env`, substitua os valores no comando.
- Ver logs: `sudo docker compose logs -f app scheduler`.
- Parar os serviços sem apagar o banco: `sudo docker compose --profile production down`.

**Não use `docker compose down -v`** sem entender o efeito: a opção `-v` apaga os volumes do Docker, incluindo o banco de dados.

## Limites e segurança

- O PostgreSQL não publica uma porta na internet. O único tráfego público é HTTPS pelo Caddy.
- A integração com a WSSEI é somente leitura e o token fica no `.env` do backend; a extensão nunca o recebe.
- Os avisos são preparados pelo agendador da VPS e exibidos pelo navegador quando a extensão está instalada e o navegador está aberto.
- Sem a URL/token válidos da WSSEI, os cadastros manuais e a API continuam disponíveis, mas a pesquisa de processos retorna erro explícito.
- Nesta versão não há recuperação de senha por e-mail nem publicação automática de atualizações da extensão.

