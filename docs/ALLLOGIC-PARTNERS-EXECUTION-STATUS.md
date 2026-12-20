# AllLogic Partners — estado técnico e execução

**Atualizado:** 17/12/2026  
**Escopo desta rodada:** publicação controlada exclusivamente na homologação isolada do subdomínio Partners; nenhum deploy de produção, migration em produção, commit ou push foi executado.

## 1. Situação atual

O programa ainda não está pronto para receber afiliados reais nem para pagar comissões em produção. O desenvolvimento local foi ampliado e validado, mas a API nova, o painel, o banco SQLite e a integração financeira ainda não foram publicados no cPanel/Hub.

A página pública atualmente publicada ainda usa a API legada /api/affiliates.php. O endpoint novo /api/affiliate.php retorna 404 em produção. A troca precisa ser coordenada com a publicação do formulário novo.

## 2. Implementado localmente

### Cadastro, autenticação e painéis
- Cadastro novo com status pending_approval; sem ativação automática.
- Aceite de termos, senha com hash, CSRF e sessões seguras.
- Login com limitação de tentativas.
- Painel do afiliado com link, cliques, conversões e comissões.
- Atualização autenticada de telefone e chave Pix.
- Alteração de senha com verificação da senha atual, sessão autenticada e CSRF.
- Painel administrativo com autenticação por hash privado, sessão separada, CSRF, limitação de tentativas e trilha de auditoria.
- Aprovação, rejeição, suspensão e reativação com justificativa.
- Cadastros legados permanecem legacy_pending até receberem senha inicial por CLI; aprovação web/CLI direta sem senha foi bloqueada.

### Rastreamento e atribuição
- Cookie de atribuição de 60 dias e regra Last-Click.
- Registro do clique no endpoint track.php.
- Script global affiliate-tracking.js para propagar o código ref aos hosts hub.agillex.com.br e hub.alllogiconline.com.br.
- Integração local do checkout do Agillex Hub para recuperar o código e associar pagamentos/assinaturas.
- Mapeamento por paymentId e subscriptionId para suportar cobranças recorrentes.
- O CRM permanece parte do Agillex Atende, não uma categoria/produto adicional.

### Comissões e pagamentos
- SaaS Agillex: 20%.
- Hospedagem: 20%.
- Sites/Landing Pages: 20% pontual.
- Sistemas sob medida/automações: 10% pontual.
- Comissão automática após pagamento confirmado/recebido pelo Asaas.
- Idempotência por eventId e paymentId.
- Reversão integral para PAYMENT_REFUNDED.
- Registro manual CLI/SSH para website e custom, limitado a valores efetivamente recebidos e conciliados. Exige operador, referência única, justificativa e confirmação literal PAGO.
- Razão financeiro/auditoria para os lançamentos manuais.
- Fechamento e baixa Pix via CLI, com referência do repasse e vínculo das comissões ao lote.

### Documentação
- docs/ALLLOGIC-PARTNERS-EXECUTION-STATUS.md
- docs/ALLLOGIC-PARTNERS-DEPLOY-RUNBOOK.md
- docs/alllogic-partners-panel.md

## 3. Validações executadas

| Validação | Resultado |
|---|---|
| Build Astro | 19 páginas geradas |
| Astro Check | 0 erros, 0 warnings, 11 hints |
| Suíte completa Agillex Hub | 284 aprovados, 7 ignorados; 34 arquivos aprovados e 2 ignorados |
| Testes focados de atribuição/webhook/outbox | 48 aprovados |
| Smoke test PHP em servidor local + SQLite descartável | Aprovado |
| Teste do painel administrativo | Aprovado |
| PHP lint no runtime cPanel PHP 7.4.33 | Todos os arquivos PHP aprovados |
| Tracking frontend | 5 cenários aprovados |
| Migration PostgreSQL | Executada duas vezes em PostgreSQL 17 descartável; idempotência aprovada |
| Registro manual website/custom | 20% e 10% conferidos; cancelamento e duplicidade rejeitados |
| Fechamento Pix | Lote e baixa testados em SQLite descartável |
| Resolução de caminho dos CLIs privados | Testada em estrutura aninhada fora de public_html |
| git diff --check | Aprovado |

Os sete testes ignorados do Hub incluem dois testes de integração que dependem de HOMOLOGACAO_DATABASE_URL, não configurada. A suíte também registrou uma tentativa de conexão PostgreSQL local recusada em teste de middleware, mas terminou com sucesso. Isso não substitui homologação integrada real.

O fluxo de alteração de senha do painel está implementado e compilado; ainda falta um teste de rota dedicado. Recuperação self-service por e-mail não foi implementada porque não existe serviço de e-mail transacional homologado para esse fluxo.

## 4. Consultas remotas somente leitura

### cPanel
- SSH: alias alllogiconline.
- Raiz: /home2/alllogiconline.
- Document root: /home2/alllogiconline/public_html.
- PHP web/CLI: 7.4.33.
- Extensões necessárias disponíveis: PDO SQLite, SQLite3, cURL, OpenSSL, JSON e mbstring.
- API nova, painel novo, partners-config.php privado e cron de comissões ainda ausentes.
- A API legada /api/affiliates.php responde HTTP 405 em GET, indicando endpoint ativo para POST.
- O arquivo legado /api/data/affiliates.json responde HTTP 403.
- Foi identificado um cadastro legado; apenas contagem e nomes de campos foram inspecionados, sem leitura de dados pessoais.
- A seleção MultiPHP ainda precisa ser confirmada se o domínio for migrado do PHP 7.4.

### Agillex Hub
- Container matriz-saas em execução.
- Variáveis ALLLOGIC_PARTNERS_WEBHOOK_URL e ALLLOGIC_PARTNERS_WEBHOOK_SECRET ausentes do ambiente do container.
- Migration 20261216_alllogic_partners_attribution.sql ainda não aplicada no PostgreSQL de produção.
- O container monta /app/.env.production, mas o arquivo tem modo 600 e não é legível pelo UID 1001 da aplicação.
- O docker-compose.yml local já contém alterações de segurança anteriores; qualquer alteração deve preservar todo esse conteúdo.
- O deploy oficial executa git add -A, commit e push; não deve ser usado para esta publicação isolada.

### Asaas
- Chave Sandbox autenticada por consulta somente leitura GET /myAccount (HTTP 200).
- Existe um webhook Sandbox desativado que aponta para outro projeto; não foi alterado.
- O webhook próprio do Hub/Partners ainda não foi cadastrado.

## 5. Pendências técnicas que exigem homologação ou configuração

1. Publicar as APIs PHP e os painéis no cPanel.
2. Criar partners-config.php fora de public_html, com segredo compartilhado e hash administrativo.
3. Inicializar SQLite, migrar o cadastro legado para legacy_pending e conferir permissões/backup.
4. Configurar as ferramentas CLI em diretório privado.
5. Corrigir a leitura das variáveis no container do Hub.
6. Aplicar a migration no PostgreSQL correto após backup.
7. Configurar webhook exclusivo do Hub no Asaas Sandbox.
8. Homologar primeira cobrança, renovação, trial de 14 dias, upgrade, hospedagem, retries e duplicidade.
9. Homologar o fluxo de fechamento e baixa Pix.
10. Executar corte coordenado do formulário novo e API nova, preservando a API legada até confirmar a migração.

## 6. Políticas financeiras ainda não definidas

O documento oficial do programa não define:
- cálculo e reversão proporcional em estorno parcial;
- momento de reversão em chargeback (pedido, disputa ou decisão final);
- compensação de comissão já paga e saldo negativo futuro;
- efeito de upgrade/downgrade sobre comissão;
- tratamento de cancelamento no trial após indicação e antes do primeiro pagamento.

O código rejeita PAYMENT_PARTIALLY_REFUNDED (HTTP 422) e não habilita eventos de chargeback para o fluxo de comissão. Não ativar esses eventos até formalizar a política, implementar o razão de ajustes e testar a conciliação. A documentação Asaas exige somar apenas estornos com status DONE e considerar múltiplos estornos por cobrança.

## 7. Segurança fora do escopo imediato

Foi identificado um segredo hardcoded no endpoint legado de diagnóstico do site. O valor não foi reproduzido nem utilizado. Recomenda-se rotacionar a credencial e movê-la para configuração privada em uma tarefa própria.

## 8. Estado da publicação

A API PHP foi publicada somente no subdomínio isolado de homologação, com backup prévio. Nenhum deploy no domínio principal, commit, push, restart/recriação de container, alteração de webhook Asaas ou alteração de banco de produção foi executado.

O runbook docs/ALLLOGIC-PARTNERS-DEPLOY-RUNBOOK.md contém o procedimento de publicação isolada, backup, rollback, migração legada, operação CLI e critérios de aceite.


## 9. Atualização operacional — homologação isolada (17/12/2026)

### Concluído
- DNS e certificado público Let's Encrypt validados com `curl` em verificação estrita (`ssl_verify_result=0`).
- API PHP publicada no document root isolado do subdomínio, com backup prévio.
- Configuração privada criada fora do webroot, permissões 0600; segredo HMAC de 256 bits configurado no `.env.homologacao` local (600, ignorado pelo Git) e validado contra o segredo remoto por hash.
- Diretório `api/data` protegido (0700 + `.htaccess`); `partners-common.php` inacessível por HTTP (403).
- PHP 7.4.33 lint aprovado para todos os cinco arquivos PHP publicados; extensões requeridas presentes.
- Endpoint `affiliate-event.php`: GET=405; HMAC inválido=401; TLS válido.
- Permissões do diretório API corrigidas para permitir leitura pelo servidor web; sem alterar o restante do subdomínio.
- Build Astro: 19 páginas; Hub: 285 testes aprovados, 7 ignorados; 34 arquivos de teste aprovados, 2 ignorados; `tsc --noEmit` aprovado; build Next.js concluído.
- `git diff --check` aprovado nos dois repositórios.

### Estado e bloqueios restantes
- O banco SQLite de homologação ainda não foi inicializado; não foi copiado cadastro pessoal legado. O teste sintético completo (pagamento HMAC, duplicidade e estorno integral) ainda depende da execução da chamada remota que o ambiente de segurança colocou em revisão.
- A senha/hash administrativo ainda não foi definido; o painel admin está publicado, mas a autenticação administrativa aguarda a definição de senha. A rota de login requer CSRF; o teste POST sem token retornou HTTP 419, conforme esperado.
- Ainda falta publicar as páginas estáticas de afiliados/painéis no subdomínio e executar o fluxo completo de cadastro/login/CSRF.
- As páginas estáticas `/afiliados/`, `/painel-afiliado/`, `/painel-admin-afiliados/` e `/termos-de-afiliados/`, mais assets Astro, logo, favicon e script de tracking, foram publicadas na homologação; as quatro rotas retornam HTTP 200 e não há referências locais ausentes. O Hub remoto não recebeu as variáveis; somente `.env.homologacao` local foi preparado. Nenhum container foi reiniciado/recriado.
- Nenhum webhook Asaas foi criado ou alterado; nenhuma cobrança foi criada.
- Migration PostgreSQL não foi aplicada; banco de produção permanece intocado.
- O `error_log` do PHP fica protegido por HTTP 403 via `.htaccess`. Um aviso de inicialização PHP sobre `imap.so` ausente aparece no log do cPanel; não está relacionado aos arquivos Partners e não impediu a execução dos endpoints.
- Nenhum commit, push ou deploy de produção executado.


## 10. Deliberação e avanço da versão 1.1 — 17/12/2026

### Deliberação da Direção
- Pacote de políticas do documento ALLLOGIC-PARTNERS-DECISOES-PENDENTES-PROPOSTA.md aprovado como base para a versão 1.1.
- A aprovação não autoriza publicação, aceite de afiliados, resposta ao interessado nem alteração da produção.

### Artefatos locais criados/atualizados
- docs/ALLLOGIC-PARTNERS-TERMOS-V1.1-MINUTA-INTEGRAL.md — minuta integral de 331 linhas, com regras aprovadas e bloqueios documentais/contábil/jurídico destacados.
- docs/ALLLOGIC-PARTNERS-V1.1-BACKLOG-IMPLEMENTACAO.md — matriz P11-01 a P11-12, critérios de aceite e contrato técnico requerido para eventos financeiros.
- docs/ALLLOGIC-PARTNERS-DECISOES-PENDENTES-PROPOSTA.md — status atualizado para políticas-base aprovadas.

### Verificações executadas nesta rodada
- npm run build: aprovado, 19 páginas Astro geradas.
- node scripts/partners-tracking-test.mjs: 5 cenários aprovados.
- PHP 7.4.33: lint aprovado nos 13 arquivos PHP de API/scripts examinados.
- Smoke test da API em container efêmero PHP 7.4.33 e SQLite descartável: 17 verificações aprovadas.
- git diff --check: aprovado.
- O container de teste foi removido ao final; os dados temporários foram apagados.

### Pendências técnicas ainda abertas
- Webhook ainda bloqueia eventos para afiliado cujo status não seja active; a recorrência pós-saída não está implementada.
- Estorno parcial, chargeback/disputa, ledger de ajustes, compensação de comissões já pagas, liquidação final abaixo de R$100 e lead manual ainda não estão implementados.
- Webhook atual não recebe campos suficientes para conciliar estornos parciais múltiplos e estados de disputa. O contrato de evento precisa ser versionado com o Hub antes da implementação final.
- A base atual do webhook é o amount total enviado pelo Hub; ainda não existe snapshot detalhado para ratear pacotes mistos e itens não elegíveis.
- A minuta integral mantém bloqueio de publicação até parecer contábil, revisão jurídica e conclusão da harmonização técnica/documental. O endereço foi informado e inserido; Wellington Lucas Lima Dresler foi identificado como DPO.

Nenhuma alteração foi publicada no domínio principal; nenhum commit/push, webhook Asaas, cobrança real, migration PostgreSQL de produção ou restart de container de produção foi executado.

### Verificação complementar do Hub e documentação Asaas
- Testes focados do Hub: src/lib/__tests__/asaas-webhook.test.ts e src/lib/__tests__/asaas-outbox-worker.test.ts — 40/40 aprovados.
- A leitura do código confirmou que o Hub hoje só encaminha PAYMENT_REFUNDED com payment.value integral; não encaminha PAYMENT_PARTIALLY_REFUNDED nem os estados de chargeback ao Partners.
- A documentação oficial Asaas consultada confirma PAYMENT_PARTIALLY_REFUNDED, PAYMENT_REFUND_IN_PROGRESS, PAYMENT_REFUND_DENIED, PAYMENT_CHARGEBACK_REQUESTED, PAYMENT_CHARGEBACK_DISPUTE e PAYMENT_AWAITING_CHARGEBACK_REVERSAL. O fluxo distingue abertura de chargeback, disputa e desfecho financeiro; portanto, o evento de abertura não deve ser tratado como perda definitiva.
- A FAQ oficial informa que chargeback em parcelamento pode gerar um evento por parcela afetada, relacionado pelo chargeback.id; a idempotência precisa considerar a cobrança/parcela e o chargeback.
- Os achados e implicações foram adicionados a docs/ALLLOGIC-PARTNERS-V1.1-BACKLOG-IMPLEMENTACAO.md.


