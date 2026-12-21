# AllLogic Partners — Plano de publicação isolada e operação

**Status:** APIs publicadas na homologação isolada; corte de produção continua bloqueado até cumprir os critérios de aceite e receber autorização específica.  
**Ambientes:** Site Astro/cPanel + Agillex Hub/PostgreSQL + Asaas Sandbox.

## 1. Princípios obrigatórios

- Não usar Site/deploy.sh como se publicasse a API PHP: ele publica somente o conteúdo de dist/.
- Não usar agillex-hub/deploy.sh: ele executa git add -A, commit e push e recusa uma VPS com alterações locais.
- Não sobrescrever public_html/api/affiliates.php antes de publicar a nova API e o novo formulário no mesmo corte.
- Não aplicar a migration no PostgreSQL de produção antes de backup, revisão do ambiente e janela de implantação.
- Não copiar .env.production, chaves, hashes ou segredos para Git, public_html, logs ou artefatos públicos.
- Fazer backup verificável e registrar hashes antes de substituir arquivos.
- Manter rollback independente para o site/cPanel e para o Hub.

## 2. Pacote do cPanel

Raiz da conta: /home2/alllogiconline  
Document root: /home2/alllogiconline/public_html  
Runtime web/CLI confirmado: PHP 7.4.33.

### Arquivos públicos a publicar

Copiar de Site/public/api/ para /home2/alllogiconline/public_html/api/:

- affiliate.php
- affiliate-event.php
- admin.php
- track.php
- partners-common.php
- partners-security-notifications.php
- .htaccess

partners-common.php deve permanecer inacessível por HTTP, conforme .htaccess. O diretório api/data/ deve ter modo 0700; arquivos SQLite, 0600; api/data/.htaccess deve negar acesso HTTP.

O conteúdo estático de dist/ inclui /painel-afiliado/, /painel-admin-afiliados/, o formulário atualizado e scripts/affiliate-tracking.js. A página pública nova chama /api/affiliate.php; a API antiga /api/affiliates.php continua no servidor e não deve ser apagada antes de confirmar o corte.

### Configuração privada

Na produção, criar /home2/alllogiconline/partners-config.php, fora de public_html, com modo 0600 e proprietário da conta cPanel. Na homologação isolada, a configuração fica em /home2/alllogiconline/partners-homologacao/partners-config.php (fora do document root), também em modo 0600. Basear-se em scripts/partners-config.example.php, preenchendo:

- webhook_secret: segredo aleatório forte compartilhado com o Hub.
- admin_password_hash: hash gerado com password_hash() para a senha administrativa.

Não registrar o segredo ou a senha em terminal com echo, Git, histórico de shell ou logs. A configuração deve ser lida apenas pelo PHP.

### Banco SQLite e migração legada

O primeiro acesso à API chama ap_bootstrap() e cria api/data/partners.sqlite, aplica o schema e importa api/data/affiliates.json para legacy_pending.

A importação é marcada em app_meta; por isso, confirmar a presença do JSON legado antes da primeira chamada da API. Não remover nem editar o JSON original durante o corte.

Após a primeira inicialização:
- conferir quantidade de registros migrados sem imprimir dados pessoais;
- verificar legacy_pending;
- validar permissões e resposta HTTP 403 para arquivos em /api/data/;
- criar backup SQLite consistente antes de qualquer migração ou ativação de cadastro.

Para backup consistente, usar VACUUM INTO pelo PHP/PDO SQLite para um arquivo novo fora de public_html; não copiar isoladamente o arquivo .sqlite enquanto o modo WAL estiver ativo.

## 3. Ferramentas administrativas privadas

Criar /home2/alllogiconline/private/partners-cli/ com modo 0700. Copiar para esse diretório:

- manage-affiliates.php
- activate-legacy-affiliate.php
- settle-commissions.php
- register-manual-commission.php
- process-partner-security-notifications.php

Os scripts e workers devem resolver partners-common.php a partir do diretório da API publicado em public_html/api/. O worker de avisos Pix procura também esse caminho quando copiado para private/partners-cli/.

Exemplos:

~~~bash
cd /home2/alllogiconline/private/partners-cli
php manage-affiliates.php list pending_approval
php manage-affiliates.php list legacy_pending
php manage-affiliates.php show AL-XXXXXXXX
php manage-affiliates.php approve AL-XXXXXXXX "Cadastro e dados validados"
php manage-affiliates.php reject AL-XXXXXXXX "Motivo documentado"
php manage-affiliates.php suspend AL-XXXXXXXX "Motivo documentado"
php manage-affiliates.php reactivate AL-XXXXXXXX "Pendência resolvida"
~~~

