# Etapa 41 — Compensação de comissões já pagas

**Data:** 17/12/2026  
**Escopo:** implementação local de saldo de compensação no AllLogic Partners.  
**Estado:** núcleo implementado e testado; exceção de fraude e rito de contraditório permanecem pendentes de definição jurídica/operacional.

## 1. Regra implementada

Quando refund ou chargeback definitivo atinge comissão já paga:
- o ajuste negativo é registrado como compensation no ledger append-only;
- o saldo de compensação não recebe juros e não expira;
- não há cobrança externa nem débito automático de conta bancária;
- créditos futuros amortizam o saldo;
- o alocador usa o saldo incontroverso das comissões pendentes em ordem cronológica (FIFO), após abater reservas e payouts anteriores;
- a parcela reservada nunca absorve compensação, mas a parcela livre da mesma comissão pode absorver;
- se não houver crédito disponível, o saldo negativo permanece aberto para períodos futuros.

## 2. Modelo contábil

A compensação é registrada em dupla entrada:
1. Débito de compensation vinculado à comissão já paga, com referência ao evento de refund/chargeback.
2. Quando uma comissão futura absorve o ajuste, crédito no saldo de compensação do afiliado e débito compensation vinculado à comissão que está sendo amortizada.

A soma dos lançamentos permite reproduzir o saldo. O cálculo de compensação em aberto considera débitos de origem e liberações de compensação no nível do afiliado; alocações negativas em comissões futuras reduzem o saldo pagável da respectiva comissão, sem recriar a dívida.

## 3. Integrações

- Refund após payout: usa compensation em vez de refund_reversal na comissão liquidada.
- Chargeback DONE após payout: usa compensation em vez de chargeback_reversal na comissão liquidada.
- Novo crédito Asaas: aplica compensação pendente dentro da mesma transação do crédito.
- Comissão manual: aplica a mesma regra após o crédito manual.
- Comissão já pendente quando a dívida surge: a compensação é alocada imediatamente se não houver reserva.
- Liberação de reserva de disputa: reavalia e aplica compensação pendente à comissão liberada.
- Payout e painel: usam o saldo líquido por comissão; o painel apresenta saldo a compensar e identifica comissões pagas posteriormente ajustadas.

## 4. Arquivos alterados

- public/api/partners-finance.php
- public/api/partners-event-v2.php
- public/api/partners-payout.php
- public/api/affiliate.php
- scripts/register-manual-commission.php
- scripts/tests/partners-event-v2-test.php
- scripts/tests/partners-payout-test.php
- src/pages/painel-afiliado.astro
- docs/ALLLOGIC-PARTNERS-EXECUTION-STATUS.md
- docs/ALLLOGIC-PARTNERS-V1.1-BACKLOG-IMPLEMENTACAO.md
- docs/ALLLOGIC-PARTNERS-V1.1-ARQUITETURA-FINANCEIRA.md
- docs/ETAPA-41-COMPENSACAO-COMISSOES-PAGAS.md

## 5. Testes e validações

- Receptor financeiro v2: 24 cenários PASS.
- Funções financeiras: 11 cenários PASS.
- Payout/painel/compensação: 9 cenários PASS.
- Total de testes PHP focados: 44 PASS.
- PHP 7.4 CLI: lint aprovado nos seis arquivos PHP relevantes.
- Build Astro: 19 páginas geradas.
- Tracking de afiliados: 5/5 PASS.
- git diff --check aprovado.

Cobertura adicional:
- refund pós-payout cria saldo de compensação;
- chargeback DONE pós-payout cria saldo de compensação;
- crédito futuro amortiza a dívida;
- comissão pendente existente também pode absorver dívida;
- comissão reservada não absorve compensação;
- payout usa apenas saldo líquido após amortização;
- painel preserva o valor histórico realmente pago e mostra a compensação em aberto.

## 6. Limites e pendências

- A exceção de fraude mencionada no backlog exige critérios, prova, responsável, comunicação ao afiliado, prazo de resposta, decisão motivada e trilha de auditoria. Não foi automatizada sem um rito aprovado.
- O texto contratual sobre compensação ainda depende de revisão jurídica final.
- Sem alteração remota, webhook real, chamada ao Asaas, payout Pix, deploy, restart, commit ou push.
- PARTNERS_FINANCIAL_V2_ENABLED não está definido nos arquivos .env locais inspecionados; o Hub exige exatamente 'true', portanto permanece desativado localmente. O ambiente remoto não foi consultado.

## 7. Backups

Backups completos do estado anterior foram preservados em backups/etapa41-20261217, mantendo a mesma estrutura de diretórios e fora do webroot.
