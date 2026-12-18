# AllLogic Partners — decisões pendentes e proposta de política
**Data:** 17/12/2026  
**Uso:** interno — deliberação da Direção, contabilidade e implementação  
**Status:** políticas-base aprovadas pela Direção em 17/12/2026 para elaboração da versão 1.1; não constitui regulamento vigente nem autorização para publicar.

## Deliberação

Em 17/12/2026, a Direção aprovou o pacote de políticas desta proposta como base para a versão 1.1. A aprovação autoriza desenvolvimento local e testes em homologação; não autoriza publicação, coleta de aceite, resposta ao interessado ou alteração da produção. Permanecem obrigatórias as validações contábil/jurídica, confirmação cadastral e implementação técnica descritas neste documento.

## Objetivo

Transformar os 12 questionamentos recebidos de Jorge Reis em regras contratuais objetivas, conciliadas com a operação técnica. Não enviar resposta ao interessado nem coletar dados/aceite antes de aprovar e publicar os Termos completos.

## 1. Situação factual identificada

1. O regulamento público atual é versão 1.0, datada de 01/06/2026, e contém cláusulas genéricas que não respondem integralmente aos 12 itens.
2. O SGA contém política comercial homologada em 19/10/2026: SaaS Agillex 20% recorrente; hospedagem cPanel 20% recorrente; sites/landing pages 20% pontual; sistemas sob medida/automações 10% pontual.
3. VPS, nuvem dedicada e domínios não têm percentual homologado no SGA. A página pública chama VPS de “condição sob consulta”; não foi localizada tabela ou critério de faixas de comissão para VPS. Não há suporte documental para anunciar faixas.
4. O backend PHP calcula 20% para categorias SaaS, hosting e website, e 10% para custom; recebe um valor de pagamento e aplica a taxa sobre esse valor. O webhook não implementa estorno parcial nem chargeback.
5. O webhook de comissão aceita PAYMENT_CONFIRMED, PAYMENT_RECEIVED e PAYMENT_REFUNDED. O estorno integral marca a comissão vinculada ao paymentId como reversed. PAYMENT_PARTIALLY_REFUNDED é rejeitado; não existe evento/razão operacional para chargeback.
6. A baixa Pix exige saldo de pelo menos R$100. Não há rotina de encerramento com liquidação de saldo residual inferior a R$100.
7. O webhook local exige que o afiliado esteja com status active para registrar novas comissões. Portanto, desligar/suspender a conta interrompe também a entrada de comissões futuras, inclusive de clientes já indicados. Isso contradiz a ideia de recorrência contínua após saída e precisa ser alterado se essa for a política escolhida.
8. O registro manual atual é CLI para lançamento de comissões website/custom após recebimento conciliado; não é ferramenta de registro/proteção prévia de leads. Não existe protocolo manual para WhatsApp/e-mail.
9. O documento público não informa endereço completo. A documentação institucional consultada informa apenas sede em São Paulo/SP.

## 2. Política proposta para deliberação

### 2.1 Responsável pelo programa
Identificar como responsável **WELLINGTON LUCAS LIMA DRESLER - ME**, CNPJ **08.784.339/0001-38**, marca AllLogic Online. Endereço completo deve ser copiado do comprovante oficial atualizado do CNPJ/ato cadastral, não inferido de endereço antigo ou perfil público. Contato institucional: contato@alllogiconline.com.br; WhatsApp (11) 96638-1915.

### 2.2 Percentuais e elegibilidade
- Produtos SaaS da Família Agillex (Agenda, Atende, Hub, Cobrança, Reputação e GED): 20% recorrente.
- Hospedagem gerenciada cPanel: 20% recorrente.
- Criação/desenvolvimento de sites e landing pages: 20% pontual.
- Sistemas sob medida e automações: 10% pontual.
- VPS/nuvem dedicada, domínios, licenças de terceiros, serviços de terceiros e categorias não listadas: sem comissão padrão até proposta escrita específica aceita antes da indicação.
- CRM é componente do Agillex Atende, não uma categoria separada.

**VPS/faixas:** retirar qualquer referência a “faixas anunciadas” se não existir tabela oficial. Até homologação de margem e percentual, declarar explicitamente que VPS/nuvem dedicada não integra o comissionamento padrão. Não inventar tiers por volume ou ticket.

### 2.3 Base de cálculo — proposta
Definir comissão como percentual **bruto** sobre o valor do produto/serviço elegível efetivamente recebido e liquidado pela AllLogic, depois de aplicar desconto/cupom comercial concedido ao cliente, mas antes dos tributos próprios incidentes sobre a receita da AllLogic. Isso mantém a base conciliável com o valor pago e registrado no gateway e evita afirmar que o percentual é líquido para o afiliado.

