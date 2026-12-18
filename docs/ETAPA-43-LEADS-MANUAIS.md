# Etapa 43 — Fluxo de leads manuais do AllLogic Partners

**Data:** 17/12/2026  
**Estado:** fluxo operacional implementado localmente e testado; ponte HMAC de atribuição com o Hub implementada localmente; ativação e homologação permanecem pendentes.  
**Publicação:** não realizada.

## 1. Objetivo

Implementar o registro autenticado de indicações antes da proposta comercial, gerar protocolo, aplicar o SLA de resposta, controlar proteção e expiração, resolver conflitos com Last-Click e manter auditoria sem expor dados internos do CRM ao afiliado.

A proposta comercial continua sendo responsabilidade exclusiva da AllLogic. O afiliado apenas indica e encaminha o interessado.

## 2. Fluxo do afiliado

No painel autenticado:
- formulário com empresa/nome comercial, CNPJ quando disponível ou site/domínio, contato profissional, e-mail, telefone e produto de interesse;
- declaração obrigatória de que existe base legítima para compartilhar os dados;
- protocolo ALP-AAAAMMDD-XXXXXXXX;
- prazo de análise calculado em dois dias úteis;
- lista das próprias indicações, status, prazo e mensagem genérica de retorno;
- nenhuma exposição de justificativa interna, código de recusa ou dados do CRM.

O endpoint exige sessão ativa e CSRF. Dados são normalizados e validados; CNPJ tem validação de dígitos verificadores. Índices únicos parciais impedem duplicidade ativa por e-mail, telefone ou CNPJ.

## 3. Revisão administrativa

A fila está no painel administrativo autenticado. A análise exige:
- confirmação explícita de consulta ao CRM do Hub;
- verificação de cliente existente, lead ativo e oportunidade documentada nos 90 dias anteriores;
- registro de conflito e motivo de recusa;
- justificativa operacional sem dados pessoais.

A API impede aceitar lead quando o operador declara conflito no CRM. O afiliado recebe apenas mensagem genérica de elegibilidade.

## 4. Last-Click e ponte de atribuição Hub

Quando um Last-Click anterior ao protocolo for verificado, o administrador registra o código e timestamp ISO 8601 com fuso. A API valida que:
- o clique ocorreu antes do protocolo;
- está dentro da janela de 60 dias;
- o código corresponde a afiliado existente.

Nesse cenário, a indicação manual não é aceita e o afiliado do Last-Click anterior é preservado em resolved_affiliate_id, com attribution_outcome=last_click_precedence.

A ponte HMAC Hub → Partners foi implementada localmente:
- o site gera timestamp de clique e prova HMAC vinculada ao código e ao instante;
- timestamp e prova são encaminhados nos links de checkout;
- o Hub valida a configuração e chama o endpoint PHP antes de definir o código de afiliado;
- a API compara o clique assinado com o timestamp de submissão do lead;
- clique válido anterior ao protocolo prevalece; clique posterior não substitui lead manual aceito;
- sem prova de clique válida, a referência existente é preservada de forma conservadora;
- sem URL de lookup configurada, o Hub mantém o fluxo de atribuição anterior.

**Limite de ativação:** a URL de lookup não está configurada no .env local e o segredo compartilhado não está presente no arquivo .env inspecionado nem em partners-config.php local. Portanto, a ponte não foi chamada em ambiente integrado. A revisão de CRM continua manual e a conversão ainda é registrada manualmente; callback automático e homologação ponta a ponta permanecem pendentes.

## 5. Proteção e ciclo de vida

- submitted: protocolo criado e aguardando análise.
- accepted: proteção por 60 dias corridos a partir da aceitação.
- rejected: não elegível, com motivo interno codificado e mensagem genérica ao afiliado.
- expired: proteção encerrada automaticamente quando o painel consulta a fila/lista.
- converted: conversão confirmada manualmente pelo administrador com referência Hub/Asaas.

Se proposta formal for enviada durante a proteção, o administrador registra sua validade. A proteção pode ser estendida até o vencimento da proposta, limitada a 30 dias adicionais (máximo de 90 dias desde a aceitação).

A expiração ocorre por rotina idempotente chamada na consulta da fila/lista; ainda não há cron dedicado. A conversão também é registrada manualmente; não existe callback automático do Hub nesta etapa.

## 6. Auditoria e privacidade

- affiliate_manual_lead_audit é append-only, com triggers que bloqueiam UPDATE/DELETE.
- Campos de identidade e submissão são imutáveis, exceto limpeza para anonimização.
- Transições de estado são protegidas por trigger.
- Duplicidades ativas são bloqueadas por índices únicos parciais.
- Dados pessoais de registros encerrados podem ser anonimizados pelo administrador; protocolo, vínculo de auditoria e trilha de ações permanecem.
- Notas administrativas rejeitam e-mails, telefones e sequências típicas de CPF/CNPJ; a interface orienta não inserir dados pessoais.
- O painel do afiliado não recebe review_note, dados do CRM ou motivo interno detalhado.

## 7. Prazo de dois dias úteis

O cálculo exclui sábados, domingos e feriados nacionais fixos e Sexta-feira Santa. Feriados estaduais e municipais não estão integrados e devem ser contemplados antes da ativação operacional em localidades com calendário específico.

## 8. Arquivos alterados

