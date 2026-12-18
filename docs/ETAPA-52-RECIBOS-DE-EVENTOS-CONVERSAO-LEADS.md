# Etapa 52 — Recibos idempotentes de eventos de conversão de leads

Data: 17/12/2026
Estado: implementada e validada localmente; não publicada.

## Achado

O endpoint affiliate-lead-conversion.php recebia e validava eventId do Asaas, mas não o persistia. A idempotência existente por protocolo/referência de pagamento evitava converter o mesmo lead duas vezes, porém não mantinha recibo individual de cada evento recebido.

## Implementação

- Criada tabela SQLite aditiva affiliate_manual_lead_conversion_events.
- event_id é chave primária global; o registro associa o evento ao lead, afiliado, referência asaas-payment:<paymentId> e instante de recebimento.
- Índice por lead/data para consulta operacional.
- Triggers impedem UPDATE e DELETE; recibos são append-only.
- ap_lead_mark_converted() aceita eventId opcional, preservando compatibilidade com a conversão administrativa manual.
- O endpoint HMAC encaminha o eventId validado para a função de domínio.
- A mudança de status do lead, a auditoria da conversão, a notificação e a gravação do recibo acontecem na mesma transação SQLite.
- O eventId também é incluído nos metadados da auditoria da conversão inicial.

## Comportamento idempotente

1. Mesmo eventId, mesmo lead e mesma referência: responde como duplicado, sem novo efeito.
2. Novo eventId para o mesmo lead e pagamento já convertido: grava o novo recibo e responde como duplicado por pagamento, sem reconverter nem duplicar a notificação.
3. eventId já associado a outro lead ou outra referência: rejeita com conflito HTTP 409.
4. Falha ao gravar recibo: a transação também reverte a mudança de estado, evitando conversão sem recibo.

O endpoint não passa a criar comissões nem a alterar o ledger financeiro.

## Validação

- PHP 7.4.33 e PHP 8.4: cinco suítes completas do Partners, 85 verificações nomeadas PASS em cada versão.
- PHP 7.4.33 e PHP 8.4: lint dos 25 arquivos PHP em public/api e scripts aprovado.
- Teste HTTP isolado PHP 7.4.33, servidor embutido e SQLite temporário, Docker --network none: 5/5 PASS:
  - primeira conversão e recibo;
  - replay do mesmo evento;
  - novo evento para o mesmo pagamento;
  - colisão do mesmo eventId entre leads;
  - HMAC inválido.
- Teste HTTP adicional PHP 8.4, servidor embutido e SQLite temporário, Docker --network none: 4/4 PASS (evento inicial, replay, novo evento do mesmo pagamento e HMAC inválido).
- Teste de migração confirma criação idempotente da tabela e bloqueio de UPDATE/DELETE.
- Varredura de whitespace dos cinco arquivos de código alterados: PASS.

## Backup e rollback

Backup pré-alteração do código e testes:
backups/etapa52-event-receipts-20261217-224851

Backup documental:
backups/etapa52-partners-event-receipts-20261217-2253

Rollback exclusivamente local: restaurar os cinco arquivos de código/teste do backup pré-alteração. A tabela é criada de forma aditiva pelo bootstrap e permanece inativa para versões antigas do endpoint; não apagar recibos depois que houver uso real. Se a versão for publicada futuramente, rollback de código deve preservar a tabela e seus registros.

## Limites

- A alteração está somente no checkout local.
- A tabela será criada no SQLite do Partners quando o bootstrap atualizado for executado no ambiente publicado; isso ainda não ocorreu.
- Nenhum banco remoto foi aberto ou alterado.
- Nenhuma chamada Asaas ou webhook real foi executado.
- HMAC real, URL do callback, homologação, cron, e-mail real, commit, push e deploy continuam pendentes/não executados.
