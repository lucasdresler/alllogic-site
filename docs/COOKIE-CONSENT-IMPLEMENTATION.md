# Preferências de cookies — implementação local

Data: 19/12/2026

## Objetivo

Permitir que o visitante escolha individualmente as categorias de cookies opcionais e consiga reabrir as preferências depois da escolha.

## Comportamento implementado

- Cookies necessários: sempre ativos, sem possibilidade de desativação.
- Cookies de análise (Google Analytics 4): desativados por padrão e ativados somente após autorização.
- Aviso inicial: oferece personalização, recusa dos opcionais e aceitação de todos.
- Painel de preferências: permite marcar/desmarcar análise e salvar a escolha.
- Persistência: a escolha é armazenada em `localStorage` como objeto de preferências; valores legados `accepted` e `rejected` são interpretados para preservar escolhas anteriores.
- Revogação: ao retirar a autorização de análise, o Google Analytics recebe consentimento negado e a flag de desativação é aplicada.
- Reativação: se a pessoa voltar a autorizar análise, o consentimento é atualizado sem duplicar o carregamento do script.
- Acesso posterior: link permanente **Configurações de cookies** no rodapé; o botão flutuante existente continua disponível por até 60 segundos após a decisão.
- Política de Privacidade: texto atualizado para refletir a personalização e o acesso permanente pelo rodapé.

## Arquivos alterados

- `src/components/layout/CookieConsent.astro`
- `src/components/layout/cookie-consent.css`
- `src/components/navigation/Footer.astro`
- `src/components/navigation/footer.css`
- `src/lib/analytics.ts`
- `src/content/privacidade.ts`

## Validações locais

- `npm run build`: PASS — 19 páginas.
- Asserções no HTML gerado para o link permanente e controles de preferências: PASS.
- `npx astro check`: 0 erros, 0 warnings e 10 hints preexistentes.
- `git diff --check`: PASS.

## Limites e publicação

- Alterações feitas somente no repositório local.
- Nenhum deploy, commit ou push realizado.
- A validação visual/interativa em navegador real ainda deve ser feita antes de publicar.
- O painel oferece somente categorias que o fluxo atual de consentimento controla explicitamente. Não foi criada categoria de marketing, pois não foi identificado carregamento de cookies de marketing no código inspecionado.
