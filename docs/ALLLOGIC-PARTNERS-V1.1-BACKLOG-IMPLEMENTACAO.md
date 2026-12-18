# AllLogic Partners — backlog de implementação da política 1.1

**Aprovação das políticas-base:** 17/12/2026  
**Escopo:** implementação local e homologação isolada.  
**Restrições:** sem publicação de produção, sem commit/push, sem alterações no Hub remoto, sem webhook Asaas e sem cobrança real.

## Estado técnico confirmado nesta rodada

- Build Astro: 19 páginas geradas com sucesso.
- Testes frontend de tracking: 5 cenários aprovados.
- PHP 7.4 CLI: lint aprovado em oito arquivos PHP.
- Testes financeiros locais: receptor v2 27 PASS; funções financeiras 11 PASS; payout/compensação/Pix 10 PASS (48 PASS).
- Build Astro: 19 páginas; tracking 5/5; git diff --check aprovado.
- Hub: suíte completa 323 PASS e 7 SKIP; TypeScript e build Next.js aprovados na Etapa 40.
- CLI SQLite integrado: payout parcial R$ 150,00 com R$ 50,00 reservados; após liberação, liquidação final R$ 50,00; lote R$ 200,00 em duas transferências.
- Chave Pix inválida bloqueia liquidação e preserva o saldo.
- Refund parcial em pacote misto e refund durante disputa ativa permanecem fail-closed para conciliação manual.
- Nenhum banco/container de produção, webhook Asaas, Pix real ou ambiente remoto foi alterado. Sem deploy, restart, commit ou push.

## Matriz de implementação aprovada

| ID | Política aprovada | Estado atual | Implementação necessária | Critério de aceite |
|---|---|---|---|---|
| P11-01 | Carteira recorrente após saída | Parcial: estado closed e encerramento administrativo existem; elegibilidade da carteira pós-saída ainda não | Separar estado de acesso, motivo de encerramento e elegibilidade da carteira; permitir eventos apenas para carteira válida | Cliente atribuído antes da saída continua gerando comissão após saída voluntária/encerramento imotivado; suspenso por fraude não recebe novos créditos |
| P11-02 | Estorno parcial proporcional | Parcial: refunds cumulativos e split pós-payout implementados; rateio por item misto pendente | Persistir valor original, total revertido, saldo reversível e eventos individuais de estorno | Dois estornos parciais somados não excedem o pagamento original; comissão revertida proporcionalmente e idempotente |
| P11-03 | Chargeback/disputa | Implementado localmente; integração remota desativada | Contrato normalizado de eventos do Hub: opened, debited/confirmed, won/released; estados contestado, revertido e liberado | Abertura reserva somente o valor afetado; débito definitivo reverte; vitória libera; repetição de evento não duplica ajuste |
| P11-04 | Razão financeiro | Parcial: ledger append-only, compensation, transferências e itens de payout; exceções e ajustes administrativos pendentes | Criar ledger imutável de créditos, reversões, reservas, liberações, compensações e pagamentos | Saldo reproduzível pela soma dos lançamentos; nenhuma alteração silenciosa; trilha por evento/pagamento/operador |
| P11-05 | Compensação de valores já pagos | Núcleo implementado localmente; exceção de fraude/contraditório pendente | Saldo negativo de compensação, sem juros e sem expiração; exceção de fraude com trilha e contraditório | Estorno após payout gera débito compensável; novos créditos amortizam o saldo; extrato explica cada lançamento |
| P11-06 | Saldo residual no encerramento | Implementado localmente: payout parcial e registro final abaixo de R$100 após encerramento, validação Pix e bloqueio apenas da parcela reservada; sem Pix real e sem E2E do painel administrativo | Operação de liquidação final abaixo de R$100, com bloqueio apenas da parcela disputada | Encerramento paga saldo positivo incontroverso abaixo de R$100; referência e lote auditáveis; chave inválida mantém saldo |
| P11-07 | Leads manuais | Parcial: fluxo PHP/UI, ponte HMAC, callback de conversão por Transactional Outbox e fila transacional de notificações implementados localmente; recuperação do worker respeita max_attempts mesmo após interrupção; cron, configuração e homologação real pendentes; calendário legal de São Paulo capital implementado (25/01, 09/07, Corpus Christi móvel, 02/11, 20/11 e Sexta-feira Santa) | Configurar e homologar endpoints HMAC, cron de notificações, conversão por webhook/outbox e calendário de feriados locais | Registro antes da proposta, resposta em 2 dias úteis, proteção 60 dias, extensão máxima 30 dias, CRM 90 dias e Last-Click anterior preservado; sem ativação comercial antes da integração |
| P11-08 | Plano anual parcelado | Hub pode enviar pagamento por pagamento; contrato não explicitado no site | Confirmar payload e granularidade de cada parcela; validar unicidade por paymentId | Cada parcela recebida gera comissão uma única vez; parcela futura/não recebida não gera crédito |
| P11-09 | Base de cálculo e itens mistos | Webhook usa amount total e taxa por categoria | Hub deve enviar valor elegível calculado com itens/descontos segregados ou snapshot auditável da base | Desconto reduz base; itens não elegíveis excluídos; pacote misto rateado; valores recebidos conciliam com gateway |
| P11-10 | Demonstrativo fiscal | Painel mostra comissão, não retenções | Campos de bruto, ajustes, retenções, líquido e documento de suporte; só após parecer contábil | Extrato por competência reproduz valor bruto, retenções reais e líquido transferido |
| P11-11 | Alterações e carteira legada | Aceite de versão existe no cadastro, sem versionamento de condições econômicas | Registrar versão/termos, snapshot de taxa e política na primeira conversão paga, comunicações e aceite | Alterações só afetam novos clientes; carteira anterior mantém condições; auditoria identifica versão aplicada |
| P11-12 | Dados cadastrais e privacidade | Endereço informado; canais públicos existentes; DPO identificado pelo responsável | Inserir endereço e identificar Wellington Lucas Lima Dresler como DPO; manter canais oficiais | Identificação legal e canal registrados; validação documental final integrada à revisão jurídica/cadastral |

