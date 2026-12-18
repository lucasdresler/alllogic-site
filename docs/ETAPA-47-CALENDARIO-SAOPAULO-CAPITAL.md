# Etapa 47 — Calendário legal de São Paulo (capital)

Data: 17/12/2026  
Estado: implementado e testado localmente.

## Jurisdição operacional

Calendário definido pelo usuário: Município de São Paulo (capital), Estado de São Paulo.

## Feriados incorporados

- 25 de janeiro — aniversário do Município, feriado municipal.
- 9 de julho — Data Magna do Estado, feriado estadual.
- Corpus Christi — feriado municipal móvel, calculado como 60 dias após o Domingo de Páscoa.
- 2 de novembro — Finados, já contemplado pela lista nacional existente.
- 20 de novembro — Consciência Negra, já contemplado pela lista nacional existente.
- Sexta-feira Santa — já calculada pelo algoritmo gregoriano existente.

Fundamentos:
- Lei Municipal 14.485/2007, art. 10: 25/01, 02/11, 20/11, Sexta-feira Santa e Corpus Christi: https://legislacao.prefeitura.sp.gov.br/lei-20000-de-19-de-julho-de-2007
- Lei Estadual 9.497/1997: 09/07 como feriado civil estadual: https://www.al.sp.gov.br/repositorio/legislacao/lei/1997/lei-9497-05.03.1997.html

## Implementação

O perfil padrão passa a ser sao_paulo_capital. A configuração privada pode manter o perfil sao_paulo_capital ou definir none se a operação mudar de jurisdição. regional_holidays continua disponível para datas excepcionais específicas por ano, sem substituir os feriados recorrentes do perfil.

Pontos facultativos e suspensões de expediente não são tratados como feriados, pois o prazo de SLA comercial da AllLogic deve refletir feriados legais, não o calendário de repartições públicas.

## Testes

- 25 de janeiro de 2026.
- 9 de julho de 2026.
- Corpus Christi de 2026 (04/06).
- Corpus Christi de 2027 (27/05), provando cálculo móvel por ano.
- 2 e 20 de novembro.
- Feriados nacionais e Sexta-feira Santa preexistentes.
- Teste PHP 7.4 e diff check.

## Backup

Pré-alteração: /home/dresler/AllLogic/Site/backups/etapa47-pre-sao-paulo-capital-calendar-20261217
Checkpoint pós-alteração: /home/dresler/AllLogic/Site/backups/etapa47-sao-paulo-capital-calendar-recovery-20261217
