# AllLogic Partners — Painel do Afiliado

## Escopo implementado

- Cadastro de afiliado com senha, validação de dados, aceite explícito e sessão autenticada.
- Painel em Astro na rota `/painel-afiliado/`, com link individual, cliques, pagamentos confirmados e comissões pendentes/pagas.
- API PHP com PDO SQLite, sessões HttpOnly/Secure/SameSite, CSRF e limitação de tentativas de login.
- Registro de cliques, cookie de atribuição de 60 dias e encaminhamento do código para links de checkout do Agillex Hub.
- Recepção de eventos financeiros assinados do webhook/outbox do Agillex Hub.
- Registro idempotente de comissões e estornos.
- Registro auditável de lotes de repasse Pix e ferramenta CLI para fechamento mensal, respeitando saldo mínimo de R$ 100,00.
- Migração única dos cadastros antigos em `affiliates.json`.

O Pix continua sendo transferido manualmente pela equipe financeira. Após confirmar a transferência, a equipe registra a baixa pela ferramenta CLI `settle-commissions.php`; o lote e a referência Pix ficam auditáveis no banco. O sistema não movimenta dinheiro.

## Arquitetura

- Frontend institucional: Astro estático, rota `/painel-afiliado/`.
- API do afiliado: PHP em `public/api/`.
- Persistência do painel: SQLite em `public/api/data/partners.sqlite`.
- Origem dos pagamentos: Asaas, processado pelo Agillex Hub.
- Transporte de eventos: Transactional Outbox do Hub para `/api/affiliate-event.php`, com HMAC-SHA256 e timestamp de validade curta.
- Cookie de atribuição: `alllogic_partner_ref`, validade de 60 dias no domínio `.alllogiconline.com.br`; no checkout do Hub, o código é transportado na URL e armazenado em cookie separado no domínio `.agillex.com.br`.
- Dados legados: importação única de `public/api/data/affiliates.json`.

## Endpoints

| Endpoint | Método | Finalidade |
|---|---|---|
| `/api/affiliate.php?action=csrf` | GET | Inicializa sessão e fornece token CSRF |
| `/api/affiliate.php?action=register` | POST | Cadastra afiliado e autentica a sessão |
| `/api/affiliate.php?action=login` | POST | Autentica afiliado |
| `/api/affiliate.php?action=profile` | POST | Atualiza telefone e dados Pix; exige senha atual quando a chave Pix muda |
| `/api/affiliate.php?action=dashboard` | POST | Retorna perfil, cliques, pagamentos e comissões |
| `/api/affiliate.php?action=logout` | POST | Encerra sessão |
| `/api/track.php` | POST | Registra clique e cookie de atribuição |
| `/api/affiliate-event.php` | POST | Recebe eventos financeiros assinados do Hub |

O arquivo `partners-common.php` contém funções compartilhadas e é bloqueado para acesso HTTP direto. O diretório `api/data` recebe regra de negação de acesso e permissão restrita.

## Persistência local

### affiliates

Código, dados cadastrais, chave Pix (informada somente após aprovação), hash de senha, situação e datas. Novos cadastros mantêm pix_key vazio até o afiliado aprovado preencher o painel. Senhas são armazenadas com `password_hash()`; a API nunca retorna o hash.

### referral_clicks

Afiliado, página de entrada, domínio de origem e data/hora. Não armazena IP do visitante.

### affiliate_commissions

Uma linha por pagamento Asaas, com valor bruto, categoria, percentual, comissão calculada, status e datas. O identificador do pagamento é único para impedir duplicidade entre eventos `PAYMENT_CONFIRMED` e `PAYMENT_RECEIVED`.

### affiliate_payouts

Registra cada repasse por afiliado e período, valor total, quantidade de comissões, referência da transferência Pix e data do pagamento. Cada afiliado possui no máximo um lote por período. As comissões vinculadas ao lote mudam para `paid` sem sobrescrever a data original de liquidação do cliente.