## 11. Informações institucionais recebidas e termos públicos lidos — 17/12/2026
- Endereço da responsável informado e inserido na minuta: Rua Feitiço da Vila, 425, Bloco 6B, Apartamento 01, Chácara Santa Maria, São Paulo/SP, CEP 05879-000.
- Lidos os Termos de Uso e Contrato de Prestação de Serviços: https://alllogiconline.com.br/termos-de-uso/ (última atualização exibida: 22/10/2026).
- Lida a Política de Privacidade: https://alllogiconline.com.br/politica-de-privacidade/ (última atualização exibida: 22/10/2026).
- A Política de Privacidade declara a existência de Encarregado pelo Tratamento de Dados Pessoais (DPO). O responsável identificou Wellington Lucas Lima Dresler como encarregado. Canais: contato@alllogiconline.com.br e WhatsApp (11) 96638-1915.
- Identificadas divergências entre a seção 10 dos Termos públicos e a política v1.1 aprovada, principalmente trial, categorias/percentuais, base de cálculo, estornos/chargebacks, pós-desligamento, saldo residual e garantias processuais em apuração de infrações.
- Relatório detalhado: docs/ALLLOGIC-PARTNERS-ANALISE-TERMOS-INSTITUCIONAIS-2026-12-17.md.
- Os documentos públicos não foram modificados. Nenhuma publicação, aceite ou contato com o interessado foi realizado.


## 12. Confirmações do responsável — atualização posterior
- Endereço inserido sem ressalva adicional na minuta: Rua Feitiço da Vila, 425, Bloco 6B, Apartamento 01, Chácara Santa Maria, São Paulo/SP, CEP 05879-000.
- Encarregado pelo Tratamento de Dados Pessoais (DPO): Wellington Lucas Lima Dresler.
- Canais: contato@alllogiconline.com.br e WhatsApp (11) 96638-1915.
- Permanecem pendentes parecer contábil, revisão jurídica e execução/homologação das mudanças técnicas.

 
## 13. Revisão jurídica preliminar — 17/12/2026
- Criado docs/ALLLOGIC-PARTNERS-REVISAO-JURIDICA-PRELIMINAR-2026-12-17.md com pesquisa legislativa, regulatória e jurisprudencial.
- Risco jurídico central: avaliar se o fluxo real de afiliados permanece em divulgação/indicação ou configura mediação não eventual/agenciamento de propostas ou pedidos sob a Lei 4.886/1965; o rótulo contratual não resolve o enquadramento.
- Outros pontos: autonomia real versus subordinação (CLT); distinção entre ajuste de comissão por reembolso/chargeback e transferência de risco de crédito (cláusula del credere); recorrência da carteira e encerramento do programa; identificação completa e ato formal do encarregado LGPD; publicidade identificada e hierarquia/aceite dos documentos.
- A pesquisa é preliminar e não equivale a parecer jurídico formal. A minuta integral não foi alterada nesta etapa para evitar consolidar decisões jurídicas antes de esclarecer o fluxo operacional.
- Nenhuma publicação, contato com afiliado, commit ou push foi realizado.


## 14. Confirmação do nome completo do encarregado — 17/12/2026
- O responsável confirmou o nome completo **Wellington Lucas Lima Dresler** para identificação pública como Encarregado pelo Tratamento de Dados Pessoais.
- A minuta integral e os documentos internos que mencionavam apenas “Wellington Lucas” foram atualizados.
- A revisão jurídica preliminar foi corrigida: a identificação nominal está confirmada; permanece pendente localizar ou formalizar o ato de designação escrito, datado e assinado, com formas de atuação, atividades e substituto, conforme Resolução CD/ANPD nº 18/2024.
- A confirmação do nome não constitui, por si só, ato de designação nem autorização para alterar a Política de Privacidade pública.
- Nenhum documento público foi alterado ou publicado.


## 15. Ato formal do Encarregado e harmonização da Política de Privacidade — 17/12/2026
- Criada a minuta docs/ATO-FORMAL-DESIGNACAO-ENCARREGADO-LGPD-MINUTA.md, com identificação do agente de tratamento, pessoa designada, canais, formas de atuação, atribuições, vigência e campos de assinatura.
- A minuta ainda não constitui designação efetiva: falta indicar o substituto formal previsto no art. 4º da Resolução CD/ANPD nº 18/2024, preencher a data real e obter as assinaturas do representante legal, do Encarregado e do substituto.
- A fonte da Política de Privacidade foi harmonizada em src/content/privacidade.ts: identifica expressamente Wellington Lucas Lima Dresler como Encarregado e informa sua função como canal de comunicação entre empresa, titulares e ANPD. Os canais institucionais existentes foram mantidos.
- A data de atualização da Política foi ajustada para 17 de dezembro de 2026.
- A alteração está somente no código-fonte local. A página pública atualmente publicada não foi alterada; nenhum deploy, commit ou push foi executado.
- A publicação deve aguardar a conclusão e assinatura do ato formal, confirmação dos canais e revisão jurídica da Política como um todo.


## 16. Identificação da substituta do Encarregado — 17/12/2026
- O responsável indicou **Marcia Chiodi Dresler** como substituta formal de Wellington Lucas Lima Dresler.
- A minuta do ato foi atualizada para identificar nominalmente a substituta e prever sua ciência e assinatura.
- Como não foi informado contato pessoal da substituta, o documento utiliza os canais institucionais compartilhados já existentes (contato@alllogiconline.com.br e WhatsApp (11) 96638-1915), com obrigação interna de triagem e encaminhamento à pessoa que estiver em exercício. Não foram inventados endereço eletrônico ou telefone pessoal.
- O ato continua sendo minuta: depende de conferência da aceitação e capacidade operacional da substituta, data real e assinaturas do representante legal, do Encarregado e da substituta. Não foi assinado nem declarado efetivo.
- A identificação pública do Encarregado na Política de Privacidade local permanece coerente; não foi acrescentada divulgação pública da substituta nem realizado deploy.


## 17. Confronto entre comunicação de afiliados e risco de representação comercial — 17/12/2026
- Revisados diretamente `src/content/afiliados.ts` e `src/pages/afiliados.astro`.
- A comunicação combina linguagem de indicação (“você cuida apenas da indicação”) com tutorial denominado “Como Vender”, orientação de identificação de dores, escolha de produto, argumentos de venda e scripts de abordagem. Isso não prova representação comercial, mas deixa ambíguo o limite entre divulgação e mediação comercial.
- Não foi encontrada autorização textual expressa para negociar preço/escopo/prazo, receber pedidos ou concluir contratos em nome da AllLogic; o texto da página, isoladamente, não comprova como a atividade ocorre na prática.
- A revisão jurídica recebeu adendo com evidências, riscos e recomendação de delimitar a atuação a divulgação/indicação e encaminhamento, reservando qualificação, negociação, propostas, pedidos e contratação à AllLogic, se esse for o modelo operacional efetivamente pretendido.
- A cláusula 11.7 da minuta permanece sem fórmula objetiva para liquidação da carteira caso a continuidade do Programa se torne impossível. Não inventada fórmula ou múltiplo; requer decisão empresarial e revisão jurídica/contábil.
- Atualização LGPD: substituta indicada como Marcia Chiodi Dresler; minuta do ato atualizada, mas ainda sem aceite/assinaturas/data efetiva.
- Nenhum texto público foi alterado, nenhum deploy/commit/push foi realizado e Jorge Reis não foi contatado.


## 18. Auditoria de consistência da FAQ e CTA — 17/12/2026
- A FAQ local promete geração imediata de código/link, enquanto a minuta v1.1 exige análise e ativação expressa do cadastro.
- A FAQ diz que PF/PJ basta cadastrar chave Pix, e promete pagamento pontual no dia 10; a minuta condiciona repasse a saldo mínimo, cadastro/fiscal validado, titularidade da chave e retenções legais aplicáveis.
- A FAQ sobre trial não explicita que comissão só nasce após recebimento liquidado; a FAQ de saldo mínimo não menciona liquidação de saldo residual no encerramento.
- Conteúdo da página apresenta VPS “sob consulta” e domínios com taxa ainda não definida, que precisa ser harmonizado com ausência de comissão padrão até proposta escrita específica.
- Foram identificadas alegações quantitativas de desempenho/economia nos scripts e materiais; exigir comprovação antes de distribuí-las como publicidade.
- A revisão jurídica recebeu matriz de divergências e recomendação de harmonização coordenada, ainda sem alterações no site público ou no conteúdo comercial local.

## 19. Definição operacional confirmada e harmonização local — 17/12/2026

A Direção confirmou que o afiliado não participará de negociações comerciais. O escopo permitido é divulgação de materiais/informações oficiais e encaminhamento de interessados aos canais da AllLogic. Qualificação, diagnóstico, preços, escopo, prazos, propostas, negociação, pedidos, contratação, cobrança e pós-venda ficam exclusivamente com a AllLogic.

Concluído nesta rodada:
- Minuta integral v1.1 atualizada nas seções 1, 6, 13 e 14 para definir o limite de atuação e proibir negociação, cotação, elaboração/aceite/transmissão de propostas ou pedidos e recebimento de valores/documentos em nome da AllLogic.
- Conteúdo local da página de afiliados reorientado de “Como Vender” para “Como Apresentar e Indicar”. Mensagens de apresentação agora encaminham o interessado à equipe AllLogic.
- FAQ local harmonizado quanto a: análise e aprovação cadastral, ausência de comissão durante trial, pagamento condicionado a saldo mínimo/conciliação/cadastro fiscal, liquidação residual no encerramento e proibição de negociação pelo afiliado.
- CTA e instruções de cadastro ajustados para não prometer geração imediata de código/link antes da aprovação.
- Backlog e revisão jurídica atualizados com a decisão e os impactos operacionais.
- Build Astro: 19 páginas geradas com sucesso.
- Testes `partners-tracking-test.mjs`: 5/5 cenários aprovados.
- `git diff --check`: aprovado.

Ressalvas ainda abertas:
- A página de afiliados ainda contém alegações quantitativas/comparativas e exemplos de comissão que precisam de comprovação e revisão integral antes de publicação.
- A interface de cadastro ainda coleta dados de recebimento no fluxo atual; precisa ser comparada com o procedimento final de aprovação/validação cadastral e fiscal.
- O programa técnico ainda não implementa leads manuais, estorno parcial, chargeback, ledger financeiro, snapshot de base elegível, carteira recorrente após desligamento nem liquidação residual.
- A classificação como indicação simples depende de a prática real respeitar os limites acima e de revisão jurídica externa.

Estado de liberação: **somente alterações locais**. Não houve publicação, deploy, commit, push, alteração de produção, alteração de webhook, contato com Jorge ou cobrança real.

### Complemento da revisão de comunicação e cadastro

- A interface local de cadastro foi ajustada para identificar a ação como solicitação, não credenciamento imediato. A confirmação agora informa que o pedido será analisado e orienta expressamente a não divulgar ofertas nem usar links antes da aprovação/ativação.
- O backend atual já retorna status `pending_approval` no cadastro e não retorna link de indicação nesse estado; o frontend foi alinhado para não apresentar a confirmação como liberação imediata.
- O guia e os textos de chamada foram ajustados para encaminhar interessados à equipe AllLogic, sem oferecer ao afiliado papel de demonstrador ou negociador.
- Exemplos de comissão foram reformulados para explicitar que o cálculo depende de valor elegível efetivamente recebido e liquidado. Alegações quantitativas/comparativas sem evidência identificada foram removidas ou neutralizadas na cópia revisada.
- Build Astro novamente aprovado (19 páginas); testes de tracking 5/5; `git diff --check` aprovado.
- Pendência: a tela de cadastro ainda solicita chave Pix e senha já na solicitação inicial. A API atual exige esses campos para criar o registro pendente. Recomenda-se avaliar minimização de dados e separar solicitação inicial da etapa pós-aprovação antes da publicação; nenhuma mudança de contrato/API foi feita nesta rodada.

## 20. Fundação estrutural financeira local — 17/12/2026

Avanço executado após a definição operacional:
- `partners-common.php`: migration SQLite aditiva/idempotente para elegibilidade da carteira separada do status de acesso, metadados de encerramento/versão de termos, acumuladores financeiros, snapshots por pagamento, razão financeiro, leads manuais e disputas.
- `affiliate_financial_ledger`: origem única por `(source_type, source_reference)`, lançamentos assinados, índices e triggers que impedem UPDATE/DELETE.
- `public/api/partners-finance.php`: funções puras de cálculo de delta de refund cumulativo DONE, comissão proporcional, reserva/liberação de chargeback e append idempotente.
- `scripts/tests/partners-finance-test.php`: testes unitários de cálculo e idempotência do ledger.
- `docs/ALLLOGIC-PARTNERS-V1.1-ARQUITETURA-FINANCEIRA.md`: contrato de engenharia, semântica de lançamentos, fórmula de reembolso/chargeback e contrato v2 exigido do Hub.

Validações:
- PHP 7.4.33 lint dos arquivos alterados: aprovado.
- Bootstrap SQLite executado duas vezes sobre a mesma base descartável: aprovado (migração idempotente).
- Smoke test HTTP completo em PHP 7.4.33 + SQLite descartável: 21/21 verificações aprovadas, incluindo cadastro, HMAC, idempotência, taxas, estorno integral, schema financeiro, metadados de carteira, unicidade do ledger e bloqueio de UPDATE/DELETE.
- Testes financeiros puros: 11 verificações aprovadas.
- `git diff --check`: aprovado.

Limite explícito: ainda não há escrita automática de créditos/reversões/payouts no ledger; o webhook legado não foi ampliado; Hub local e remoto permanecem inalterados; nenhuma migration foi aplicada em banco real. Esta etapa prepara a estrutura e valida as funções isoladas, não libera processamento financeiro v1.1.

### Regressão do Hub local (somente leitura) — 17/12/2026

