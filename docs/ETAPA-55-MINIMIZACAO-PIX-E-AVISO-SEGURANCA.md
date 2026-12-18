# Etapa 55 — Minimização de dados Pix e aviso de segurança

Data: 17/12/2026
Estado: implementada e validada localmente; não publicada.

## Decisão aplicada

A chave Pix deixou de ser exigida no pedido público de participação. Ela só pode ser cadastrada após a aprovação do afiliado, no painel autenticado.

Toda alteração efetiva de tipo/chave Pix exige confirmação da senha atual. Após a alteração, a aplicação registra um aviso transacional destinado ao e-mail cadastrado.

## Cadastro público

- Removidos os campos de tipo e chave Pix do formulário Astro, da interface de conteúdo e do payload enviado pelo navegador.
- O endpoint de cadastro ignora valores Pix enviados por clientes antigos ou payloads manipulados.
- Novos registros são criados com pix_key vazio e pix_type cpf apenas como valor inicial compatível com o schema.
- A senha continua sendo armazenada com password_hash(PASSWORD_DEFAULT).
- A confirmação informa que a chave será solicitada no painel após aprovação.

## Painel e reautenticação

- O painel permite preencher a chave Pix depois da aprovação.
- A API compara o tipo/chave atual com o novo valor; se houver mudança, valida password_verify() contra o hash cadastrado.
- Senha incorreta retorna HTTP 401 e não altera a chave.
- Atualização somente de telefone não exige senha atual quando não há alteração Pix.
- Se ainda não houver chave Pix, o telefone pode ser atualizado sem cadastrar uma chave.
- Remoção direta de chave já cadastrada não é permitida pelo formulário; solicita-se atendimento à equipe para evitar retirada acidental do destino de repasse.
- A auditoria diferencia affiliate_pix_key_changed e affiliate_profile_updated, sem incluir a chave completa.

## Aviso transacional por e-mail

- Criada a tabela aditiva affiliate_security_notifications no bootstrap SQLite.
- Atualização do perfil, auditoria e enfileiramento do aviso ocorrem na mesma transação.
- O envio é tentado imediatamente após o commit.
- A fila guarda destinatário, tipo da chave e somente os quatro últimos caracteres; nunca armazena a chave Pix integral.
- O corpo do e-mail informa data/hora, tipo e identificação parcial; orienta o titular a contatar contato@alllogiconline.com.br se não reconhecer a alteração.
- Falhas de transporte permanecem pendentes com backoff exponencial, até cinco tentativas.
- Claims processing abandonados por mais de 15 minutos são recuperados; tentativas esgotadas passam a failed.
- Worker CLI: scripts/process-partner-security-notifications.php.

## Política de Privacidade e conteúdo

- Política de Privacidade atualizada: a chave Pix é solicitada somente após a aprovação, no painel autenticado, e usada para os repasses.
- Incluída a descrição de reautenticação e aviso por e-mail, sem exposição da chave integral.
- Página pública de afiliados e FAQ agora explicam quando a chave será solicitada.
- Removidos da estrutura de conteúdo os campos Pix que não são mais exibidos no cadastro.

## Operação de notificações

A aplicação tenta enviar o aviso imediatamente. Para reprocessar falhas de transporte, o worker deve ser agendado no cPanel depois da publicação e homologação.

Modelo de cron (substituir os placeholders pelos caminhos confirmados no cPanel; não executar literalmente sem confirmar os caminhos):

~~~cron
*/5 * * * * <PHP_CLI_ABSOLUTO> /home2/alllogiconline/private/partners-cli/process-partner-security-notifications.php 20 >> /home2/alllogiconline/private/partners-cli/partners-security-notifications.log 2>&1
~~~

O worker é exclusivamente CLI. Na publicação, copiá-lo para /home2/alllogiconline/private/partners-cli/process-partner-security-notifications.php; o script localiza a API em public_html/api/. A configuração do cron não foi realizada nesta etapa. mail() confirmar aceitação pelo MTA não garante entrega na caixa de entrada; monitorar a fila e os logs na homologação. O transporte tem semântica at-least-once: se o MTA aceitar a mensagem e o processo cair antes de marcar sent, a recuperação poderá reenviar o aviso.

## Validação local

- PHP 7.4.33 e PHP 8.4: teste da fila e da lógica de perfil — 19/19 verificações PASS em cada versão.
- PHP 7.4.33 e PHP 8.4: teste de bootstrap/migration — 8/8 verificações PASS em cada versão.
- Regressão completa das seis suítes Partners: 105/105 verificações PASS em cada versão.
- Lint de todos os 28 arquivos PHP em public/api e scripts: 28/28 PASS nas duas versões.
- Worker CLI testado em estrutura simulada de cPanel, com API em public_html/api e worker em private/partners-cli: 1/1 envio simulado PASS.
- Build Astro: 19 páginas geradas; build concluído.
- git diff --check: PASS.
- Testes de transporte usam callback simulado; nenhum e-mail real foi enviado.

## Backup e rollback

Backup pré-alteração:
backups/etapa55-pix-stepup-outbox-20261217-230404

