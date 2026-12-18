# AllLogic Partners v1.1 — arquitetura financeira e contrato de implementação

**Estado:** fundação local implementada; integração financeira ainda desativada.  
**Data:** 17/12/2026.  
**Escopo:** SQLite da API Partners e contrato de integração Hub/Asaas. Não aplicar em produção.

## 1. Princípios invariáveis

1. A comissão nasce somente de valor elegível efetivamente recebido e liquidado.
2. Reembolso em processamento, disputa aberta ou webhook sem conciliação não gera reversão definitiva.
3. Apenas o total cumulativo de reembolsos `DONE` é considerado devolvido.
4. Um mesmo evento/efeito financeiro só pode produzir um lançamento, mesmo com reentrega.
5. O razão é append-only: correções são novos lançamentos compensatórios, nunca UPDATE/DELETE.
6. O afiliado não garante solvência do cliente. Inadimplência sem reversão financeira não gera débito de comissão.
7. Disputa aberta reserva somente a parcela proporcional da comissão afetada; vitória libera a reserva; débito definitivo converte a reserva em reversão.
8. O estado de acesso ao painel e a elegibilidade da carteira são dimensões independentes.

## 2. Estrutura aditiva criada localmente

`partners-common.php` cria/atualiza de forma idempotente:

- `affiliates.portfolio_eligibility`, `termination_reason`, `terminated_at`, `terms_version`: separa acesso/participação da continuidade de carteira.
- `affiliate_commissions.original_gross_amount`, `cumulative_refunded_amount`, `reserved_amount`: snapshot original e acumuladores financeiros.
- `affiliate_financial_ledger`: lançamentos assinados, referência de origem única e vínculo com comissão. Triggers bloqueiam UPDATE e DELETE.
- `affiliate_payment_snapshots`: snapshot por cobrança da atribuição, plano, categoria, ciclo, valor original, valor elegível, taxa e comissão.
- `affiliate_manual_leads`: protocolo, contato normalizado, estado, datas de submissão/revisão/proteção/expiração e conversão.
- `affiliate_disputes`: estado da disputa e valor afetado vinculado à cobrança/comissão.

A alteração é estrutural. O webhook legado continua aceitando apenas confirmação/recebimento e estorno integral; não consome esses novos campos. Nenhum evento parcial/chargeback é aceito nesta etapa.

## 3. Semântica do razão

Valores positivos aumentam o saldo; valores negativos reduzem o saldo disponível ou reconhecem reversão:

| entry_type | Sinal | Significado |
|---|---:|---|
| `commission_credit` | + | comissão adquirida após liquidação |
| `refund_reversal` | - | ajuste proporcional a reembolso concluído |
| `chargeback_reserve` | - | retenção temporária da parcela contestada |
| `chargeback_release` | + | liberação de reserva após vitória e recuperação confirmada |
| `chargeback_reversal` | - | reversão definitiva após débito confirmado |
| `payout` | - | pagamento Pix efetivamente realizado |
| `compensation` | +/- | compensação auditável de saldo anterior |
| `manual_adjustment` | +/- | ajuste excepcional com operador e justificativa |

Chave idempotente: par `(source_type, source_reference)`. Referência deve identificar o efeito, não somente o pagamento; por exemplo `paymentId:refund-cumulative:4000` ou `paymentId:chargebackId:reserve:revision`.

## 4. Reembolso parcial — cálculo

O Hub deverá enviar ou permitir recuperar o total cumulativo dos refunds `DONE`. O Partners mantém `cumulative_refunded_amount` previamente conciliado.

`delta = cumulative_DONE_atual - cumulative_DONE_anterior`

`reversão_comissão = round(delta × commission_rate_bps / 10000, 2)`

Validações: total cumulativo não pode exceder o valor original nem regredir. Delta zero é no-op idempotente. Falha de consulta/conciliação mantém o valor em análise e não reverte presumidamente.

## 5. Chargeback — cálculo e estados

Para valor afetado `A`, cobrança original `G` e comissão total `C`:

`reserva_alvo = round(C × A / G, 2)`

`nova_reserva = max(0, reserva_alvo - reserva_já_registrada)` limitada à comissão ainda não reservada.

- `opened`: registrar disputa e reservar; não marcar comissão como perdida.
- `debited`: somente quando o débito estiver efetivamente confirmado; converter reserva em reversão definitiva sem duplicar efeito.
- `won_pending_reversal`: vitória ainda aguardando recuperação financeira; manter reserva.
- `released`: após confirmação da reversão/recuperação pelo gateway, lançar liberação.
- evento repetido não altera o saldo.