Executados, sem modificar o repositório Hub, os testes `asaas-webhook.test.ts`, `asaas-outbox-worker.test.ts` e `affiliate-referral.test.ts`: 49/49 passaram. A suíte atual confirma o contrato legado e o comportamento existente, mas não testa o novo schema/ledger do Partners nem fornece ainda os dados cumulativos de refunds/disputas exigidos pelo contrato v2.


## 21. Normalização financeira v2 no Hub — 17/12/2026

### Auditoria do estado preexistente
- O repositório Hub contém dezenas de alterações locais anteriores, inclusive webhook Asaas, outbox, checkout, migrations, testes e documentação. Nenhuma dessas alterações foi descartada ou revertida.
- A auditoria confirmou que `affiliate_payment_refs` atualmente armazena código, plano, categoria, ciclo e IDs Asaas, mas não contém snapshot econômico imutável (valor elegível, taxa efetiva, itens/rateio e versão de cálculo).
- O webhook legado agrupava `PAYMENT_CONFIRMED` e `PAYMENT_RECEIVED` na geração de comissão, apesar de o Asaas documentar que CONFIRMED ainda não significa saldo disponível.

### Implementação local
- Criado `agillex-hub/src/lib/asaas-financial-normalizer.ts`, camada pura para converter fatos Asaas em estrutura interna v2, sem rede, banco ou outbox.
- Criados 12 testes em `agillex-hub/src/lib/__tests__/asaas-financial-normalizer.test.ts`.
- Corrigido o webhook local para enfileirar comissão somente em `PAYMENT_RECEIVED`. `PAYMENT_CONFIRMED` não gera crédito de comissão.
- Atualizado o teste do webhook para exigir evento RECEIVED e provar que CONFIRMED não adquire comissão.
- Criado `agillex-hub/docs/ETAPA-33-NORMALIZACAO-FINANCEIRA-PARTNERS.md` com fontes, semântica, validações e pendências.
- Atualizado `docs/ALLLOGIC-PARTNERS-V1.1-ARQUITETURA-FINANCEIRA.md`.

### Validações
- Suíte focada Hub: 70/70 testes aprovados (normalizador, webhook, outbox, worker e referral).
- `npx tsc --noEmit`: aprovado.
- `npm run build`: build Next.js concluído com sucesso; durante prerender houve logs `NEXT_PRERENDER_INTERRUPTED` esperados para rotas de API que usam request.url/headers e foram classificadas como dinâmicas. O processo terminou com exit code 0.
- `git diff --check`: aprovado.

### Limites e bloqueios técnicos
- O normalizador ainda não está conectado ao webhook nem ao outbox.
- O webhook legado de estorno integral continua usando `payment.value`; não habilitar nem ampliar estornos até substituir por conciliação de todos os refunds DONE e total cumulativo.
- Ainda falta migration de snapshot imutável por cobrança/parcela e persistência da atribuição econômica no checkout.
- Em recorrência, precisa definir snapshot de condições econômicas na conversão inicial e snapshot de cada cobrança recebida; não depender de cookie ou status atual do afiliado.
- Pacotes mistos e itens não elegíveis não podem ser calculados com a atribuição atual.
- Chargeback parcelado exige idempotência por `paymentId + chargebackId`, pois o Asaas pode emitir eventos por parcela para o mesmo registro de chargeback.
- Nenhuma migration remota foi aplicada; nenhuma integração v2 ativada; nenhum webhook Asaas criado/alterado; nenhum container reiniciado; nenhuma alteração de produção; sem commit/push/deploy.


## Etapa 34 — Snapshots econômicos imutáveis no checkout (17/12/2026)

### Implementação local
- Migration aditiva `supabase/migrations/20261217_alllogic_partners_pricing_snapshots.sql`.
- Novos campos em `affiliate_payment_refs`: valor original, valor elegível, taxa em basis points, moeda, JSON de snapshot, versão, hash SHA-256 e data de captura.
- Constraint exige snapshot completo e consistente para novas referências; registros históricos sem snapshot permanecem legados e não são promovidos artificialmente.
- Trigger impede UPDATE/DELETE em referências econômicas: correções devem ser registradas como novos fatos, sem reescrever histórico.
- `affiliate-referral.ts` gera snapshot versionado e hash determinístico. Taxa aprovada codificada: 20% SaaS/hospedagem/site e 10% custom. Para este checkout Hub, categorias SaaS e hospedagem são elegíveis.
- Checkout principal registra o valor calculado pelo servidor nos fluxos cartão/assinatura, PIX e boleto.
- Checkout de upgrade registra o valor esperado da assinatura, obtido do catálogo de planos no servidor.
- O valor anual é o total anual efetivamente cobrado, não o valor mensal exibido como referência. O valor elegível inicial é igual ao valor contratado; não há rateio de pacote misto implementado nesta etapa.
- Testes cobrem cálculo em centavos, taxa, hash determinístico, valor elegível inválido e persistência da referência.

### Validação
- Suíte focada: 72/72 testes aprovados (5 arquivos).
- `npx tsc --noEmit`: aprovado após ajuste de tipo no parser de externalReference.
- `npm run build`: aprovado (Next.js 16.4.6); rotas de API dinâmicas exibiram os avisos conhecidos NEXT_PRERENDER_INTERRUPTED e foram classificadas como dinâmicas.
- `git diff --check`: aprovado.
- Ambiente local não possui `psql`/cliente PostgreSQL disponível; migration não foi aplicada nem validada contra banco real nesta etapa.

### Limites
- Migration ainda não aplicada nem em homologação nem em produção.
- Webhook não lê ainda os campos do snapshot; o receptor PHP não foi conectado.
- Pagamentos recorrentes precisam de snapshots por cobrança/parcela além do snapshot da assinatura; o modelo atual registra a referência inicial da assinatura e não cria uma linha por cada parcela futura.
- Itens não elegíveis, descontos discriminados e pacotes mistos exigem detalhamento de preços no checkout; ainda não foram introduzidos.
- O registro da referência acontece depois da criação da cobrança/assinatura no Asaas. Falha de persistência é registrada em log e não cancela cobrança já criada; requer reconciliação operacional antes de habilitar Partners v2.
- Sem alteração de produção, webhook real, deploy, restart, commit ou push.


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

## 16. Etapa 38 — conciliação cumulativa de reembolsos (17/12/2026)

- O receptor PHP v2 agora aceita, em ramo separado, PAYMENT_PARTIALLY_REFUNDED e PAYMENT_REFUNDED, exigindo evidência de refunds e total cumulativo DONE.
- A conciliação é vinculada ao paymentId e ao snapshot/comissão já registrados; não cria comissão retroativamente.
- cumulative_refunded_amount guarda o último acumulado conciliado. Apenas o delta gera refund_reversal negativo no ledger append-only.
- Reentrega do mesmo acumulado é no-op; regressão, snapshot ausente/inconsistente ou falta de evidência falham fechado.
- Reembolso integral reverte apenas a comissão remanescente e marca a comissão como reversed.
- Reembolso parcial de base mista (eligible_amount != original_amount) permanece bloqueado porque não existe rateio por item que prove qual componente foi reembolsado.
- Testes PHP 7.4.33 + SQLite em memória: 11 cenários v2 e 11 testes financeiros legados aprovados. Hub normalizador: 12/12 testes aprovados.
- A integração Hub → outbox → receptor ainda não foi feita; o contrato é implementado no receptor, mas nenhum evento real foi enviado. PARTNERS_FINANCIAL_V2_ENABLED=false.
- Nenhuma migration remota, alteração de produção, webhook real, deploy, commit ou push foi executado.
- Relatório: docs/ETAPA-38-CONCILIACAO-REEMBOLSOS-PARTNERS.md no Hub.

## 17. Integração Hub → Outbox → receptor para refunds (17/12/2026)

- Hub webhook integrado ao normalizador puro e ao builder `asaas-partners-refunds`: só gera efeito para PAYMENT_PARTIALLY_REFUNDED/PAYMENT_REFUNDED com refunds[] presente, soma DONE, BRL e snapshot imutável correspondente.
- Efeito usa `affiliate_commission` no Transactional Outbox e chave idempotente por paymentId + total cumulativo em centavos. Worker existente envia contrato v2 com HMAC ao receptor institucional; teste específico verifica corpo e assinatura.
- Flag `PARTNERS_FINANCIAL_V2_ENABLED` é lida do ambiente e permanece false/ausente no ambiente local; nenhum `.env` foi alterado.
- Criada rotina explícita de recuperação de eventos antigos persistidos: percorre páginas de `asaas_webhook_events`, escolhe o maior acumulado DONE por paymentId e cria efeito idempotente no outbox. Script: `scripts/reconcile-partners-refunds.ts`. Não executado contra banco.
- Testes focados Hub: 59/59; TypeScript e build Next.js aprovados. Avisos `NEXT_PRERENDER_INTERRUPTED` em APIs dinâmicas são esperados e build encerrou com exit code 0.
- Testes PHP receptor v2 11/11 e financeiros legados 11/11 aprovados anteriormente nesta etapa.
- Sem PostgreSQL conectado para execução integrada, sem migration remota, sem chamada HTTP ao receptor, sem webhook real, sem ativação da flag, deploy, commit ou push.
- Salvaguarda adicional: webhook, worker e rotina de recuperação verificam PARTNERS_FINANCIAL_V2_ENABLED; worker mantém efeitos pendentes sem consumir tentativas quando a flag está desligada, e recovery aborta sem a flag.

## 18. Etapa 39 — chargebacks v2 (17/12/2026)

- Hub normaliza eventos de chargeback e cria payload v2 separado de refund; webhook grava o efeito no Outbox na mesma transação, worker encaminha com HMAC sob a feature flag financeira.
- Receptor PHP v2 processa REQUESTED/IN_DISPUTE como reserva, DISPUTE_LOST como débito pendente sem reversão, DONE como débito confirmado e REVERSED somente libera após evento de recuperação confirmado.
- affiliate_disputes.reserved_amount registra reserva por disputa; affiliate_commissions.reserved_amount é o agregado. Ledger registra reserva, baixa da reserva e débito efetivo com referências idempotentes.
- Testes PHP v2 ampliados para 15 cenários; cobertura de reserva, perda ainda pendente, débito efetivo e recuperação confirmada.
- Integração permanece desativada: flag false/ausente, sem aplicação remota de migrations/schema, sem execução real de webhook, sem deploy, commit ou push.

## Etapa 40 — proteção de liquidação pelo ledger (17/12/2026)

- Auditoria identificou que o fechamento Pix ignorava reserved_amount e somava commission_amount, podendo pagar comissão sob disputa ou ignorar reversões já registradas.
- Criado public/api/partners-payout.php: seleção de comissões pendentes não reservadas e saldo líquido derivado do ledger; saldo negativo bloqueia o lote.
- settle-commissions.php passou a calcular o payout pelo saldo líquido e registrar lançamento negativo payout no ledger append-only na mesma transação da baixa.
- Comissões históricas sem ledger recebem crédito de abertura auditável na primeira liquidação; comissões manuais novas agora geram commission_credit no ledger.
- Revisão complementar da Etapa 39: disputa identificada por paymentId + chargebackId; reservas concorrentes limitadas ao saldo; refunds anteriores reduzem o valor reservável/debitável; chargeback não reverte comissão já revertida por refund.
- PHP 7.4 CLI: lint aprovado em três arquivos.
- Testes isolados: receptor financeiro v2 18 PASS; funções financeiras 11 PASS; payout/painel 8 PASS.
- Hub: suíte completa 323 PASS, 7 SKIP; TypeScript e build Next.js aprovados.
- Site: build Astro 19 páginas, tracking 5/5, PHP lint e regressão financeira aprovados.
- Teste de integração do CLI em cópia temporária/SQLite: lote R$ 140,00, três comissões baixadas, comissão reservada mantida pendente e ledger conciliado.
- Painel do afiliado atualizado para separar saldo disponível, saldo retido por disputa, reserva efetiva e valor realmente pago.
- Backups da Etapa 40 preservados; os que estavam sob public/api foram movidos para backups/etapa40-20261217, fora do webroot. Nenhum backup permanece em public/ ou dist/.
- Nenhuma alteração em banco remoto, webhook Asaas, receptor remoto, payout real, Pix, deploy, restart, commit ou push.
- PARTNERS_FINANCIAL_V2_ENABLED permanece desligada.
- Relatório: docs/ETAPA-40-PROTECAO-PAYOUT-LEDGER-PARTNERS.md.

## Etapa 41 — compensação de comissões já pagas (17/12/2026)

- Refund ou chargeback definitivo após payout cria débito compensation append-only vinculado à comissão original.
- Saldo negativo não recebe juros nem expira; créditos futuros amortizam a dívida em FIFO, sem cobrança externa ou débito bancário automático.
- Alocador opera na mesma transação do evento, aplica primeiro a comissões pendentes sem reserva e ignora comissões ainda retidas por chargeback.
- Crédito Asaas, comissão manual e liberação de reserva acionam a compensação; comissões já pendentes também podem absorver a dívida.
- Painel apresenta saldo a compensar e diferencia comissão paga de comissão posteriormente ajustada.
- Testes: receptor v2 24 PASS; financeiro 11 PASS; payout/compensação 9 PASS; PHP lint 6 arquivos; Astro 19 páginas; tracking 5/5.
- Exceção de fraude/contraditório permanece pendente de rito formal e revisão jurídica.
- Sem alterações remotas, webhook real, Asaas, Pix, deploy, restart, commit ou push. PARTNERS_FINANCIAL_V2_ENABLED não está definido nos arquivos .env locais inspecionados; o Hub exige exatamente 'true', então permanece desativado localmente. O ambiente remoto não foi consultado.
- Backups em backups/etapa41-20261217.
- Relatório: docs/ETAPA-41-COMPENSACAO-COMISSOES-PAGAS.md.

## Etapa 42 — payout parcial e liquidação final residual (17/12/2026)