Aprovação/rejeição exige justificativa e confirmação literal SIM. Cadastro legado não pode ser aprovado diretamente: primeiro deve receber senha inicial por activate-legacy-affiliate.php, que registra auditoria transacional.

Para comissão de contrato/serviço recebido e conciliado:

~~~bash
ALLLOGIC_PARTNERS_ADMIN_OPERATOR="operador-identificado" \
php register-manual-commission.php AL-XXXXXXXX website site-landing 2500.00 REF-PAGAMENTO "Contrato recebido e conciliado"

ALLLOGIC_PARTNERS_ADMIN_OPERATOR="operador-identificado" \
php register-manual-commission.php AL-XXXXXXXX custom automacao 10000.00 REF-PAGAMENTO "Implantação recebida e conciliada"
~~~

O script pede confirmação literal PAGO, calcula 20% para website e 15% para custom, rejeita referências duplicadas e grava trilha financeira. Registrar apenas o valor efetivamente recebido; em recebimentos parcelados, cada recebimento exige referência exclusiva.

## 4. Fechamento e pagamento Pix

O fechamento ocorre no último dia útil do mês; pagamento no dia 10 ou próximo dia útil. O sistema não executa transferência bancária: o operador confere e realiza o Pix manualmente.

~~~bash
php settle-commissions.php report AAAA-MM
php settle-commissions.php show AL-XXXXXXXX
php settle-commissions.php pay AAAA-MM AL-XXXXXXXX REFERENCIA_PIX
~~~

Informar data de fechamento explicitamente quando houver feriado bancário que altere o último dia útil. A baixa pede PAGO e só deve ocorrer depois da transferência concluída. O lote e as comissões ficam ligados por payout_id.

## 5. Hub e Asaas

### Configuração do container

O worker exige:
- ALLLOGIC_PARTNERS_WEBHOOK_URL=https://partners-homologacao.alllogiconline.com.br/api/affiliate-event.php (homologação)
- ALLLOGIC_PARTNERS_WEBHOOK_SECRET igual ao webhook_secret privado do cPanel.

O Compose local do Hub já possui alterações de segurança anteriores; não substituir o arquivo inteiro. Acrescentar as variáveis sem apagar as alterações existentes. O container atual não recebe essas duas variáveis e o .env.production montado não é legível pelo UID da aplicação. Antes do deploy, corrigir a propriedade/permissão de leitura do arquivo e confirmar que as variáveis chegam ao processo do Next.js. Não basta apenas adicionar texto ao .env.production.

### Banco PostgreSQL

A migration supabase/migrations/20261216_alllogic_partners_attribution.sql:
- adiciona affiliate_code em organizations e agillex_checkout_intents;
- cria affiliate_payment_refs;
- adiciona índices e RLS.

Aplicar somente após pg_dump validado, conferência do banco/ambiente e execução controlada. Executar novamente a migration no ambiente descartável já demonstrou idempotência; isso não substitui homologação em banco real.

### Asaas Sandbox

- Criar webhook exclusivo do Hub, sem editar o webhook de outro projeto.
- Configurar o token Asaas exigido pelo endpoint do Hub.
- Habilitar inicialmente eventos de pagamento confirmado/recebido e estorno integral.
- Não habilitar PAYMENT_PARTIALLY_REFUNDED nem chargeback até implementar e homologar o razão de ajustes e a política de saldo negativo.
- Verificar Transactional Outbox, retries, evento duplicado e entrega HMAC ao cPanel.

## 6. Corte coordenado

1. Gerar e validar backup do site e do JSON legado.
2. Preparar partners-config.php privado e diretório CLI privado.
3. Publicar APIs PHP e .htaccess sem remover o endpoint legado.
4. Publicar dist/ Astro atualizado.
5. Testar cadastro, CSRF, aprovação, login, perfil, troca de senha, rastreamento, painel e proteção de /api/data/.
6. Confirmar migração do cadastro legado para legacy_pending.
7. Aplicar migration no PostgreSQL correto.
8. Corrigir env do Hub e recriar somente matriz-saas com artefato isolado, sem Git commit/push e sem alterar Postgres/Redis/Evolution.
9. Configurar webhook próprio no Asaas Sandbox.
10. Homologar checkout SaaS mensal/anual, trial de 14 dias e upgrade, hospedagem, renovações, duplicidade e falha/retry.
11. Homologar comissão manual de site e automação.
12. Homologar fechamento/baixa Pix em banco descartável e depois em homologação.
13. Somente após aprovação dos critérios, executar o corte de produção.

