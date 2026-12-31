# PitStop BR

[![PHP](https://img.shields.io/badge/PHP-8.2-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8.0-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?logo=docker&logoColor=white)](https://www.docker.com/)
[![License: BSL 1.1](https://img.shields.io/badge/License-BSL%201.1-orange.svg)](LICENSE)

Sistema web simples, focado em mobile, para registrar abastecimentos e manutenções de veículos e
acompanhar consumo (km/l) e gastos. Acesse em **https://pitstop.igoldcell.com.br**.

<p align="center">
  <a href="https://pitstop.igoldcell.com.br/instalar.php"><strong>📲 Instalar no celular (Android ou iPhone)</strong></a>
</p>

<p align="center">
  <img src="docs/screenshots/dashboard.png" width="19%" alt="Painel principal com alertas inteligentes, meta do mês e conquistas" />
  <img src="docs/screenshots/relatorios.png" width="19%" alt="Relatórios com gráficos de gasto, consumo e categorias" />
  <img src="docs/screenshots/combustivel.png" width="19%" alt="Calculadora Etanol x Gasolina" />
  <img src="docs/screenshots/lembretes.png" width="19%" alt="Lembretes de manutenção por km ou data" />
  <img src="docs/screenshots/login.png" width="19%" alt="Tela de login" />
</p>

## Funcionalidades

- Multi-usuário, com opção de compartilhar um veículo entre contas (ex.: casal dividindo o carro)
- Cadastro com confirmação por e-mail, ou por convite de quem já usa o app
- Funciona offline, com sincronização automática assim que a conexão volta
- Login com bloqueio por tentativas falhas e recuperação de senha por e-mail
- Registro de abastecimentos, manutenções e despesas, com lembretes por km ou data e notificação push
- Previsão de manutenção, conquistas (gamificação) e meta de gasto mensal
- Calculadora Etanol × Gasolina e calculadora de custo de viagem
- Relatórios com gráficos de gasto/consumo, comparação entre veículos e exportação em CSV/PDF
- Passaporte do veículo: link público (sem login) com o histórico completo, útil na hora de vender
- Foto de comprovante nos registros e importação de histórico via CSV
- Postos de combustível favoritos, com comparação de preço
- Benchmark anônimo de consumo e comunidade de preços colaborativa (opt-in), com páginas públicas por cidade
- Retrospectiva anual ("Wrapped"), compartilhável
- Conformidade com a LGPD (política de privacidade, consentimento, exclusão de conta)
- PWA instalável, com app Android nativo (TWA) também disponível
- Interface mobile-only, com identidade visual própria

## Stack

- **Frontend:** HTML5 + Bootstrap 5 + Chart.js, PWA com Service Worker (modo offline)
- **Backend:** PHP 8.2 puro (sem framework), Apache
- **Banco:** MySQL 8.0, acesso via PDO
- **Notificações push:** [minishlink/web-push](https://github.com/web-push-libs/web-push-php) (VAPID)
- **App Android:** TWA (Trusted Web Activity), via Bubblewrap
- **Infra:** Docker Compose
- **Testes:** PHPUnit, com gate automático em CI

## Segurança

- Prepared statements (PDO) em todo acesso ao banco, proteção CSRF e output sempre escapado
- Autenticação com hash de senha, bloqueio por tentativas falhas e sessão segura (`HttpOnly`/`SameSite`/`Secure`)
- Isolamento multi-usuário: toda consulta é restrita por conta
- Links públicos (passaporte do veículo) protegidos por token aleatório, nunca por ID sequencial
- Dados sensíveis (convites, verificação de e-mail) guardados só como hash
- Container roda com filesystem somente leitura, sem privilégios extras e sem porta de banco exposta
- Segredos (`.env`) gerados aleatoriamente e nunca versionados

## Como rodar

```bash
cd pitstop-br
scripts/composer-install.sh   # instala src/vendor/ via Docker — só na 1ª vez ou quando composer.json mudar
docker compose up -d --build
```

App disponível em `http://127.0.0.1:8033` (atrás de proxy reverso com TLS em produção).

## Configuração (.env)

| Variável | Para que serve |
|---|---|
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_SECURE`, `SMTP_USER`, `SMTP_PASS`, `SMTP_FROM` | Envio de convites e recuperação de senha por e-mail |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT` | Notificação push dos lembretes |
| `APP_URL` | Endereço do site, com `https://`. É o único lugar onde ele fica |

O `.env` fica só na máquina e nunca vai pro Git. Comece copiando o modelo: `cp .env.example .env`.

**Trocar o endereço do site:** mude só a linha `APP_URL` do `.env` e rode `docker compose up -d`. Links de
e-mail, convites, passaporte, `robots.txt`, sitemap e página de instalação passam a usar o novo. O DNS e o
proxy precisam apontar pro endereço novo, e o APK tem que ser gerado de novo, porque leva o endereço dentro dele.

Sem essas variáveis o app funciona normalmente, só com essas funcionalidades desativadas. As chaves
VAPID são geradas uma vez por ambiente:

```bash
docker run --rm -v "$(pwd)/src:/app" -w /app composer:2 php -r '
require "vendor/autoload.php";
$k = Minishlink\WebPush\VAPID::createVapidKeys();
echo "VAPID_PUBLIC_KEY=" . $k["publicKey"] . PHP_EOL;
echo "VAPID_PRIVATE_KEY=" . $k["privateKey"] . PHP_EOL;
'
```

## Testes

PHPUnit, com suíte **Unit** (lógica de negócio pura, sem banco) e **Integration** (contra MySQL
real). Roda automaticamente em CI a cada push, como gate antes de publicar a imagem. Pra rodar só
os testes unitários localmente:

```bash
docker run --rm -v "$(pwd)/src:/app" -w /app composer:2 install
docker run --rm -v "$(pwd):/app" -w /app php:8.2-cli php src/vendor/bin/phpunit --testsuite Unit
```

## Licença

Business Source License 1.1 (BSL) — código público, pode ler, rodar e modificar para uso pessoal,
educacional ou interno, mas não pode oferecer o PitStop BR (ou uma versão modificada) como
produto/serviço hospedado competindo comercialmente, nem revendê-lo, sem uma licença comercial
separada. A partir de 12/07/2030 vira automaticamente MIT, sem restrição nenhuma. Texto completo em
[`LICENSE`](LICENSE); para licenciamento comercial, contato em alexandre.basto444@gmail.com.

## Changelog

Histórico completo de versões nas [Releases do GitHub](https://github.com/AlexandreAlan/PitStop-BR/releases).