## Contrato de eventos financeiros — decisão de engenharia

O webhook atual recebe eventId, eventType, paymentId, subscriptionId, affiliateCode, planId, category, amount, currency e paidAt. Esse contrato é insuficiente para distinguir de forma segura o valor original da cobrança, o valor parcial devolvido, múltiplos estornos, saldo já revertido e estado final de disputa.

Antes de ampliar o endpoint, o Hub deve fornecer um contrato versionado e explícito com:
- eventId único por evento;
- eventType normalizado e documentado;
- paymentId estável por cobrança;
- subscriptionId quando houver recorrência;
- affiliateCode e referência de atribuição original;
- originalAmount da cobrança;
- affectedAmount do estorno/chargeback daquele evento;
- cumulativeRefundedAmount ou mecanismo equivalente para conciliar múltiplos eventos sem somar duplicatas;
- disputeId/referência da contestação, quando aplicável;
- disputeStatus e valor efetivamente debitado/recuperado;
- timestamp de ocorrência e timestamp de processamento;
- moeda e categoria;
- versão do schema.

Não aceitar evento financeiro com valor parcial sem referência ao pagamento original e sem regra clara para múltiplos estornos. Não presumir que um evento de chargeback exista no Asaas com nome idêntico ao evento interno: o Hub deverá normalizar os estados do gateway e documentar a origem.

## Sequência segura de execução

1. Formalizar o contrato do webhook com o Hub, sem alterar integração remota.
2. Desenhar migration SQLite aditiva e idempotente para ledger, reservas, ajustes, lead manual e snapshots econômicos.
3. Implementar e testar primeiro as funções de domínio com banco descartável.
4. Implementar endpoint com idempotência por evento e por efeito financeiro.
5. Implementar consulta/extrato para afiliado e ferramentas CLI de conciliação e encerramento.
6. Implementar registro manual de leads e resolução de conflitos.
7. Atualizar o Hub local somente após inspecionar os contratos existentes e preservar as alterações locais preexistentes; não publicar nem reiniciar container.
8. Executar suíte de regressão PHP 7.4.33, testes de integração locais e build Astro.
9. Publicar somente em homologação isolada, com backup e validação de cada cenário. O bloqueio de chamada remota previamente sinalizado não será contornado.
10. Solicitar parecer contábil/jurídico e documento oficial do CNPJ. Até lá, manter a página pública e o cadastro de produção sem alterações.