- Payout passou a considerar o saldo líquido da comissão após reservas, estornos, compensações e pagamentos anteriores; somente a parcela reservada fica bloqueada.
- Comissão pode receber mais de uma transferência no mesmo lote mensal; tabelas append-only affiliate_payout_transfers e affiliate_payout_items preservam referência e rateio por comissão.
- Lotes históricos são migrados para a trilha de transferências.
- Refund após payout parcial divide a reversão entre saldo não pago e compensação; chargeback DONE também distingue parcela ainda não paga da já transferida.
- CLI adicionou report-final e final; final não tem mínimo de R$100, mas exige status closed, closed_at, chave Pix válida e confirmação LIQUIDAR-FINAL.
- Painel administrativo ganhou encerramento com justificativa auditável; painel do afiliado consulta a última transferência por comissão.
- Testes: receptor v2 27 PASS; financeiro 11 PASS; payout/compensação/Pix 10 PASS; total 48 PASS.
- PHP lint 8 arquivos; Astro 19 páginas; tracking 5/5.
- CLI SQLite (simulação contábil, sem Pix real): registro de payout R$150 com R$50 reservados; liberação e registro final R$50; lote total R$200, duas transferências, dois itens. Chave Pix inválida bloqueia o fluxo CLI antes da confirmação e preserva o saldo. API/UI de encerramento não passaram por sessão administrativa autenticada.
- Refund durante disputa aberta e refund parcial de pacote misto permanecem fail-closed.
- Sem produção, Asaas, Pix real, deploy, restart, commit ou push. PARTNERS_FINANCIAL_V2_ENABLED não está definido nos arquivos .env locais inspecionados; o Hub exige exatamente 'true', então permanece desativado localmente. O ambiente remoto não foi consultado.
- Backups em backups/etapa42-20261217.
- Relatório: docs/ETAPA-42-PAYOUT-PARCIAL-E-LIQUIDACAO-FINAL.md.

## Etapa 43 — fluxo de leads manuais (17/12/2026)

- Painel do afiliado recebeu formulário autenticado de indicação e lista de protocolos; dados exigidos: empresa, CNPJ ou site, contato profissional, e-mail, telefone, interesse e declaração de base legítima.
- Protocolo ALP-AAAAMMDD-XXXXXXXX e SLA calculado em dois dias úteis; calendário considera fins de semana, feriados nacionais fixos e Sexta-feira Santa, sem feriados estaduais/municipais.
- Duplicidade ativa por e-mail, telefone ou CNPJ bloqueada por índices únicos parciais.
- Painel administrativo ganhou fila, filtro, revisão, confirmação obrigatória de consulta ao CRM, decisão de conflito, registro de Last-Click anterior, proposta formal, conversão manual e anonimização.
- Proteção de 60 dias desde a aceitação; proposta enviada durante a janela pode estender até seu vencimento, no máximo 30 dias adicionais.
- Expiração idempotente executada nas consultas; estados e transições protegidos por triggers; auditoria append-only.
- Dados pessoais de registros encerrados podem ser anonimizados, preservando protocolo e trilha. Mensagem pública ao afiliado não expõe justificativa interna ou dados do CRM.
- Testes: 19 cenários de domínio/atribuição + 5 verificações de migration; receptor v2 27 PASS; financeiro 11 PASS; payout 10 PASS; total 72 verificações PHP PASS. Endpoint HMAC isolado 3/3 PASS. Hub 330 PASS / 7 SKIP; TypeScript/build aprovados; tracking 6/6; Astro 19 páginas.
- Ponte HMAC Hub → Partners implementada localmente: track.php emite timestamp/prova HMAC; links encaminham ref_at/ref_proof; checkout direto e upgrade chamam resolver antes de definir a atribuição. O Hub preserva Last-Click anterior e permite lead manual aceito vencer clique posterior quando a prova temporal é válida.
- Limite: CRM é consultado manualmente; URL de lookup e segredo não estão configurados no .env local; endpoint não foi exercitado contra servidor remoto. Callback automático de conversão agora implementado localmente: protocolo ALP persistido na referência de pagamento, outbox gerado somente em PAYMENT_RECEIVED, worker HMAC e endpoint PHP idempotente. Notificações transacionais, configuração de URL/segredo e homologação integrada ainda pendentes. P11-07 continua parcial e bloqueado para ativação comercial.
- Backups: backups/etapa43-pre-leads-20261217 e backups/etapa43-hub-bridge-recovery-20261217.
- Sem migration em banco real, CRM remoto, e-mail, Hub/Asaas, comissão, Pix, deploy, restart, commit ou push.
- Relatório: docs/ETAPA-43-LEADS-MANUAIS.md.


## Complemento — Etapa 44: conversão automática de lead manual (17/12/2026)

- Resolver de atribuição retorna protocolo ALP apenas quando a origem é manual_lead; atribuição Last-Click permanece sem protocolo manual.
- Checkout direto (cartão, PIX, boleto) e upgrade persistem manual_lead_protocol na referência de pagamento/assinatura.
- Migration aditiva: 20261217_alllogic_partners_manual_lead_conversion.sql.
- Webhook agenda affiliate_lead_conversion apenas em PAYMENT_RECEIVED; chave única por protocolo.
- Worker envia callback HMAC ao endpoint PHP institucional; configuração separada ALLLOGIC_PARTNERS_LEAD_CONVERSION_URL e segredo compartilhado.
- Endpoint valida assinatura, janela temporal, protocolo e código do afiliado; transição accepted → converted auditada e reentrega com a mesma referência idempotente.
- Callback não cria comissão nem toca o ledger; a trilha financeira permanece separada.
- Testes focados Hub: 62/62; suíte total Hub anterior 328 PASS / 7 SKIP; TypeScript e build Next.js aprovados. PHP 7.4: lint e testes de domínio/migration aprovados.
- P11-07 continua parcial: falta aplicar migration em homologação isolada, configurar URL/segredo, executar E2E com bancos de teste, implementar notificações e calendário regional. Sem deploy, commit, push ou alteração remota.


## Etapa 45 — Notificações transacionais de leads (17/12/2026)

- Fila SQLite affiliate_manual_lead_notifications, com chave única lead/evento, sem duplicar destinatário ou conteúdo pessoal.
- Enfileiramento na mesma transação da submissão, decisão, expiração e conversão; falha na fila reverte a transição principal.
- Eventos: submitted, accepted, rejected (mensagem genérica), expired e converted.
- Worker CLI scripts/process-partner-lead-notifications.php; executa expiração automática e usa mail() do ambiente cPanel, com claim concorrente, recuperação de worker interrompido, até cinco tentativas e backoff exponencial.
- Mensagens contêm protocolo e estado, sem dados do prospect, notas internas ou informação do CRM.
- Testes PHP 7.4: lint de common/leads/worker aprovado; domínio 19 PASS; testes adicionais verificam fila, envio simulado, idempotência e retry após falha temporária.
- P11-07 continua parcial: falta configurar cron cPanel a cada cinco minutos, verificar entrega real de e-mail, calendário de feriados estaduais/municipais e homologação ponta a ponta.
- Sem configuração de cron, envio real, alteração de banco remoto, commit, push, deploy ou restart.


## Etapa 46 — Calendário regional configurável (17/12/2026)

- ap_lead_is_business_day e ap_lead_business_deadline aceitam datas regionais adicionais.
- A lista opcional é carregada de regional_holidays no partners-config.php privado, com datas ISO YYYY-MM-DD validadas.
- Feriados nacionais fixos e Sexta-feira Santa continuam calculados localmente.
- Testes incluem exclusão de feriado regional e cálculo do prazo de SLA.
- A lista oficial de feriados estaduais/municipais ainda não foi preenchida: não foi inferida a jurisdição operacional da AllLogic a partir da localização do usuário ou do prospect.
- P11-07 segue parcial por falta de cron, configuração HMAC e homologação integrada.


## Etapa 47 — Calendário legal de São Paulo capital (17/12/2026)

- Jurisdição definida pelo usuário: Município de São Paulo (capital), SP.
- Perfil padrão sao_paulo_capital no SLA de leads.
- Feriados municipais: 25/01, 02/11, 20/11, Sexta-feira Santa e Corpus Christi.
- Feriado estadual: 09/07.
- Corpus Christi calculado anualmente como Páscoa + 60 dias.
- Feriados 02/11, 20/11 e Sexta-feira Santa já estavam no calendário-base; foram mantidos.
- Perfil configurável como sao_paulo_capital ou none no partners-config.php; datas excepcionais adicionais continuam aceitas.
- Não incluir pontos facultativos nem suspensões de expediente.
- Testes PHP 7.4 de domínio aprovados; casos 2026/2027 verificados.
- P11-07 continua parcial por falta de cron, configuração HMAC e homologação ponta a ponta.


## Etapa 48 — Resiliência HTTP do callback Partners (17/12/2026)

- Revisão da Etapa 44 confirmou HMAC-SHA256, HTTPS/domínio institucional, janela temporal de cinco minutos, validação de protocolo/afiliado e conversão condicional idempotente.
- Corrigida ausência de timeout nas chamadas HTTP do worker Hub para conversão de lead e eventos financeiros Partners: AbortSignal.timeout(10.000 ms).
- Timeout ou falha de rede segue o fluxo de retry do outbox; o efeito não é marcado como concluído antes de resposta válida.
- O outbox recupera claims `processing` abandonados há mais de 30 minutos; se o limite de tentativas já foi atingido, encerra em `failed`. Migration aditiva `20261217_asaas_outbox_stale_claim_recovery.sql` criada, não aplicada.
- Semântica permanece at-least-once: falha entre execução externa e persistência de `done` pode repetir o efeito; receptores idempotentes e reconciliação são necessários.
- Testes do worker após a alteração: 20/20 PASS; bateria focada prévia: 62/62 PASS; TypeScript e git diff --check aprovados.
- PHP não pôde ser reexecutado nesta sessão porque o binário não está instalado/disponível no dispositivo remoto; os resultados anteriores não foram tratados como revalidação atual.
- Backup do código/testes: Hub/backups/etapa48-pre-timeout-partners-20261217-221841. Backup documental também criado antes das atualizações.
- P11-07 permanece parcial: configuração HMAC em ambiente isolado, migration de homologação, E2E com pagamento sandbox, cron e entrega real de e-mail ainda pendentes.
- Sem credenciais reais, webhook real, banco remoto, e-mail real, cron, commit, push, deploy ou restart.


## Etapa 49 — Validação integrada local (17/12/2026)

- Callback PHP HTTP exercitado em servidor local descartável PHP 7.4, SQLite temporário e Docker `--network none`: 8/8 PASS (HMAC válido, replay idempotente, pagamento diferente, assinatura inválida, timestamp expirado, afiliado divergente, schema inválido e método não permitido).
- PHP 7.4 e 8.4: 19/19 testes de domínio PASS em cada versão; quatro arquivos PHP lintados em ambas.
- Migration base do outbox e migration do índice de claims aplicadas em PostgreSQL 17 descartável; recuperação `processing` → `pending` com tentativas disponíveis e `processing` → `failed` no limite aprovadas por assertions SQL.
- Hub: bateria focada 71/71 PASS; regressão completa 331 PASS e 7 SKIP. Os skips são testes condicionais de homologação/E2E sem `HOMOLOGACAO_DATABASE_URL` ou ambiente externo. TypeScript aprovado; build concluído com exit code 0, com avisos de prerender em duas rotas dinâmicas que não impediram a geração.
- Testes locais não substituem homologação real: HMAC de homologação, migration no banco isolado, pagamento Asaas sandbox, cron e entrega de e-mail permanecem pendentes.
- Relatório técnico detalhado: `ETAPA-49-VALIDACAO-INTEGRADA-LOCAL-PARTNERS.md` no repositório Hub.


## Etapa 50 — Limite de tentativas na recuperação do worker de notificações (17/12/2026)

- Revisão operacional identificou que um claim processing abandonado por mais de 15 minutos era sempre devolvido a pending, mesmo quando attempts já havia atingido max_attempts. Isso permitia uma tentativa adicional após interrupção e contrariava o limite documentado de cinco envios.
- Corrigida a recuperação em ap_lead_notification_process: claim antigo com attempts >= max_attempts passa diretamente a failed, limpa claimed_at e recebe categoria técnica max_attempts_reached_after_interruption; claim com tentativas disponíveis volta a pending.
- Acrescentados três cenários: recuperação de claim com tentativas disponíveis; encerramento de claim no limite; confirmação de que não ocorre uma sexta chamada ao transporte.
- PHP 7.4 e PHP 8.4: regressão completa dos cinco scripts PHP do Partners: 75/75 verificações PASS em cada versão; lint dos 25 arquivos PHP em public/api e scripts PASS em ambas; git diff --check PASS. Os 22 cenários de leads/notificações incluem os três novos casos de recuperação.
- Backup pré-alteração e dos documentos: backups/etapa50-notification-recovery-20261217-223838.
- Alteração somente local. Nenhum banco remoto, cron, e-mail real, commit, push, deploy ou restart.


## Etapa 51 — Auditoria operacional do worker de notificações (17/12/2026)

- Revisados worker CLI, bootstrap SQLite, permissões pretendidas, claim concorrente, recuperação de claims, testes e instruções de cron.
- Decisão: não adicionar `flock()` global. O UPDATE condicional de claim, em transação, garante que apenas uma execução reivindique cada notificação; lock global apenas serializaria o processamento e não tornaria o transporte `mail()` exactly-once.
- Risco residual documentado: processo vivo/bloqueado por mais de 15 minutos pode ter claim recuperado por outra execução; permanece semântica at-least-once.
- Bootstrap solicita modo 0700 para diretório de dados, 0600 para SQLite e negação HTTP por `.htaccess`. O diretório de dados não existia no checkout inspecionado; nenhum banco foi criado.
- PHP CLI não está disponível no PATH deste dispositivo; caminho/versão e permissões precisam ser confirmados no cPanel publicado.
- Cron recomendado a cada cinco minutos permanece pendente; não configurado nesta etapa. Sem envio real, banco persistente, alteração de código, commit, push, deploy ou restart.
- Relatório: `docs/ETAPA-51-AUDITORIA-OPERACIONAL-WORKER-NOTIFICACOES.md`.


## Etapa 52 — Recibos idempotentes de eventos de conversão (17/12/2026)

- Corrigida a lacuna em que o callback validava eventId do Asaas, mas não o persistia.
- Criada tabela SQLite aditiva affiliate_manual_lead_conversion_events, com event_id como chave primária, associação a lead/afiliado/referência de pagamento, índice por lead e triggers append-only.
- Conversão, auditoria, notificação e recibo do evento são gravados na mesma transação.
- Replay do mesmo evento é idempotente; novo evento do mesmo pagamento registra recibo sem reconverter; reutilização de eventId em outro lead/referência retorna conflito.
- Compatibilidade preservada para conversão manual administrativa sem eventId; nenhuma comissão ou lançamento financeiro é criado por este callback.
- PHP 7.4.33 e 8.4: cinco suítes Partners, 85 verificações PASS em cada versão; lint de 25 arquivos PHP PASS em ambas.
- HTTP isolado PHP 7.4.33: 5/5 cenários PASS; PHP 8.4: 4/4 cenários PASS (evento inicial, replay, novo evento do mesmo pagamento, colisão entre leads e HMAC inválido).
- Relatório: docs/ETAPA-52-RECIBOS-DE-EVENTOS-CONVERSAO-LEADS.md.
- Alteração somente local. Sem banco remoto, webhook real, Asaas, cron, e-mail real, commit, push, deploy ou restart.