Excluir expressamente da base:
- valores cancelados, não pagos, inadimplidos, devolvidos, estornados ou objeto de chargeback efetivamente debitado;
- juros, multas, encargos de atraso e taxas financeiras cobradas pelo meio de pagamento, quando destacados como itens separados;
- reembolsos de despesas, fretes, custos reembolsáveis e valores pagos a terceiros em nome do cliente;
- implantação, migração, treinamento, consultoria, suporte extraordinário, customizações, add-ons e serviços adicionais quando discriminados separadamente, salvo se uma proposta escrita os declarar elegíveis e indicar taxa antes da contratação.

Para pacote com itens mistos, ratear o preço conforme valores individualizados na proposta/fatura; se não houver discriminação, não incluir item não elegível na base.

Desconto/cupom reduz a base na mesma proporção. Tributos que integrem o preço pago pelo cliente e não sejam destacados separadamente permanecem na base proposta. Tributos destacados e cobrados separadamente para recolhimento por conta de terceiros ficam fora. **Contabilidade deve validar essa redação e o tratamento fiscal do documento de cobrança antes de torná-la vigente.**

### 2.4 Plano anual e parcelamento
Comissão de 20% sobre cada parcela do preço anual efetivamente recebida e liquidada. Pagamento anual à vista: 20% do recebimento integral, lançado uma única vez. Pagamento anual parcelado pelo gateway: 20% de cada parcela na competência em que for recebida. Não antecipar comissão sobre parcelas ainda não recebidas. Isso evita diferença entre o contrato anual e o caixa efetivo.

### 2.5 Trial, inadimplência, upgrade e downgrade
- Trial gratuito de 14 dias: nenhuma comissão até o primeiro pagamento efetivo.
- Inadimplência: nenhum crédito sobre parcela não recebida; comissão volta a incidir quando houver regularização e recebimento, sem remuneração sobre dias sem pagamento.
- Renovação: comissão no percentual contratado sobre cada pagamento elegível.
- Upgrade/downgrade: aplicar 20% sobre o valor elegível efetivamente recebido em cada ciclo, considerando o preço e desconto vigentes no ciclo; não criar comissão separada pela alteração do plano.
- Cancelamento antes do primeiro pagamento: nenhuma comissão.
- Cancelamento após pagamentos: preservar apenas comissões correspondentes a pagamentos efetivos e não revertidos.

### 2.6 Estorno parcial, reembolso integral e chargeback
- Estorno/reembolso parcial efetivamente concluído no gateway: reverter proporcionalmente a comissão sobre o valor devolvido.
- Estorno/reembolso integral efetivamente concluído: reverter 100% da comissão daquele pagamento.
- Chargeback/disputa: enquanto houver apenas abertura de disputa sem débito definitivo, marcar valor como “em contestação” e reservar a parcela relacionada, sem declarar perda definitiva. Se o débito/chargeback for confirmado e efetivado, reverter proporcionalmente ao valor debitado. Se a disputa for vencida pela AllLogic e o valor restituído, liberar a comissão reservada.
- Notificar o afiliado no painel/e-mail com pagamento de origem, valor/base, motivo, data e cálculo, sem expor dados financeiros do cliente.
- Prazo para contestação do afiliado: 15 dias corridos da notificação, apresentando documentos.
- Ajustes devem constar em extrato/razão auditável; não fazer compensação silenciosa.

**Comissão ainda não paga:** ajustar saldo pendente do afiliado.

**Comissão já paga:** proposta conservadora: não cobrar devolução em dinheiro em estorno ordinário/chargeback de cliente; registrar ajuste negativo e compensar com comissões futuras. Se não houver saldo futuro, manter saldo de compensação sem juros, sem cobrança extrajudicial e sem prazo de expiração. Exceção: fraude, conluio, autoindicação ou violação dolosa atribuível ao afiliado, mediante prova e contraditório; nesses casos, a empresa poderá buscar restituição pelos meios legais. Validar com advogado/contador antes de adotar.