## 7. Critérios de aceite

- Cadastro novo é ativado automaticamente após o formulário; o acesso permanece restrito pela troca obrigatória da senha provisória no primeiro login. Cadastros com falha no envio ficam em pending_approval até regularização.
- Cadastro pendente/legado não consegue login, tracking nem gerar comissão.
- Cookies de atribuição duram 60 dias e Last-Click substitui a indicação anterior.
- Link de afiliado carrega ref até os dois hosts de checkout.
- Uma cobrança Asaas gera no máximo uma comissão por paymentId, mesmo com eventos diferentes/duplicados.
- SaaS e hospedagem calculam 20%; site 20% pontual; sistemas sob medida 15% pontual.
- Comissões são registradas somente após confirmação de recebimento.
- Estorno integral reverte comissão pendente; estorno parcial/chargeback permanece bloqueado até política e razão de ajustes.
- Nenhum pagamento é marcado como pago sem referência Pix e confirmação operacional.
- Ações administrativas e lançamentos manuais possuem trilha de auditoria.
- Nenhuma alteração alheia ao escopo é incluída no deploy.

## 8. Pendências de política que não podem ser inventadas pelo código

O documento oficial do programa não define:
- tratamento financeiro de estorno parcial;
- momento de reversão em chargeback (solicitação, disputa ou decisão final);
- compensação de comissão já paga e saldo negativo futuro;
- efeito de upgrade/downgrade sobre a comissão;
- recuperação de senha após o primeiro acesso (não confundir com reenvio da senha provisória: o endpoint self-service só atende contas que ainda precisam trocar a senha inicial ou não possuem hash).

Até decisão formal, manter eventos parciais/chargeback desabilitados. Para senha perdida após a conclusão do primeiro acesso, usar procedimento administrativo seguro ainda a formalizar; o formulário público de reenvio não redefine senhas de contas já ativadas pelo titular.


## 9. Estado da homologação isolada (17/12/2026)

- Host: `partners-homologacao.alllogiconline.com.br`; DNS `177.104.163.165`; TLS Let's Encrypt válido e verificado sem `-k`.
- Document root: `/home2/alllogiconline/partners-homologacao/public`.
- Backup prévio do diretório público criado em `/home2/alllogiconline/backups/` antes da publicação da API.
- API PHP isolada publicada em `public/api/`: `affiliate.php`, `affiliate-event.php`, `admin.php`, `track.php`, `partners-common.php` e `.htaccess`. A API legada de produção não foi tocada.
- Configuração privada da homologação: `/home2/alllogiconline/partners-homologacao/partners-config.php`, modo 0600. O segredo HMAC correspondente está em `agillex-hub/.env.homologacao`, modo 0600 e ignorado pelo Git. A igualdade foi confirmada por hash; nenhum segredo foi impresso.
- `public/api/data/` está em modo 0700 e protegido por `.htaccess`; `partners-common.php` retorna 403 por HTTP.
- PHP 7.4.33: lint dos cinco arquivos aprovado; extensões PDO SQLite, SQLite3, cURL, OpenSSL, JSON e mbstring disponíveis.
- Testes HTTP: endpoint do webhook rejeita GET com 405; arquivo comum e diretório de dados retornam 403; assinatura HMAC inválida retorna 401; TLS `verify=0`.
- O banco SQLite ainda não foi inicializado nesta homologação para preservar o primeiro bootstrap controlado. Não foi copiado cadastro pessoal legado.
- Hash da senha administrativa ainda não configurado; login administrativo permanece indisponível até definir a senha inicial.
- Nenhuma chamada foi feita ao Asaas, nenhum webhook Asaas foi criado e nenhuma configuração/container do Hub remoto foi alterado.
- A URL do `.env.homologacao` aponta exclusivamente para este host; `.env` de produção permanece inalterado.


### Páginas estáticas da homologação

As rotas `/afiliados/`, `/painel-afiliado/`, `/painel-admin-afiliados/` e `/termos-de-afiliados/` e os assets compilados correspondentes foram publicados no document root isolado. As quatro páginas respondem HTTP 200 e a auditoria local não encontrou referências de assets locais ausentes. O endpoint de tracking também está presente. O painel administrativo ainda requer configuração de senha inicial no arquivo privado antes de liberar login.


## 10. Contrato de ambiente do Hub — atualização local de 18/12/2026

O serviço `matriz-saas` deve receber as quatro variáveis abaixo pelo Compose, sem valores literais no YAML:

