# Etapa 40 — Proteção de liquidação pelo ledger financeiro

**Data:** 17/12/2026  
**Escopo:** desenvolvimento local, testes isolados e auditoria do fechamento Pix do AllLogic Partners.  
**Estado:** implementado localmente; não publicado; sem commit/push.

## 1. Objetivo

Impedir que o fechamento Pix pague valores sob disputa ou ignore reversões financeiras já registradas. A liquidação deve usar o saldo líquido reproduzível no ledger, não o valor bruto original da comissão.

## 2. Achados que motivaram a etapa

A revisão da Etapa 39 identificou três riscos concretos:

1. O script settle-commissions.php selecionava todas as comissões pending e somava commission_amount, sem consultar reserved_amount. Uma comissão com disputa aberta poderia ser paga antes da resolução.
2. O fechamento também ignorava reversões parciais já lançadas no ledger. Assim, poderia pagar o valor bruto mesmo quando refunds ou chargebacks já tivessem reduzido o saldo econômico.
3. O receptor de chargebacks usava apenas chargebackId como identidade da disputa. O Asaas pode repetir o mesmo ID em eventos de parcelas diferentes; a chave precisa incluir paymentId.

Também foi necessário impedir que reservas concorrentes superassem a comissão e que um chargeback posterior a um reembolso revertesse duas vezes o mesmo valor.

## 3. Implementação

### 3.1 Liquidação orientada pelo ledger

- Criado public/api/partners-payout.php.
- A seleção de payout considera apenas comissões pending, sem payout_id, com reserved_amount zerado e saldo líquido positivo.
- O saldo pagável é a soma dos lançamentos do ledger vinculados à comissão, incluindo crédito, reembolso, reserva/liberação e reversão de chargeback.
- Comissão com saldo financeiro negativo bloqueia o lote para conciliação manual.
- Comissões históricas sem lançamentos no ledger preservam compatibilidade: o valor legado é reconhecido como crédito de abertura na mesma transação da primeira liquidação.
- Cada baixa cria lançamento payout negativo e idempotente no ledger append-only.
- O painel do afiliado agora separa saldo disponível, comissão retida por disputa, reserva efetiva e valor realmente pago; a atividade recente mostra comissão original, saldo líquido e reserva.
- A atualização para paid revalida ausência de reserva e payout_id nulo dentro da transação.

### 3.2 Comissões manuais

- register-manual-commission.php agora grava commission_credit no ledger na mesma transação do cadastro manual e da auditoria.
- Registros manuais históricos sem ledger continuam elegíveis pelo valor original e recebem crédito de abertura quando forem liquidados.

### 3.3 Correções complementares de chargeback

- Identidade da disputa passou a ser paymentId + chargebackId, evitando colisão entre parcelas.
- Reserva agregada é limitada ao saldo de comissão ainda disponível e não pode exceder o crédito.
- Refunds já conciliados reduzem o saldo disponível para novas reservas e débitos de chargeback.
- Ao confirmar débito, a reserva individual inteira é baixada, mas a reversão efetiva é limitada à comissão ainda não revertida.
- Se refund e chargeback incidirem sobre a mesma comissão, o ledger não permite reversão superior ao crédito original.

## 4. Arquivos alterados/criados

**Site / receptor e liquidação**
- public/api/partners-event-v2.php
- public/api/partners-payout.php (novo; inclui resumo financeiro do painel)
- public/api/affiliate.php
- src/pages/painel-afiliado.astro
- scripts/settle-commissions.php
- scripts/register-manual-commission.php
- scripts/tests/partners-event-v2-test.php
- scripts/tests/partners-payout-test.php (novo)
- public/api/affiliate.php
- src/pages/painel-afiliado.astro

**Documentação**
- docs/ETAPA-40-PROTECAO-PAYOUT-LEDGER-PARTNERS.md
- docs/ALLLOGIC-PARTNERS-EXECUTION-STATUS.md
- docs/ALLLOGIC-PARTNERS-V1.1-BACKLOG-IMPLEMENTACAO.md

**Hub**
- Nenhum arquivo de código do Hub foi alterado nesta etapa. Os testes focados da integração da Etapa 39 foram reexecutados.

## 5. Validações locais

- PHP 7.4 CLI: lint aprovado nos cinco arquivos PHP alterados/adicionados.
- Testes do receptor financeiro v2: 18 verificações PASS.
- Testes financeiros de domínio/ledger: 11 verificações PASS.
- Testes de payout e resumo financeiro do painel: 8 verificações PASS.
- Hub — normalizador, builder de chargeback e worker/outbox: 37 testes PASS.
- Testes adicionais cobrem:
  - mesma disputa em duas parcelas com o mesmo chargebackId;
  - limite agregado de reservas;
  - reembolso parcial seguido de chargeback sem dupla reversão;
  - comissão reservada excluída do payout;
  - valor líquido após refund e chargeback;
  - crédito de abertura para comissão histórica;
  - lançamento negativo de payout no ledger;
  - saldo negativo bloqueando liquidação.

## 6. Salvaguardas e limites

- Feature flag PARTNERS_FINANCIAL_V2_ENABLED permanece desligada.
- Nenhuma migration foi aplicada em banco remoto.
- Nenhuma chamada ao receptor remoto ou ao Asaas foi executada.
- Nenhum payout real, Pix, webhook, deploy, restart de container, commit ou push foi executado.
- A etapa não habilita compensação de saldo negativo futuro nem liquidação residual abaixo de R$ 100; esses itens permanecem no backlog e dependem das políticas/validações próprias.
- O bloqueio de uma comissão parcialmente reservada é conservador: a comissão inteira fica fora do lote até a disputa ser resolvida, pois o modelo atual de payout vincula uma comissão a um único lote e não suporta liquidação parcial da mesma comissão.

## 7. Backups

Backups anteriores às alterações foram preservados com o sufixo backup-etapa40-20261217. Cópias dos arquivos que estavam dentro de public/api foram movidas para backups/etapa40-20261217, fora do webroot; a pasta dist também foi limpa desses backups. Nenhum backup fica publicável.

## 8. Próxima sequência técnica

1. Regressão completa Hub, build Astro/Next.js e teste de integração do CLI foram executados e aprovados localmente.
2. Painel atualizado para apresentar valores líquidos, reservas e comissões retidas por disputa.
3. Próxima dependência: homologação integrada do contrato v2 e verificação comportamental em ambiente isolado com banco real de homologação.
4. Manter homologação financeira remota bloqueada até autorização/configuração própria; não ativar a feature flag.

## Atualização posterior — Etapa 42

A limitação conservadora descrita na seção 6 foi superada: o payout agora paga o saldo incontroverso de uma comissão parcialmente reservada. Somente o valor da reserva fica retido; a comissão permanece pending até a disputa ser resolvida e o saldo remanescente ser liquidado. A liquidação residual abaixo de R$100 também foi implementada para contas encerradas.