## Dependências externas reais

- Contador: classificação e retenções para PF/PJ, documento fiscal e demonstrativos.
- Jurídico: revisão de recorrência pós-saída, saldo negativo, chargeback, responsabilidade, foro e alterações.
- Documento oficial: endereço cadastral completo.
- Privacidade: canal e eventual encarregado formal.
- Hub: contrato de eventos que exponha valores parciais e estados de disputa sem ambiguidade.

## Limites desta rodada

A aprovação da política autoriza o desenvolvimento local e testes em homologação dentro do escopo. Não autoriza publicar a versão 1.1 no domínio principal, alterar cobrança real, cadastrar webhook no Asaas, aplicar migration em PostgreSQL de produção, reiniciar/recriar containers de produção, nem realizar commit/push.

## Confirmação da documentação oficial Asaas (17/12/2026)

A documentação oficial consultada confirma eventos distintos para reembolso e chargeback:

- PAYMENT_PARTIALLY_REFUNDED: estorno parcial concluído.
- PAYMENT_REFUNDED: cobrança estornada.
- PAYMENT_REFUND_IN_PROGRESS: estorno em processamento; não tratar como reversão concluída.
- PAYMENT_REFUND_DENIED: estorno negado; não gerar reversão financeira.
- PAYMENT_CHARGEBACK_REQUESTED: chargeback recebido; dados adicionais ficam em payment.chargeback.
- PAYMENT_CHARGEBACK_DISPUTE: contestação em análise após envio de documentos.
- PAYMENT_AWAITING_CHARGEBACK_REVERSAL: disputa vencida pelo estabelecimento, aguardando repasse/reversão do adquirente.
- Após a reversão financeira, o Asaas pode enviar PAYMENT_CONFIRMED ou PAYMENT_RECEIVED conforme o estado da cobrança.
- Se a contestação for perdida ou não for apresentada, o fluxo termina em PAYMENT_REFUNDED.

A documentação também informa que uma compra parcelada pode gerar um evento PAYMENT_CHARGEBACK_REQUESTED por parcela afetada, embora o registro do chargeback seja único e relacionado pelo campo payment.chargeback.id; portanto, o processamento precisa ser idempotente por paymentId + chargebackId e não pode aplicar a mesma perda várias vezes.

O payload de pagamento contém objeto chargeback (status, reason e campos relacionados) e refunds, mas o webhook do Hub hoje não mapeia esses campos para o evento institucional Partners. O endpoint PHP atual também não interpreta esses eventos. O contrato deverá normalizar os estados e valores antes de transportar ao Partners.

Fontes oficiais:
- https://docs.asaas.com/docs/payment-events
- https://docs.asaas.com/docs/contestando-um-chargeback
- https://docs.asaas.com/docs/faq-chargeback
- https://docs.asaas.com/reference/refund-payment

**Implicação:** não é correto tratar PAYMENT_REFUND_IN_PROGRESS como estorno final, nem PAYMENT_CHARGEBACK_REQUESTED como perda definitiva. A reversão só deve ocorrer em estado final/valor efetivamente debitado; a disputa vencida deve permanecer reservada até o evento de confirmação/recebimento da reversão financeira.

### Detalhamento adicional da conciliação de reembolsos

A documentação oficial Asaas para refunds acrescenta um requisito decisivo:
- A cobrança pode conter array refunds com vários itens; cada item tem value e status.
- Somente refund com status DONE representa valor efetivamente devolvido.
- PENDING está em processamento e CANCELLED não deve compor o total devolvido.
- A integração deve somar todos os itens DONE, não apenas o primeiro, preservar histórico e nunca substituir o valor original da cobrança pelo valor reembolsado.
- O endpoint GET /v3/payments/{id}/refunds é indicado para consulta pontual, recuperação e conciliação; não para polling contínuo. Webhooks continuam sendo o mecanismo de notificação.