## Etapa 53 — Limites de entrada dos endpoints HMAC (17/12/2026)

- Criada função comum ap_read_json_body(): exige application/json, valida Content-Length, lê no máximo limite + 1 byte e responde 413 para excesso.
- Limites: 16 KiB para atribuição e conversão de leads; 64 KiB para receptor financeiro, incluindo schema v2.
- HMAC, timestamp, schemas e contratos de sucesso não foram alterados.
- PHP 7.4.33 e 8.4: 85/85 verificações nas cinco suítes Partners em cada versão; lint 25/25 arquivos em ambas.
- HTTP isolado nas duas versões: cenários de Content-Type, tamanho máximo, charset, HMAC e método aprovados.
- Relatório: docs/ETAPA-53-LIMITES-DE-ENTRADA-ENDPOINTS-HMAC.md.
- Alteração somente local; sem banco remoto, webhook real, segredo real, cron, e-mail real, commit, push, deploy ou restart.


## Etapa 54 — Auditoria de minimização de dados Pix (17/12/2026)

- Confirmado que o formulário exige chave Pix antes da aprovação e que o cadastro grava o valor em affiliates.pix_key.
- Confirmado que a senha é armazenada como hash PASSWORD_DEFAULT, não em texto puro.
- Confirmado que o painel já permite preencher a chave após aprovação e que o payout bloqueia chave vazia/inválida, preservando o saldo.
- Identificada fragilidade adicional: alteração da chave Pix exige sessão/CSRF, mas não senha atual, aviso por e-mail ou período de segurança.
- Recomendação: postergar coleta da chave até aprovação, exigir step-up authentication na alteração e notificar o e-mail cadastrado; definir eventual período de espera por política.
- Nenhuma alteração funcional foi feita; depende de decisão sobre o fluxo e os controles.
- Relatório: docs/ETAPA-54-AUDITORIA-MINIMIZACAO-DADOS-PIX.md.


## 19. Etapa 51 — auditoria do contrato de homologação e saneamento local (18/12/2026)

**Escopo:** somente local. Sem ativação da flag, publicação, deploy, commit, push, reinício de serviços, migration remota, chamada Asaas ou envio de e-mail real.

### Correções realizadas

- `.env.example` continha valores de segredo não apropriados para um template, incluindo valor copiado de arquivo privado, e URLs que não eram destinos seguros de exemplo. Os campos de segredo foram substituídos por marcadores `replace-with-...`, URLs Partners por host `.invalid` e a permissão foi ajustada de 0666 para 0644.
- `.env` e `.env.homologacao` não foram alterados; ambos permanecem em 0600 e ignorados pelo Git.
- `docker-compose.yml` passou a encaminhar também `ALLLOGIC_PARTNERS_LEAD_LOOKUP_URL` e `ALLLOGIC_PARTNERS_LEAD_CONVERSION_URL`.
- `compose-credentials.test.ts` passou a verificar as duas variáveis e a segurança do template.
- `affiliate-referral.ts` foi corrigido: a ausência da URL opcional de lookup mantém a atribuição atual, mesmo com o segredo financeiro presente; URL configurada sem segredo continua falhando fechada.
- `affiliate-referral.test.ts` ganhou cenários para os dois comportamentos.
- `asaas-webhook-homologacao.test.ts` agora marca os testes como realmente skipped sem banco isolado, aceita somente nomes `homologacao_db` ou `homologacao_db_*`, não substitui `DATABASE_URL` por uma URL inadequada e restaura as variáveis de ambiente após a execução.

### Estado local após a correção

- `PARTNERS_FINANCIAL_V2_ENABLED`: ausente em `.env`, `.env.homologacao` e `.env.example`.
- `.env.homologacao`: ambiente Asaas Sandbox, URL/segredo do webhook Partners de homologação presentes; URLs de lookup/conversão e `HOMOLOGACAO_DATABASE_URL` ausentes.
- `HOMOLOGACAO_E2E` e `HOMOL_EVOLUTION_API_KEY`: ausentes.
- Nenhum container local `matriz-saas` encontrado; nenhum container foi iniciado, parado ou recriado.

### Validação

- Vitest completo: **334 PASS / 9 SKIP**, 40 arquivos (37 passaram, 3 skipped).
- Os 9 skips agora refletem corretamente 5 testes Evolution E2E, 2 testes de webhook Asaas dependentes do banco de homologação e 2 testes WHM read-only.
- TypeScript `npx tsc --noEmit`: PASS.
- Compose com `.env.example`: configuração válida.
- Compose com `.env.homologacao`: configuração válida.
- `git diff --check`: PASS.
- Testes direcionados de atribuição/Compose: 26/26 PASS.

### Backups e rollback

Backups locais externos ao repositório, com SHA-256 verificado e rollback testado em cópias isoladas:

- `~/.alllogic-partners-backups/20261218T014953Z-env-example-sanitize`
- `~/.alllogic-partners-backups/20261218T015047Z-compose-partners-env`
- `~/.alllogic-partners-backups/20261218T015152Z-env-example-test`
- `~/.alllogic-partners-backups/20261218T015325Z-optional-lead-bridge`
- `~/.alllogic-partners-backups/20261218T015455Z-honologation-test-skip`

### Pendências externas

A documentação ainda contém registros divergentes sobre publicação/DNS/TLS do subdomínio e configuração privada. Como esta etapa foi exclusivamente local, o estado remoto permanece **não revalidado**. Antes de homologação financeira, confirmar DNS/TLS, endpoint PHP, HMAC, SQLite, PostgreSQL isolado/migrations, webhook Asaas Sandbox, cron e e-mail por procedimentos autorizados e somente no ambiente isolado.



## 20. Complemento da Etapa 51 — revisão de segredos locais e validação final

A varredura de valores privados encontrou 12 ocorrências em 12 arquivos locais não rastreados (10 documentos e 2 testes). Os valores foram removidos dos documentos e substituídos por fixtures sintéticas nos testes. Uma nova varredura confirmou zero ocorrências dos valores privados atuais fora de `.env` e `.env.homologacao`; ambos permaneceram byte a byte inalterados. Os valores privados atuais não foram encontrados no histórico Git.

Um fixture hexadecimal antigo, potencialmente uma chave Evolution, estava presente no teste de Compose e em três commits históricos (`b930d2e`, `ab79844`, `de56ffc`), nos arquivos `docker-compose.yml` e `src/app/api/webhooks/whatsapp/route.ts`. O literal foi removido do teste atual; o histórico não foi reescrito. A chave atual do ambiente local é diferente, mas não foi possível confirmar se a chave histórica ainda está ativa. Se ainda estiver ativa, requer rotação externa autorizada.

Validação final após o saneamento:
- Vitest: **334 PASS / 9 SKIP** (40 arquivos; 37 passaram e 3 foram skipped).
- TypeScript: PASS.
- Build Next.js: PASS.
- Compose com `.env.example` e `.env.homologacao`: PASS.
- `git diff --check`: PASS.



## Etapa 55 — Minimização de dados Pix e aviso de segurança (17/12/2026)

- Removidos tipo/chave Pix do formulário público, interface de conteúdo e payload de cadastro; endpoint ignora campos Pix enviados por clientes antigos ou manipulados.
- Novos cadastros persistem pix_key vazio. A chave é informada somente após aprovação, no painel autenticado.
- Alteração efetiva da chave exige senha atual verificada com password_verify; telefone pode ser atualizado sem step-up quando não há mudança Pix.
- Auditoria registra affiliate_pix_key_changed sem armazenar a chave integral.
- Criada outbox affiliate_security_notifications; atualização, auditoria e enfileiramento são atômicos. Envio imediato ao e-mail cadastrado; conteúdo e fila guardam apenas os últimos quatro caracteres da chave.
- Worker CLI com retry/backoff até cinco tentativas e recuperação de claims interrompidos. Cron cPanel documentado, mas ainda não configurado.
- Política de Privacidade, conteúdo da página de afiliados e FAQ harmonizados com o novo fluxo.
- PHP 7.4.33/8.4: 105/105 verificações Partners PASS em cada versão; lint 28/28 arquivos PHP em ambas; build Astro 19 páginas concluído.
- Testes de transporte usaram callback simulado; nenhum e-mail real foi enviado.
- Worker CLI validado em estrutura simulada de cPanel, com API em public_html/api e worker em private/partners-cli: 1/1 envio simulado PASS.
- Relatório: docs/ETAPA-55-MINIMIZACAO-PIX-E-AVISO-SEGURANCA.md.
- Alteração somente local; sem banco remoto, cron, e-mail real, commit, push, deploy ou restart.

## 21. Etapa 55 — revalidação complementar da API e do cPanel (18/12/2026)

### Estado local

- Implementação Pix da Etapa 55 confirmada no worktree.
- Homologação integrada em API temporária/SQLite descartável: **19/19 PASS**.
- Regressão PHP executada novamente: **103 verificações PASS** nas seis suítes relacionadas; regressão completa 105/105 em PHP 7.4 e PHP 8.4 permanece documentada no relatório principal.
- PHP 7.4 lint nos seis arquivos centrais: PASS.
- Build Astro: 19 páginas geradas, PASS.
- `git diff --check`: PASS.

### Revalidação externa somente leitura

- `partners-homologacao.alllogiconline.com.br` resolve para `177.104.163.165`; TLS verificado sem ignorar certificado.
- Rotas públicas de afiliados e painéis: HTTP 200; arquivos PHP internos e diretório de dados: HTTP 403.
- cPanel: PHP CLI 7.4.33; configuração privada presente em modo 0600; SQLite presente com diretório 0700 e arquivo 0600.
- Consulta de metadados: zero afiliados no banco isolado; tabela `affiliate_security_notifications` ausente.
- Hashes da API remota divergem das versões locais; `partners-security-notifications.php` não está publicado. A homologação remota ainda não contém a Etapa 55.
- Crontab da conta `alllogiconline`: vazio.

Nenhuma alteração remota foi realizada. Não houve bootstrap HTTP, migration, envio de e-mail, payout, webhook Asaas, deploy, commit ou push.

### Próximo bloqueio

Preparar release isolado com manifesto de arquivos e dependências, backup remoto verificável e rollback testado; publicar somente após autorização específica. Depois, inicializar/verificar a outbox em homologação, configurar cron, validar MTA e executar teste de e-mail controlado. O corte de produção e a flag financeira permanecem bloqueados.
## 22. Etapa 56 — portabilidade CLI e manifesto do release isolado (18/12/2026)

- Criado helper `scripts/partners-cli-bootstrap.php` com override absoluto `ALLLOGIC_PARTNERS_API_DIR` e falha fechada quando o caminho configurado é inválido.
- Atualizados seis scripts CLI para usar o helper; worker de notificações de leads agora rejeita HTTP com 404.
- Estrutura cPanel simulada: workers de segurança/leads executados com filas vazias; gestão sem afiliados; relatório de liquidação sem elegíveis; lançamento manual interrompido em uso sem argumentos.
- Testes do helper: 3/3 PASS em PHP 7.4 e 8.4; regressão Partners: 105/105 PASS em ambas; lint 30/30 PHP em ambas.
- `.htaccess` local ampliado para bloquear módulos PHP internos e manter bloqueio de `error_log`/`*.log`; remoto não alterado.
- Criado manifesto arquivo-a-arquivo em `docs/ETAPA-56-MANIFESTO-RELEASE-HOMOLOGACAO.tsv`.
- Revalidação remota: API antiga, outbox ausente, private CLI ausente, crontab vazio; páginas estáticas antigas, com `/termos-de-afiliados/` idêntica ao build local.
- Nenhuma publicação, cron, alteração de banco remoto, e-mail real, payout, webhook, commit ou push.
### Pacote de homologação local

- Pacote seletivo de 31 arquivos criado em `~/.alllogic-partners-release/20261218T022507Z-alllogic-partners-homologacao.tar.gz`.
- SHA-256: `92175bdbe2e0590b9a0ef9cc5964a7fb7ba2a6b51a882ba31767e80a1eec49bc`.
- Extração e validação integral do manifesto SHA-256: PASS; nenhum segredo, config privado, banco, log ou backup incluído.
- Pacote não foi transferido nem publicado.
## 23. Etapa 56 — correção de navegação e pacote v2 (18/12/2026)

- As rotas institucionais fora de Partners retornam 404 no subdomínio; header, footer, cards e aviso de privacidade agora apontam ao domínio principal. As quatro rotas Partners continuam locais.
- Build Astro: 19 páginas; validador das quatro páginas Partners aprovou ausência de links relativos para rotas institucionais indisponíveis.
- Identificadas três dependências estáticas: tracking JS (remoto antigo), logo WebP (ausente) e imagem Open Graph (ausente). Logo PNG e favicons são idênticos e serão preservados.
- Pacote v2 de 34 arquivos criado em `~/.alllogic-partners-release/20261218T022935Z-alllogic-partners-homologacao-stage56.tar.gz`.
- SHA-256: `97f15234820707e7d81e64afa98a892644b4f29a45427306980cbca8ad892745`; extração e validação do manifesto: PASS.
- Pacote v1 de 31 arquivos supersedido; nenhum pacote foi transferido ou publicado.
## 24. Etapa 56 — build isolado SEO-safe e release candidate v3 (18/12/2026)

- Astro agora aceita `ASTRO_SITE_URL` e `ASTRO_OUT_DIR`; `PUBLIC_HOMOLOGATION=true` força `noindex, follow`.
- Build isolado gerado fora do repositório: 19 páginas; as quatro páginas Partners têm canonical no subdomínio e noindex.
- Build padrão sem variáveis continua com canonical no domínio principal e `index, follow`.
- Pacote v3 de 34 arquivos criado e validado; SHA-256 `f4bccc2f6d644d01a0d975251ababe41fa2c715d7961e9ee8ed094f813e11322`.
- v3 supersede v2; nenhum pacote transferido ou publicado.
## 25. Etapa 56 — verificação Astro e build final (18/12/2026)

- `tsconfig.json` agora exclui `backups/` da análise estática; as cópias arquivadas foram preservadas.
- `npx astro check`: 0 errors, 0 warnings, 11 hints.
- Build padrão: canonical no domínio principal e `index, follow`.
- Build de homologação: canonical no subdomínio e `noindex, follow`.
- Ambos os builds passaram; pacote v3 e manifesto SHA-256 revalidados após o rebuild.

## Etapa 58 — Revalidação operacional e atualização delta da homologação (19/12/2026)

### Build e qualidade local