### affiliate_event_receipts

Registra os IDs dos eventos recebidos. O endpoint é idempotente e não reaplica um evento já processado.

### affiliate_security_notifications

Transactional Outbox para avisos de segurança após cadastro/alteração de chave Pix. A fila armazena o e-mail destinatário, tipo e apenas os quatro últimos caracteres da chave; não copia a chave integral. O envio é tentado imediatamente e falhas podem ser recuperadas pelo worker CLI scripts/process-partner-security-notifications.php, com até cinco tentativas e backoff exponencial. Na implantação cPanel, copiar o worker para /home2/alllogiconline/private/partners-cli/ e agendá-lo no cron; o script resolve a API em public_html/api/.

### app_meta / auth_throttle

Controlam a migração única do JSON legado e a limitação de tentativas de autenticação.

## Integração com Agillex Hub

O Hub grava o código de afiliado no workspace de trial e na intenção de upgrade. Em contratações diretas, grava a referência do afiliado associada ao pagamento ou assinatura Asaas. Para hospedagem, o código também é incluído como sufixo da `externalReference` sem alterar o prefixo `hosting:plano:domínio`, preservando a validação de provisionamento e oferecendo fallback caso o vínculo auxiliar não seja gravado. O webhook resolve essa referência e adiciona um efeito `affiliate_commission` à Transactional Outbox. O worker transmite o evento ao endpoint PHP usando HMAC-SHA256.

Eventos aceitos:
- `PAYMENT_CONFIRMED`
- `PAYMENT_RECEIVED`
- `PAYMENT_REFUNDED`

A confirmação cria comissão pendente; o estorno reverte a comissão do pagamento. IDs de evento e pagamento impedem duplicidade.

### Configuração privada obrigatória

No servidor cPanel, o segredo não deve ficar dentro de `public_html`. Copie o exemplo `scripts/partners-config.example.php` para:

`/home2/alllogiconline/partners-config.php`

Substitua o placeholder por um segredo aleatório forte. O mesmo valor deve ser definido no ambiente do Agillex Hub em `ALLLOGIC_PARTNERS_WEBHOOK_SECRET`. A URL do receptor no Hub deve ser `https://alllogiconline.com.br/api/affiliate-event.php`.

Não publique a integração até que migration, URL e segredo estejam configurados nos dois lados.

## Regras de comissão aplicadas

Base de cálculo: documento homologado `SGA/06-Comercial/parcerias/PROGRAMA-DE-PARCEIROS-E-AFILIADOS.md`.

| Categoria | Comissão aplicada |
|---|---:|
| Família Agillex SaaS | 20% recorrente por pagamento confirmado |
| Hospedagem gerenciada cPanel | 20% recorrente por pagamento confirmado |
| Criação de sites/landing pages | 20% pontual |
| Sistemas sob medida/automações | 15% pontual |

O Hub envia eventos para os seis produtos da Família Agillex (Agenda, Atende, Hub/Combo, Cobrança, Reputação e GED) e para hospedagem gerenciada. Os seis produtos da Família Agillex recebem comissão SaaS de 20%; domínios não recebem comissão automática. Sites e sistemas sob medida exigirão origem de cobrança própria. VPS e nuvem dedicada gerenciada: 20% recorrente mensal sobre cada mensalidade elegível efetivamente recebida e liquidada.

**Harmonização publicada em 20/12/2026:** `src/content/termos.ts` e a rota `/termos-de-uso/` refletem a matriz homologada do SGA. Os Termos do Programa em `/termos-de-afiliados/` estão na versão 1.1. A página `/afiliados/` e os receptores financeiros PHP também foram atualizados em produção. Minutas anteriores com 20% geral ou 10% para Sistemas sob Medida não devem ser reutilizadas.

## Cadastros legados