Consequência para a implementação: o evento PAYMENT_PARTIALLY_REFUNDED deve disparar reconciliação do conjunto de refunds DONE para aquele paymentId (ou transmitir snapshot cumulativo validado), em vez de confiar em payment.value como se fosse o valor devolvido. O processamento deve calcular a diferença entre o total DONE já conciliado e o total DONE anteriormente registrado, gerando somente o ajuste incremental idempotente. Se a consulta de conciliação falhar, manter o valor em análise e não fazer reversão presumida.

Fonte oficial adicional: https://docs.asaas.com/docs/refunds e https://docs.asaas.com/reference/retrieve-refunds-of-a-single-payment.


## Decisão operacional confirmada — escopo de atuação do afiliado (17/12/2026)

A Direção confirmou que o afiliado **não participará de negociações comerciais**. Sua atuação será limitada à divulgação de materiais/informações oficiais e ao encaminhamento do interessado aos canais da AllLogic. A AllLogic realizará exclusivamente qualificação comercial, diagnóstico, definição de preço/escopo/prazo, propostas, negociação, recebimento/aceitação de pedidos, contratação, cobrança e pós-venda.

Impactos obrigatórios:
- A minuta 1.1 foi ajustada para definir expressamente o limite de atuação e proibir negociação, cotação, personalização de condições, elaboração/transmissão/aceite de propostas ou pedidos e recebimento de valores/documentos contratuais pelo afiliado.
- A seção de lead manual foi ajustada para deixar claro que a proposta é emitida pela AllLogic, nunca pelo afiliado. O fluxo manual continua sem implementação e sem eficácia até homologação.
- O guia público local foi reorientado de “venda/abordagem” para apresentação e indicação, com encaminhamento dos interessados à AllLogic. Alterações são apenas locais; não houve publicação.
- Os scripts ainda precisam de revisão de comprovação de alegações quantitativas e de validação de todos os links/destinos e claims antes de qualquer publicação.
- A natureza jurídica como indicação simples é uma hipótese sustentada pelo escopo aprovado, mas depende de confirmação da prática real e revisão por advogado; a simples redação não neutraliza condutas divergentes.

Critério operacional: afiliados não devem acessar CRM comercial, editar oportunidades, registrar preços/propostas, negociar com leads em nome da empresa ou receber pedidos/valores. A AllLogic deve manter trilha de que o lead foi encaminhado e de que toda a condução comercial foi realizada por sua equipe.

## Fundação estrutural financeira implementada localmente — 17/12/2026

Foi adicionada uma migration idempotente embutida em `ap_bootstrap()` (SQLite): colunas de elegibilidade da carteira e encerramento em `affiliates`; snapshots e acumuladores em `affiliate_commissions`; tabelas `affiliate_financial_ledger`, `affiliate_payment_snapshots`, `affiliate_manual_leads` e `affiliate_disputes`. O ledger tem unicidade por origem e triggers append-only que bloqueiam UPDATE/DELETE.

Criado `public/api/partners-finance.php` com funções puras para delta de reembolso cumulativo DONE, comissão proporcional, reserva/liberação de chargeback e append idempotente ao ledger. Criado `scripts/tests/partners-finance-test.php`.

**Importante:** a fundação é somente estrutural e os cálculos foram testados isoladamente. O webhook atual não usa essas tabelas, o endpoint continua rejeitando estorno parcial e o Hub não foi modificado. Não habilitar eventos parciais/chargeback até o contrato v2, a escrita transacional e os testes de integração estarem concluídos.


## Atualização de engenharia — normalizador financeiro Hub v2 (17/12/2026)

**Concluído localmente:**
- Normalizador puro Asaas em `agillex-hub/src/lib/asaas-financial-normalizer.ts`.
- Soma cumulativa de todos os refunds DONE; PENDING/CANCELLED ignorados; ausência de refunds diferenciada de lista vazia.
- Conversão monetária para centavos e validações fail-closed.
- Estados distintos de chargeback: aberto, débito pendente, vitória aguardando reversão, liberado e debitado.
- Hub só gera comissão em PAYMENT_RECEIVED; PAYMENT_CONFIRMED não gera comissão porque o saldo ainda não está disponível.
- Testes focados: 70/70; TypeScript; build Next.js; diff check aprovados.