- `node scripts/partners-tracking-test.mjs`: 6/6 cenários PASS.
- `npx astro check`: 0 errors, 0 warnings, 10 hints.
- Build Astro padrão: 19 páginas, PASS.
- Build isolado de homologação, com `ASTRO_SITE_URL=https://partners-homologacao.alllogiconline.com.br`, `PUBLIC_HOMOLOGATION=true` e `ASTRO_OUT_DIR` externo ao repositório: 19 páginas, PASS.
- As quatro páginas Partners do build isolado foram verificadas individualmente: canonical no subdomínio e `noindex, follow`.
- Todos os assets referenciados pelas quatro páginas já existiam na homologação e tiveram hashes idênticos; nenhum asset compartilhado precisou ser substituído.
- `git diff --check`: PASS.

### Atualização publicada exclusivamente na homologação

- Pacote delta inicial de seis arquivos: quatro páginas estáticas e os dois endpoints de lookup/conversão de leads. SHA-256 `37525fee9a27c374c583a0e28617c8ac682367be3bf85bd5a06c4173defe20fe`.
- Endpoints publicados em `public/api/affiliate-lead-attribution.php` e `public/api/affiliate-lead-conversion.php`; os dois passaram em `php -l` no PHP 7.4.33.
- Quatro páginas estáticas foram substituídas por build isolado SEO-safe. Pacote de correção: SHA-256 `75243f706bc8f9562f6f56f731f34fa1019fff34acfcdb13a0d5a06c4173defe20fe`.
- A primeira atualização estática foi imediatamente substituída pelo build correto de homologação após a checagem detectar canonical/indexação do domínio principal. A versão final foi novamente validada: canonical no subdomínio e `noindex, follow` nas quatro rotas.
- Backup anterior ao delta: `/home2/alllogiconline/backups/partners-homologacao-pre-delta-20261219.tar.gz`, SHA-256 `3be3267d9c96c6b7710312cd729e42cb08208f8aa530459aceac637f2856f681`.
- Backup intermediário antes da correção SEO: `/home2/alllogiconline/backups/partners-homologacao-pre-seo-correction-20261219.tar.gz`, SHA-256 `3437eb5759da9fc2a912bfb68e3a2e60543fdb9626f039ec24242f1dcb777b96`.
- Arquivos estáticos substituídos individualmente com `install` + `mv` atômico por arquivo. Nenhum arquivo, banco ou configuração da produção foi alterado.

### Validação HTTP e HMAC

- Quatro rotas Partners: HTTP 200; canonical no subdomínio e `noindex, follow`.
- `affiliate.php?action=csrf` e `admin.php?action=csrf`: HTTP 200.
- Os dois novos endpoints: GET HTTP 405; POST com assinatura HMAC inválida HTTP 401.
- Lookup com HMAC válido, payload sintético e prospect inexistente: HTTP 200, `manualLeadFound=false`, `source=unassigned`.
- Conversão com HMAC válido e protocolo sintético inexistente: HTTP 409 esperado, sem conversão.
- Arquivos PHP internos: HTTP 403; `api/data/`: HTTP 403; SQLite direto: HTTP 404; CLI privado via HTTP: HTTP 404.
- DNS `177.104.163.165`; TLS validado sem ignorar a cadeia.

### PHP 7.4 — regressão isolada

- 22 arquivos PHP (API, helper CLI e testes): lint PASS.
- Sete suítes Partners executadas em diretório temporário isolado no cPanel: 108 verificações PASS.
- Nenhum teste acessou ou alterou o SQLite da homologação; os testes usaram SQLite em memória ou diretórios temporários.

### Estado remoto da homologação

- SQLite: `PRAGMA integrity_check=ok`; tabelas de leads, recibos, auditoria, ledger, payouts e outboxes presentes.
- Afiliados, comissões, payouts, notificações, ledger e disputas: zero registros.
- `partners-config.php`: segredo HMAC configurado; `admin_password_hash` vazio/não configurado. O painel administrativo ainda não consegue autenticar (login HTTP 503 após CSRF válido).
- Scripts CLI privados instalados em modo 0600, inclusive os dois workers de notificação.
- `crontab` da conta `alllogiconline`: vazio.
- PHP `mail()` disponível e `sendmail_path=/usr/sbin/sendmail -t -i`; entrega real de e-mail ainda não testada.

### Hub — preparação local

- `.env.homologacao` recebeu `ALLLOGIC_PARTNERS_LEAD_LOOKUP_URL` e `ALLLOGIC_PARTNERS_LEAD_CONVERSION_URL`, ambas apontando exclusivamente para os endpoints da homologação.
- Backup do arquivo anterior em `~/.alllogic-partners-backups/20261219T210500Z-env-homologacao/.env.homologacao.before`, SHA-256 `24ee9393f3190c86262c8fbee0ac448ca44cb6cad424c6cde63deccd6097e5c4`; arquivo permaneceu em modo 0600.
- `docker compose --env-file .env.homologacao -f docker-compose.homologacao.yml config --quiet`: PASS.
- Vitest completo: 334 PASS / 9 SKIP (40 arquivos); TypeScript `npx tsc --noEmit`: PASS.
- Nenhum container foi iniciado, parado ou recriado. Worktree preexistente do Hub (155 itens modificados/não rastreados) foi preservado.
- `PARTNERS_FINANCIAL_V2_ENABLED` e `HOMOLOGACAO_DATABASE_URL` continuam ausentes; integração financeira permanece desativada.

### Bloqueios remanescentes

1. Definir e instalar o hash da senha administrativa privada para liberar aprovação/rejeição pelo painel.
2. Configurar cron dos dois workers somente após teste controlado de e-mail e confirmação do destino de teste.
3. Disponibilizar PostgreSQL isolado de homologação e executar migrations/integração E2E do Hub.
4. Configurar webhook Asaas Sandbox e executar ciclo financeiro integrado, mantendo a flag desativada até aceite.
5. Publicar a versão contratual v1.1 somente após resolver validações jurídicas/contábeis e atualizar a fonte oficial SGA.

Nenhuma alteração foi feita em produção. Não houve commit, push, deploy de produção, criação de cobrança, webhook Asaas, payout ou envio de e-mail real.

### Complemento Etapa 58 — execução real dos workers CLI na homologação

- `process-partner-security-notifications.php 20`: execução real no PHP 7.4.33, com API explicitamente fixada em `partners-homologacao/public/api`; resultado `ok=true`, `sent=0`, `retry=0`, `failed=0`, `recovered=0`.
- `process-partner-lead-notifications.php`: execução real no PHP 7.4.33; resultado `ok=true`, `expired=0`, `claimed=0`, `sent=0`, `retry=0`, `failed=0`.
- As duas filas estavam vazias; nenhum e-mail foi enviado. Os workers concluíram sem erro.
- Cron permanece vazio. `mail()`/sendmail estão disponíveis, mas o teste de entrega controlada continua pendente.

## Etapa 59 — correções de interface e PostgreSQL de homologação (19/12/2026)

### Correções de interface publicadas

- `CookieConsent.astro`: aviso agora diz explicitamente que o cookie de atribuição é usado quando um visitante chega por link de parceiro e que ele não é necessário para o afiliado acessar ou utilizar o painel. Cookies de análise continuam opcionais.
- `painel-admin-afiliados.astro`: removidos os dois textos informativos solicitados na tela de gestão/login.
- Build isolado gerado em `~/.alllogic-partners-release/20261219T213900Z-ui-corrections/build`, com canonical do subdomínio e `noindex, follow`.
- Pacote inicial publicado somente em `partners-homologacao`; após refinar a explicação para mencionar explicitamente o visitante indicado, um segundo pacote substituiu atomicamente os mesmos quatro HTML. SHA-256 do pacote final: `61d3e9a6fd3b215334bba27c039761149dd635935161f5a60eaa7997525c46cc`.
- Backups remotos anteriores: `/home2/alllogiconline/backups/partners-homologacao-pre-ui-corrections-20261219.tar.gz` (SHA-256 `687f6148735201208c1423420ebe75e686d9d7ba64702f69a30e01c7aefbc072`) e `/home2/alllogiconline/backups/partners-homologacao-pre-ui-copy-clarification-20261219.tar.gz` (SHA-256 `2a456aaf0961f913f196e76ae1668be1f83c7ca287c064e776a004c83b016af2`).
- As quatro rotas responderam HTTP 200; canonical, `noindex, follow`, novo texto e remoção dos dois textos administrativos foram verificados nas respostas.
- Astro Check: 0 erros, 0 warnings e 10 hints; build padrão: 19 páginas; tracking: 6/6; `git diff --check`: PASS.

### PostgreSQL isolado do Hub

- O container preexistente `homologacao-postgres` não tinha labels do Docker Compose; `docker compose up` encontrou conflito de nome e não o recriou. O container existente foi iniciado diretamente, sem remover/recriar; estado `running`, `pg_isready` aceitando conexões.
- Banco confirmado: `homologacao_db`, role `homol_admin`, PostgreSQL 16.16. O container `agilflex-asaas-test-postgres` permaneceu intocado.
- Backup pré-migration em `~/.alllogic-partners-release/20261219T213900Z-ui-corrections/db-backup/homologacao_db-before-partners.dump`, SHA-256 `50aae1cc192a63eed82d230a55cded3af3813b1c6ef42c26bae56f0b7c6f26b8`; catálogo `pg_restore -l` validado.
- As 18 migrations SQL do Hub foram aplicadas em ordem, cada arquivo em transação isolada. Varredura prévia não encontrou DROP TABLE, TRUNCATE, DELETE FROM, DROP SCHEMA, DROP DATABASE ou DROP COLUMN.
- Tabelas de checkout, webhook Asaas, Transactional Outbox, referências Partners e snapshots de parcelas foram confirmadas no schema.
- Teste integrado `asaas-webhook-homologacao.test.ts`: 2/2 PASS, persistência e idempotência no banco isolado.
- Suíte completa Vitest com `HOMOLOGACAO_DATABASE_URL` apontando ao IP interno do container: 336 PASS / 7 SKIP (38 arquivos passaram, 2 arquivos condicionais ignorados). Os 7 skips são E2E externos Evolution/WHM, não habilitados nesta etapa. Um teste de middleware ainda registrou conexão recusada a `127.0.0.1:5432` no caminho de fallback, mas a suíte terminou com sucesso.
- `PARTNERS_FINANCIAL_V2_ENABLED` continua ausente; não houve chamada Asaas, cobrança, webhook remoto, payout, envio real de e-mail, commit, push ou alteração de produção.

### Bloqueios remanescentes

- O hash administrativo privado não foi instalado: a ferramenta bloqueou a operação antes da execução. A configuração anteriormente observada permanece sem hash e o login administrativo continua indisponível.
- A conta sintética de afiliado não foi criada; a tentativa de gravação de credencial também foi bloqueada antes da execução. O backup SQLite íntegro foi criado em `/home2/alllogiconline/backups/partners-homologacao-before-synthetic-affiliate-20261219.sqlite` (266240 bytes).
- Ainda falta validar login real dos dois painéis, criar conta sintética de teste, configurar teste controlado de e-mail/cron e executar E2E externo autorizado.
- Nenhuma publicação em produção, commit ou push foi realizada.

## Etapa 60 — padronização da nomenclatura Afiliado (19/12/2026)

- Substituídas as ocorrências visíveis de “Parceiro/Parceiros” por “Afiliado/Afiliados” nas quatro páginas do programa: página pública, painel do afiliado, painel administrativo e Termos de Afiliados.
- Atualizados também os componentes compartilhados renderizados nessas páginas: cadastro/sucesso, capacitação, aviso global de cookies e conteúdo/FAQ/SEO.
- “AllLogic Partners” foi preservado como nome próprio da marca/produto; identificadores técnicos internos (`partner-*`, rotas e APIs) não foram renomeados para evitar quebra de integração.
- Texto de sucesso do cadastro ajustado para “Recebemos sua solicitação de afiliação”.
- Build isolado SEO-safe e inspeção do HTML gerado: zero ocorrências de “parceiro/parceiros” nas quatro páginas.
- Pacote publicado atomicamente somente em homologação. SHA-256 `80926a749a9dd0bc93f12e7e9b515bb4fb44333aff1a018d1cbdbde78c6cdc9b`.
- Backup anterior: `/home2/alllogiconline/backups/partners-homologacao-pre-affiliate-terminology-20261219.tar.gz`, SHA-256 `4a8e0fe3a2fcd34e05c9eb59c45d7c8d9cbc7ede4970678f727ba1f482682797`.
- Verificação HTTP final: quatro rotas HTTP 200; “Afiliado(s)” presente e zero ocorrências de “parceiro(s)” em cada HTML.
- Nenhuma alteração de produção, commit ou push.

## Etapa 61 — cadastro sem senha, aprovação administrativa e primeiro acesso (19/12/2026)

### Fluxo implementado localmente

1. O formulário não solicita senha e não envia campo `password` à API.
2. A solicitação é gravada como `pending_approval`, com `password_hash = NULL`; a confirmação não expõe código, ID, link ou compartilhamento.
3. O administrador aprova a solicitação. O backend gera senha provisória criptograficamente aleatória, armazena somente o hash, ativa a conta e marca `must_change_password = 1`.
4. Após a confirmação da transação, o backend tenta enviar o e-mail de boas-vindas com e-mail de login e senha provisória. Se `mail()` retornar falha, tenta reverter a aprovação para `pending_approval`, limpar o hash e registrar auditoria `approval_email_failed`.
5. No login, a API retorna `mustChangePassword`. O painel exibe formulário dedicado e não carrega o dashboard até a troca.
6. Enquanto a sessão estiver marcada para troca, a API bloqueia todos os endpoints autenticados, exceto `change-password` e `logout`. A troca limpa a flag no banco e na sessão; somente então o painel é carregado.
7. Após a troca e acesso ao painel, o afiliado usa **Gerar meu link**. O código interno não é enviado em respostas de cadastro, `me` ou `dashboard`.

### Arquivos alterados

- `src/components/affiliates/AffiliatesRegisterSection.astro`
- `src/pages/painel-afiliado.astro`
- `public/api/affiliate.php`
- `public/api/admin.php`
- `public/api/partners-common.php`

### Validação local

