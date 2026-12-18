# Etapa 56 — Portabilidade CLI e matriz de release da homologação

**Data:** 18/12/2026  
**Projeto:** AllLogic Partners  
**Estado:** preparação local concluída; nenhuma publicação remota realizada.

## 1. Objetivo

Preparar o próximo corte exclusivamente na homologação isolada, reconciliando a estrutura real do cPanel com o código local, corrigindo a resolução de dependências dos scripts CLI e identificando os arquivos exatos que precisam ser publicados. Esta etapa não autoriza deploy.

## 2. Correção de portabilidade dos scripts CLI

Foi criado `scripts/partners-cli-bootstrap.php`, com a função `alllogic_partners_cli_api_directory()`.

- No checkout local, a API é resolvida automaticamente em `../public/api`.
- Em cPanel de produção, a estrutura `private/partners-cli` pode resolver `public_html/api`.
- Em homologação isolada, definir `ALLLOGIC_PARTNERS_API_DIR` com o caminho absoluto da API, por exemplo `/home2/alllogiconline/partners-homologacao/public/api`.
- Se a variável estiver definida e apontar para um diretório inválido, o helper falha fechado; não tenta cair silenciosamente em outra instalação.

Scripts atualizados para usar o helper:

- `process-partner-security-notifications.php`
- `process-partner-lead-notifications.php`
- `settle-commissions.php`
- `manage-affiliates.php`
- `activate-legacy-affiliate.php`
- `register-manual-commission.php`

O worker de notificações de leads agora também contém guarda `PHP_SAPI === 'cli'`; requisição HTTP direta retorna 404.

### Validação

- Testes do helper: 3/3 PASS em PHP 7.4 e PHP 8.4 (resolução local, override absoluto da homologação e falha fechada para caminho inválido).
- Estrutura cPanel simulada: workers de segurança e leads executados com fila vazia; gestão listou zero afiliados; relatório de liquidação não encontrou afiliados elegíveis; script de lançamento manual exibiu somente uso sem argumentos. Nenhum payout ou e-mail foi enviado.
- Acesso HTTP direto ao worker de leads na estrutura simulada: HTTP 404.
- Seis suítes Partners: 105/105 PASS em PHP 7.4 e PHP 8.4.
- Teste do helper adicional: 3/3 PASS em ambas as versões.
- Lint recursivo: 30/30 arquivos PHP em `public/api` e `scripts`, tanto em PHP 7.4 quanto em PHP 8.4.
- Build Astro anterior: 19 páginas geradas; `git diff --check`: PASS.

## 3. Endurecimento do `.htaccess` local da API

O `.htaccess` local foi reconciliado com as regras observadas no cPanel, preservando a proteção de `error_log` e arquivos `*.log`, e acrescentando bloqueio direto dos módulos PHP que são somente bibliotecas:

`partners-common.php`, `partners-leads.php`, `partners-payout.php`, `partners-finance.php`, `partners-security-notifications.php`, `partners-event-v2.php`, `error_log`, `*.log` e `.htaccess`.

O arquivo remoto não foi alterado. Na publicação, aplicar patch reconciliado e não substituir o `.htaccess` remoto às cegas.

## 4. Estado remoto confirmado em leitura somente

- DNS A `partners-homologacao.alllogiconline.com.br`: `177.104.163.165`.
- TLS verificado com cadeia válida.
- Rotas `/afiliados/`, `/painel-afiliado/`, `/painel-admin-afiliados/` e `/termos-de-afiliados/`: HTTP 200; `/` retorna 404.
- `/api/partners-common.php`, `/api/data/` e `/api/error_log`: HTTP 403.
- Document root: `/home2/alllogiconline/partners-homologacao/public`, modo 0750.
- `partners-config.php` fora do document root: presente, modo 0600; conteúdo não foi lido.
- PHP CLI remoto: 7.4.33; PDO SQLite, SQLite3, cURL, OpenSSL e mbstring disponíveis.
- SQLite remoto existe, modo 0600; diretório `data` modo 0700; `data/.htaccess` presente.
- Consulta de metadados: tabela `affiliates` com zero registros; `affiliate_security_notifications` ausente; `affiliates.json` legado ausente.
- Diretório `/home2/alllogiconline/private/partners-cli` ainda não existe.
- `crontab -l` da conta `alllogiconline` está vazio.
- Arquivo `api/error_log` existe com modo 0644, mas HTTP retorna 403. Não foi lido nem copiado.

## 5. Matriz de release

O manifesto completo com tamanho, SHA-256 local/remoto e ação está em `docs/ETAPA-56-MANIFESTO-RELEASE-HOMOLOGACAO.tsv`.

### API PHP

