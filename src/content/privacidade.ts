// Conteúdo da Política de Privacidade do site institucional da AllLogic Online.
// Este conteúdo deve refletir apenas os tratamentos efetivamente realizados
// pelo site e ser atualizado sempre que esses tratamentos forem alterados.

export interface PrivacySection {
  title: string;
  paragraphs?: string[];
  items?: string[];
}

export const privacidadeContent = {
  eyebrow: "Privacidade e Proteção de Dados",
  title: "Política de Privacidade",
  description:
    "Esta Política de Privacidade descreve de forma transparente como a AllLogic Online trata dados pessoais em conformidade com a Lei Geral de Proteção de Dados Pessoais (LGPD), abrangendo este portal institucional, o formulário de contato, comunicações, o Programa de Parceiros e as plataformas em nuvem da Família Agillex.",
  updatedAt: "17 de dezembro de 2026",

  sections: [
    {
      title: "1. Quem somos e Canais Oficiais",
      paragraphs: [
        "A AllLogic Online — Engenharia de Soluções Digitais é uma marca comercial utilizada por WELLINGTON LUCAS LIMA DRESLER - ME, pessoa jurídica de direito privado inscrita no CNPJ/MF sob o nº 08.784.339/0001-38, com sede cadastral na Rua Feitiço da Vila, 425, Bloco 6B, Apartamento 01, Chácara Santa Maria, São Paulo/SP, CEP 05879-000.",
        "O Encarregado pelo Tratamento de Dados Pessoais (DPO) designado pela AllLogic Online é Wellington Lucas Lima Dresler. O encarregado atua como canal de comunicação entre a empresa, os titulares de dados pessoais e a Autoridade Nacional de Proteção de Dados (ANPD).",
        "Para assuntos relacionados à privacidade, proteção de dados pessoais ou para exercer qualquer um dos seus direitos como titular previstos na Lei nº 13.709/2018 (LGPD), entre em contato com o encarregado pelos canais abaixo:",
      ],
      items: [
        "E-mail institucional: contato@alllogiconline.com.br",
        "WhatsApp oficial de atendimento: (11) 96638-1915",
        "Portal oficial: https://alllogiconline.com.br",
      ],
    },
    {
      title: "2. Papéis na LGPD (Controladora e Operadora)",
      paragraphs: [
        "Para assegurar total transparência e clareza jurídica, informamos a distinção entre os papéis desempenhados pela AllLogic Online na dinâmica de tratamento de dados:",
        "Como Controladora: A AllLogic Online atua como Controladora de dados em relação às informações coletadas diretamente por meio deste portal institucional, de formulários de diagnóstico, contatos no WhatsApp oficial da empresa, cadastros de clientes contratantes diretos e métricas estatísticas de navegação.",
        "Como Operadora: No âmbito do licenciamento das soluções de software em nuvem (SaaS) da Família Agillex (como Agillex Hub, Agillex Destrava, Agillex Agenda, Agillex Atende, Agillex Cobrança, Agillex Reputação e Agillex GED), os dados de clientes finais inseridos pelas empresas contratantes (consumidores de barbearias, salões, clínicas, consultórios, etc.) pertencem exclusivamente à empresa contratante (Controladora). A AllLogic Online atua unicamente como Operadora técnica, processando tais dados com isolamento lógico absoluto (arquitetura multi-tenant) e estritamente sob as instruções da contratante, jamais comercializando ou repassando dados a terceiros.",
      ],
    },
    {
      title: "3. Quais dados pessoais coletamos",
      paragraphs: [
        "A coleta de dados pela AllLogic Online é pautada pelo princípio da necessidade e minimização de dados, limitando-se ao estritamente indispensável para cada operação:",
      ],
      items: [
        "Formulário de Contato e Diagnóstico: nome da empresa, nome do responsável pelo contato, telefone ou WhatsApp e mensagem/descrição da necessidade comercial ou técnica;",
        "Atendimento via WhatsApp Oficial: nome, número de telefone e histórico das mensagens em texto e áudios voluntariamente enviados para suporte ou esclarecimento de dúvidas;",
        "Contratação de Soluções e Faturamento: razão social ou nome completo, CNPJ ou CPF, endereço, e-mail de faturamento e dados de contato para emissão de nota fiscal e formalização de contrato;",
        "Programa de Parceiros e Afiliados (AllLogic Partners): conforme o tipo de pessoa selecionado no cadastro, coletamos: (i) para Pessoa Física (PF), nome completo, CPF, data de nascimento, PIS/NIT/NIS (quando informado) e endereço residencial completo; (ii) para Pessoa Jurídica (PJ), razão social, nome fantasia, CNPJ, regime tributário, inscrição municipal (quando informada), nome e CPF do responsável legal e endereço da sede; além de e-mail, telefone/WhatsApp, principal canal de divulgação e site/perfil (quando informado), para validação cadastral, prevenção a fraudes, formalização contratual e cumprimento de obrigações fiscais e previdenciárias. Somente após a conclusão do cadastro e a troca obrigatória da senha provisória, o afiliado informa no painel autenticado o tipo e a chave Pix (de mesma titularidade do CPF ou CNPJ cadastrado) necessários à liquidação dos repasses de comissões;",
        "Navegação e Desempenho (Google Analytics 4): endereço IP anonimizado, tipo de navegador, sistema operacional, páginas acessadas e tempo de permanência — coletados exclusivamente após o consentimento explícito do visitante.",
      ],
    },
    {
      title: "4. Finalidades e Bases Legais do Tratamento",
      paragraphs: [
        "Todo e qualquer tratamento de dados pessoais realizado pela AllLogic Online possui fundamento nas hipóteses legais estabelecidas pelo Artigo 7º da LGPD:",
      ],
      items: [
        "Procedimentos preliminares e execução de contrato (Art. 7º, V): para receber diagnósticos, elaborar propostas técnicas, formalizar contratos de prestação de serviços, licenciar soluções da Família Agillex e operacionalizar a gestão e repasses de comissões aos participantes do Programa de Parceiros AllLogic Partners;",
        "Cumprimento de obrigação legal ou regulatória (Art. 7º, II): guarda de registros de conexão conforme exigido pelo Artigo 15 do Marco Civil da Internet (Lei nº 12.965/2014) e emissão de notas fiscais perante órgãos tributários;",
        "Legítimo interesse (Art. 7º, IX): para garantir a segurança cibernética do portal, prevenir fraudes, mitigar ataques de bots e aprimorar a estabilidade de nossos sistemas;",
        "Consentimento do titular (Art. 7º, I): para a ativação de cookies opcionais de análise e estatística via Google Analytics.",
      ],
    },
    {
      title: "5. Formulário de Contato e Comunicações Seguras",
      paragraphs: [
        "Quando o visitante envia o formulário de diagnóstico ou contato, os dados são transmitidos com criptografia de ponta a ponta (HTTPS/TLS) diretamente aos servidores e sistemas de suporte da AllLogic Online.",
        "O formulário não armazena dados confidenciais no cache local do navegador do visitante e não é utilizado para cadastro automático em listas públicas de envio de mensagens em massa (spam).",
      ],
    },
    {
      title: "6. Atendimento via WhatsApp e Inteligência Artificial",
      paragraphs: [
        "A AllLogic Online disponibiliza canal oficial de atendimento via WhatsApp através da infraestrutura homologada da Meta Platforms (WhatsApp Cloud API Oficial).",
        "Ao interagir com nosso atendimento inteligente, as informações e mensagens de áudio ou texto enviadas são processadas para responder contextualmente às suas solicitações. O sistema opera com base de conhecimento fechada (arquitetura RAG) e não utiliza suas informações pessoais para treinamento de modelos públicos de inteligência artificial de terceiros.",
      ],
    },
    {
      title: "7. Pagamentos, Repasses e Segurança Financeira (Agillex Pay e Pix)",
      paragraphs: [
        "As cobranças de assinaturas SaaS, Hospedagem cPanel e Servidores VPS & Nuvem Dedicada realizadas através do Agillex Pay e dos portais de checkout são processadas pelo gateway bancário homologado Asaas Gestão Financeira Instituição de Pagamento S.A. e pelo arranjo de pagamentos Pix do Banco Central do Brasil.",
        "Na contratação paga (Pessoa Física ou Pessoa Jurídica), coletamos nome completo ou razão social, CPF ou CNPJ, inscrição municipal (opcional para PJ), e-mail, WhatsApp e endereço completo de cobrança (com consulta opcional de CEP via ViaCEP para agilizar o preenchimento), estritamente necessários para cadastro no gateway Asaas, prevenção a fraudes e emissão de Nota Fiscal de Serviço (NFS-e).",
        "Na adesão ao programa Parceiros White Label (alllogiconline.com.br/parceiros/), coletamos os dados empresariais da agência parceira (Razão Social, Nome Fantasia, CNPJ, Regime Tributário, Inscrição Municipal, responsável legal com CPF, endereço comercial e domínio desejado). Na operação White Label, a agência parceira atua como Controladora dos dados de seus respectivos clientes finais (sub-contas isoladas), figurando a AllLogic Online como Operadora técnica da infraestrutura.",
        "A liquidação de comissões aos parceiros do programa AllLogic Partners é efetuada mediante transferência via Pix para a chave informada voluntariamente pelo afiliado após a conclusão do cadastro e a troca obrigatória da senha provisória, em seu painel autenticado, devendo ser de titularidade do mesmo CPF ou CNPJ cadastrado. A chave é utilizada para efetivação dos repasses e cumprimento das obrigações fiscais cabíveis; não é exigida no formulário inicial de participação.",
        "O cadastro ou a alteração da chave Pix exige confirmação da senha atual da conta. A cada alteração, enviamos um aviso de segurança ao endereço de e-mail cadastrado, com identificação parcial da chave e sem revelar seu valor completo. O registro operacional da notificação também mantém apenas os últimos caracteres da chave.",
        "A AllLogic Online NÃO armazena, não processa e não tem acesso a números de cartão de crédito ou códigos de segurança (CVV). Todo o processamento financeiro é realizado diretamente nos servidores seguros do gateway, em total conformidade com os padrões internacionais de segurança PCI-DSS.",
      ],
    },
    {
      title: "8. Cookies e Tecnologias de Análise",
      paragraphs: [
        "O site utiliza cookies com finalidades distintas, observando a necessidade, a transparência e as escolhas de privacidade do visitante:",
        "Cookie de atribuição do AllLogic Partners: quando você acessa o site por um link de indicação válido, registramos o código do parceiro em cookie próprio no domínio alllogiconline.com.br, com validade de até 60 dias. Quando o link direciona ao checkout do Agillex Hub, o código é transmitido no próprio endereço de destino e o Hub grava um cookie separado no domínio agillex.com.br, também limitado à janela de atribuição. O registro de cada acesso ao link contém o código do parceiro, a página de entrada, a data/hora e, quando disponível, apenas o domínio de origem. Esses dados são utilizados para identificar a origem de indicações do programa. A atribuição de contratações e o cálculo de comissões dependem da integração com os sistemas de contratação e cobrança.",
        "Cookies Estritamente Necessários: essenciais para o funcionamento básico do site, distribuição de tráfego seguro via Cloudflare e registro da sua escolha de privacidade no armazenamento local do navegador (localStorage).",
        "Cookies de Análise (Google Analytics 4): ferramentas estatísticas que nos ajudam a entender como o público navega pelo site e quais páginas são mais úteis. Estes cookies permanecem bloqueados por padrão e só são ativados quando você autoriza essa categoria. No aviso inicial, você pode personalizar sua escolha, aceitar todos ou recusar os cookies opcionais. Depois, pode alterar suas preferências a qualquer momento pelo link 'Configurações de cookies' no rodapé do site ou pelo botão 'Preferências de privacidade'.",
      ],
    },
    {
      title: "9. Compartilhamento de Dados com Parceiros de Infraestrutura",
      paragraphs: [
        "A AllLogic Online não comercializa, não aluga e não compartilha dados pessoais com corretores de dados, parceiros comerciais ou empresas de publicidade.",
        "O compartilhamento de dados ocorre exclusivamente com provedores de infraestrutura técnica essencial para viabilizar as operações digitais, todos vinculados a cláusulas rigorosas de confidencialidade e segurança da informação:",
      ],
      items: [
        "Cloudflare Inc.: rede de borda (CDN), certificados de segurança SSL/TLS, mitigação de ataques DDoS e firewall de aplicação web (WAF);",
        "Meta Platforms, Inc.: provedor de conectividade para a API Oficial do WhatsApp;",
        "Asaas Gestão Financeira S.A.: instituição de pagamento autorizada pelo Banco Central para liquidação de Pix e cobranças bancárias;",
        "Google LLC: provedor do serviço Google Analytics 4 (estritamente condicionado ao seu consentimento prévio);",
        "Ambientes de Nuvem e Hospedagem Dedicada: servidores seguros com firewall e bancos de dados isolados para sustentação das aplicações.",
      ],
    },
    {
      title: "10. Armazenamento, Segurança e Retenção",
      paragraphs: [
        "Adotamos medidas técnicas, administrativas e organizacionais para proteger os dados pessoais contra acessos não autorizados, incidentes de segurança, destruição, perda ou alteração ilícita.",
        "O tráfego entre seu dispositivo e nossos servidores é protegido por criptografia moderna TLS/HTTPS. Nossos ambientes em nuvem utilizam controle rígido de privilégios de acesso e rotinas automatizadas de backup seguro.",
        "Os dados são conservados pelo período estritamente necessário para cumprir as finalidades do atendimento ou pelos prazos determinados pela legislação (como a guarda obrigatória de registros de conexão por 6 meses pelo Marco Civil da Internet ou prazos prescricionais legais).",
      ],
    },
    {
      title: "11. Seus Direitos como Titular de Dados (Art. 18 da LGPD)",
      paragraphs: [
        "Em conformidade com o Artigo 18 da Lei Geral de Proteção de Dados Pessoais (LGPD), você pode exercer a qualquer momento os direitos listados abaixo, mediante requisição enviada ao e-mail contato@alllogiconline.com.br (com prazo legal de resposta de até 15 dias):",
      ],
      items: [
        "Confirmação e Acesso: confirmar a existência de tratamento de seus dados e solicitar cópia legível dos mesmos;",
        "Correção: solicitar a atualização, retificação ou correção de dados incompletos, inexatos ou desatualizados;",
        "Anonimização, Bloqueio ou Eliminação: requerer a limitação de tratamento de dados considerados desnecessários ou excessivos;",
        "Portabilidade: solicitar a transferência de seus dados a outro fornecedor de serviços ou produtos, mediante requisição expressa;",
        "Eliminação: exigir a exclusão definitiva dos dados pessoais tratados com base exclusiva no seu consentimento, ressalvadas as hipóteses de guarda obrigatória por lei;",
        "Informação sobre Compartilhamento: obter esclarecimentos detalhados sobre as entidades públicas e privadas com as quais compartilhamos dados;",
        "Revogação do Consentimento: revogar de forma simples e gratuita o consentimento anteriormente fornecido para cookies de análise.",
      ],
    },
    {
      title: "12. Disposições Finais e Atualizações",
      paragraphs: [
        "Esta Política de Privacidade é regida e interpretada de acordo com as leis da República Federativa do Brasil, em especial a Lei nº 13.709/2018 (LGPD) e a Lei nº 12.965/2014 (Marco Civil da Internet), elegendo-se o Foro da Comarca da Capital do Estado de São Paulo para dirimir quaisquer controvérsias.",
        "Esta Política é complementar e deve ser lida conjuntamente com os nossos Termos de Uso e Contrato de Prestação de Serviços (disponíveis em alllogiconline.com.br/termos-de-uso).",
        "Poderemos revisar este documento periodicamente para refletir evoluções regulatórias ou lançamentos de novas funcionalidades em nossas soluções. A versão vigente será sempre a publicada nesta página.",
      ],
    },
  ] satisfies PrivacySection[],
};
