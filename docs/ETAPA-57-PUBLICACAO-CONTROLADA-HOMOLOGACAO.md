# Etapa 57 — Publicação controlada AllLogic Partners v3 na homologação

**Data:** 18/12/2026  
**Ambiente:** `partners-homologacao.alllogiconline.com.br`  
**Status:** concluída, com validações HTTP e integridade aprovadas.

## 1. Escopo executado

Publicação restrita ao document root `/home2/alllogiconline/partners-homologacao/public`, sem alterações em produção.

- Backup consistente do SQLite com `VACUUM INTO`.
- Teste de restauração em cópia isolada.
- Transferência e conferência SHA-256 do pacote v3.
- Lint de todos os 17 arquivos PHP com PHP 7.4.33.
- Preparação de árvore completa preservando arquivos preexistentes.
- Troca atômica do diretório público com `renameat2(RENAME_EXCHANGE)`.
- Instalação dos scripts CLI em diretório privado, sem executar workers.
- Aplicação do `.htaccess` reconciliado, preservando as regras anteriores.
- Inicialização controlada do schema SQLite e das outboxes.
- Testes HTTP, HMAC inválido, canonical/noindex e integridade final.

## 2. Artefatos e hashes

### Pacote publicado

- Arquivo local: `/home/dresler/.alllogic-partners-release/20261218T023318Z-alllogic-partners-homologacao-stage56-seo.tar.gz`
- SHA-256: `f4bccc2f6d644d01a0d975251ababe41fa2c715d7961e9ee8ed094f813e11322`
- Manifesto: 34 arquivos; todos os hashes conferidos no staging remoto e novamente após a troca atômica.

### Backup SQLite

- Arquivo remoto: `/home2/alllogiconline/backups/partners-homologacao-pre-v3-20261218-0245.sqlite`
- SHA-256: `9c33669be9c974a98fd9196ebafd4a704383c7bfe985ee4db16603a7f48231e9`
- Tamanho: 106.496 bytes.
- Permissão: 0600.
- `VACUUM INTO` executado com o banco em WAL.
- Cópia de restauração aberta em modo somente leitura: `RESTORE_TEST=PASS`, `PRAGMA integrity_check=ok`, 10 tabelas e zero afiliados.

## 3. Publicação e rollback

- Troca atômica do diretório público: PASS.
- Validação integral do manifesto no destino: PASS.
- Diretório anterior preservado para rollback em `/home2/alllogiconline/partners-homologacao/.public-v3-next`.
- Scripts privados instalados em `/home2/alllogiconline/partners-homologacao/private/partners-cli`, diretórios 0700 e arquivos 0600.
- `partners-config.php` preservado fora do document root, modo 0600; hash não exposto.
- `public/api/data/` preservado em 0700; SQLite em 0600; `data/.htaccess` preservado.
- `public/.htaccess` preservado.
- Permissão do document root ajustada para 0755 para permitir travessia pelo Apache após a troca de diretório; conteúdo público permanece sem dados privados. O diretório `api/data` continua 0700.

## 4. Outboxes e banco

Inicialização via CLI de `ap_bootstrap(false)`, sem chamada HTTP de escrita e sem execução de workers.

- `affiliate_security_notifications`: criada, 0 registros.
- `affiliate_manual_lead_notifications`: criada, 0 registros.
- `affiliates`: 0.
- `affiliate_commissions`: 0.
- `affiliate_payouts`: 0.
- `affiliate_event_receipts`: 0.
- `affiliate_financial_ledger`: 0.
- `affiliate_disputes`: 0.
- Marcador `legacy_json_migrated` preservado.
- `PRAGMA integrity_check=ok`.
- `PRAGMA foreign_key_check`: zero violações.

## 5. Testes HTTP

| Recurso | Resultado |
|---|---:|
| `/afiliados/` | 200 |
| `/painel-afiliado/` | 200 |
| `/painel-admin-afiliados/` | 200 |
| `/termos-de-afiliados/` | 200 |
| `/api/affiliate-event.php` via GET | 405 |
| `/api/affiliate-event.php` com HMAC inválido | 401 |
| Bibliotecas PHP internas protegidas | 403 |
| `/api/data/` | 403 |
| SQLite direto via HTTP | 404 |
| `/api/data/.htaccess` | 403 |
| Script CLI privado via HTTP | 404 |
| Canonical no host de homologação | PASS |
| `noindex, follow` nas quatro páginas | PASS |

Os retornos 403/404 dos recursos privados são resultados esperados de proteção, não falhas de publicação.

## 6. Limites respeitados

Não foram executados:

- cron ou agendamento;
- workers ou envio de e-mail;
- payouts, liquidações ou lançamentos manuais de comissão;
- transações, webhooks ou chamadas ao Asaas;
- alterações no Hub, PostgreSQL, Redis ou Evolution;
- alterações em produção;
- commit ou push.

O teste de HMAC utilizou assinatura deliberadamente inválida e retornou 401; nenhum evento financeiro foi aceito.

## 7. Conclusão

A release v3 está publicada exclusivamente na homologação. O backup possui restauração validada, a troca atômica foi concluída, o rollback anterior foi preservado, as duas outboxes foram criadas vazias, os endpoints internos permanecem protegidos e o SQLite está íntegro.

**Produção e integrações financeiras continuam fora do escopo e não foram ativadas.**