### 2.7 Saída, desligamento e continuidade
Proposta de equilíbrio e previsibilidade:
- Saída voluntária ou encerramento imotivado pela AllLogic: cessam novas indicações e o acesso ao painel, mas as comissões recorrentes dos clientes originalmente atribuídos durante a vigência continuam enquanto cada cliente permanecer ativo e adimplente, com a mesma taxa e base vigentes na data da primeira conversão paga.
- O direito termina quando o cliente cancela, deixa de pagar definitivamente, recebe reembolso/chargeback correspondente ou quando a contratação original é encerrada/substituída por novo contrato sem relação com a indicação inicial.
- Upgrade/downgrade do mesmo cliente preserva atribuição e percentual; aplica-se ao novo valor efetivamente recebido.
- Fraude comprovada do afiliado: invalidar apenas conversões ligadas à fraude e comissões originadas delas. Não confiscar comissões legítimas de clientes não relacionados à infração.
- Encerramento do programa: preservar a recorrência de clientes já atribuídos, nos mesmos critérios, ou negociar quitação equivalente por escrito. Não extinguir unilateralmente comissões já adquiridas.
- Desligamento por infração: suspender novos créditos durante apuração; decisão motivada e oportunidade de manifestação em 10 dias úteis, salvo bloqueio preventivo urgente para conter fraude.

**Impacto técnico:** webhook deve localizar o afiliado por código mesmo após status inactive/terminated e aceitar eventos de pagamentos de clientes atribuídos antes do desligamento. Separar status de acesso à conta do status de elegibilidade da carteira/atribuição.

### 2.8 Saldo residual no encerramento
Durante a participação, manter mínimo de R$100 para repasses regulares e acumulação sem expiração. No encerramento da conta/programa, liquidar todo saldo positivo aprovado, mesmo inferior a R$100, até 30 dias corridos após conciliação final. Se houver disputa/estorno em aberto, pagar parcela incontroversa e reservar apenas o valor diretamente discutido até decisão. Pix para chave verificada de titularidade do afiliado; se não houver chave válida, solicitar atualização e manter o valor contabilizado sem perda.

### 2.9 Alterações futuras
- Aviso com antecedência mínima de 30 dias corridos por e-mail e painel.
- Alterações de percentuais, base, elegibilidade e duração não retroagem e só se aplicam a novos clientes indicados após a data efetiva.
- Carteira de clientes com primeira conversão paga antes da vigência preserva taxa e condições econômicas originais enquanto permanecer elegível.
- Mudanças legais, fiscais, de segurança ou de infraestrutura que tornem a continuidade impossível podem exigir ajuste; comunicar imediatamente, explicar impacto e preservar comissões já constituídas. Mudança material desfavorável à carteira existente exige aceite expresso ou opção de saída preservando a carteira anterior.
- Manter arquivo das versões, data/hora de publicação, comunicação e aceite de cada afiliado.

### 2.10 Registro manual de leads
Criar canal oficial de registro antes de proposta ou contratação: formulário autenticado no painel ou e-mail oficial de afiliados. Campos mínimos: razão social/nome comercial do prospect, CNPJ (quando houver), domínio/site ou identificador empresarial, contato profissional autorizado, produto de interesse e data da indicação. Não enviar dados pessoais sensíveis nem listas sem base legal.

Procedimento proposto:
1. Afiliado registra lead com dados mínimos e declaração de que tem base legítima para compartilhar os dados.
2. AllLogic confirma recebimento em até 2 dias úteis com protocolo e status.
3. Lead aceito fica protegido por 60 dias corridos a partir da confirmação.
4. Não é elegível se já for cliente, lead ativo no CRM ou oportunidade documentada nos 90 dias anteriores; informar recusa com justificativa genérica sem revelar dados internos.
5. Se não houver atividade comercial documentada dentro dos 60 dias, a proteção expira; proposta formal enviada dentro da janela estende a proteção até o vencimento da proposta, por no máximo mais 30 dias.
6. Para o lead manual aceito, a atribuição fica vinculada ao afiliado que registrou primeiro e foi aprovado; um clique posterior de outro afiliado não substitui essa atribuição manual. Se o cliente tiver clique válido de afiliado anterior ao protocolo manual, prevalece a atribuição anterior pelo Last-Click.
7. Proteger acesso e retenção dos dados conforme a Política de Privacidade e LGPD.

**Impacto técnico:** desenvolver endpoint/formulário de leads, status submitted/accepted/rejected/expired, protocolo, timestamp, trilha de auditoria e regra de conflito. Não tratar o lançamento CLI de comissões como registro de lead.

### 2.11 Tributação e documentos — validação obrigatória
A comissão anunciada deve ser definida como **valor bruto**, sujeito a retenções legais quando aplicáveis. O líquido transferido será o bruto menos retenções legalmente devidas e efetivamente retidas, discriminadas no demonstrativo.