- `ALLLOGIC_PARTNERS_WEBHOOK_URL`
- `ALLLOGIC_PARTNERS_WEBHOOK_SECRET`
- `ALLLOGIC_PARTNERS_LEAD_LOOKUP_URL`
- `ALLLOGIC_PARTNERS_LEAD_CONVERSION_URL`

A lookup manual é opcional enquanto não houver endpoint publicado: sem URL, o checkout preserva a atribuição atual mesmo que o segredo compartilhado já esteja configurado para o webhook financeiro. Se a URL estiver presente e o segredo ausente, o checkout falha fechado. A conversão automática exige a URL correspondente quando houver evento de conversão na Outbox.

`PARTNERS_FINANCIAL_V2_ENABLED` deve permanecer ausente ou false até autorização específica. A correção do Compose e os testes locais não ativam a integração e não recriam o container.

## 11. Revalidação do estado externo antes da homologação

A seção 9 deste runbook é um registro de uma execução anterior, não uma confirmação do estado atual. Há divergência com o checklist de credenciais, que registra DNS e configuração pendentes. A etapa local de 18/12 não consultou DNS, cPanel, Asaas ou banco remoto.

Antes de usar qualquer endpoint ou executar transação, confirmar em modo somente leitura:

1. DNS e TLS do subdomínio dedicado.
2. Endpoint PHP publicado e protegido no document root isolado.
3. Arquivo privado do cPanel e igualdade do HMAC por comparação de hash, sem imprimir segredos.
4. Banco SQLite de homologação, bootstrap, backup e permissões.
5. PostgreSQL isolado do Hub e migrations persistidas no banco correto.
6. Webhook exclusivo do Asaas Sandbox e token correspondente.
7. Cron dos workers e entrega de e-mail de teste.
8. Variáveis efetivamente recebidas pelo processo do Hub.

Até essa revalidação, não tratar os registros históricos de publicação como autorização para executar pagamentos ou ativar a flag financeira.


## 12. Revalidação remota de 18/12/2026 — estado atual

A consulta foi feita por SSH/HTTPS em modo somente leitura, sem chamar endpoints que inicializassem o SQLite.

### DNS, TLS e páginas

- DNS A: `partners-homologacao.alllogiconline.com.br` → `177.104.163.165`.
- TLS validado com verificação da cadeia; OpenSSL retornou `Verify return code: 0`.
- `/afiliados/`, `/painel-afiliado/`, `/painel-admin-afiliados/`, `/termos-de-afiliados/`: HTTP 200.
- `/`: HTTP 404 (não há página raiz publicada; não afeta as rotas acima).
- `/api/partners-common.php` e `/api/data/`: HTTP 403.

### cPanel, API e banco

- Conta SSH `alllogiconline`; document root `/home2/alllogiconline/partners-homologacao/public`, modo 0750.
- `partners-config.php` existe fora do document root, modo 0600. Seu conteúdo não foi lido.
- PHP CLI remoto 7.4.33; PDO SQLite, SQLite3, cURL, OpenSSL e mbstring disponíveis.
- SQLite existe em `public/api/data/partners.sqlite`, modo 0600; diretório `data` modo 0700.
- Consulta somente a metadados do schema encontrou zero linhas em `affiliates` e a tabela `affiliate_security_notifications` ausente.
- Os hashes de `affiliate.php`, `affiliate-event.php`, `admin.php`, `track.php` e `partners-common.php` diferem dos arquivos locais atuais. `partners-security-notifications.php` está ausente no servidor. A API remota é anterior à Etapa 55.

### Worker

- `crontab -l` da conta `alllogiconline` não contém tarefas.
- O worker de avisos Pix não foi publicado nem agendado.

### Conclusão operacional

A camada DNS/TLS e as páginas estáticas estão acessíveis, mas a API remota ainda não incorpora a Etapa 55. A homologação ponta a ponta requer release isolado atualizado, backup/rollback, bootstrap controlado da outbox, configuração do cron e teste de entrega de e-mail. Nenhuma dessas alterações foi executada nesta revalidação.

Esta constatação não autoriza alteração de produção, execução de migrations, criação de cron, envio de e-mail, transação financeira, deploy, commit ou push.
## 13. Portabilidade dos scripts CLI na homologação

Os scripts privados devem ser publicados fora do document root em `/home2/alllogiconline/partners-homologacao/private/partners-cli/`, junto com `partners-cli-bootstrap.php`.

Para a homologação, definir explicitamente o diretório da API em cada cron:

