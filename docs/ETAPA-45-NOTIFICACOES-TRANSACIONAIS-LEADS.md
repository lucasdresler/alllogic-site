# Etapa 45 — Notificações transacionais de leads

Data: 17/12/2026  
Estado: implementada localmente; cron e entrega real pendentes.

## Desenho

A fila affiliate_manual_lead_notifications é criada pelo bootstrap do Partners. Registra lead_id, affiliate_id, event_type, estado, tentativas e timestamps; não duplica e-mail, nome do prospect, corpo de mensagem ou justificativa interna.

A fila recebe eventos dentro da transação de negócio:
- submitted: protocolo recebido;
- accepted: indicação aprovada;
- rejected: indicação não aprovada, sem revelar motivo interno;
- expired: fim da proteção;
- converted: conversão confirmada.

O envio é executado por scripts/process-partner-lead-notifications.php. O worker consulta o e-mail atual do afiliado, monta a mensagem a partir do protocolo e do tipo de evento e usa mail() do PHP. A implementação inclui claim condicional, recuperação de claims interrompidos há mais de 15 minutos, até cinco tentativas e backoff exponencial. Como o transporte SMTP/mail() não oferece idempotência transacional com SQLite, uma interrupção após o provedor aceitar o e-mail e antes de marcar `sent` pode causar reenvio após a recuperação; a entrega é at-least-once, não exactly-once.

## Operação

Agendar no cron do cPanel a cada cinco minutos, usando o binário PHP configurado para o site e o caminho absoluto do script no servidor publicado. Exemplo de comando, adaptando o caminho e binário do cPanel:

php /CAMINHO-ABSOLUTO-DO-SITE/scripts/process-partner-lead-notifications.php

A rotina também executa a expiração de proteções vencidas; a saída JSON apresenta expired, claimed, sent, retry e failed. Não agendar antes de publicar o script e confirmar o binário PHP e a disponibilidade do mail() no ambiente.

## Testes

PHP 7.4 e 8.4: lint dos arquivos PHP e 22 verificações de domínio aprovadas em cada versão. Incluem fila no mesmo fluxo, envio simulado, retry, recuperação de claim interrompido e bloqueio de sexta tentativa após esgotar max_attempts. Nenhum e-mail real foi enviado durante os testes.

## Backup e rollback

Pré-alteração:
 /home/dresler/AllLogic/Site/backups/etapa45-pre-notificacoes-20261217

Rollback local: restaurar common/leads/testes a partir do backup. A tabela é aditiva e pode permanecer vazia/inativa; não remover notificações já criadas automaticamente. Se o código for revertido após publicação, desativar o cron antes de restaurar os arquivos.

## Pendências

- Configurar o cron no cPanel e validar envio real para uma conta de teste autorizada.
- Confirmar SPF, DKIM, DMARC e remetente no domínio institucional.
- Monitorar a fila failed e definir procedimento de reprocessamento administrativo.
- Não ativar comercialmente P11-07 antes da homologação integrada.

## Auditoria operacional complementar — Etapa 51

A concorrência normal entre execuções é controlada pelo claim atômico condicional por registro dentro de transação; não foi adicionado lock global. O lock serializaria os workers sem oferecer exactly-once ao transporte `mail()`. Persiste a janela residual de duplicidade se um envio permanecer bloqueado por mais de 15 minutos e outro worker recuperar o claim. A auditoria também confirmou que o caminho e a versão do PHP CLI, permissões e entrega MTA precisam ser confirmados no cPanel publicado. Ver `ETAPA-51-AUDITORIA-OPERACIONAL-WORKER-NOTIFICACOES.md`.

## Complemento — callback de conversão e recibos Asaas (Etapa 52)

O callback affiliate-lead-conversion.php persiste eventId em affiliate_manual_lead_conversion_events, append-only, na mesma transação do status convertido, auditoria e fila de notificação. Replays do mesmo evento e eventos diferentes do mesmo pagamento são tratados sem reconversão ou notificação duplicada. Ver ETAPA-52-RECIBOS-DE-EVENTOS-CONVERSAO-LEADS.md.
