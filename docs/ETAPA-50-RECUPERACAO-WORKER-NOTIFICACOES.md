# Etapa 50 — Recuperação segura do worker de notificações

Data: 17/12/2026
Estado: correção local implementada e validada; não publicada.

## Achado

A recuperação de notificações em estado processing com claim anterior a 15 minutos devolvia todos os registros para pending. A rotina não verificava attempts >= max_attempts antes de liberar o reprocessamento. Se o worker fosse interrompido depois da quinta reivindicação, a recuperação permitiria uma sexta tentativa de transporte.

## Correção

- Claim abandonado com attempts < max_attempts: retorna a pending, limpa claimed_at e fica elegível a nova tentativa.
- Claim abandonado com attempts >= max_attempts: passa diretamente a failed, limpa claimed_at, mantém a contagem e registra max_attempts_reached_after_interruption.
- Não há envio de e-mail durante a recuperação em si.
- Sem alteração do contrato da fila, do schema SQLite ou da política de backoff para falhas normais.

## Validação

- PHP 7.4: regressão completa dos cinco scripts PHP do Partners: 75/75 verificações PASS; lint dos 25 arquivos PHP em public/api e scripts PASS.
- PHP 8.4: os mesmos cinco scripts: 75/75 verificações PASS; lint dos mesmos 25 arquivos PASS.
- Os 22 cenários de leads/notificações passaram nas duas versões, incluindo os três novos casos de recuperação.
- git diff --check: PASS.
- Testes executados em contêineres Docker descartáveis com --network none; sem SMTP, sem banco persistente e sem serviço externo.

## Backup e rollback

Backup pré-alteração:
backups/etapa50-notification-recovery-20261217-223838

Para rollback exclusivamente local, restaurar public/api/partners-leads.php e scripts/tests/partners-leads-test.php a partir do backup. Os documentos atualizados também foram copiados para o mesmo diretório. Nenhum dado de fila foi alterado durante os testes.

## Limites operacionais

- Correção não publicada; cron cPanel não configurado.
- Nenhum e-mail real enviado.
- Nenhuma alteração em banco remoto ou produção.
- Sem commit, push, deploy ou restart.