**Pendências técnicas atualizadas:**
1. Snapshot econômico imutável por cobrança/parcela. A tabela atual `affiliate_payment_refs` não contém valor elegível, taxa efetiva, itens, descontos, rateio nem versão do cálculo.
2. Snapshot de condições da assinatura na conversão inicial, separado do snapshot financeiro de cada parcela recebida.
3. Rateio explícito de pacotes mistos e exclusão de itens não comissionáveis.
4. Resolver a atribuição original pelo snapshot persistido; remover dependência de fallback mutável para cookie/estado atual.
5. Reconciliar todos os refunds DONE, com total cumulativo e delta idempotente; não usar `payment.value` como valor reembolsado.
6. Chargeback idempotente por paymentId + chargebackId e parcela; abertura reserva, DISPUTE_LOST não é débito final, DONE confirma débito, vitória só libera após recuperação financeira.
7. Persistir fatos normalizados no Transactional Outbox e integrar o receptor PHP ao ledger numa única operação idempotente.
8. Manter o webhook financeiro v2 desativado até a homologação integrada.

**Fontes oficiais Asaas:** https://docs.asaas.com/docs/payment-events ; https://docs.asaas.com/docs/refunds ; https://docs.asaas.com/docs/contestando-um-chargeback ; https://docs.asaas.com/docs/faq-chargeback.

**Segurança:** nenhum webhook real, migration remota, produção, restart, commit, push ou deploy foi executado.


## Atualização técnica — Etapa 34: snapshots econômicos no checkout

**Concluído localmente:** migration aditiva para snapshot imutável; helper de cálculo/hash; checkout principal e upgrade agora passam o valor server-side para o registro da referência; cobertura de testes para taxa, centavos, hash e validação de elegibilidade.

**Schema v1:** `original_amount`, `eligible_amount`, `commission_rate_bps`, `currency`, `pricing_snapshot`, `snapshot_version`, `snapshot_hash`, `snapshot_captured_at`. Referências antigas ficam sem snapshot e são classificadas como legado. Trigger impede alteração/exclusão do registro.

**Taxas aplicadas no helper:** SaaS 20%; hospedagem 20%; website 20%; custom 10%. Para checkout Hub, valores elegíveis são o total cobrado no checkout, sem rateio de itens, pois os planos atuais não expõem composição monetária por item.

**Pendências para próxima fase:**
1. Criar snapshot por cobrança/parcela efetivamente recebida, vinculado à referência imutável da assinatura.
2. Webhook deve resolver somente referência com snapshot válido para o fluxo financeiro v2; externalReference textual sem snapshot não é prova econômica suficiente.
3. Implementar tabela/estrutura de itens de preço para pacotes mistos, descontos e itens não elegíveis.
4. Acrescentar reconciliação para falha de gravação da referência após criação do objeto Asaas.
5. Aplicar migration em homologação isolada, validar constraints/triggers e executar teste de insert/update/delete com transação descartável antes de produção.
6. Não conectar webhook/outbox ao receptor PHP antes da conciliação por cobrança/parcela.

**Validações:** 72/72 testes focados; TypeScript; build Next.js; diff check aprovados. Não havia cliente PostgreSQL local; migration não foi aplicada em nenhum banco.


## Etapa 35 — Snapshots por cobrança (17/12/2026)
- Criado helper puro `affiliate-installment-snapshot.ts` para derivar snapshot por pagamento a partir da referência econômica imutável.
- Regra fail-closed: comissão automática somente quando pagamento em BRL coincide exatamente com o valor original contratado; anual parcelado, desconto, reajuste e pacotes mistos ficam bloqueados até rateio explícito/versionado.
- Criada migration aditiva `20261217_alllogic_partners_installment_snapshots.sql` para persistência imutável por `asaas_payment_id`, com hash do snapshot de origem e do snapshot da cobrança.
- Testes focados: 69/69; TypeScript e `git diff --check` aprovados.
- Não conectado ao webhook/outbox; migration não aplicada; contrato PHP/ledger inalterados; Partners v2 continua desativado.
- Documento técnico: `agillex-hub/docs/ETAPA-35-SNAPSHOTS-POR-COBRANCA-PARTNERS.md`.


