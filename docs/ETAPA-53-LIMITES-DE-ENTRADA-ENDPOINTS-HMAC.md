# Etapa 53 — Limites de entrada dos endpoints HMAC

Data: 17/12/2026
Estado: implementada e validada localmente; não publicada.

## Achado

Os endpoints HMAC de atribuição, conversão de leads e eventos financeiros liam php://input sem limite explícito de bytes. Isso permitia que o código da aplicação tentasse materializar e decodificar corpos maiores que os contratos realmente precisam.

## Implementação

Criada a função comum ap_read_json_body() em partners-common.php:
- exige Content-Type application/json, aceitando parâmetros como charset;
- rejeita Content-Length não numérico com HTTP 400;
- rejeita tamanho declarado acima do limite com HTTP 413;
- lê no máximo limite + 1 byte para também detectar excesso quando Content-Length não estiver disponível;
- rejeita corpo acima do limite com HTTP 413;
- falha de leitura é tratada como erro interno, sem processar payload parcial.

Limites aplicados:
- affiliate-lead-attribution.php: 16 KiB;
- affiliate-lead-conversion.php: 16 KiB;
- affiliate-event.php (incluindo schema v2): 64 KiB, para permitir payload financeiro com metadados e refunds.

HMAC, timestamp de cinco minutos, schema, validações de domínio, idempotência e contratos de resposta de sucesso permanecem inalterados.

## Validação

- PHP 7.4.33 e PHP 8.4: cinco suítes Partners, 85/85 verificações PASS em cada versão.
- PHP 7.4.33 e PHP 8.4: lint dos 25 arquivos PHP em public/api e scripts: 25/25 PASS.
- HTTP isolado com servidor PHP embutido, SQLite temporário e Docker --network none: cinco grupos de cenários PASS em cada versão:
  1. callback aceita application/json com charset;
  2. callback rejeita Content-Type não JSON (415), corpo acima de 16 KiB (413), HMAC inválido (401) e método GET (405);
  3. atribuição aceita JSON e rejeita tipo/conteúdo acima do limite;
  4. receptor financeiro rejeita tipo não JSON;
  5. receptor financeiro rejeita corpo acima de 64 KiB.
- Varredura de whitespace dos quatro arquivos alterados: PASS.

## Backup e rollback

Backup pré-alteração:
backups/etapa53-http-input-hardening-20261217-225254

Rollback exclusivamente local: restaurar partners-common.php, affiliate-lead-conversion.php, affiliate-lead-attribution.php e affiliate-event.php do backup. Não houve alteração de schema ou banco nesta etapa.

## Limites

- Alteração somente no checkout local.
- Nenhuma chamada externa, banco remoto, segredo, webhook real ou produção foi usado.
- Sem cron, e-mail real, commit, push, deploy ou restart.