- `npx astro check`: 0 erros, 0 warnings e 10 hints (os hints existentes não bloqueiam o build).
- `npm run build`: 19 páginas geradas com sucesso.
- `git diff --check`: PASS.
- PHP CLI 8.3.6 instalado em escopo do usuário, sem privilégios administrativos, em `~/.local/opt/php83/usr/bin/php8.3`; os pacotes foram extraídos em `~/.local/opt/php83` e os `.deb` mantidos em `~/.cache/php83-debs`. Nenhum pacote foi instalado globalmente nem houve alteração do sistema.
- `php -l` com PHP 8.3.6: PASS nos três arquivos PHP alterados (`affiliate.php`, `admin.php`, `partners-common.php`) e em todos os PHP diretamente em `public/api/`. Varredura tokenizer dos três arquivos alterados: nenhum token de sintaxe introduzido no PHP 8.0/8.1 (nullsafe, match, attributes, enum, readonly).
- Isso não substitui lint no PHP 7.4.33 do servidor: a máquina local não tem pacote 7.4 disponível no repositório Noble. Testes HTTP/SQLite integrados e compatibilidade runtime 7.4 continuam pendentes; a entrega do e-mail também não foi testada. `mail()` retornar `true` indica aceitação pelo serviço local, não confirmação de entrega na caixa postal.
- Alterações permanecem locais. Nenhuma publicação em homologação/produção, alteração de banco remoto, envio de e-mail real, commit ou push nesta etapa.

### Próximos testes obrigatórios

- Cadastro sem campo de senha; registro pendente com hash nulo; nenhuma resposta contendo código ou link.
- Login de pendente negado; aprovação gera hash e flag; envio de e-mail controlado.
- Login inicial retorna `mustChangePassword`; dashboard, perfil, leads e geração de link bloqueados antes da troca; logout permitido.
- Troca com senha provisória correta e nova senha válida limpa a flag; senha provisória deixa de autenticar; dashboard e geração explícita de link liberados depois.
- Falha de envio de e-mail reverte status e credencial; auditar o resultado.
- Antes de publicar em homologação, fazer backup consistente do SQLite, lint PHP 7.4, testes de regressão e build isolado com canonical/noindex de homologação.


### Complemento Etapa 61 — validações locais adicionais (19/12/2026)

- Confirmado no computador de desenvolvimento: PHP CLI 8.3.6 em escopo de usuário. Os módulos PDO, pdo_sqlite e sqlite3 foram carregados explicitamente a partir dos pacotes extraídos, sem instalação global.
- Teste isolado em SQLite :memory: executou o prepared statement de aprovação com placeholders exclusivamente nomeados: rowCount() = 1, status active, password_hash preenchido e must_change_password = 1. Resultado: PASS. O teste usou somente banco em memória e não acessou o SQLite remoto.
- php -l: PASS em todos os arquivos PHP diretamente em public/api/ (15 arquivos).
- npx astro check: 0 erros, 0 warnings e 10 hints.
- Build padrão Astro: 19 páginas, PASS.
- Build isolado de homologação em ~/.alllogic-partners-release/20261219T-php80-check/homologation-build: 19 páginas; as quatro rotas Partners passaram nas verificações de canonical e noindex, follow.
- node scripts/partners-tracking-test.mjs: 6/6 cenários PASS.
- git diff --check: PASS.
- A verificação HTTP posterior à mudança do seletor confirmou HTTP 200 para o site institucional e os dois painéis de homologação; a raiz do subdomínio retorna 404. GET em affiliate.php?action=me retorna 405, conforme exigência de POST. Esses resultados não identificam a versão PHP efetivamente executada.
- A imagem do cPanel indica PHP 8.0 selecionado globalmente, mas a versão do runtime efetivo do subdomínio ainda não foi confirmada por endpoint seguro. Não houve teste autenticado porque o hash administrativo permanece vazio e não existe afiliado sintético.
- Permanecem pendentes: testes HTTP autenticados de cadastro/aprovação/primeiro acesso, entrega controlada de e-mail, lint/runtime no PHP 8.0 do servidor e validação funcional do SQLite remoto após publicação.
- Nenhum arquivo foi publicado nesta complementação; nenhum banco remoto foi alterado; nenhum e-mail foi enviado; sem commit ou push.


### Complemento Etapa 61 — testes integrados isolados e confirmação PHP 8.0 (19/12/2026)

- Acesso SSH somente leitura ao host cPanel confirmou PHP CLI 8.0.30 e extensões PDO, pdo_sqlite e sqlite3 disponíveis.
- Os três arquivos alterados (affiliate.php, admin.php, partners-common.php) passaram em php -l executado pelo PHP 8.0.30 do servidor, transmitindo o conteúdo por stdin. Nenhum arquivo remoto foi criado ou alterado.
- Teste HTTP local isolado com PHP 8.3.6 + SQLite temporário: GET action=csrf e POST action=register retornaram HTTP 201; resposta continha status pending_approval sem código, ID ou link; banco confirmou password_hash=NULL e must_change_password=0. Resultado: PASS. O banco e os arquivos temporários foram descartados ao final.
- Regressão partners-tracking-test.mjs: 6/6 PASS; astro check: 0 erros, 0 warnings e 10 hints; lint de 15 arquivos PHP e git diff --check: PASS.
- Consulta remota somente leitura: SQLite de homologação existe, tamanho 266240 bytes, tabela affiliates com zero registros; admin_password_hash não configurado. Nenhum registro ou segredo foi exposto.
- A versão do handler PHP web do subdomínio foi confirmada por resposta HTTP ao endpoint PHP: cabeçalho `X-Powered-By: PHP/8.0.30`; GET retornou 405, conforme o método não permitido. Runtime web PHP 8.0.30: CONFIRMADO.
- Bloqueios reais para teste autenticado: configurar a senha administrativa inicial no arquivo privado da homologação e criar um afiliado sintético de QA com dados fictícios. Não executei essas alterações, não enviei e-mail real e não alterei o SQLite remoto.
- O teste HTTP local de cadastro foi executado integralmente; o teste de primeiro login/troca de senha ainda não foi concluído. A tentativa automatizada seguinte foi bloqueada pela camada de segurança da ferramenta e não foi repetida.
- A Etapa 61 permanece local e não publicada. O commit 42e1dc2 e o deploy de produção referem-se exclusivamente à correção de cookies; os arquivos locais da Etapa 61 permaneceram fora desse commit e do pacote publicado.

## 23. Continuidade da Etapa 61 — backup, migração e conta QA em homologação (20/12/2026)

- Acesso SSH `alllogiconline` confirmado; operações restritas ao subdomínio `partners-homologacao`.
- Backup consistente do SQLite criado antes de qualquer alteração: `/home2/alllogiconline/backups/partners-homologacao-pre-etapa61-20261220-001548.sqlite`.
- SHA-256 do backup: `37e8b4122f8022349407993490d90a41d74aa9cde61f80f742cf6929ddb0b285`.
- Integridade do backup e de uma restauração temporária: `PRAGMA integrity_check = ok`; correspondência das tabelas: PASS. O arquivo temporário de restauração foi removido.
- Lint remoto usando PHP 8.0.30 nos três arquivos API alterados: PASS.
- Migração isolada no SQLite de homologação: adicionada a coluna `must_change_password INTEGER NOT NULL DEFAULT 0`; integridade do banco confirmada; nenhum afiliado preexistente foi alterado.
- Criada uma única conta sintética QA em `pending_approval`, com e-mail reservado `example.invalid`, sem senha/hash e com `must_change_password=0`. Código: `AL-QA261220001612`. Não há envio de e-mail para esse domínio.
- Revalidação local: Astro Check 0 erros, 0 warnings e 10 hints; build padrão 19 páginas; build isolado de homologação 19 páginas; canonical/noindex definidos pelo build de homologação; tracking tests 6/6 PASS; `git diff --check` PASS.
- Tentativa de configurar `admin_password_hash` no arquivo privado foi bloqueada pela camada de segurança antes da execução. O hash permanece vazio; nenhum segredo foi alterado ou exposto.
- A Etapa 61 permanece sem publicação de código no servidor, sem commit/push e sem alteração em produção. A conta QA aguarda configuração administrativa para exercitar aprovação, e-mail controlado, primeiro login e troca obrigatória de senha por HTTP.

### Etapa 61 — publicação controlada em homologação (20/12/2026)

- Autorização recebida para publicar exclusivamente em `partners-homologacao`; produção, Git remoto e containers permaneceram intocados.
- Build Astro isolado para `https://partners-homologacao.alllogiconline.com.br`, com `noindex, follow`: 19 páginas geradas.
- `npx astro check`: 0 erros, 0 warnings e 10 hints preexistentes; `partners-tracking-test.mjs`: 6/6 PASS; `git diff --check`: PASS.
- PHP 8.0.30 do servidor: lint PASS para `affiliate.php`, `admin.php` e `partners-common.php`.
- Pacote único de homologação criado com as quatro páginas do programa, assets necessários, tracking JS e três arquivos PHP da Etapa 61. SHA-256 do pacote: `d949af9edf31aff36c9d1e51ca1727631e96f0a09991992a1bd42d43d40ab657`.
- Backup dos arquivos públicos substituídos: `/home2/alllogiconline/backups/partners-homologacao-pre-etapa61-publish-20261220-1002/public-files.tar.gz`; SHA-256 `3ff7361b3bffd13aa2fb23f44d28cd2db4c33dd47fdcb65731602d4efc6ffd50`. O backup SQLite prévio da Etapa 61 permanece preservado e íntegro.
- Publicação atômica concluída somente no document root da homologação. As quatro rotas retornaram HTTP 200, com canonical do subdomínio e `noindex, follow`.
- Endpoints `affiliate.php?action=csrf` e `admin.php?action=csrf`: HTTP 200. `partners-common.php` e `/api/data/` permanecem protegidos por HTTP 403.
- SQLite remoto: `PRAGMA integrity_check = ok`; conta sintética continua `pending_approval`, sem hash de senha e com `must_change_password=0`. Nenhum e-mail foi enviado e nenhuma aprovação foi executada.
- Permissões do banco preservadas: diretório `data` 0700 e arquivo SQLite 0600.
- A autenticação administrativa e a ação de aprovação via HTTP não foram executadas nesta sessão: a tentativa de chamada automatizada com credencial foi bloqueada pela camada de segurança da ferramenta antes da execução. Por isso, o teste de e-mail controlado e o primeiro login/troca de senha ainda não estão homologados no servidor.
- Arquivos temporários de publicação removidos; backups mantidos para rollback. Nenhum commit, push, deploy de produção, cobrança, chamada Asaas ou reinicialização de container.
- As 12 alterações rastreadas da Etapa 61 permanecem agrupadas como um único changeset local; não foram fragmentadas em commits ou publicações sucessivas.


## Alteração proposta — autoativação de afiliados (20/12/2026)

- O fluxo de cadastro foi alterado localmente para ativar a conta automaticamente, gerar senha provisória aleatória, armazenar somente o hash e enviar as credenciais ao e-mail cadastrado.
- A conta nasce com `status=active` e `must_change_password=1`. O código de afiliado e o link não são retornados pela API de cadastro; o painel permanece bloqueado até a troca obrigatória da senha no primeiro login.
- O registro de auditoria identifica `self_service_registration`. Se `mail()` não aceitar o envio, a ativação é revertida para `pending_approval`, o hash é apagado e o evento `registration_email_failed` é auditado; o endpoint retorna HTTP 503. Essa situação excepcional exige regularização do e-mail, não uma aprovação comercial manual de rotina.
- Frontend, FAQ e Termos foram ajustados para eliminar a promessa de aprovação manual e descrever ativação automática, troca de senha e verificações/suspensões posteriores.
- Smoke test atualizado para cobrir conta ativa sem expor código, rejeição da senha enviada pelo próprio formulário, bloqueio de painel antes da troca e liberação após a troca. O envio real de e-mail não é simulado pelo smoke test.
- Alterações ainda locais; não publicadas em homologação ou produção. Nenhum commit/push executado.


### Reenvio autônomo das instruções de acesso (20/12/2026)

- Incluída na página pública de afiliados uma opção para solicitar novamente as instruções usando o e-mail do cadastro.
- Endpoint resend-access usa CSRF e limitação por combinação de IP/e-mail (3 solicitações por hora; a partir da quarta, bloqueio temporário).
- A resposta é neutra para e-mails inexistentes ou cadastros não elegíveis, evitando enumeração de contas.
- O reenvio só é elegível para contas ainda sujeitas à troca obrigatória de senha ou sem senha definida. Uma senha provisória nova é enviada e, após aceitação do envio, substitui a anterior; a troca continua obrigatória no primeiro acesso.
- A ação é registrada na auditoria. Contas que já concluíram a troca de senha não têm suas credenciais redefinidas por esse formulário.
- Publicado em homologação em 20/12/2026 após backup consistente e validação HTTP; produção, Git remoto e containers permaneceram intocados.


### Publicação da autoativação e do reenvio em homologação (20/12/2026)

- Publicado no host partners-homologacao.alllogiconline.com.br, exclusivamente no document root isolado.
- Backup pré-publicação: /home2/alllogiconline/backups/partners-homologacao-pre-autoapproval-resend-20261220-104032/.
- SHA-256 SQLite: 41dec988f116bc9d8ec0d2046d206f9b794da96755896660e774bbc3c73c7f519c.
- SHA-256 do backup dos arquivos públicos: 02a27e634664f4dfa91a5b4fa9c26dfdbe82ed1fca02201169fd0c973c7f5196.
- Build de homologação: 19 páginas, canonical do subdomínio e noindex, follow.
- PHP 8.0.30: lint dos três arquivos PHP alterados aprovado.
- Quatro rotas: HTTP 200; endpoints CSRF de afiliado/admin: HTTP 200; arquivos PHP comuns e diretório de dados: HTTP 403.
- Endpoint de reenvio testado por HTTP com e-mail inexistente: resposta neutra e positiva, sem envio de e-mail. SQLite permaneceu íntegro (PRAGMA integrity_check=ok).
- O formulário de reenvio está disponível na página pública. A validação do recebimento de e-mail para o endereço QA e o primeiro login continuam dependendo da ação do titular.
- Nenhum e-mail real foi disparado pelo teste, nenhuma conta foi aprovada manualmente, e nenhuma alteração de produção, commit, push, cobrança, chamada Asaas ou reinicialização de container foi realizada.


- Ajuste final do rate limit publicado após novo backup: quarta tentativa por IP/e-mail dentro de uma hora é bloqueada antes de qualquer envio. Backup: /home2/alllogiconline/backups/partners-homologacao-pre-resend-throttle-20261220-104425/; SHA-256 SQLite 000a4ab6ac90f72e77f1bd36744c597ad551b5c74a53f0acf9337cb08e785cb8; SHA-256 dos arquivos públicos 6ff7c5147dc6343ebec26618adf233accdd9f5adce02a01b3fd6e147227696f2.
- Teste HTTP de quatro solicitações com e-mail inexistente confirmou attempts=4 e bloqueio ativo. Nenhum e-mail foi enviado.


### Correção visual do primeiro acesso — 20/12/2026