Para PF, a empresa deverá classificar juridicamente a remuneração e confirmar com contador:
- se a atividade configura remuneração de contribuinte individual/prestação de serviço ou comissão de intermediação;
- incidência e forma de retenção previdenciária, inclusive teto, múltiplas fontes e declarações do beneficiário;
- IRRF pela tabela vigente e regras de redução/deduções, conforme natureza do rendimento e competência;
- ISS municipal e obrigação de inscrição/autônomo, se aplicável;
- emissão de RPA ou documento equivalente, registro no eSocial/EFD-Reinf/DCTFWeb e comprovante anual de rendimentos, conforme enquadramento e obrigações atuais.
Não fixar percentuais tributários permanentes no Termo; remeter às alíquotas e limites legais vigentes na competência. Não prometer RPA ou informe anual se a contabilidade definir outro documento fiscal obrigatório, mas fornecer recibo/demonstrativo do pagamento e comprovantes legalmente exigidos.

Para PJ, exigir documento fiscal adequado à natureza da atividade, salvo hipótese legal de dispensa; coletar regime tributário e aplicar retenções conforme lei. A tabela de IRRF para comissões/corretagens pagas a PJ pode ter regras próprias e exceções, inclusive conforme regime tributário; validar caso a caso com contador.

**Não concluir esta seção sem parecer escrito do contador responsável.** Fontes oficiais consultadas indicam regras específicas para contribuinte individual que presta serviço a empresa, retenção previdenciária e comprovantes de rendimentos, mas não resolvem sozinhas a classificação fiscal desta comissão específica.

## 3. Pendências documentais e de identidade
- [x] Endereço da responsável informado: Rua Feitiço da Vila, 425, Bloco 6B, Apartamento 01, Chácara Santa Maria, São Paulo/SP, CEP 05879-000.
- [x] Canal de privacidade e encarregado identificados: contato@alllogiconline.com.br, WhatsApp (11) 96638-1915; DPO: Wellington Lucas Lima Dresler.
- Harmonizar o regulamento público, página de afiliados, FAQ, política de privacidade, termos gerais e documento homologado no SGA.
- Corrigir inconsistência de data/versão pública (01/06/2026) versus homologação SGA (19/10/2026).

## 4. Pendências de implementação para tornar as regras verdadeiras
1. Estorno parcial proporcional.
2. Chargeback com estado em disputa e decisão final.
3. Razão de ajustes com trilha auditável e extrato legível pelo afiliado.
4. Separação entre status de acesso e elegibilidade de comissões recorrentes da carteira.
5. Pagamento de saldo residual abaixo de R$100 na rescisão/encerramento.
6. Fluxo de registro e proteção manual de leads.
7. Pagamento anual parcelado calculado por parcela efetivamente recebida.
8. Regras de base para desconto, cupom, itens adicionais e pacotes mistos.
9. Demonstrativo bruto, retenções, líquido e comprovantes.
10. Testes automatizados para cada cenário e homologação em ambiente isolado.

## 5. Fontes oficiais tributárias consultadas
- Receita Federal — Tributação de 2026: https://www.gov.br/receitafederal/pt-br/assuntos/meu-imposto-de-renda/tabelas/2026
- INSS — comprovação de remunerações de prestadores de serviços (atualização 28/10/2026): https://www.gov.br/inss/pt-br/noticias/saiba-como-comprovar-as-remuneracoes-de-prestadores-de-servicos
- Receita Federal — contribuições previdenciárias de pessoas físicas: https://www.gov.br/receitafederal/pt-br/assuntos/orientacao-tributaria/tributos/contribuicoes-previdenciarias-pf
- Receita Federal — Manual do Imposto sobre a Renda Retido na Fonte (MAFON): https://www.gov.br/receitafederal/pt-br/centrais-de-conteudo/publicacoes/manuais/irrf/mafon-2025.pdf
- Receita Federal — Perguntas e Respostas IRPF 2026, comprovante de rendimentos: https://www.gov.br/receitafederal/pt-br/centrais-de-conteudo/publicacoes/perguntas-e-respostas/dirpf/p-r-irpf-2026-v1-00-2026-04-23.pdf
- Código Civil (Lei 10.406/2002): https://planalto.gov.br/ccivil_03/leis/2002/l10406compilada.htm
- LGPD (Lei 13.709/2018): https://planalto.gov.br/ccivil_03/_ato2015-2018/2018/lei/l13709compilado.htm

## 6. Regra de governança
Este documento é proposta interna. Não publicar, não solicitar aceite, não responder ao interessado e não alterar o comportamento da produção. Após decisão da Direção e validação contábil/jurídica, atualizar o Termo público e implementar/testar cada regra em homologação antes de substituir o regulamento vigente.
