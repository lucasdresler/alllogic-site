# Etapa 54 — Auditoria de minimização de dados cadastrais e segurança Pix

Data: 17/12/2026
Estado: auditoria somente leitura concluída; alteração funcional depende de decisão de política.

## Achados confirmados

### 1. Chave Pix coletada antes da aprovação

- O formulário público AffiliatesRegisterSection.astro exige tipo e chave Pix já na solicitação inicial.
- O JavaScript envia pixType e pixKey ao endpoint de cadastro e mantém a chave no estado da confirmação.
- affiliate.php?action=register rejeita cadastro sem chave e grava o valor diretamente em affiliates.pix_key.
- O campo SQLite é TEXT NOT NULL e não há criptografia de aplicação nessa coluna.
- O cadastro inicia em pending_approval; o acesso ao painel só é permitido quando status é active.
- Portanto, a chave Pix é armazenada antes de a AllLogic aprovar a participação e antes de existir saldo elegível para repasse.

### 2. A chave Pix pode ser alterada sem reautenticação

- O painel permite alterar telefone, tipo e chave Pix.
- A ação profile exige sessão autenticada e CSRF, mas não solicita a senha atual.
- A atualização é auditada em affiliate_admin_audit, porém não foi encontrado aviso transacional ao e-mail cadastrado nem período de espera antes de a nova chave ser usada em um payout.
- Em caso de sessão comprometida, um invasor poderia tentar redirecionar futuros pagamentos para outra chave.

### 3. Há mecanismo existente para postergar o cadastro da chave

- O painel de afiliado já possui formulário e endpoint profile para cadastrar/alterar a chave após autenticação.
- ap_current só permite acesso a afiliados ativos.
- O validador ap_partners_pix_key_is_valid rejeita chave vazia.
- settle-commissions.php valida a chave antes de registrar a transferência; chave ausente/inválida interrompe a operação e preserva o saldo.
- Assim, tecnicamente é possível não coletar Pix na inscrição e exigir seu cadastro depois da aprovação, sem permitir payout com chave vazia.

### 4. Senha de acesso

A senha inicial é enviada pelo navegador e armazenada como password_hash usando PASSWORD_DEFAULT; não é gravada em texto puro. Ela é necessária para o afiliado acessar o painel depois da aprovação. Não confundir o hash da senha com a chave Pix, que hoje é persistida diretamente.

## Recomendação de engenharia e privacidade

1. Remover tipo/chave Pix do formulário de solicitação inicial e do payload de register.
2. Manter a coluna pix_key compatível com o schema atual, usando valor vazio até o afiliado aprovado informar a chave no painel.
3. Manter o payout bloqueado enquanto a chave estiver ausente/inválida; o validador e o CLI atuais já fazem isso.
4. Ao definir ou alterar a chave no painel, exigir confirmação da senha atual (step-up authentication).
5. Enviar aviso para o e-mail cadastrado quando a chave for alterada, sem incluir a chave completa no conteúdo do e-mail.
6. Avaliar um período de segurança antes de permitir payout para uma chave recém-alterada; a duração e exceções devem ser aprovadas como política operacional.

A recomendação reduz a coleta antecipada e mitiga alteração indevida do destino de pagamentos. Não implica alterar taxas, elegibilidade, status de afiliado ou regras financeiras.

## Dependência de decisão

A mudança altera o formulário público e o contrato de cadastro. Não foi implementada nesta etapa para não escolher unilateralmente a política de coleta e os controles de alteração de chave.

## Limites desta auditoria

- Somente leitura; nenhum arquivo de aplicação foi alterado.
- Nenhuma chave Pix, conta ou dado pessoal real foi consultado.
- Nenhum banco, payout, e-mail, cron ou ambiente remoto foi acessado.
- Backup documental pré-atualização:
  backups/etapa54-affiliate-data-minimization-<timestamp>

## Atualização posterior — Etapa 55 (18/12/2026)

A auditoria desta etapa foi seguida por implementação local, agora registrada em `docs/ETAPA-55-MINIMIZACAO-PIX-E-AVISO-SEGURANCA.md`. A revisão confirmou que o cadastro público não solicita Pix, novos registros recebem chave vazia, o painel exige senha atual para cadastrar/alterar a chave e a outbox de segurança envia aviso mascarado. Homologação integrada: 19/19 verificações; suítes PHP relacionadas: 103/103; build Astro: 19 páginas geradas.

A auditoria original permanece preservada como registro histórico. Não houve alteração em produção, banco remoto, e-mail real, payout, cron, deploy, commit ou push. O período de espera após alteração de chave continua sem definição; armazenamento em repouso segue sem criptografia de aplicação; registros históricos não foram limpos; cron do worker e entrega real de e-mail seguem pendentes.