| Arquivo | Estado remoto | Ação prevista |
|---|---|---|
| `affiliate.php` | Hash diferente | Substituir atomicamente |
| `affiliate-event.php` | Hash diferente | Substituir atomicamente |
| `admin.php` | Hash diferente | Substituir atomicamente |
| `track.php` | Hash diferente | Substituir atomicamente |
| `partners-common.php` | Hash diferente | Substituir atomicamente; bootstrap cria tabelas aditivas |
| `partners-payout.php` | Ausente | Adicionar |
| `partners-finance.php` | Ausente | Adicionar |
| `partners-leads.php` | Ausente | Adicionar |
| `partners-security-notifications.php` | Ausente | Adicionar |
| `partners-event-v2.php` | Ausente | Adicionar como dependência do contrato v2 |
| `affiliate-lead-attribution.php` | Ausente | Condicional à configuração da URL de lookup no Hub |
| `affiliate-lead-conversion.php` | Ausente | Condicional à configuração da URL de conversão no Hub |
| `.htaccess` | Divergente | Patch mínimo reconciliado, preservando bloqueios atuais |

Os endpoints de lookup/conversão permanecem condicionais: as URLs correspondentes ainda estão ausentes do `.env.homologacao`. A flag financeira do Hub permanece desativada/ausente.

### Páginas e assets estáticos

- `/afiliados/`, `/painel-afiliado/` e `/painel-admin-afiliados/` têm HTML remoto diferente do build local.
- `/termos-de-afiliados/` tem hash idêntico ao build local.
- As quatro páginas locais referenciam sete assets `_astro`; seis precisam ser adicionados/substituídos e `MainLayout.CkWvl_Dq.css` já tem hash idêntico.
- Publicar somente as quatro páginas Partners e os sete assets referenciados, não o `dist/` completo de 19 páginas, para evitar substituir conteúdo alheio ao escopo.

### CLI privado

Preparar em `/home2/alllogiconline/partners-homologacao/private/partners-cli/` (fora do document root):

- `partners-cli-bootstrap.php`
- `process-partner-security-notifications.php`
- `process-partner-lead-notifications.php`
- `manage-affiliates.php`
- `activate-legacy-affiliate.php`
- `register-manual-commission.php`
- `settle-commissions.php`

Os workers devem receber `ALLLOGIC_PARTNERS_API_DIR=/home2/alllogiconline/partners-homologacao/public/api`. A variável é caminho, não segredo.

## 6. Sequência segura proposta para o próximo corte de homologação

1. Revalidar hashes/arquivos remotos imediatamente antes da janela.
2. Criar backup SQLite consistente fora do document root usando `VACUUM INTO`; verificar `PRAGMA integrity_check`, tamanho, hash e restauração em cópia isolada.
3. Criar diretório privado CLI com modo 0700 e publicar scripts/helper com permissões restritas.
4. Publicar os arquivos PHP da API por substituição atômica, preservando `partners-config.php` e `api/data/`.
5. Aplicar patch mínimo no `.htaccess`, preservando bloqueio de logs e dados.
6. Publicar somente as quatro páginas e sete assets Partners.
7. Executar lint PHP 7.4, smoke tests e verificar rotas/403/404.
8. Fazer a primeira inicialização controlada da API e confirmar criação da outbox, integridade do SQLite e contagens sem ler dados pessoais.
9. Somente depois, solicitar autorização separada para configurar cron e executar envio de e-mail de teste.

## 7. Exclusões do pacote

Não incluir `.env`, `partners-config.php`, `partners-config.example.php`, backups, dumps, logs, `api/data/`, fixtures, testes, `diagnosis.php` ou `domain-check.php`. Não copiar o `error_log` remoto.

## 8. Limites

- A Etapa 56 foi local e de leitura remota.
- Nenhum arquivo, banco, cron, segredo, webhook ou serviço remoto foi alterado.
- Nenhum e-mail, payout ou transação Asaas foi executado.
- Nenhum container foi iniciado/recriado no servidor, nenhum deploy, commit ou push foi realizado.
- A publicação da API atualizada e a configuração de cron exigem autorização específica. O corte de produção e a flag financeira permanecem bloqueados.
## 9. Pacote local de homologação

Foi montado um pacote seletivo com 31 arquivos: 10 módulos/endpoints PHP e `.htaccess`, quatro páginas Partners, sete assets referenciados, sete scripts privados CLI, README e manifesto SHA-256.

- Diretório de staging: `/home/dresler/.alllogic-partners-release/20261218T022507Z-homologacao-stage55/`
- Arquivo: `/home/dresler/.alllogic-partners-release/20261218T022507Z-alllogic-partners-homologacao.tar.gz`
- SHA-256 do arquivo: `92175bdbe2e0590b9a0ef9cc5964a7fb7ba2a6b51a882ba31767e80a1eec49bc`
- Permissão do arquivo: 0600; diretório de release: 0700.
- Extração em diretório temporário e comparação de todos os hashes do manifesto: PASS.
- Verificação de exclusões: nenhum `.env`, config privado, banco, log, backup, teste ou arquivo diagnóstico incluído.