Inclui cópias pré-etapa dos arquivos PHP, Astro, conteúdo, CSS, testes e documentação alterados.

Rollback exclusivamente local: restaurar os arquivos de aplicação a partir do backup. A tabela da fila é aditiva; se uma versão futura já tiver sido publicada e contiver notificações, não apagar a tabela nem seus registros no rollback de código.

## Limites e pendências

- Alteração somente no checkout local.
- Não foram alterados registros Pix existentes nem dados de afiliados.
- Nenhuma chave Pix real foi consultada.
- Nenhum banco remoto, e-mail real, MTA de produção ou cron foi acessado/configurado.
- Sem commit, push, deploy ou restart.
- Antes da publicação: homologar cadastro sem Pix, aprovação, primeiro login, cadastro/alteração com senha válida, rejeição de senha inválida, envio real controlado e recuperação de falha do worker.
- O campo affiliates.pix_key permanece armazenado no SQLite conforme o modelo existente; esta etapa não implementa criptografia em repouso nem migração de chaves já armazenadas.

## Complemento de homologação e revalidação remota — 18/12/2026

### Homologação adicional da API local

Foi executado um teste HTTP integrado em cópia temporária de `public/api/`, container PHP 8.4.28 e SQLite descartável. O transporte foi configurado para falhar deliberadamente (`/bin/false`), sem envio de e-mail real.

- **19/19 verificações integradas aprovadas**, cobrindo cadastro sem Pix, compatibilidade com clientes legados, aprovação, login, step-up, persistência, outbox mascarada, retry e bloqueio de remoção.
- As seis suítes Partners executadas novamente totalizaram **103 verificações PASS** (notificações 18, payout 10, leads 30, migration 7, eventos 27 e finanças 11). A regressão completa 105/105 em PHP 7.4 e 8.4 já está registrada na validação principal acima.
- PHP 7.4: lint dos seis arquivos centrais da API/worker/liquidação: PASS.
- Build Astro: 19 páginas geradas, PASS; `git diff --check`: PASS.

### Revalidação somente leitura do cPanel de homologação

- DNS A de `partners-homologacao.alllogiconline.com.br`: `177.104.163.165`.
- TLS validado pelo cliente HTTPS e OpenSSL, cadeia verificada (`Verify return code: 0`).
- `/afiliados/`, `/painel-afiliado/`, `/painel-admin-afiliados/` e `/termos-de-afiliados/`: HTTP 200.
- `/api/partners-common.php` e `/api/data/`: HTTP 403.
- Document root `/home2/alllogiconline/partners-homologacao/public`, modo 0750.
- Configuração privada `partners-config.php`: presente, modo 0600; conteúdo não foi lido.
- PHP CLI remoto: 7.4.33; extensões PDO SQLite, SQLite3, cURL, OpenSSL e mbstring presentes.
- SQLite remoto existe, modo 0600, diretório `data` modo 0700. Consulta somente a metadados de schema confirmou zero afiliados e ausência da tabela `affiliate_security_notifications`; nenhum registro pessoal foi consultado.
- Os hashes dos cinco arquivos PHP publicados (`affiliate.php`, `affiliate-event.php`, `admin.php`, `track.php`, `partners-common.php`) divergem das versões locais atuais; `partners-security-notifications.php` está ausente no servidor. Portanto, o pacote remoto é anterior à Etapa 55.
- `crontab -l` da conta `alllogiconline`: vazio.

A consulta remota foi estritamente de leitura: nenhum arquivo, configuração, banco, cron, webhook, e-mail ou serviço foi alterado. Nenhuma chamada à API que inicializasse ou modificasse o banco foi feita.

### Parecer atualizado

DNS/TLS e páginas estáticas da homologação estão acessíveis. Entretanto, a API remota não contém a Etapa 55, a outbox não existe no banco remoto e o worker não está agendado. A homologação ponta a ponta permanece bloqueada até preparar e publicar o pacote atualizado na área isolada, criar/validar a tabela por bootstrap controlado, configurar o worker e testar entrega de e-mail. Isso não autoriza corte de produção.
## Complemento — portabilidade dos workers cPanel (18/12/2026)

Foi adicionado `scripts/partners-cli-bootstrap.php` para resolver a pasta da API por caminho local, produção ou override absoluto `ALLLOGIC_PARTNERS_API_DIR`. Quando o override é definido e inválido, o helper falha fechado sem procurar outra instalação.

Os seis scripts CLI (workers de leads e segurança, gestão, ativação legada, lançamento manual e liquidação) agora usam o helper. O worker de leads recebeu guarda CLI explícita. Em homologação, o cron deverá definir `ALLLOGIC_PARTNERS_API_DIR=/home2/alllogiconline/partners-homologacao/public/api`; a pasta privada e o cron ainda não foram criados.

Validação complementar: 3/3 testes do helper em PHP 7.4 e 8.4; estrutura cPanel simulada aprovou execução dos dois workers com fila vazia, listagem administrativa vazia e relatório de liquidação sem afiliados elegíveis; acesso HTTP ao worker de leads retornou 404. Nenhum e-mail, payout ou cron real foi executado.