~~~cron
*/5 * * * * ALLLOGIC_PARTNERS_API_DIR=/home2/alllogiconline/partners-homologacao/public/api <PHP_CLI_ABSOLUTO> /home2/alllogiconline/partners-homologacao/private/partners-cli/process-partner-security-notifications.php 20 >> /home2/alllogiconline/partners-homologacao/private/partners-cli/security-notifications.log 2>&1
*/5 * * * * ALLLOGIC_PARTNERS_API_DIR=/home2/alllogiconline/partners-homologacao/public/api <PHP_CLI_ABSOLUTO> /home2/alllogiconline/partners-homologacao/private/partners-cli/process-partner-lead-notifications.php >> /home2/alllogiconline/partners-homologacao/private/partners-cli/lead-notifications.log 2>&1
~~~

Os caminhos são modelos, não comandos aprovados para execução. Confirmar PHP CLI, diretórios e permissões no cPanel antes de configurar cron. O helper rejeita override absoluto inválido e não faz fallback para outro ambiente. Nenhuma tarefa cron foi criada nesta etapa.
## 14. Navegação e dependências estáticas do subdomínio

O subdomínio de homologação contém somente as rotas Partners; páginas institucionais como `/sobre/`, `/contato/`, `/agillex-agenda/` e `/dominios-e-hospedagem/` retornam 404 nele. Por isso, o build seletivo direciona links institucionais/produtos ao domínio canônico `https://alllogiconline.com.br`, mantendo `/afiliados/`, `/painel-afiliado/`, `/painel-admin-afiliados/` e `/termos-de-afiliados/` locais ao host.

Além dos assets `_astro`, publicar `scripts/affiliate-tracking.js`, `images/logo-alllogic.webp` e `images/og-alllogic.png`. Os arquivos `images/logo-alllogic.png` e os quatro favicons têm hashes iguais aos remotos e devem ser preservados sem cópia.
## 15. Build Astro separado para homologação (canonical e noindex)

Não reutilizar o build de produção para o subdomínio. Gerar um diretório de saída independente:

~~~bash
ASTRO_SITE_URL=https://partners-homologacao.alllogiconline.com.br \
PUBLIC_HOMOLOGATION=true \
ASTRO_OUT_DIR="$HOME/.alllogic-partners-release/homologation-build" \
npm run build
~~~

Validar nas quatro páginas Partners:
- `<link rel=canonical>` apontando ao subdomínio de homologação;
- `<meta name=robots content="noindex, follow">`;
- links institucionais/produtos apontando ao domínio principal;
- rotas Partners permanecendo locais.

Sem essas variáveis, `npm run build` mantém o comportamento padrão de produção (canonical principal e indexação). O pacote v3 já contém o build isolado SEO-safe.
## 16. Verificação estática do Astro

Antes de gerar o pacote, executar `npx astro check` e ambos os builds. O `tsconfig.json` exclui `backups/` para impedir que cópias históricas sejam analisadas como código ativo; não remover essas cópias.

Resultado desta etapa: 0 errors, 0 warnings e 11 hints. O build padrão deve continuar com canonical do domínio principal e indexação normal; o build de homologação deve usar `ASTRO_SITE_URL`, `ASTRO_OUT_DIR` e `PUBLIC_HOMOLOGATION=true`, com canonical no subdomínio e `noindex, follow`.
## 17. Revalidação delta da homologação — 19/12/2026

- Os endpoints `affiliate-lead-attribution.php` e `affiliate-lead-conversion.php` foram publicados no document root isolado. Ambos passaram em lint PHP 7.4.33 e em testes HTTP: GET 405, HMAC inválido 401, lookup com HMAC válido 200 e conversão de protocolo inexistente 409.
- As quatro páginas Partners foram atualizadas com build isolado: canonical no host de homologação e `noindex, follow`. Não reutilizar `dist/` padrão para este host. Assets referenciados já existiam e seus hashes conferem.
- Backup pré-delta e backup intermediário de SEO foram criados e validados; caminhos e SHA-256 registrados em `ALLLOGIC-PARTNERS-EXECUTION-STATUS.md`, Etapa 58.
- SQLite íntegro, tabelas presentes e sem afiliados/comissões/payouts. `partners-config.php` contém HMAC, mas `admin_password_hash` está vazio; login administrativo retorna 503.
- Workers privados presentes; crontab vazio. PHP `mail()` e sendmail disponíveis, porém entrega real ainda não testada.
- Hub `.env.homologacao` agora contém as URLs de lookup e conversão; Compose config, Vitest (334 PASS/9 SKIP) e TypeScript passaram. Nenhum container foi iniciado/recriado e a flag financeira permanece desativada.
- Não houve alteração de produção, migration, webhook Asaas, cobrança, payout, envio real de e-mail, commit ou push.