## Etapa 36 — integração transacional do snapshot no webhook (17/12/2026)
- Resolver financeiro passou a exigir referência persistida com snapshot v1, versão e hash; fallback textual/legado sem snapshot não gera comissão.
- PAYMENT_RECEIVED deriva snapshot por paymentId e grava em affiliate_payment_installment_snapshots dentro da mesma transação que persiste evento e outbox.
- Reentrega do mesmo pagamento reutiliza snapshot se hash for idêntico; conflito de hash aborta a transação.
- Base do payload preparado é eligibleAmount do snapshot, nunca payment.value isolado.
- Receptor PHP ainda é legado. PARTNERS_FINANCIAL_V2_ENABLED permanece false; portanto nenhuma comissão v2 é enfileirada/enviada até o receptor validar contrato v2 e gravar ledger atomicamente.
- Testes focados 69/69; TypeScript e diff check aprovados.
- Migration não aplicada; sem webhook real, chamada ao receptor, deploy, commit, push ou produção.
- Documento: agillex-hub/docs/ETAPA-36-WEBHOOK-SNAPSHOT-TRANSACIONAL-PARTNERS.md.


## Etapa 37 — receptor financeiro v2 e ledger (17/12/2026)
- Criado public/api/partners-event-v2.php, separado do receptor legado, para aceitar exclusivamente PAYMENT_RECEIVED com schemaVersion 2.
- Valida identidade do afiliado, categoria, ciclo, moeda, hashes, valores original/elegível, taxa permitida por categoria e timestamp.
- Em uma transação SQLite, registra recibo, comissão, snapshot e commission_credit no ledger append-only.
- Idempotência por eventId e por paymentId/efeito; reenvio com mesmo paymentId não duplica crédito; conflito econômico para o mesmo paymentId falha e exige conciliação.
- Receptor legado preservado para eventos anteriores; novo ramo v2 é selecionado apenas por schemaVersion=2.
- Teste isolado PHP 7.4.33 com SQLite em memória: 6 cenários PASS; lint do endpoint e do novo receptor PASS.
- Hub mantém PARTNERS_FINANCIAL_V2_ENABLED=false. Nenhum envio v2 é ativado até terminar testes ponta a ponta e a conciliação de refunds/chargebacks; migration não aplicada, sem homologação remota, webhook real, produção, deploy, commit ou push.
- Arquivos: public/api/partners-event-v2.php; scripts/tests/partners-event-v2-test.php.

## Etapa 38 — reembolsos cumulativos DONE (17/12/2026)

Implementado localmente no receptor PHP v2: recebimento de total cumulativo DONE, validação contra snapshot/comissão existente, comparação com o acumulado previamente conciliado, reversão incremental idempotente no ledger e fechamento integral da comissão. Eventos sem evidência, regressões e conflitos falham fechado. PENDING/CANCELLED são excluídos pelo normalizador Hub; ausência de refunds[] não equivale a zero.

**Limite deliberado:** reembolso parcial de pacote misto sem rateio explícito por item é rejeitado; não se presume proporcionalidade. O Hub ainda não enfileira esses eventos e a flag v2 permanece desligada. Próximo passo técnico: integrar normalizador ao webhook/outbox e validar o contrato ponta a ponta em homologação isolada, sem ativação comercial.

## Complemento Etapa 38 — Hub/Outbox e recuperação

Webhook Asaas integrado localmente ao normalizador e ao builder de refund. O efeito é persistido no outbox na mesma transação do evento e enviado pelo worker existente com HMAC. Chave idempotente usa paymentId + acumulado DONE em centavos. Eventos recebidos enquanto a flag estava desligada permanecem recuperáveis pela rotina explícita `scripts/reconcile-partners-refunds.ts`, que seleciona o maior acumulado por cobrança e enfileira sem duplicar. Flag segue desligada; não executar recovery nem ativar antes de homologação integrada e revisão dos snapshots.

## Etapa 39 — chargebacks

Fluxo v2 local implementado no Hub/Outbox/receptor PHP. REQUESTED/IN_DISPUTE reserva proporcional; DISPUTE_LOST não reverte; DONE converte reserva em débito; REVERSED mantém reserva no evento intermediário e só libera com confirmação de recuperação. Reserva individual por disputa e agregado por comissão. Testes PHP isolados aprovados. Feature flag permanece desligada; não homologado remotamente.