- A captura enviada revelou que os formulários de troca de senha e login apareciam simultaneamente. A causa era a regra CSS `.partner-login { display: grid }`, que sobrescrevia o atributo HTML `hidden`.
- Corrigido com `.partner-shell [hidden] { display: none !important; }`, preservando o comportamento de alternância controlado pelo JavaScript.
- Build de homologação recompilado (19 páginas); Astro Check e `git diff --check` aprovados.
- Publicada atomicamente apenas a página `/painel-afiliado/` em homologação. Backup pré-publicação: `/home2/alllogiconline/backups/partners-homologacao-pre-hidden-css-20261220-104814/`; SHA-256 SQLite `1508224c5e004b95c6db2f1050b1c9c192dc6705c0b542c912c802a657e60502`; SHA-256 do backup público `e960adca41fb4273765fedc0eb9b668bb30923ccaacbdcc5288ea9e79a78654f`.
- Página retorna HTTP 200, endpoint CSRF HTTP 200 e SQLite `integrity_check=ok`. Produção, Git remoto e containers não foram tocados.


- Correção complementar após captura do navegador: identificada referência a `/_astro/painel-afiliado.BqQeDkuf.css` inexistente porque a publicação anterior atualizou somente o HTML. O CSS versionado correspondente foi publicado atomicamente no diretório `_astro`. Verificado: página HTTP 200, CSS HTTP 200 (6.068 bytes), seletores de layout e `[hidden]` presentes.


### Ajustes de UX do cadastro e confirmação — 20/12/2026

- Removida do formulário de cadastro a observação sobre chave Pix.
- Removida a seção de reenvio de e-mail da tela inicial de cadastro.
- Reposicionada a seção de reenvio para depois do conteúdo de sucesso, dentro do painel exibido somente após cadastro concluído. A ordem passa a ser: confirmação e instruções de primeiro acesso; guia; opção “Não recebeu o e-mail de acesso?”.
- A lógica de reenvio e o endpoint permanecem inalterados.

- Publicação em homologação concluída com backup prévio do SQLite, da página e do conjunto completo de assets Astro. Backup: `/home2/alllogiconline/backups/partners-homologacao-pre-register-ux-20261220-110344/`; SHA-256 do banco `ce9b2d98878f482960e246897fcccd18ce119f1c64f744936a4b11a84297d353`, dos assets `813a3b97e395ac83cc627fd2a9695b9dc9f135409406a4a0f6611bde80f82173`, da página `d9cd364201a1dbad707779d4e737031126f3076ff0a32ee362051f6012dd5a29`. Página pública HTTP 200; API CSRF validada; banco `integrity_check=ok`. Assets `_astro` foram publicados em conjunto com a página para evitar referências CSS/JS ausentes.

- Verificação pós-publicação detectou que o diretório anterior `/afiliados/` ainda permanecia ativo devido ao comportamento de `mv` quando o destino já existe. Corrigido com troca atômica explícita do diretório antigo pelo novo. Verificação no servidor: `success` aparece antes de `resend`, a observação Pix está ausente, HTML e CSS retornam HTTP 200 e o SQLite segue íntegro.


### Melhoria de usabilidade na troca obrigatória de senha — 20/12/2026

- Adicionado campo de confirmação da nova senha no primeiro acesso. A submissão é interrompida no navegador se os valores forem diferentes.
- Adicionadas opções Mostrar/Ocultar para senha provisória, nova senha e confirmação, com estados acessíveis (aria-label e aria-pressed).
- A API continua recebendo apenas a senha provisória e a nova senha; a confirmação é validada no cliente e não é armazenada nem enviada.

- Publicação da tela de primeiro acesso em homologação: página do painel e conjunto Astro de assets substituídos em conjunto após backup. Backup: `/home2/alllogiconline/backups/partners-homologacao-pre-password-confirm-20261220-111217/`; SHA-256 do painel `875ca5cb57d7a567422ffd2afa7573b1159d7eea5a5087c3bc73bec2cecfd068`, assets `366a3cc33be59d2bcffda8ddd5f367433414e63b9e4b9ac012924901893f0f10`, SQLite `5dc38348533aa4db11567f8560a9029af3b4215249ae822ab30b77f2058b0d92`.


### Indicações manuais para PF e PJ e padronização da marca — 20/12/2026

- O formulário de indicação comercial agora permite selecionar Pessoa Jurídica (PJ) ou Pessoa Física (PF).
- PJ: razão social/nome comercial, CNPJ opcional quando houver site/domínio; se não houver CNPJ, site/domínio é obrigatório. CNPJ informado é validado.
- PF: nome completo do profissional, CPF opcional e site/perfil profissional opcional. CPF informado é validado. E-mail e telefone de contato profissional continuam obrigatórios para ambos os tipos.
- O tipo de pessoa é persistido em person_type; registros anteriores permanecem classificados como PJ por compatibilidade. O campo legado company_cnpj armazena o documento informado (CPF ou CNPJ) e a interface administrativa identifica o tipo para exibição.
- Textos visíveis do painel e do conteúdo do programa foram ajustados para identificar a empresa como AllLogic Online. A marca de produto AllLogic Partners e identificadores técnicos não foram renomeados.
- Alteração local; sem migração de dados reais, publicação, commit ou push.


### Ajuste dos campos de indicação PF/PJ — 20/12/2026

- PJ: razão social/nome fantasia, CNPJ obrigatório e validado, campo de site separado e opcional, contato (nome/e-mail/telefone) e produto de interesse.
- PF: nome/nome fantasia, CPF obrigatório e validado, campo de site e campo independente de perfil profissional, contato (nome/e-mail/telefone) e produto de interesse.
- API persiste o perfil profissional em coluna própria (professional_profile) com migração aditiva e apresenta os dados na administração.
- A validação do documento é obrigatória no servidor para ambos os tipos; não depende apenas do atributo HTML required.

### Validação controlada de rastreamento em homologação — 20/12/2026

- Endpoint POST /api/track.php executado em partners-homologacao com o afiliado sintético AL-F4303CD5 e caminho exclusivo /qa-tracking-validation-20261220/; resposta HTTP 200, ok=true, timestamp e prova HMAC presentes.
- O endpoint emitiu os cookies allogic_partner_ref, allogic_partner_ref_clicked_at e allogic_partner_ref_click_proof, com domínio .alllogiconline.com.br, Secure, HttpOnly, SameSite=Lax e validade de 60 dias.
- Consulta read-only ao SQLite de homologação confirmou o afiliado ativo, exatamente um clique de QA persistido e PRAGMA integrity_check=ok. Nenhum registro financeiro foi criado no banco real de homologação.
- SHA-256 do public/scripts/affiliate-tracking.js local e publicado em homologação idênticos: 2251a19c0c30fa08be75a7a45cde8c951e7665cec692746c2d9ee8959347ee37.
- node scripts/partners-tracking-test.mjs: 6/6 cenários PASS, cobrindo captura de ref, persistência/restauração de cookie, timestamp/prova assinada, propagação para os dois hosts Hub, links dinâmicos e rejeição de códigos inválidos.
- Teste financeiro v2 executado em cópia descartável do SQLite de homologação, sem escrever no banco remoto: pagamento sintético BRL 100,00, categoria SaaS, taxa 2.000 bps (20%), comissão calculada e gravada no ledger de R$ 20,00; snapshot econômico persistido; repetição do mesmo evento reconhecida como duplicata sem segundo crédito; integridade da cópia ok.
- Não foi realizada navegação até os hosts Hub, checkout, chamada Asaas ou geração de cobrança. Os hosts Hub atualmente referenciados pelo script são hub.agillex.com.br e hub.alllogiconline.com.br; não foi identificada neste teste uma URL de checkout de homologação isolada. Portanto, a aceitação da atribuição pelo Hub e o fluxo financeiro ponta a ponta continuam pendentes de um endpoint Hub de homologação isolado. Nenhuma operação foi direcionada a produção.

### Integração Hub → Partners verificada por HMAC — 20/12/2026

- O Hub enviou consulta real de atribuição ao endpoint exclusivamente de homologação usando a chave compartilhada já configurada localmente. Resposta HTTP 200: affiliateCode AL-F4303CD5, source last_click, manualLeadFound false. A identidade usada foi sintética e não gerou lead.
- A consulta validou na prática o contrato HMAC, o timestamp e a prova assinada do clique; não foi necessário expor o segredo.
- Suíte completa do Hub: 37 arquivos aprovados, 334 testes PASS e 9 SKIP. Suítes específicas affiliate-referral e affiliate-installment-snapshot: 27/27 PASS.
- Verificação read-only do Compose com o arquivo de ambiente de homologação: PostgreSQL de testes e Redis ativos; Evolution API em estado restarting. Nenhum container foi iniciado, parado ou reiniciado.
- Lacuna para o ciclo financeiro remoto: ALLLOGIC_PARTNERS_WEBHOOK_URL não está configurada no .env.homologacao do Hub. A URL de lookup e a de conversão de lead estão configuradas, mas o callback de eventos financeiros não. Assim, o evento PAYMENT_RECEIVED ainda não pode ser confirmado ponta a ponta pelo Hub nesta configuração.
- O cálculo v2 de comissão, snapshot, ledger e idempotência foi validado em cópia descartável do SQLite da homologação (R$ 100,00 elegíveis × 20% = R$ 20,00), sem gerar comissão fictícia no banco remoto. Não houve chamada Asaas nem pagamento.
- Para concluir o teste financeiro integrado, falta configurar o callback financeiro apontando para https://partners-homologacao.alllogiconline.com.br/api/affiliate-event.php e aplicar a configuração ao processo de homologação do Hub. A aplicação dessa alteração exigiria reiniciar/recriar o serviço do Hub; nenhum reinício foi feito.

### Página dedicada de reenvio do e-mail de acesso — homologação — 20/12/2026

- Adicionado o link “Não recebi o e-mail! Clique aqui” imediatamente abaixo de “Já sou afiliado? Acessar painel” na seção de cadastro.
- Criada a rota `/reenvio-acesso-afiliado/`, com formulário próprio para informar o e-mail cadastrado e solicitar o reenvio das instruções de acesso. O formulário usa CSRF, validação de e-mail e o endpoint existente `action=resend-access`; a resposta é genérica para impedir enumeração de contas.
- Removido o formulário de reenvio da tela de cadastro e da tela de confirmação de cadastro. A tela principal fica dedicada ao credenciamento.
- API passou a montar o link do painel conforme o host da requisição: homologação envia `https://partners-homologacao.alllogiconline.com.br/painel-afiliado/`; produção continua usando `https://alllogiconline.com.br/painel-afiliado/`.
- Build Astro: 20 páginas. `astro check`: 0 erros, 0 warnings, 10 hints. Testes de tracking: 6/6 PASS. PHP 8.0.30 remoto: lint de `affiliate.php` aprovado. `git diff --check` aprovado.
- Backup pré-publicação criado em `/home2/alllogiconline/backups/partners-homologacao-pre-resend-page-20261220-123234/`; integridade do backup SQLite `ok`. Hashes arquivados em `SHA256SUMS`.
- Publicação isolada concluída em `partners-homologacao`: `/afiliados/`, `/reenvio-acesso-afiliado/` e `/painel-afiliado/` HTTP 200; endpoint CSRF HTTP 200. Teste de solicitação com e-mail sintético inexistente retornou HTTP 200 e mensagem genérica; nenhum e-mail foi enviado nesse teste.
- Nenhum cadastro, senha, usuário ou dado de teste foi copiado para produção. Nenhuma alteração de produção, commit ou push foi realizada.
- O callback financeiro do Hub continua pendente. A inspeção dos Compose locais encontrou apenas `homologacao-postgres`, `homologacao-redis` e `evolution-api`; não há serviço Hub de homologação ativo para receber a variável nem ser reiniciado. Não reiniciei serviços. A aplicação do callback deve aguardar a instância isolada do Hub estar disponível.

### Correção de posição do link e disponibilização do Hub isolado — 20/12/2026

- Corrigido o CSS dos links de acesso: ambos agora são elementos flex em bloco, ocupando linhas separadas; “Não recebi o e-mail! Clique aqui” fica abaixo de “Já sou afiliado? Acessar painel”.
- Build Astro: 20 páginas. astro check: sem erros; avisos/hints existentes não relacionados à alteração.
- Nova publicação estática exclusiva em partners-homologacao, com backup integral anterior em /home2/alllogiconline/backups/partners-homologacao-pre-link-layout-20261220-124451/. Rotas /afiliados/ e /reenvio-acesso-afiliado/ HTTP 200. CSS servido contém display:flex e width:fit-content no seletor do link.
- Instância isolada do Agillex Hub iniciada em container agillex-hub-homologacao-local, limitada a 127.0.0.1:3310 (não exposta à Internet nem roteada pelo Traefik).
- PostgreSQL de homologação homologacao-postgres iniciado após backup completo em agillex-hub/backups/pre-hub-isolated-start-20261220.sql, SHA-256 ed8921484b7f32c06029161450d4d60776a0ab447e533e6dbbb31dba3d86c041. Criado usuário DB dedicado partners_hub_app com privilégios no banco isolado; senha mantida apenas em .env.hub-local (modo 0600 e ignorado pelo Git).
- Conectividade confirmada de dentro do container para homologacao_db como partners_hub_app; 26 tabelas públicas presentes. Hub: /login HTTP 200, /api/auth/me HTTP 401 sem sessão (esperado), /api/webhooks/asaas GET HTTP 405 (método não permitido, esperado). Callback financeiro do Partners acessível via TLS; GET retornou HTTP 405 conforme contrato POST.
- Variáveis de homologação carregadas no processo: callback affiliate-event.php, lookup e conversão de leads apontam para partners-homologacao; segredo HMAC e token de webhook estão configurados. Valores secretos não foram exibidos.
- Testes unitários específicos de afiliados: affiliate-referral e affiliate-installment-snapshot, 27/27 PASS. Não foi executado teste de integração que apaga organizações/leads/auth.users no banco de homologação.
- A construção padrão via Dockerfile falhou em npm ci por conflito de peer dependency (Vitest 5.1.0 exige @types/node 22+ e projeto declara 20). Para manter o projeto sem alteração de dependências, a instância foi iniciada a partir do artefato standalone Next.js já gerado em 17/12, usando imagem runtime temporária. A atualização do build Next e correção definitiva do Dockerfile/versões permanecem pendentes.
- Nenhum checkout foi enviado ao Asaas, nenhum pagamento/cobrança foi criado, nenhum evento financeiro POST foi disparado e nenhum crédito foi lançado. Nenhum dado de teste foi enviado a produção. Sem commit, push ou deploy de produção.