### Complemento operacional dos workers — 19/12/2026

Os dois workers privados foram executados uma vez manualmente no PHP 7.4.33, com `ALLLOGIC_PARTNERS_API_DIR` apontando explicitamente para a API isolada. Ambos concluíram com `ok=true` e zero itens processados; nenhuma mensagem foi enviada. Isso comprova a resolução do bootstrap CLI e o acesso às outboxes vazias, mas não substitui teste de entrega de e-mail nem configuração de cron. O crontab continua vazio.

## 18. Correções de interface e atualização do PostgreSQL de homologação — 19/12/2026

- O aviso global de cookies agora diz explicitamente que o cookie de atribuição é usado quando um visitante chega por link de parceiro e que ele não é necessário para o afiliado acessar ou utilizar o painel. Cookies de análise continuam opcionais.
- Removidos da tela administrativa os dois parágrafos informativos solicitados; alteração preservada no build local.
- Build separado com `ASTRO_SITE_URL=https://partners-homologacao.alllogiconline.com.br` e `PUBLIC_HOMOLOGATION=true`; quatro páginas substituídas atomicamente após backup. A copy foi refinada em uma segunda publicação, com backup adicional `/home2/alllogiconline/backups/partners-homologacao-pre-ui-copy-clarification-20261219.tar.gz`. SHA-256 do pacote final: `61d3e9a6fd3b215334bba27c039761149dd635935161f5a60eaa7997525c46cc`.
- Validação HTTP: quatro rotas 200, canonical de homologação, `noindex, follow`, texto do aviso presente e textos administrativos ausentes.
- PostgreSQL isolado `homologacao_db` iniciado sem recriar o container preexistente. Backup custom-format validado antes das migrations.
- As 18 migrations do Hub foram aplicadas em ordem no banco isolado. Teste integrado Asaas: 2/2 PASS; regressão Vitest: 336 PASS / 7 SKIP.
- O container de homologação não tem labels Compose; portanto, `docker compose up` não deve ser usado para recriá-lo enquanto houver conflito de nome. O container existente foi iniciado diretamente. Não remover nem recriar `agilflex-asaas-test-postgres`.
- A flag `PARTNERS_FINANCIAL_V2_ENABLED` permanece ausente. Nenhum webhook Asaas, cobrança, payout, e-mail real, deploy de produção, commit ou push foi executado.
- Hash administrativo privado e conta sintética não foram instalados/criados porque a ferramenta bloqueou essas operações antes da execução. Não contornar o bloqueio por outro caminho. O login administrativo segue pendente.

## 19. Padronização de nomenclatura — Afiliado (19/12/2026)

- Nas quatro páginas Partners, a nomenclatura visível foi padronizada para “Afiliado/Afiliados”. Componentes compartilhados de cadastro, capacitação, cookie consent, SEO e FAQ foram atualizados.
- Preservar “AllLogic Partners” como nome próprio. Não renomear classes, IDs, variáveis, rotas, APIs ou campos técnicos `partner-*` sem plano de migração compatível.
- Build separado de homologação, com canonical no subdomínio e `noindex, follow`. Pacote publicado atomicamente nas quatro rotas; SHA-256 `80926a749a9dd0bc93f12e7e9b515bb4fb44333aff1a018d1cbdbde78c6cdc9b`.
- Backup pré-publicação: `/home2/alllogiconline/backups/partners-homologacao-pre-affiliate-terminology-20261219.tar.gz`.
- Validação HTTP das quatro rotas: 200; nenhuma ocorrência textual de “parceiro(s)” no HTML retornado.

## 20. Cadastro sem senha, aprovação e troca obrigatória no primeiro acesso — fluxo histórico substituído em 20/12/2026

- O formulário não coleta senha. `register` cria registro `pending_approval` com `password_hash = NULL`; a resposta não retorna código/ID/link.
- Na aprovação, o backend gera senha provisória aleatória, grava somente o hash e define `must_change_password = 1`. A aprovação é confirmada antes da tentativa de envio do e-mail; se `mail()` falhar, o backend tenta reverter a conta para `pending_approval`, limpar a credencial e registrar auditoria.
- O login retorna `mustChangePassword`. O painel deve exigir troca antes de carregar qualquer conteúdo autenticado.
- No backend, a flag de sessão bloqueia toda ação autenticada, exceto `change-password` e `logout`. A flag só é removida depois do commit da alteração da senha.
- O link é criado sob demanda pelo endpoint autenticado `generate-link`; não devolver o código em `register`, `me` ou `dashboard`.
- Testes atuais: cadastro ativo sem expor código; reenvio neutro para e-mail inexistente; bloqueio de painel antes da troca; troca válida; senha antiga inválida; dashboard e link liberados somente após a troca.
- Lint PHP 7.4, backup SQLite, testes HTTP e build isolado SEO-safe são pré-requisitos para publicação em homologação. Não publicar em produção sem autorização explícita.