## Etapa 41 — compensação de comissões já pagas (17/12/2026)

- Refund ou chargeback definitivo posterior ao payout gera lançamento compensation negativo no ledger append-only.
- Saldo sem juros e sem expiração; não há cobrança externa nem débito bancário automático.
- Créditos futuros e comissões pendentes sem reserva amortizam o saldo em FIFO; reservas de disputa bloqueiam a alocação até a liberação.
- A baixa é registrada em dupla entrada: crédito de compensação no nível do afiliado e débito na comissão que absorve o ajuste.
- Crédito Asaas, comissão manual e liberação de reserva acionam o alocador na mesma transação.
- Painel mostra saldo a compensar e preserva o histórico do valor efetivamente pago.
- Exceção de fraude e rito de contraditório ainda dependem de definição jurídica/operacional; não automatizar exceções antes da aprovação formal.
- Testes PHP: 23 receptor v2 + 11 financeiros + 9 payout/compensação, todos PASS.
- Relatório: docs/ETAPA-41-COMPENSACAO-COMISSOES-PAGAS.md.

### Complemento operacional — worker de notificações (Etapa 51)

A concorrência entre workers é protegida por claim condicional atômico por registro; não se adicionou lock global. A semântica de e-mail continua at-least-once, com risco residual de reenvio se um processo ficar bloqueado por mais de 15 minutos. Cron a cada cinco minutos, PHP CLI, permissões e entrega real permanecem dependências de homologação no cPanel. Relatório: `docs/ETAPA-51-AUDITORIA-OPERACIONAL-WORKER-NOTIFICACOES.md`.

### Complemento — recibos de eventos de conversão (Etapa 52)

O callback de leads agora persiste cada eventId Asaas em tabela SQLite append-only, na mesma transação da conversão. Replay do mesmo evento é idempotente; novo evento do mesmo pagamento gera recibo sem reconversão; colisão entre leads/referências é rejeitada. Validado localmente em PHP 7.4/8.4 e HTTP isolado. A alteração ainda não foi publicada nem aplicada a SQLite remoto. Relatório: docs/ETAPA-52-RECIBOS-DE-EVENTOS-CONVERSAO-LEADS.md.

Validação final da Etapa 52: 85/85 verificações nas cinco suítes PHP 7.4 e 8.4; lint 25/25 arquivos nas duas versões; HTTP isolado 5/5 em PHP 7.4 e 4/4 em PHP 8.4.

### Complemento — limites de entrada HMAC (Etapa 53)

Os três endpoints HMAC passaram a exigir application/json e impor limite de corpo: 16 KiB para lookup/conversão de leads e 64 KiB para eventos financeiros. Excesso retorna HTTP 413; mídia incompatível retorna 415. Validado em PHP 7.4/8.4 e HTTP isolado. Relatório: docs/ETAPA-53-LIMITES-DE-ENTRADA-ENDPOINTS-HMAC.md.

### Auditoria de minimização de dados — Etapa 54

A chave Pix é exigida e persistida antes da aprovação, embora o painel pós-aprovação já permita cadastrá-la e o payout bloqueie chave ausente/inválida. A alteração de chave não exige senha atual nem gera aviso por e-mail. Recomendação: postergar a coleta para depois da aprovação, exigir reautenticação e notificar alteração; eventual prazo de segurança depende de decisão operacional. Sem alteração funcional nesta etapa. Relatório: docs/ETAPA-54-AUDITORIA-MINIMIZACAO-DADOS-PIX.md.


### Complemento — minimização de dados Pix e aviso de segurança (Etapa 55)

A chave Pix foi retirada do formulário inicial e passa a ser solicitada após aprovação no painel. Alterações exigem senha atual. Foi criada outbox transacional de aviso ao e-mail cadastrado, com chave mascarada, retry até cinco tentativas e worker CLI. Política de Privacidade e FAQ foram atualizados. Cron e homologação de e-mail ainda pendentes. Relatório: docs/ETAPA-55-MINIMIZACAO-PIX-E-AVISO-SEGURANCA.md.