- public/api/partners-common.php — migration aditiva, índices, triggers e auditoria.
- public/api/partners-leads.php — regras de domínio, protocolo, SLA, revisão, Last-Click, proposta, conversão, expiração, anonimização e resolução de atribuição.
- public/api/affiliate-lead-attribution.php — endpoint HMAC Hub → Partners.
- public/api/track.php e public/api/.htaccess — prova assinada do clique e proteção do módulo interno.
- public/api/affiliate.php — submissão e consulta autenticadas do afiliado.
- public/api/admin.php — fila e operações administrativas autenticadas.
- src/pages/painel-afiliado.astro — formulário e lista de indicações.
- src/pages/painel-admin-afiliados.astro — fila, análise, proposta, conversão e anonimização.
- scripts/tests/partners-leads-test.php — testes de domínio.
- scripts/tests/partners-leads-migration-test.php — testes de migration e triggers.
- public/scripts/affiliate-tracking.js e scripts/partners-tracking-test.mjs — timestamp/prova de clique e propagação.
- Hub: src/lib/affiliate-referral.ts, checkout direto, upgrade, página de checkout, .env.example e teste affiliate-referral.test.ts.
- docs/ETAPA-43-LEADS-MANUAIS.md.

## 9. Validações

- 19 cenários de domínio de leads e atribuição HMAC: PASS.
- 5 verificações de migration, idempotência, imutabilidade e transição: PASS.
- Receptor financeiro v2: 27 PASS.
- Funções financeiras: 11 PASS.
- Payout/compensação/Pix: 10 PASS.
- Total de verificações PHP focadas: 72 PASS.
- Endpoint HMAC em servidor PHP isolado: método GET rejeitado (405), assinatura inválida rejeitada (401), assinatura válida aceita (200): 3/3 PASS; SQLite temporário e arquivos de teste removidos.
- Hub: 327 testes PASS, 7 SKIP; TypeScript e build Next.js aprovados.
- Tracking do site: 6/6 PASS.
- PHP 7.4 CLI: lint aprovado nos arquivos PHP alterados e scripts de teste.
- Build Astro: 19 páginas.
- git diff --check: aprovado nos dois repositórios.

## 10. Backups e limites operacionais

Backups fora do webroot: backups/etapa43-pre-leads-20261217 (pré-implementação local) e backups/etapa43-hub-bridge-recovery-20261217 (checkpoint dos arquivos integrados).

Nenhum banco real foi migrado; o teste de migration usa diretório SQLite temporário descartável. Nenhum CRM remoto foi consultado, nenhum e-mail foi enviado, nenhum evento Hub/Asaas foi processado, nenhuma comissão foi criada, nenhum Pix foi executado. O endpoint HMAC e o checkout integrado não foram exercitados contra o servidor remoto porque URL e segredo não estão configurados no ambiente local. Sem deploy, restart, commit ou push.

## 11. Pendências para concluir P11-07

1. Configurar URL e segredo HMAC nos ambientes isolados e homologar o endpoint real com assinatura válida/inválida.
2. Automatizar confirmação de conversão pelo webhook/outbox com referência de lead/protocolo.
3. Adicionar notificação transacional ao afiliado para protocolo e decisão.
4. Homologar com cópia isolada dos dois bancos, sem ativar produção.
5. Definir calendário de feriados estaduais/municipais aplicável e rotina programada de expiração.
6. Validar o cenário de upgrade quando a conta já possui affiliate_code legado sem timestamp de clique; nesse caso o Hub preserva a atribuição existente conservadoramente.

A proteção manual não deve ser anunciada como plenamente operacional nem ativada comercialmente até a conclusão das integrações e homologação.


## Complemento — callback automático de conversão (implementado localmente)

Criado public/api/affiliate-lead-conversion.php, autenticado por HMAC-SHA256 e tolerância de cinco minutos. O Hub agenda o callback somente quando a referência do checkout contém protocolo de lead manual aceito; o efeito é criado em PAYMENT_RECEIVED (pagamento liquidado), não na criação/confirmacão inicial. O endpoint valida a correspondência do código do afiliado com o protocolo e é idempotente para a mesma referência de pagamento. Altera apenas o ciclo de vida do lead; não cria comissão.

Configuração de homologação: ALLLOGIC_PARTNERS_LEAD_CONVERSION_URL=https://alllogiconline.com.br/api/affiliate-lead-conversion.php e o segredo HMAC compartilhado. Ainda depende da migration do Hub e de homologação integrada com bancos isolados. Nenhuma configuração real foi feita.


## Complemento — notificações transacionais de lead

As notificações ao afiliado agora são registradas em uma fila SQLite transacional, na mesma transação da submissão, decisão, expiração ou conversão. A fila guarda somente IDs, tipo de evento e estado; destinatário e protocolo são consultados no momento do envio. O worker primeiro expira proteções vencidas e depois envia mensagens de protocolo recebido, aprovação, recusa genérica, expiração e conversão, sem expor dados do prospect ou notas internas do CRM.

Script CLI: scripts/process-partner-lead-notifications.php. Deve ser agendado no cron do cPanel (por exemplo, a cada cinco minutos) após publicar o código. O envio usa mail() do ambiente; falhas são reintentadas com backoff exponencial, até cinco tentativas. Até configurar o cron e validar a entrega real, P11-07 continua parcial.


## Calendário regional — estado atual

O perfil legal recorrente da operação foi definido como São Paulo capital na Etapa 47. O código calcula 25/01, 09/07 e Corpus Christi móvel, além dos feriados nacionais/municipais já tratados (02/11, 20/11 e Sexta-feira Santa). Datas excepcionais adicionais podem ser configuradas em regional_holidays no arquivo privado. Ver docs/ETAPA-47-CALENDARIO-SAOPAULO-CAPITAL.md.