## 21. PHP CLI local para validação estática — 19/12/2026

- PHP 8.3.6 foi disponibilizado em escopo de usuário no computador de desenvolvimento, sem `sudo` e sem instalação global: `~/.local/opt/php83/usr/bin/php8.3`. Os pacotes `.deb` extraídos estão em `~/.local/opt/php83`; cópias baixadas em `~/.cache/php83-debs`.
- O binário pode ser chamado pelo caminho absoluto. Para carregar extensões extraídas, informar `-d extension_dir="$HOME/.local/opt/php83/usr/lib/php/20230831"` e `-d extension=nome.so` quando necessário.
- `php -l` passou em todos os PHP de `public/api/` e nos três arquivos alterados da Etapa 61. A varredura tokenizer dos arquivos alterados não encontrou tokens de sintaxe PHP 8.0/8.1.
- O runtime 8.3 serve para lint, não comprova compatibilidade com o PHP 7.4.33 do cPanel. Executar também `php -l` com o binário 7.4.33 real do servidor antes de publicar; não instalar nem alterar runtime do servidor como parte deste procedimento.


## 22. Etapa 61 — validação local adicional e bloqueios antes da publicação (19/12/2026)

- PHP CLI 8.3.6 local, instalado apenas em escopo do usuário; PDO, pdo_sqlite e sqlite3 foram carregados a partir dos pacotes extraídos.
- Teste em SQLite :memory: do SQL de aprovação com placeholders nomeados: PASS; atualização única, status ativo, hash preenchido e flag de troca obrigatória ativada.
- Lint PHP de todos os arquivos em public/api/: PASS.
- Astro Check: 0 erros, 0 warnings e 10 hints; build padrão e build isolado de homologação: 19 páginas cada; quatro rotas Partners com canonical de homologação e noindex, follow.
- Tracking tests: 6/6 PASS; git diff --check: PASS.
- A mudança do PHP Selector para 8.0 foi feita pelo usuário. Não alterar novamente a versão global sem completar os testes da etapa atual.
- O HTTP 200 das páginas não comprova a versão do runtime. Antes de considerar PHP 8.0 validado, confirmar a versão efetiva e executar lint/testes compatíveis no runtime do servidor.
- O login administrativo continua bloqueado pela ausência de admin_password_hash; não há afiliado sintético. Portanto, o fluxo de aprovação e troca de senha ainda não foi exercitado por HTTP.
- Não publicar a Etapa 61 até concluir backup SQLite, validação PHP 8.0, testes de regressão e verificação de e-mail controlado. Nenhuma publicação foi feita nesta complementação.


## 23. Autoativação, reenvio de credenciais e publicação em homologação — 20/12/2026

- Cadastro público autoativa a conta e envia senha provisória aleatória; must_change_password=1 impede o uso do painel e a exposição do código/link até a troca.
- Se o envio inicial falhar, a conta é revertida para pending_approval, sem hash de senha, e a falha fica auditada.
- A página pública oferece formulário “Não recebeu o e-mail de acesso?” para solicitar novo envio pelo e-mail cadastrado.
- Endpoint resend-access: exige CSRF; limita a três solicitações por IP/e-mail por hora; responde de forma neutra para contas inexistentes/não elegíveis; só emite nova senha para contas ainda com troca obrigatória ou sem senha; não redefine senhas já escolhidas pelo afiliado.
- Quando mail() aceita o reenvio, uma nova senha provisória substitui a anterior e a conta fica ativa com troca obrigatória. O evento é registrado na auditoria.
- Build isolado de homologação: 19 páginas, canonical no subdomínio e noindex, follow.
- Publicação restrita ao document root /home2/alllogiconline/partners-homologacao/public; produção, containers, Git remoto e pagamentos não foram tocados.
- Backup pré-publicação: /home2/alllogiconline/backups/partners-homologacao-pre-autoapproval-resend-20261220-104032/; SQLite consistente com PRAGMA integrity_check=ok; SHA-256 SQLite 41dec988f116bc9d8ec0d2046d206f9b794da96755896660e774bbc3c73c7f519c; SHA-256 do arquivo público 02a27e634664f4dfa91a5b4fa9c26dfdbe82ed1fca02201169fd0c973c7f5196.
- PHP 8.0.30 do servidor: lint PASS em affiliate.php, admin.php e partners-common.php.
- Quatro rotas públicas: HTTP 200. CSRF de afiliado/admin: HTTP 200. partners-common.php e /api/data/: HTTP 403.
- Reenvio testado via HTTP com endereço inexistente: resposta neutra ok=true, sem disparar e-mail. Integridade do SQLite após o teste: ok.
- Canonical de homologação e noindex, follow confirmados na página de afiliados.
- Nenhum e-mail real foi enviado durante o smoke de reenvio; o teste com o endereço QA real depende da solicitação pelo titular.