O pacote permanece somente na máquina local. Não foi transferido ao cPanel nem publicado.
## 11. Correção de navegação e dependências estáticas — 18/12/2026

A primeira validação do HTML revelou links relativos para rotas institucionais que retornam 404 no subdomínio. Foi criada a função `resolveNavigationHref()` em `src/lib/navigation-url.ts` e aplicada ao header, navegação, footer, cards de produtos e aviso de privacidade.

- Links institucionais/produtos e logo apontam para `https://alllogiconline.com.br`.
- Rotas Partners (`/afiliados/`, `/painel-afiliado/`, `/painel-admin-afiliados/`, `/termos-de-afiliados/`) continuam relativas ao host atual.
- `scripts/affiliate-tracking.js` remoto é versão antiga e precisa ser atualizado.
- `images/logo-alllogic.webp` e `images/og-alllogic.png` não existem no remoto; precisam ser adicionadas.
- `images/logo-alllogic.png` e quatro favicons têm hashes idênticos aos remotos e devem ser preservados.
- Build Astro: 19 páginas; validação das quatro páginas Partners confirmou que não restam links relativos para rotas institucionais fora do subdomínio. Build e diff check: PASS.

## 12. Pacote de homologação atualizado — versão 2

O pacote v1 de 31 arquivos foi supersedido por um pacote seletivo de 34 arquivos, que inclui as três dependências estáticas descobertas acima e os links corrigidos.

- Staging: `/home/dresler/.alllogic-partners-release/20261218T022935Z-homologacao-stage56/`
- Arquivo: `/home/dresler/.alllogic-partners-release/20261218T022935Z-alllogic-partners-homologacao-stage56.tar.gz`
- SHA-256: `97f15234820707e7d81e64afa98a892644b4f29a45427306980cbca8ad892745`
- 34 arquivos; extração e verificação integral do manifesto: PASS.
- Modo 0600 no arquivo e 0700 no diretório de release.
- Nenhum segredo, config privado, banco, log, backup, teste ou diagnóstico incluído.

O pacote v2 permanece somente na máquina local; não foi transferido ao cPanel.
## 13. Build separado e SEO seguro para homologação — 18/12/2026

A auditoria confirmou que os painéis não existem no domínio principal; portanto, canonical para `allogiconline.com.br/painel-afiliado/` e `/painel-admin-afiliados/` apontaria para HTTP 404. Foi adicionada configuração independente ao Astro:

- `ASTRO_SITE_URL`: domínio usado para canonical e URLs geradas pelo Astro.
- `ASTRO_OUT_DIR`: diretório de saída independente, sem sobrescrever `dist` de produção.
- `PUBLIC_HOMOLOGATION=true`: força `meta robots=noindex, follow` no build de homologação.

Build de homologação validado: canonical das quatro páginas aponta para `https://partners-homologacao.alllogiconline.com.br/...`; todas têm `noindex, follow`. Os links institucionais continuam apontando para o domínio principal. O build padrão, sem essas variáveis, continua gerando canonical `https://alllogiconline.com.br/...` e `index, follow`.

### Release candidate v3 — atual

- Diretório de build: `/home/dresler/.alllogic-partners-release/20261218T023300Z-homologation-build/`.
- Staging: `/home/dresler/.alllogic-partners-release/20261218T023318Z-homologacao-stage56-seo/`.
- Arquivo: `/home/dresler/.alllogic-partners-release/20261218T023318Z-alllogic-partners-homologacao-stage56-seo.tar.gz`.
- SHA-256: `f4bccc2f6d644d01a0d975251ababe41fa2c715d7961e9ee8ed094f813e11322`.
- 34 arquivos; extração e todos os hashes verificados: PASS.
- A versão v3 supersede o pacote v2; continua local e não publicada.
## 14. Validação estática final do projeto Astro

`npx astro check` inicialmente varria também as cópias arquivadas sob `backups/`, pois o `tsconfig.json` incluía `**/*`. Isso produzia centenas de diagnósticos em cópias antigas, não no código ativo. O `tsconfig.json` foi ajustado para excluir `backups`, além de `dist`, `node_modules` e `.astro`; nenhum backup foi apagado.

Após corrigir a assinatura opcional do helper de navegação, o resultado final foi **0 errors, 0 warnings e 11 hints**. Os hints restantes são avisos de scripts inline/uso de `document.execCommand` já existentes.

Build padrão: canonical principal e `index, follow`. Build isolado: canonical no subdomínio e `noindex, follow`. Ambos os builds passaram; `git diff --check` PASS.