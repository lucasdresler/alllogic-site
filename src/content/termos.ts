// Conteúdo dos Termos de Uso e Contrato de Adesão do site institucional da AllLogic Online.
// Este conteúdo reflete as condições oficiais homologadas no SGA (SGA/06-Comercial/contratos/CONTRATO-PRESTACAO-SERVICOS.md).

export interface TermsSection {
  title: string;
  paragraphs?: string[];
  items?: string[];
}

export const termosContent = {
  eyebrow: "Termos e Condições",
  title: "Termos de Uso e Contrato de Prestação de Serviços",
  description:
    "Estes Termos de Uso e Contrato de Prestação de Serviços regem o acesso e a utilização dos serviços de tecnologia, engenharia digital, licenciamento das plataformas em nuvem da Família Agillex e a participação no Programa Oficial de Parceiros e Afiliados (AllLogic Partners) fornecidos pela AllLogic Online.",
  updatedAt: "16 de dezembro de 2026",

  sections: [
    {
      title: "1. Identificação da Contratada",
      paragraphs: [
        "A AllLogic Online — Engenharia de Soluções Digitais é uma marca registrada utilizada por WELLINGTON LUCAS LIMA DRESLER - ME, pessoa jurídica de direito privado inscrita no CNPJ/MF sob o nº 08.784.339/0001-38, com sede cadastral em São Paulo/SP.",
        "Para comunicações formais, suporte técnico ou dúvidas contratuais, os canais oficiais de atendimento são o e-mail contato@alllogiconline.com.br e o WhatsApp oficial (11) 96638-1915.",
      ],
    },
    {
      title: "2. Objeto e Modalidades de Serviços",
      paragraphs: [
        "O presente instrumento regula a prestação de serviços de tecnologia da informação e soluções digitais, compreendendo uma ou mais das seguintes modalidades contratadas:",
      ],
      items: [
        "Software como Serviço (SaaS / Família Agillex): licenciamento de uso de plataformas em nuvem, incluindo Agillex Hub, Agillex Destrava, Agillex Agenda, Agillex Atende, Agillex Cobrança, Agillex Reputação e Agillex GED;",
        "Engenharia e Desenvolvimento sob Medida: concepção, arquitetura, desenvolvimento e implantação de softwares, portais web, automações e integrações de APIs personalizadas;",
        "Hospedagem Gerenciada e Sustentação: infraestrutura em nuvem, monitoramento de disponibilidade, rotinas de backup e manutenção técnica contínua;",
        "Programa de Parceiros e Afiliados: credenciamento de pessoas físicas e jurídicas para indicação e comercialização comissionada das soluções AllLogic Online.",
      ],
    },
    {
      title: "3. Soluções da Família Agillex (SaaS)",
      paragraphs: [
        "Ao contratar soluções da Família Agillex, o cliente tem acesso a ferramentas de software em nuvem desenvolvidas para maximizar a produtividade e a conversão de serviços:",
      ],
      items: [
        "Agillex Hub: plataforma unificada de gestão operacional, centralizando atendimento com IA no WhatsApp, agendamento de horários, CRM em funil Kanban e checkout de cobrança via Agillex Pay/Asaas;",
        "Agillex Destrava: combo especializado que reúne Agillex Atende Pro, Agillex Agenda Pro, CRM Kanban e Agillex Reputação Pro para captação e conversão local;",
        "Agillex Agenda: sistema de agendamento online 24/7 com página pública exclusiva da empresa, sincronização em tempo real com Google Calendar e lembretes automáticos via WhatsApp;",
        "Agillex Atende: atendente virtual inteligente com IA humanizada no WhatsApp Oficial, suporte a áudio e texto, resposta contextual baseada em documentos homologados (arquitetura RAG — sem alucinações) e transbordo humano em 1 clique;",
        "Agillex Cobrança: sistema de notificação ativa e régua de cobrança automática no WhatsApp integrado ao gateway Asaas, com emissão de Pix Copia e Cola e recuperação amigável de inadimplência;",
        "Agillex Reputação: acelerador de avaliações no Perfil da Empresa no Google (Google Meu Negócio) pós-atendimento com filtro protetor de satisfação e respostas automáticas humanizadas com IA para SEO local;",
        "Agillex GED: sistema de gestão eletrônica de documentos com OCR e IA, organização de contratos e certidões, alertas de vencimento pelo WhatsApp e assinatura eletrônica;",
      ],
    },
    {
      title: "4. Nível de Serviço e Disponibilidade (SLA)",
      paragraphs: [
        "A AllLogic Online adota as melhores práticas de engenharia em nuvem e segurança cibernética, estabelecendo uma meta de disponibilidade mensal de 99,5% (noventa e nove vírgula cinco por cento) para suas plataformas em ambiente de produção.",
        "Não são computadas no cálculo de disponibilidade as janelas de manutenção técnica preventiva (previamente comunicadas com pelo menos 24 horas de antecedência) ou instabilidades generalizadas de infraestrutura de terceiros (como falhas globais da Meta/WhatsApp Cloud API, Cloudflare, Oracle Cloud ou do gateway bancário).",
      ],
    },
    {
      title: "5. Uso Adequado dos Canais de WhatsApp",
      paragraphs: [
        "Ao utilizar o Agillex Atende ou o Agillex Agenda com integração de WhatsApp, o cliente obriga-se a respeitar as Políticas Comerciais da Meta e a legislação vigente.",
        "É terminantemente proibido o uso da plataforma para envio de mensagens não solicitadas em massa (SPAM), práticas ilegais, difamatórias, fraudulentas ou que violem os direitos de privacidade de terceiros. A AllLogic Online não se responsabiliza por eventuais suspensões de números decorrentes de práticas abusivas conduzidas diretamente pelo contratante.",
      ],
    },
    {
      title: "6. Política de Cancelamento e Ausência de Fidelidade Compulsória",
      paragraphs: [
        "Em consonância com nossos princípios de honestidade técnica e transparência, não praticamos fidelidade forçada nos planos de assinatura SaaS. Acreditamos que o cliente permanece pela qualidade e utilidade das soluções entregues.",
        "O cliente pode solicitar o cancelamento da assinatura a qualquer momento, sem qualquer multa rescisória, mediante simples solicitação com antecedência mínima de 30 (trinta) dias em relação ao próximo ciclo de faturamento.",
      ],
    },
    {
      title: "7. Propriedade Intelectual e Propriedade Absoluta dos Dados",
      paragraphs: [
        "Propriedade da Plataforma: todos os softwares, códigos-fonte, algoritmos, designs, bibliotecas e marcas da Família Agillex são de propriedade intelectual exclusiva da AllLogic Online.",
        "Propriedade dos Dados do Cliente: todos os dados cadastrais, listas de clientes, agendamentos, conversas de atendimento, histórico de mensagens e informações financeiras pertencem integral e exclusivamente ao contratante.",
        "Garantia de Portabilidade: em caso de término contratual, a AllLogic Online assegura ao cliente o direito de exportar a integralidade de seus dados operacionais e de clientes em formatos abertos e estruturados (como CSV ou JSON), sem qualquer taxa de retenção.",
      ],
    },
    {
      title: "8. Proteção de Dados (LGPD) e Confidencialidade",
      paragraphs: [
        "O tratamento de dados pessoais é realizado em estrita conformidade com a Lei Geral de Proteção de Dados Pessoais (Lei nº 13.709/2018).",
        "O contratante atua na qualidade de Controlador dos dados pessoais de seus clientes, e a AllLogic Online atua como Operadora técnica, implementando medidas rigorosas de segurança, criptografia em trânsito (TLS/HTTPS), isolamento multi-tenant de banco de dados e sigilo absoluto sobre todas as informações corporativas.",
      ],
    },
    {
      title: "9. Preços, Faturamento e Inadimplência",
      paragraphs: [
        "As assinaturas SaaS, planos de Hospedagem cPanel e Servidores VPS & Nuvem Dedicada são cobrados de forma recorrente e pré-paga, com faturamento automático via Pix, Cartão de Crédito ou Boleto Bancário conforme o plano selecionado. Serviços de infraestrutura (Hospedagem cPanel e Servidores VPS & Nuvem Dedicada) não possuem período de teste gratuito de 14 dias, aplicando-se a garantia legal de arrependimento de 7 dias nos termos do CDC (ressalvada a taxa de registro de domínio quando aplicável).",
        "Em caso de atraso no pagamento superior a 10 (dez) dias corridos, o acesso aos recursos da plataforma poderá ser temporariamente suspenso até a regularização financeira. Permanecendo a inadimplência por mais de 30 (trinta) dias, a conta poderá ser cancelada.",
      ],
    },
    {
      title: "10. Programa de Parceiros e Afiliados (AllLogic Partners)",
      paragraphs: [
        "A participação no Programa de Parceiros e Afiliados da AllLogic Online (AllLogic Partners) é regida pelas diretrizes oficiais homologadas no SGA (SGA/06-Comercial/parcerias/PROGRAMA-DE-PARCEIROS-E-AFILIADOS.md), formalizando-se mediante preenchimento do cadastro no portal oficial (alllogiconline.com.br/afiliados):",
      ],
      items: [
        "Adesão Gratuita e Sem Vínculo Empregatício: a afiliação é 100% gratuita, de natureza estritamente comercial autônoma, sem exclusividade e sem qualquer vínculo trabalhista ou de subordinação;",
        "Comissões por Categoria: 15% recorrente sobre cada pagamento confirmado das assinaturas SaaS dos produtos da Família Agillex (Agillex Agenda, Agillex Atende, Agillex Hub, Agillex Destrava, Agillex Cobrança, Agillex Reputação e Agillex GED), enquanto a assinatura permanecer ativa; 12% recorrente sobre pagamentos confirmados de hospedagem gerenciada cPanel, servidores VPS e nuvem dedicada gerenciada, efetivamente recebidos e liquidados enquanto o serviço permanecer ativo; e 10% pontual sobre contratos de criação e desenvolvimento de sites, landing pages, sistemas sob medida e automações de processos. Registro e renovação de domínios e ofertas não contempladas expressamente não geram comissão até homologação comercial específica;",
        "Atribuição e Teste Gratuito: as indicações são rastreadas por link personalizado durante 60 (sessenta) dias, segundo o critério de último clique válido (Last-Click). O cliente que iniciar o teste gratuito de 14 dias permanece vinculado ao parceiro, mas a comissão SaaS somente é apurada após a confirmação do primeiro pagamento;",
        "Fechamento e Liquidação via Pix: o ciclo de comissões fecha no último dia útil de cada mês. O pagamento é realizado no dia 10 do mês seguinte ou no primeiro dia útil subsequente, via Pix na chave cadastrada pelo parceiro. O saldo mínimo para repasse é de R$ 100,00; valores inferiores acumulam automaticamente para os ciclos seguintes, sem expiração;",
        "Código de Conduta e Proteção da Marca: é terminantemente proibida a prática de SPAM (disparos em massa não solicitados), auto-indicação fraudulenta ou a compra de anúncios patrocinados em mecanismos de busca (como Google Ads) com correspondência exata dos nomes institucionais 'AllLogic Online', 'Agillex Hub', 'Agillex Agenda' ou 'Agillex Atende'. O descumprimento comprovado enseja o cancelamento sumário da afiliação e a retenção de comissões originadas de conduta ilícita.",
      ],
    },
    {
      title: "11. Programa de Parceiros & Agências White Label",
      paragraphs: [
        "Agências, software houses e consultorias habilitadas pelo portal alllogiconline.com.br/parceiros/ podem revender as soluções SaaS da Família Agillex sob modelo White Label, mediante acesso ao Painel SaaS & MRR e personalização de marca:",
      ],
      items: [
        "Descontos Progressivos no Atacado: 20% (vinte por cento) de desconto sobre a tabela oficial para carteiras de 1 a 9 clientes ativos, 25% (vinte e cinco por cento) para carteiras de 10 a 19 clientes ativos e 30% (trinta por cento) de desconto para carteiras com 20 ou mais clientes ativos;",
        "Autonomia Comercial e Suporte N1: o Parceiro White Label define o preço cobrado de seus próprios clientes, realiza o faturamento direto à sua carteira e presta o atendimento de primeiro nível (N1), contando com a infraestrutura e sustentação técnica da AllLogic Online;",
        "Marca e Domínio Próprio: o Parceiro é integralmente responsável pela titularidade e licitude do nome comercial, logotipo e domínio customizado (CNAME) configurados em seu painel, isentando a AllLogic Online de reclamações de propriedade intelectual de terceiros.",
      ],
    },
    {
      title: "12. Legislação Aplicável e Foro de Eleição",
      paragraphs: [
        "O presente instrumento é regido pelas leis da República Federativa do Brasil.",
        "Para a resolução de quaisquer controvérsias decorrentes destes Termos que não possam ser dirimidas de forma amigável, fica eleito com exclusividade o Foro da Comarca da Capital do Estado de São Paulo, com renúncia a qualquer outro por mais privilegiado que seja.",
      ],
    },
  ],
};
