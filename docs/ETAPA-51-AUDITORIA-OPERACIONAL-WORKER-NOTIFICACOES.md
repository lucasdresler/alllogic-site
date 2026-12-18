# Etapa 51 — Auditoria operacional do worker de notificações

Data: 17/12/2026
Estado: auditoria local concluída; sem alteração de código ou operação remota.

## Escopo inspecionado

- `scripts/process-partner-lead-notifications.php`
- `public/api/partners-common.php`
- `public/api/partners-leads.php`
- testes `scripts/tests/partners-leads-test.php`
- documentação de operação, status e backlog.

## Concorrência: decisão técnica

Não foi adicionado lock global com `flock()`.

A fila já utiliza reivindicação atômica por registro: o worker só muda `pending` para `processing` por UPDATE condicional dentro de transação e só considera a tarefa reivindicada quando `rowCount() === 1`. Se duas execuções selecionarem o mesmo ID, apenas uma consegue reivindicá-lo; a outra não envia aquela notificação. A restrição de unicidade por lead/evento também impede enfileiramento duplicado do mesmo evento.

Um lock global serializaria todos os workers, mas não acrescentaria idempotência ao transporte de e-mail e poderia impedir processamento paralelo legítimo. Portanto, não foi considerado necessário para a segurança atual da fila.

## Limite residual

A recuperação considera abandonado um claim com mais de 15 minutos. Se o processo permanecer vivo, mas bloqueado no transporte de e-mail por período superior a esse limite, outra execução poderá recuperar a tarefa e, em cenário extremo, ocorrer envio duplicado. A entrega por `mail()` permanece at-least-once: não há transação distribuída entre SQLite e MTA.

A reivindicação condicional protege contra concorrência normal; não transforma o envio SMTP em exactly-once. Um lock global também não resolveria a janela de falha após o MTA aceitar a mensagem e antes de o banco marcar `sent`.

## Armazenamento e permissões

- O bootstrap cria `public/api/data` com modo solicitado 0700 e aplica chmod 0600 ao SQLite.
- O diretório recebe regra `.htaccess` de negação HTTP.
- A pasta de dados não existia no checkout inspecionado, portanto nenhum banco foi aberto ou criado nesta auditoria.
- O script deve ser chamado explicitamente pelo interpretador PHP CLI; o bit executável não é necessário quando o comando é `php caminho/script.php`.
- As permissões observadas no checkout local não comprovam as permissões do cPanel/produção. Elas precisam ser verificadas no ambiente publicado antes da ativação.

## Cron e pré-requisitos

A recomendação documental continua sendo execução a cada cinco minutos, somente depois da publicação autorizada e da confirmação de:
1. caminho absoluto do site publicado;
2. caminho do PHP CLI compatível com a versão configurada para o site;
3. acesso do usuário do cron ao SQLite e ao diretório privado;
4. disponibilidade e configuração de `mail()`/MTA;
5. SPF, DKIM, DMARC e remetente institucional;
6. endereço de teste autorizado para validar entrega real.

O comando-base continua sendo:

```sh
/caminho/confirmado/php /caminho/absoluto/do/site/scripts/process-partner-lead-notifications.php
```

Não foi possível confirmar o PHP CLI neste dispositivo: nenhum dos binários `php`, `php74`, `php82`, `php83` ou `php84` foi encontrado no PATH. Isso não informa a disponibilidade no cPanel.

## Validações e limites desta etapa

- Revisão estática do fluxo de claim, retry, recuperação e limites de tentativas: concluída.
- Testes existentes cobrem envio simulado, retry, recuperação e bloqueio da sexta tentativa.
- Nenhum teste foi executado contra banco persistente.
- Nenhum arquivo de produção foi lido ou alterado.
- Nenhum cron foi criado; nenhum e-mail foi enviado.
- Sem alteração de código, banco, segredo, commit, push, deploy ou restart.

## Backup e rollback

Backup documental pré-atualização:
`backups/etapa51-worker-operational-audit-<timestamp>`

Como esta etapa atualiza apenas documentação, rollback documental consiste em restaurar os três arquivos copiados para o backup. Não há rollback de código ou banco nesta etapa.