Os registros importados do JSON antigo recebem status `legacy_pending` porque não tinham senha. A ativação é feita por operador com SSH. Copie `scripts/activate-legacy-affiliate.php` para a pasta pessoal da conta cPanel (fora de `public_html`) e execute-o em terminal interativo:

`php ~/activate-legacy-affiliate.php`

O script procura `public_html/api/partners-common.php`, exige terminal capaz de ocultar a senha e ativa exclusivamente registros `legacy_pending`. Não há recuperação baseada apenas em código público de afiliado.

## Teste integrado da API

O script `scripts/partners-smoke-test.py` valida cadastro, sessão, cliques, assinatura HMAC, idempotência, comissão de 20% e estorno. Ele recusa qualquer URL que não seja localhost. Foi executado com sucesso em servidor PHP isolado e banco SQLite temporário: cadastro, dashboard, tracking, evento assinado, duplicidade, cálculo de 20%, estorno e logout passaram. Execute apenas contra uma cópia temporária da API e um banco SQLite descartável, com `ALLLOGIC_PARTNERS_WEBHOOK_SECRET` configurada no processo PHP.

## Implantação e segurança

- O build gera a página estática e copia os endpoints PHP para `dist/api/`.
- O deploy deve preservar `public_html/api/data/` e o banco SQLite.
- O banco deve permanecer inacessível por HTTP e com diretório restrito.
- A migration do Hub deve ser aplicada antes de publicar a versão do webhook/checkout.
- As variáveis `ALLLOGIC_PARTNERS_WEBHOOK_URL` e `ALLLOGIC_PARTNERS_WEBHOOK_SECRET` são obrigatórias no Hub.
- O segredo correspondente deve ficar em arquivo privado fora de `public_html` no cPanel.
- Não realizar deploy até validar o fluxo completo em homologação.

## Limitações restantes

- Ainda não há painel web administrativo para aprovar afiliados ou tratar ajustes manuais; a baixa financeira é feita por CLI restrita ao terminal do servidor.
- A comissão fica pendente até conciliação/fechamento; não há transferência Pix automática no dia 10.
- Não existe fluxo de recuperação de senha por e-mail.
- O afiliado pode editar telefone e cadastrar/alterar a chave Pix pelo painel. Mudanças de Pix exigem a senha atual e geram aviso ao e-mail cadastrado; remoção de chave existente depende de atendimento administrativo.
- O worker de avisos de segurança precisa de cron cPanel para retries periódicos; a tentativa imediata é feita na requisição de alteração. O cron ainda não foi configurado.
- Estorno parcial ainda não é rateado proporcionalmente; o evento `PAYMENT_REFUNDED` reverte a comissão integral do pagamento. Validar o comportamento de estornos parciais do Asaas antes de habilitar esse cenário.
- Contas legadas exigem ativação administrativa.
- A integração precisa de teste ponta a ponta com Asaas Sandbox antes de produção.

## Fechamento e baixa de comissões

Copie `scripts/settle-commissions.php` para a pasta pessoal da conta cPanel, fora de `public_html`, e execute via SSH. Para listar afiliados com saldo acumulado de pelo menos R$ 100,00 até o fechamento: `php ~/settle-commissions.php report AAAA-MM [DATA_FECHAMENTO]`. O script usa por padrão o último dia de segunda a sexta; informe `DATA_FECHAMENTO` explicitamente quando um feriado bancário antecipar o fechamento. Consulte os dados de pagamento de um afiliado em terminal SSH com `php ~/settle-commissions.php show AL-CODIGO` (a chave Pix é exibida somente nessa consulta restrita). Depois de efetuar a transferência Pix manual, registre-a com `php ~/settle-commissions.php pay AAAA-MM AL-CODIGO REFERENCIA_PIX [DATA_FECHAMENTO]`; o script exige confirmação literal `PAGO`, cria lote único por afiliado/período e vincula as comissões. O saldo abaixo do mínimo permanece pendente e acumula para o período seguinte.
