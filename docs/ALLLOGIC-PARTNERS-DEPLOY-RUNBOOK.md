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

O script pede confirmação literal PAGO, calcula 20% para website e 10% para custom, rejeita referências duplicadas e grava trilha financeira. Registrar apenas o valor efetivamente recebido; em recebimentos parcelados, cada recebimento exige referência exclusiva.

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

- Cadastro novo permanece pending_approval até decisão administrativa.
- Cadastro pendente/legado não consegue login, tracking nem gerar comissão.
- Cookies de atribuição duram 60 dias e Last-Click substitui a indicação anterior.
- Link de afiliado carrega ref até os dois hosts de checkout.
- Uma cobrança Asaas gera no máximo uma comissão por paymentId, mesmo com eventos diferentes/duplicados.
- SaaS e hospedagem calculam 20%; site 20% pontual; sistemas sob medida 10% pontual.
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
- recuperação self-service de senha por e-mail (não há fluxo de e-mail transacional homologado).

Até decisão formal, manter eventos parciais/chargeback desabilitados e usar troca de senha autenticada no painel. Para senha perdida, a equipe deverá usar procedimento administrativo seguro ainda a formalizar.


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