### Ajuste final do limite de reenvio — 20/12/2026

- Ajustado o endpoint para interromper o processamento na quarta solicitação por IP/e-mail dentro da janela de uma hora; portanto, no máximo três tentativas podem disparar envio.
- Backup pré-substituição do endpoint: /home2/alllogiconline/backups/partners-homologacao-pre-resend-throttle-20261220-104425/.
- SHA-256 SQLite: 000a4ab6ac90f72e77f1bd36744c597ad551b5c74a53f0acf9337cb08e785cb8.
- SHA-256 do backup dos arquivos públicos: 6ff7c5147dc6343ebec26618adf233accdd9f5adce02a01b3fd6e147227696f2.
- PHP 8.0.30 lint PASS após a substituição. Teste HTTP com quatro solicitações para e-mail inexistente confirmou registro de quatro tentativas e bloqueio ativo; nenhum e-mail foi enviado. SQLite integrity_check=ok.

### Reenvio de credenciais — atualização 20/12/2026

- A seção de cadastro aponta para `/reenvio-acesso-afiliado/`, página dedicada ao reenvio das instruções iniciais.
- O formulário chama `affiliate.php?action=resend-access` com CSRF e resposta genérica contra enumeração de contas.
- O endpoint só emite nova senha provisória para contas que ainda precisam concluir a troca inicial ou não possuem hash de senha. Não é recuperação de senha para afiliado que já concluiu a ativação.
- O link do painel enviado por e-mail é determinado pelo host da requisição. Homologação deve enviar para o painel de homologação; produção, para o painel de produção. Nunca reutilizar credenciais de homologação em produção.

## 12. Revalidação operacional de 20/12/2026

- Produção cPanel: PHP CLI observado em `8.0.30` (não `7.4.33`, como registrado anteriormente). Os endpoints PHP do release passaram no lint com PHP 8.0. A versão do PHP-FPM/handler web ainda deve ser confirmada no cPanel antes do corte.
- `/home2/alllogiconline/partners-config.php` não existe em produção; o diretório privado `private/partners-cli/` também não existe. Não publicar os novos endpoints antes de criar a configuração privada com `webhook_secret` e `admin_password_hash`.
- Banco de produção existente em `public_html/api/data/partners.sqlite`, modo `0600`; diretório `api/data/` modo `0700`. JSON legado `affiliates.json` presente. Backup pré-release gerado em `backups/partners-pre-release-20261220-142529/`; arquivo compactado e cópia SQLite passaram na verificação (`PRAGMA integrity_check = ok`). Hashes registrados no log operacional da execução.
- Não foi feita alteração na API, no banco ou no conteúdo de produção durante esta revalidação.
- O `npm audit fix` sem `--force` reduziu o relatório do site de 14 vulnerabilidades (incluindo 2 críticas e 8 altas) para 4 moderadas, sem atualizar dependências diretas no `package.json`; `astro build` voltou a passar com 20 páginas. Não executar `npm audit fix --force` sem revisão de upgrade do Astro.
- No Hub de produção (`/home/dresler/matriz-saas`), `.env.production` não contém `AUTH_SECRET`, `SCHEDULER_DATABASE_URL` nem variáveis AllLogic Partners. O container atual recebe `DATABASE_URL` e `EVOLUTION_API_KEY` pelo Compose, mas o novo release exige `AUTH_SECRET` e `SCHEDULER_DATABASE_URL` por configuração explícita. Não aplicar o novo Compose nem recriar `matriz-saas` até preparar e validar o arquivo de ambiente. A configuração atual usa defaults de autenticação no código legado; substituir por `AUTH_SECRET` forte poderá invalidar sessões existentes e exige janela operacional.
- A branch de release do Hub foi reconciliada sobre `origin/main` e publicada como `release/hub-partners-20261220`; o histórico remoto não foi sobrescrito.
