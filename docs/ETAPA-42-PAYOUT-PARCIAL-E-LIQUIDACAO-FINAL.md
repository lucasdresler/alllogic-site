# Etapa 42 — Payout parcial e liquidação final residual

**Data:** 17/12/2026  
**Escopo:** payout parcial por comissão, múltiplas transferências por lote e liquidação residual após encerramento.  
**Estado:** implementado e testado localmente; não publicado.

## 1. Payout parcial — somente a parcela disputada fica bloqueada

- O payout considera o saldo líquido por comissão derivado do ledger.
- A reserva de chargeback já é abatida do saldo; a parte incontroversa permanece elegível.
- Uma comissão pode receber mais de uma transferência ao longo do mesmo período.
- A comissão permanece pending enquanto existir reserva ou saldo financeiro não liquidado; passa a paid quando não há reserva e o saldo líquido chega a zero.
- O chargeback DONE separa débito sobre a parte ainda não paga e compensação sobre a parte que já foi transferida.
- Refund após payout parcial também separa a parcela ainda não paga da parcela que precisa ser compensada.
- Refund durante disputa de chargeback aberta permanece fail-closed para conciliação manual.

## 2. Trilha de transferências

Criadas as tabelas append-only:
- affiliate_payout_transfers: uma linha por transferência Pix, com referência, valor, operador e data.
- affiliate_payout_items: distribuição de cada transferência por comissão.

affiliate_payouts continua sendo o lote mensal/resumo. O lote pode conter várias transferências, a referência passa a MULTIPLOS quando necessário, e a atividade do afiliado recupera a última transferência vinculada a cada comissão.

Lotes históricos são migrados para a trilha de transferências na inicialização, preservando valor e referência anteriores. Itens históricos são reconstruídos a partir das comissões já vinculadas ao lote e dos lançamentos payout existentes.

## 3. Liquidação final abaixo de R$ 100

Novos comandos:
- report-final AAAA-MM: lista saldos positivos incontroversos de contas encerradas, sem mínimo.
- final AAAA-MM CODIGO REFERENCIA_PIX: liquida o residual após encerramento administrativo; exige confirmação explícita LIQUIDAR-FINAL.

A ação final registra contabilmente uma transferência Pix manual já executada; não chama API bancária nem movimenta dinheiro.

A ação final:
- exige status closed, closed_at e justificativa close_reason registrada;
- paga apenas o saldo positivo não reservado;
- pode ser repetida depois que uma disputa for liberada;
- valida a chave Pix cadastrada (CPF, CNPJ, telefone, e-mail ou EVP);
- chave inválida bloqueia o fluxo CLI antes da confirmação e preserva o saldo no ledger;
- registra cada transferência e seus itens no lote/ledger.

O painel administrativo ganhou a ação Encerrar, com justificativa obrigatória registrada em close_reason e trilha administrativa; contas encerradas não podem ser reativadas pelo fluxo normal. O código da API/UI foi lintado e construído, mas não foi executada sessão administrativa autenticada no navegador.

## 4. Arquivos alterados

- public/api/partners-common.php
- public/api/partners-payout.php
- public/api/partners-finance.php
- public/api/partners-event-v2.php
- public/api/affiliate.php
- public/api/admin.php
- scripts/settle-commissions.php
- scripts/tests/partners-event-v2-test.php
- scripts/tests/partners-payout-test.php
- src/pages/painel-afiliado.astro
- src/pages/painel-admin-afiliados.astro
- docs/ALLLOGIC-PARTNERS-EXECUTION-STATUS.md
- docs/ALLLOGIC-PARTNERS-V1.1-BACKLOG-IMPLEMENTACAO.md
- docs/ALLLOGIC-PARTNERS-V1.1-ARQUITETURA-FINANCEIRA.md
- docs/ETAPA-42-PAYOUT-PARCIAL-E-LIQUIDACAO-FINAL.md

## 5. Validações

- Receptor financeiro v2: 27 cenários PASS.
- Funções financeiras: 11 cenários PASS.
- Payout/compensação/Pix: 10 cenários PASS.
- Total de testes PHP focados: 48 PASS.
- PHP 7.4 CLI: lint aprovado em oito arquivos PHP.
- Build Astro: 19 páginas.
- Tracking: 5/5 PASS.
- CLI integrado em SQLite temporário (simulação contábil, sem Pix real):
  - registro de payout manual: R$ 150,00 com R$ 50,00 reservados;
  - liberação da disputa;
  - registro final residual: R$ 50,00;
  - lote consolidado: R$ 200,00, duas transferências, dois itens e ledger payout -R$ 200,00.
- Teste de chave Pix inválida: fluxo CLI bloqueado antes da confirmação e saldo original preservado.
- git diff --check aprovado.

## 6. Limites

- Nenhum banco remoto, webhook real, Asaas, Pix real, deploy, restart, commit ou push foi executado.
- PARTNERS_FINANCIAL_V2_ENABLED não está definido nos arquivos .env locais inspecionados; o Hub exige exatamente 'true', portanto permanece desativado localmente. O ambiente remoto não foi consultado.
- Refund durante disputa aberta exige conciliação manual.
- Refund parcial em pacote misto sem rateio por item continua bloqueado.
- Carteira recorrente após saída (P11-01), leads manuais e demais políticas fora do escopo desta etapa permanecem no backlog.

## 7. Backups

Backups completos do estado anterior preservados em backups/etapa42-20261217, fora do webroot.