O Hub deve normalizar eventos Asaas e incluir `chargeback.id`; em parcelamento, múltiplos eventos por parcela não podem repetir a perda da mesma disputa.

## 6. Contrato versionado exigido do Hub

Não ampliar o endpoint até receber contrato v2 com:

- `schemaVersion`, `eventId`, `eventType`, `occurredAt`, `processedAt`;
- `paymentId`, `subscriptionId`, `chargebackId` quando aplicável;
- `affiliateCode`, referência imutável de atribuição e `planId`;
- `category`, `billingCycle`, `currency`;
- `originalAmount`, `eligibleAmount`, `commissionRateBps` ou dados de itens suficientes para calcular snapshot;
- `cumulativeRefundedAmount` derivado exclusivamente de refunds `DONE`;
- `affectedAmount`, `cumulativeChargebackAmount`, `disputeStatus` e referência de revisão;
- fonte do dado/versão do cálculo e timestamps.

O Hub deve persistir a atribuição original na cobrança/parcela. Não usar apenas a situação atual do cookie nem o status atual de acesso do afiliado para recalcular uma conversão já atribuída.

## 7. Carteira após desligamento

`affiliates.status` controla acesso operacional; `portfolio_eligibility` controla novas comissões da carteira atribuída:

- `active`: participante ativo; carteira elegível.
- `continue`: acesso encerrado, mas carteira legada segue elegível conforme política.
- `closed`: sem novos créditos da carteira.
- `fraud_closed`: carteira encerrada por decisão fundamentada de fraude, limitada aos clientes afetados e com trilha/contraditório.

Nenhuma transição foi automatizada. A equipe deve definir procedimento e motivo de encerramento antes de habilitar o webhook para status não ativo.

## 8. Próxima integração segura

1. Fechar contrato v2 com Hub e atualizar seus testes locais.
2. Implementar escrita atômica de snapshot, comissão e `commission_credit` na mesma transação.
3. Implementar reconciliação cumulativa de refund DONE e ledger delta.
4. Implementar estados de disputa e reservas sem tratar abertura como perda.
5. Migrar payout para consumir saldo do ledger, compensar saldo negativo e suportar liquidação final residual.
6. Habilitar carteira `continue` somente com procedimento de encerramento aprovado.
7. Implementar leads manuais após regra determinística de conflito e minimização de dados.
8. Testar upgrade de banco existente, idempotência, concorrência e recuperação de eventos.

## 9. Testes existentes nesta fundação

`public/api/partners-finance.php` contém cálculos puros e `scripts/tests/partners-finance-test.php` testa:
- delta incremental e cumulativo de reembolsos;
- duplicata sem efeito, estorno integral e limites;
- rejeição de regressão do total conciliado;
- proporcionalidade das taxas;
- reserva cumulativa e liberação de disputa;
- idempotência de origem e reprodução do saldo do ledger.

Os testes não autorizam ativação do contrato v2 nem representam integração Asaas completa.

## 10. Baseline de regressão do Hub

Em 17/12/2026 foram executados no repositório local do Hub, sem alterações, `asaas-webhook.test.ts`, `asaas-outbox-worker.test.ts` e `affiliate-referral.test.ts`: 49/49 testes passaram. Essa suíte valida o comportamento legado, não a futura integração v2. O Hub permanece sem modificações nesta etapa.


## 11. Atualização da etapa 33 — Hub (17/12/2026)

O Hub local recebeu a camada pura `src/lib/asaas-financial-normalizer.ts` e testes próprios. A normalização:
- soma todos os itens `refunds[]` com status `DONE`;
- distingue `refunds[]` ausente de lista vazia;
- rejeita dados financeiros inconsistentes;
- representa chargeback como aberto, débito pendente, vitória aguardando reversão, liberado ou debitado;
- não envia dados ao receptor e não altera o webhook por si só.

**Correção adicional:** o Hub só enfileira a comissão em `PAYMENT_RECEIVED`. `PAYMENT_CONFIRMED` indica que o pagamento foi efetuado, mas o saldo ainda não está disponível no Asaas; portanto, não satisfaz a regra de comissão adquirida somente após recebimento/liquidação.

Documentação oficial consultada:
- https://docs.asaas.com/docs/payment-events
- https://docs.asaas.com/docs/refunds
- https://docs.asaas.com/docs/contestando-um-chargeback
- https://docs.asaas.com/docs/faq-chargeback

Validação: suíte focada Hub 70/70, TypeScript `tsc --noEmit` aprovado e `git diff --check` aprovado.

**Limite:** ainda não existe snapshot imutável de valor elegível/taxa por cobrança ou parcela no Hub. A atribuição atual não sustenta rateio de pacotes mistos nem cálculo de itens não elegíveis. O normalizador não deve ser conectado ao outbox financeiro até a migration de snapshots, a conciliação cumulativa e o contrato do receptor PHP estarem prontos. A integração v2 permanece desativada.


### Atualização após Etapa 37 — receptor PHP v2 implementado localmente
O receptor PHP agora possui ramo v2 isolado em partners-event-v2.php, com validação do payload e escrita transacional de comissão, snapshot e crédito no ledger. A afirmação anterior de que o receptor ainda era totalmente legado deve ser lida como estado anterior à Etapa 37. O Hub ainda mantém PARTNERS_FINANCIAL_V2_ENABLED=false: o receptor foi desenvolvido e testado em SQLite descartável, mas não houve teste ponta a ponta remoto nem ativação do envio. Refunds parciais, chargebacks, carteira pós-saída e payout via ledger continuam pendentes.

## 12. Etapa 38 — implementação inicial da conciliação de refunds

O receptor PHP v2 passou a aceitar PAYMENT_PARTIALLY_REFUNDED e PAYMENT_REFUNDED com evidência present e cumulativeRefundedAmount proveniente exclusivamente da soma de refunds DONE. O valor é comparado ao acumulado persistido em affiliate_commissions.cumulative_refunded_amount; somente a diferença gera refund_reversal no ledger. A referência idempotente inclui o paymentId e o acumulado conciliado.

Para base elegível integral (eligible_amount = original_amount), a reversão parcial é calculada pela taxa contratual e o estorno integral fecha o saldo remanescente. Se a base for mista, estorno parcial é bloqueado até existir rateio de preço por item. O Hub ainda não emite o evento de reembolso ao outbox; a flag financeira v2 permanece desativada.

## 12. Compensação de valores já pagos — Etapa 41

Refund ou chargeback definitivo posterior ao payout gera um lançamento compensation negativo, vinculado à comissão original e ao evento de origem. O saldo não recebe juros nem expira e não gera cobrança externa ou débito automático.

Créditos futuros amortizam o saldo em FIFO. A alocação considera apenas comissões pendentes sem reserva; disputa aberta mantém a comissão fora da compensação até sua resolução. A dupla entrada registra a baixa do saldo de compensação do afiliado e o abatimento da comissão que absorveu o ajuste. O ledger continua append-only.

A exceção de fraude e o rito de contraditório não estão automatizados: dependem de critérios, documentação, comunicação, prazo de resposta, decisão motivada e revisão jurídica.

## 13. Payout parcial e liquidação final — Etapa 42

A comissão pode ser liquidada em mais de uma transferência no mesmo lote mensal. O ledger determina o saldo pagável; a reserva de disputa é abatida antes do cálculo, mantendo apenas a parcela disputada fora do payout. Transferências e itens por comissão são append-only, com migração de lotes históricos.

A liquidação final abaixo de R$100 é permitida somente após encerramento administrativo registrado, chave Pix validada e confirmação explícita do operador. O processo pode ser repetido após liberação de uma disputa. Chave inválida mantém o saldo intacto.

## 14. Leads manuais — Etapa 43

O cadastro manual gera protocolo e registro auditável, com submissão autenticada, normalização de contato, proteção contra duplicidade ativa, SLA, revisão administrativa, aceitação/recusa, janela de proteção, extensão por proposta, expiração e conversão. A tabela affiliate_manual_lead_audit é append-only. Campos de identidade são imutáveis após submissão, com exceção de limpeza controlada para anonimização de registros encerrados.

A aceitação depende de consulta administrativa ao CRM para excluir cliente existente, lead ativo ou oportunidade documentada nos 90 dias anteriores. Last-Click válido anterior ao protocolo prevalece; a evidência (código e timestamp) é registrada pelo operador. A consulta ao CRM continua manual. A ponte HMAC Hub → Partners, timestamp e prova assinada de clique, e resolução no checkout direto/upgrade foram implementados localmente; URL e segredo ainda não estão configurados nem homologados. Callback automático de conversão e notificações transacionais permanecem pendentes antes de ativação comercial.
