// Fonte de dados do Programa de Parceiros & Afiliados da AllLogic Online (AllLogic Partners)
// Baseado oficialmente em SGA/06-Comercial/parcerias/PROGRAMA-DE-PARCEIROS-E-AFILIADOS.md

export interface CommissionItem {
  name: string;
  type: string;
  commission: string;
  example: string;
  highlight?: boolean;
}

export interface SimulationTier {
  clients: number;
  monthlyRevenue: string;
  description: string;
}

export interface BenefitItem {
  icon: string;
  title: string;
  description: string;
}

export interface TargetAudienceItem {
  title: string;
  subtitle: string;
  description: string;
  icon: string;
}

export interface FaqItem {
  question: string;
  answer: string;
}

export interface ProductTutorialItem {
  id: string;
  name: string;
  badge: string;
  category: "saas" | "hosting" | "custom";
  tagline: string;
  targetAudience: string;
  painSolved: string;
  keyBenefits: string[];
  pitchScript: string;
  commissionSummary: string;
  demoUrl?: string;
  demoLabel?: string;
  detailsUrl: string;
}

export interface AffiliatesTutorialContent {
  badge: string;
  title: string;
  subtitle: string;
  tabs: {
    all: string;
    saas: string;
    hosting: string;
    custom: string;
  };
  copyScriptLabel: string;
  copiedScriptLabel: string;
  items: ProductTutorialItem[];
}

export interface AffiliatesRegisterContent {
  badge: string;
  title: string;
  subtitle: string;
  fields: {
    name: { label: string; placeholder: string; requiredMessage: string };
    email: { label: string; placeholder: string; requiredMessage: string };
    phone: { label: string; placeholder: string; requiredMessage: string };
    personType: { label: string; options: { pf: string; pj: string } };
    termsNote: string;
  };
  submitLabel: string;
  submittingLabel: string;
  success: {
    badge: string;
    title: string;
    subtitle: string;
    codeLabel: string;
    linkLabel: string;
    copyLabel: string;
    copiedLabel: string;
    commissionHighlight: string;
    trackingHighlight: string;
  };
}

export interface AffiliatesContent {
  meta: {
    title: string;
    description: string;
  };
  hero: {
    badge: string;
    title: string;
    highlight: string;
    description: string;
    ctaPrimary: {
      label: string;
      href: string;
    };
    ctaSecondary: {
      label: string;
      href: string;
    };
    trustPoints: string[];
  };
  commissions: {
    badge: string;
    title: string;
    description: string;
    categoryA: {
      title: string;
      subtitle: string;
      rate: string;
      items: CommissionItem[];
    };
    categoryB: {
      title: string;
      subtitle: string;
      items: CommissionItem[];
    };
    simulation: {
      title: string;
      subtitle: string;
      tiers: SimulationTier[];
    };
  };
  benefits: {
    badge: string;
    title: string;
    items: BenefitItem[];
  };
  audiences: {
    badge: string;
    title: string;
    description: string;
    items: TargetAudienceItem[];
  };
  tutorials: AffiliatesTutorialContent;
  register: AffiliatesRegisterContent;
  faq: {
    badge: string;
    title: string;
    items: FaqItem[];
  };
  cta: {
    title: string;
    description: string;
    buttonLabel: string;
    buttonHref: string;
    note: string;
  };
}

export const afiliadosContent: AffiliatesContent = {
  meta: {
    title: "Programa de Afiliados | AllLogic Partners — Comissões Recorrentes",
    description:
      "Seja afiliado oficial da AllLogic Online. Receba 15% recorrente em SaaS elegíveis, 12% recorrente em hospedagem, VPS e nuvem dedicada, e 10% pontual em sites e sistemas sob medida. Repasse via Pix após o fechamento mensal.",
  },
  hero: {
    badge: "AllLogic Partners",
    title: "Construa uma renda recorrente sólida com a tecnologia da",
    highlight: "AllLogic Online.",
    description:
      "Indique soluções digitais da Família Agillex e serviços de engenharia da AllLogic Online. Receba comissões conforme a modalidade de cada oferta, incluindo assinaturas recorrentes e projetos pontuais.",
    ctaPrimary: {
      label: "Quero meu link de afiliado!",
      href: "#cadastro",
    },
    ctaSecondary: {
      label: "Conhecer as Comissões",
      href: "#comissoes",
    },
    trustPoints: [
      "Comissão recorrente nas ofertas elegíveis",
      "Apuração mensal e repasse conforme saldo mínimo e validação cadastral",
      "Atribuição por último clique em janela de 60 dias",
      "Adesão 100% gratuita sem taxas de entrada",
    ],
  },
  commissions: {
    badge: "Remuneração Transparente",
    title: "Comissões pensadas para o seu crescimento contínuo",
    description:
      "Cada oferta tem uma regra transparente: 15% recorrente nas assinaturas SaaS elegíveis; 12% recorrente em hospedagem, VPS e nuvem dedicada; e 10% pontual em sites, landing pages, sistemas sob medida e automações.",
    categoryA: {
      title: "Categoria A: Soluções SaaS Recorrentes (Família Agillex)",
      subtitle: "15% recorrente em todas as soluções da Família Agillex: Agenda, Atende, Hub, Destrava, Cobrança, Reputação e GED.",
      rate: "15% Recorrente Mensal",
      items: [
        {
          name: "Agillex Agenda Starter",
          type: "Agendamento Online (1 profissional)",
          commission: "15% recorrente",
          example: "R$ 7,49 / mês por cliente",
        },
        {
          name: "Agillex Agenda Pro",
          type: "Agendamento Online (Até 5 profissionais)",
          commission: "15% recorrente",
          example: "R$ 14,99 / mês por cliente",
        },
        {
          name: "Agillex Agenda Enterprise",
          type: "Agendamento Online (Até 10 profissionais)",
          commission: "15% recorrente",
          example: "R$ 25,49 / mês por cliente",
        },
        {
          name: "Agillex Atende Starter",
          type: "IA no WhatsApp (até 500 conversas)",
          commission: "15% recorrente",
          example: "R$ 14,99 / mês por cliente",
        },
        {
          name: "Agillex Atende Pro",
          type: "IA no WhatsApp (até 2.000 conversas)",
          commission: "15% recorrente",
          example: "R$ 26,99 / mês por cliente",
        },
        {
          name: "Agillex Hub Pro",
          type: "Plataforma Completa Unificada",
          commission: "15% recorrente",
          example: "R$ 37,49 / mês por cliente",
          highlight: true,
        },
        {
          name: "Agillex Hub Anual",
          type: "Plano Anual com Desconto",
          commission: "15% do plano anual",
          example: "R$ 359,82 / ano (equivale a R$ 29,99/mês)",
          highlight: true,
        },
        {
          name: "Agillex Destrava (Combo)",
          type: "Atende Pro + Agenda Pro + CRM + Reputação Pro",
          commission: "15% recorrente",
          example: "R$ 37,49 / mês por cliente",
          highlight: true,
        },
        {
          name: "Agillex Cobrança",
          type: "Régua de cobrança automatizada no WhatsApp com Pix via Asaas",
          commission: "15% recorrente",
          example: "15% sobre cada pagamento elegível efetivamente recebido e liquidado",
        },
        {
          name: "Agillex Reputação",
          type: "Gestão de avaliações no Google e respostas com IA",
          commission: "15% recorrente",
          example: "15% sobre cada pagamento elegível efetivamente recebido e liquidado",
        },
        {
          name: "Agillex GED",
          type: "Gestão eletrônica de documentos com OCR e IA",
          commission: "15% recorrente",
          example: "15% sobre cada pagamento elegível efetivamente recebido e liquidado",
        },
      ],
    },
    categoryB: {
      title: "Categoria B: Serviços de Engenharia sob Medida e Hospedagem",
      subtitle: "Comissões recorrentes sobre infraestrutura gerenciada e pontuais sobre projetos digitais.",
      items: [
        {
          name: "Criação de Sites e Landing Pages",
          type: "Desenvolvimento web de alta conversão",
          commission: "10% pontual",
          example: "Exemplo ilustrativo: 10% sobre o valor elegível efetivamente recebido e liquidado pela AllLogic Online.",
        },
        {
          name: "Hospedagem Gerenciada cPanel",
          type: "Servidores CloudLinux com SSL grátis",
          commission: "12% recorrente mensal",
          example: "Exemplo ilustrativo: 12% sobre cada mensalidade elegível efetivamente recebida e liquidada.",
        },
        {
          name: "Servidores VPS & Nuvem Dedicada",
          type: "Infraestrutura corporativa Linux/Docker gerenciada",
          commission: "12% recorrente mensal",
          example: "Exemplo ilustrativo: 12% sobre cada mensalidade elegível efetivamente recebida e liquidada.",
        },
        {
          name: "Sistemas sob Medida e Automação",
          type: "Aplicações e integrações empresariais",
          commission: "10% pontual",
          example: "Projeto de R$10.000 -> R$ 1.000 de comissão",
        },
      ],
    },
    simulation: {
      title: "Simulação de Renda Recorrente do Afiliado",
      subtitle: "Veja o poder dos ganhos acumulados indicando a plataforma Agillex Hub Pro:",
      tiers: [
        {
          clients: 5,
          monthlyRevenue: "R$ 187,43 / mês",
          description: "Simulação ilustrativa de comissão recorrente com 5 empresas ativas, sujeita a pagamentos recebidos, elegibilidade e regras dos Termos.",
        },
        {
          clients: 15,
          monthlyRevenue: "R$ 562,28 / mês",
          description: "Comissões apuradas mensalmente e repassadas conforme o calendário, o saldo mínimo e as condições cadastrais e fiscais dos Termos.",
        },
        {
          clients: 30,
          monthlyRevenue: "R$ 1.124,55 / mês",
          description: "Simulação ilustrativa anual, sujeita à permanência dos clientes, pagamentos efetivamente recebidos e regras dos Termos.",
        },
      ],
    },
  },
  benefits: {
    badge: "Diferenciais",
    title: "Por que se tornar um Afiliado da<br class=\"hide-on-mobile\" /> AllLogic Online?",
    items: [
      {
        icon: "repeat",
        title: "Renda Recorrente Real",
        description:
          "Nas assinaturas SaaS e na hospedagem gerenciada elegíveis, a comissão é apurada a cada pagamento confirmado enquanto o contrato permanecer ativo.",
      },
      {
        icon: "clock",
        title: "Janela de Atribuição de 60 Dias",
        description:
          "O cookie de indicação dura 60 dias a partir do último clique válido. Cada novo link de afiliado substitui o código anterior e reinicia essa janela.",
      },
      {
        icon: "shield-check",
        title: "Suporte e Infraestrutura por Nossa Conta",
        description:
          "Você cuida apenas da indicação. Toda a hospedagem, manutenção técnica, atualizações de IA e suporte ao cliente final ficam a cargo da equipe da AllLogic Online.",
      },
      {
        icon: "zap",
        title: "Compatível com o Teste Grátis de 14 Dias",
        description:
          "Seu indicado pode testar qualquer solução da Família Agillex gratuitamente por 14 dias sem cartão de crédito. Ao efetuar a primeira mensalidade, sua comissão entra em vigor.",
      },
      {
        icon: "credit-card",
        title: "Repasses via Pix",
        description:
          "O ciclo fecha no último dia útil do mês. O repasse via Pix está previsto para o dia 10 do mês seguinte, ou próximo dia útil, desde que haja saldo elegível mínimo de R$ 100,00, conciliação concluída e dados cadastrais e fiscais válidos. No encerramento, aplica-se a regra de liquidação residual dos Termos.",
      },
      {
        icon: "award",
        title: "Soluções de Altíssima Retenção",
        description:
          "A recorrência depende da permanência do cliente, da continuidade do serviço e do efetivo recebimento dos pagamentos; não há garantia de duração ou de renda.",
      },
    ],
  },
  audiences: {
    badge: "Para Quem é",
    title: "O programa perfeito para quem conecta empresas e pessoas à tecnologia",
    description:
      "Profissionais autônomos, agências e criadores de conteúdo podem divulgar as soluções da AllLogic Online e encaminhar interessados aos canais oficiais.",
    items: [
      {
        icon: "layout",
        title: "Agências Digitais & Gestores de Tráfego",
        subtitle: "Aumente a retenção e o ROI das suas campanhas",
        description:
          "Apresente o Agillex Atende a empresas que recebem contatos por anúncios e desejam organizar e agilizar o atendimento pelo WhatsApp. Encaminhe os interessados à equipe AllLogic Online.",
      },
      {
        icon: "code",
        title: "Desenvolvedores & Designers Web",
        subtitle: "Entregue projetos completos com infraestrutura pronta",
        description:
          "Agregue hospedagem cPanel com isolamento CloudLinux e agendamento online pronto aos sites que você cria para seus clientes, gerando renda recorrente sem trabalho adicional.",
      },
      {
        icon: "briefcase",
        title: "Contadores & Consultores Empresariais",
        subtitle: "Reduza custos operacionais de seus clientes",
        description:
          "Compartilhe informações oficiais sobre automação de atendimento e agendamento com empresas que buscam organizar suas rotinas.",
      },
      {
        icon: "users",
        title: "Clientes & Empreendedores (Indique e Ganhe)",
        subtitle: "Monetize sua rede de contatos empresariais",
        description:
          "Indique as ferramentas que você mesmo utiliza no dia a dia para colegas de profissão e amigos empresários e receba uma fatia de cada assinatura.",
      },
    ],
  },
  tutorials: {
    badge: "Capacitação do Afiliado",
    title: "Como Apresentar e Indicar Nossas Soluções",
    subtitle:
      "Conheça os materiais oficiais, compartilhe informações sobre as soluções e encaminhe interessados aos canais da AllLogic Online. Preços, diagnóstico, propostas e negociações são conduzidos exclusivamente pela nossa equipe.",
    tabs: {
      all: "Todos os Produtos & Serviços",
      saas: "Produtos SaaS (Recorrência)",
      hosting: "Hospedagem & Nuvem",
      custom: "Engenharia sob Medida",
    },
    copyScriptLabel: "Copiar Mensagem de Apresentação",
    copiedScriptLabel: "Script Copiado!",
    items: [
      {
        id: "agillex-agenda",
        name: "Agillex Agenda",
        badge: "Agendamento Online 24/7",
        category: "saas",
        tagline: "Sistema de agendamento online sincronizado com Google Calendar e lembretes automáticos no WhatsApp.",
        targetAudience: "Salões de beleza, barbearias, clínicas odontológicas e médicas, petshops, manicures, estúdios, psicólogos e autônomos que atendem com hora marcada.",
        painSolved: "Ajuda a reduzir o trabalho manual de combinar horários e organizar confirmações com clientes.",
        keyBenefits: [
          "Página pública de agendamento para que o cliente consulte horários disponíveis e solicite seu próprio horário.",
          "Sincronização bidirecional em tempo real com o Google Calendar de toda a equipe.",
          "Lembretes automáticos enviados no WhatsApp do cliente antes do horário marcado.",
          "Zero taxa abusiva de marketplace: a empresa é dona dos seus clientes e dados.",
        ],
        pitchScript: "Oi [Nome]! Se sua empresa organiza horários pelo WhatsApp, vale conhecer o Agillex Agenda da AllLogic Online. A ferramenta oferece uma página de agendamento e recursos de confirmação. Consulte as informações oficiais e fale diretamente com a equipe AllLogic Online: [link]",
        commissionSummary: "15% sobre cada pagamento elegível efetivamente recebido e liquidado enquanto o plano permanecer ativo, conforme os Termos.",
        demoUrl: "https://agenda.agillex.com.br/salao-premium",
        demoLabel: "Ver Demonstrações ao Vivo",
        detailsUrl: "/agillex-agenda",
      },
      {
        id: "agilex-atende",
        name: "Agillex Atende",
        badge: "Atendente com IA no WhatsApp 24/7",
        category: "saas",
        tagline: "Atendente Inteligente com IA humanizada que responde no WhatsApp oficial 24h, entende textos e áudios e faz transbordo humano.",
        targetAudience: "Empresas que recebem muitas mensagens repetitivas, perdem vendas fora do horário comercial (noites e finais de semana) ou demoram para responder leads de anúncios.",
        painSolved: "A demora no atendimento pode prejudicar oportunidades. O Agillex Atende ajuda a organizar respostas e conversas no WhatsApp.",
        keyBenefits: [
          "Compreende áudios de voz naturais e mensagens de texto com altíssima fidelidade.",
          "Treinado na realidade da empresa (base RAG exclusiva — sem alucinações).",
          "Transbordo humano em 1 clique para a equipe com histórico preservado.",
          "Consumo da IA 100% incluso na mensalidade (sem surpresas de faturas em dólar).",
        ],
        pitchScript: "Oi [Nome]! Você costuma perder clientes que mandam mensagem no WhatsApp fora do horário de expediente ou no almoço? A AllLogic Online tem o Agillex Atende, um atendente com IA que conversa no WhatsApp da sua empresa 24 horas por dia, entende áudios e responde dúvidas na hora. Se quiser conhecer, te mostro como funciona: [link]",
        commissionSummary: "15% sobre cada pagamento elegível efetivamente recebido e liquidado, conforme o plano e os Termos.",
        detailsUrl: "/agillex-atende",
      },
      {
        id: "agillex-hub",
        name: "Agillex Hub",
        badge: "Plataforma Operacional Unificada",
        category: "saas",
        tagline: "Central completa que unifica Atendimento IA no WhatsApp, Agendamento Online, CRM Kanban e Cobrança com Taxa Fixa de R$ 1,99.",
        targetAudience: "Empresas e clínicas que usam vários sistemas separados e querem centralizar recepção, vendas, agenda e cobrança em uma única tela.",
        painSolved: "Ajuda a reunir recursos de atendimento, agenda e cobrança, reduzindo a necessidade de alternar entre ferramentas desconectadas.",
        keyBenefits: [
          "Tudo integrado: WhatsApp IA + Agendamento Sincronizado + Funil CRM + Checkout.",
          "Taxa fixa imbatível de R$ 1,99 por venda no Pix/Cartão via Asaas (sem comissão sobre faturamento).",
          "Arquitetura multi-tenant pronta para matriz e filiais.",
          "Relatórios e métricas de conversão e receita em tempo real.",
        ],
        pitchScript: "Oi [Nome]! A AllLogic Online oferece soluções para organizar atendimento, agenda e cobranças em um só ambiente. Se quiser conhecer os recursos e condições oficiais, fale diretamente com a equipe AllLogic Online: [link]",
        commissionSummary: "15% sobre cada pagamento elegível efetivamente recebido e liquidado; no plano anual, aplica-se a regra específica de pagamento à vista ou parcelado dos Termos.",
        detailsUrl: "/agillex-hub",
      },
      {
        id: "agillex-destrava",
        name: "Agillex Destrava (Combo)",
        badge: "Captação, Agenda & 5★ Google",
        category: "saas",
        tagline: "Combo focado em conversão local unindo Agillex Atende Pro, Agillex Agenda Pro, CRM Kanban e Agillex Reputação Pro.",
        targetAudience: "Marmorarias, oficinas, clínicas, empresas de serviços sob medida e negócios locais que vendem pelo WhatsApp e dependem da nota no Google.",
        painSolved: "Evita perda de orçamentos por demora no WhatsApp, faltas em visitas técnicas e falta de fluxo contínuo de avaliações 5 estrelas.",
        keyBenefits: [
          "Agillex Atende Pro 24/7 (texto e áudio) + CRM Kanban integrado.",
          "Agillex Agenda Pro (até 5 profissionais) sincronizado ao Google Calendar.",
          "Agillex Reputação Pro com filtro protetor e direcionamento para Google Maps.",
          "Economia mensal real frente à contratação avulsa dos módulos.",
        ],
        pitchScript: "Oi [Nome]! A AllLogic Online criou o Agillex Destrava, um combo específico que junta Atendimento IA 24/7 no WhatsApp, Agenda online e Acelerador de avaliações 5 estrelas no Google. Vale conhecer: [link]",
        commissionSummary: "15% recorrente sobre cada pagamento confirmado do combo SaaS enquanto a assinatura permanecer ativa.",
        detailsUrl: "/agillex-destrava",
      },
      {
        id: "agillex-cobranca",
        name: "Agillex Cobrança",
        badge: "Régua Ativa no WhatsApp com Pix",
        category: "saas",
        tagline: "Automatiza lembretes antes, no dia e após o vencimento, com Pix Copia e Cola integrado ao Asaas.",
        targetAudience: "Clínicas, prestadores de serviços, academias, escolas, contabilidades e empresas que cobram mensalidades, serviços ou sinais.",
        painSolved: "Reduz o trabalho de cobrança manual, os atrasos e o constrangimento de lembrar clientes sobre pagamentos pendentes.",
        keyBenefits: [
          "Régua de avisos preventivos, no vencimento e de recuperação amigável.",
          "Pix Copia e Cola integrado ao gateway Asaas.",
          "Confirmação automática da liquidação por webhook.",
          "Histórico e painel de métricas de cobranças e pagamentos.",
        ],
        pitchScript: "Oi [Nome]! Você ainda precisa lembrar seus clientes manualmente sobre mensalidades e pagamentos? O Agillex Cobrança automatiza os avisos pelo WhatsApp e envia o Pix pronto para pagar. Assim você reduz atrasos e ganha tempo. Conheça: [link]",
        commissionSummary: "15% recorrente sobre cada pagamento confirmado do plano SaaS enquanto a assinatura permanecer ativa.",
        detailsUrl: "/agillex-cobranca",
      },
      {
        id: "agillex-reputacao",
        name: "Agillex Reputação",
        badge: "Avaliações no Google com IA",
        category: "saas",
        tagline: "Organiza convites pós-atendimento e ajuda a responder avaliações do Google com inteligência artificial.",
        targetAudience: "Clínicas, salões, restaurantes, oficinas, lojas e negócios locais que dependem de confiança e presença nas buscas.",
        painSolved: "Ajuda empresas a manter um fluxo consistente de avaliações e responder clientes sem depender de tarefas manuais.",
        keyBenefits: [
          "Convites de avaliação enviados após o atendimento pelo WhatsApp.",
          "Organização do feedback e acompanhamento da satisfação.",
          "Sugestões de respostas humanizadas para avaliações com IA.",
          "Apoio à presença e à reputação da empresa nas buscas locais.",
        ],
        pitchScript: "Oi [Nome]! As avaliações no Google influenciam a confiança de quem encontra sua empresa. O Agillex Reputação organiza os convites após o atendimento e ajuda sua equipe a responder avaliações com IA. Veja como funciona: [link]",
        commissionSummary: "15% recorrente sobre cada pagamento confirmado do plano SaaS enquanto a assinatura permanecer ativa.",
        detailsUrl: "/agillex-reputacao",
      },
      {
        id: "agillex-ged",
        name: "Agillex GED",
        badge: "Documentos com OCR e IA",
        category: "saas",
        tagline: "Centraliza documentos, extrai informações de PDFs e imagens com IA e alerta vencimentos pelo WhatsApp.",
        targetAudience: "Contabilidades, escritórios jurídicos, clínicas, imobiliárias, RH e empresas que administram contratos e documentos.",
        painSolved: "Reduz arquivos dispersos, buscas demoradas e riscos de perder prazos de certidões, contratos e documentos importantes.",
        keyBenefits: [
          "Organização de contratos, certidões, notas e laudos em cofre digital.",
          "OCR e extração automática de dados com IA.",
          "Alertas de vencimento e recebimento de documentos pelo WhatsApp.",
          "Portal documental e assinatura eletrônica integrada.",
        ],
        pitchScript: "Oi [Nome]! Sua empresa ainda perde tempo procurando contratos, certidões e documentos em pastas e conversas? O Agillex GED organiza os arquivos, usa IA para localizar informações e avisa sobre vencimentos. Conheça: [link]",
        commissionSummary: "15% recorrente sobre cada pagamento confirmado do plano SaaS enquanto a assinatura permanecer ativa.",
        detailsUrl: "/agillex-ged",
      },
      {
        id: "hospedagem-cpanel",
        name: "Hospedagem Gerenciada cPanel",
        badge: "Sites, WordPress & E-mails",
        category: "hosting",
        tagline: "Hospedagem de alta estabilidade com isolamento CloudLinux, painel cPanel, SSL grátis automático e e-mails corporativos profissionais.",
        targetAudience: "Empresas com sites institucionais, blogs em WordPress, lojas virtuais e negócios que precisam de contas de e-mail corporativo (@suaempresa.com.br) sem oscilação.",
        painSolved: "Sites lentos que caem com frequência, e-mails corporativos que vão para o SPAM ou caem, e a falta de suporte técnico qualificado nos provedores genéricos.",
        keyBenefits: [
          "Painel cPanel oficial em português, intuitivo e fácil de administrar.",
          "Armazenamento ultrarrápido NVMe e isolamento de recursos CloudLinux.",
          "Certificado SSL (cadeado verde) gratuito e renovado automaticamente.",
          "Suporte técnico humanizado e próximo fornecido pelos especialistas da AllLogic Online.",
        ],
        pitchScript: "Oi [Nome]! Sua empresa ainda usa e-mail @gmail gratuito ou seu site sofre com lentidão? A AllLogic Online oferece Hospedagem Gerenciada cPanel com recursos para sites e e-mails corporativos. Se quiser conhecer, consulte as informações oficiais e fale diretamente com a equipe da AllLogic: [link]",
        commissionSummary: "12% sobre cada mensalidade elegível efetivamente recebida e liquidada enquanto a hospedagem permanecer ativa, conforme os Termos.",
        detailsUrl: "/dominios-e-hospedagem#hospedagem-sites",
      },
      {
        id: "servidores-vps",
        name: "Servidores VPS & Nuvem Dedicada",
        badge: "Infraestrutura Corporativa & Nuvem",
        category: "hosting",
        tagline: "Ambientes em servidores virtuais privados (VPS Linux / Oracle Cloud / Docker) com alta disponibilidade, monitoramento e sustentação contínua.",
        targetAudience: "Startups, desenvolvedores, empresas com sistemas web próprios, aplicações com alto volume de dados, bancos PostgreSQL/MySQL e APIs corporativas.",
        painSolved: "A complexidade técnica e o custo elevado de gerenciar servidores em nuvem por conta própria, risco de ataques, indisponibilidade e falhas de backup.",
        keyBenefits: [
          "Recursos dedicados de alta performance (vCPU, RAM e NVMe isolados).",
          "Arquitetura moderna com Docker, Traefik, PostgreSQL e backups automatizados.",
          "Sustentação técnica contínua e monitoramento de saúde 24/7.",
          "Escalabilidade sob demanda sem interrupção dos serviços.",
        ],
        pitchScript: "Oi [Nome]! Se sua empresa tem um software ou sistema web e precisa de um servidor na nuvem confiável, sem dor de cabeça de configuração e manutenção, a AllLogic Online cuida de toda a infraestrutura VPS com backups diários e monitoramento 24h. Vale a pena conversar com os engenheiros deles: [link]",
        commissionSummary: "12% recorrente mensal sobre cada mensalidade elegível efetivamente recebida e liquidada, enquanto o serviço permanecer ativo, conforme os Termos.",
        detailsUrl: "/dominios-e-hospedagem",
      },
      {
        id: "gestao-dominios",
        name: "Registro e Gestão de Domínios",
        badge: "Identidade Digital Oficial",
        category: "hosting",
        tagline: "Registro e blindagem de domínios nacionais (.com.br) e internacionais (.com, .net), com gestão de zonas de DNS e segurança Whois.",
        targetAudience: "Novos negócios nascendo ou empresas que precisam proteger sua marca na internet e garantir que seus apontamentos de e-mail e site nunca saiam do ar.",
        painSolved: "Perda de domínios por esquecimento de renovação, erros complexos de configuração de DNS e e-mails desconfigurados.",
        keyBenefits: [
          "Gestão técnica completa de entradas DNS (A, CNAME, MX, SPF, DKIM e DMARC).",
          "Alerta e renovação preventiva para a empresa nunca perder a titularidade da marca.",
          "Configuração correta para evitar que e-mails caiam na caixa de spam.",
        ],
        pitchScript: "Oi [Nome]! Você já garantiu o domínio oficial da sua marca na internet? Registrar o seu .com.br com a AllLogic Online garante configuração correta dos e-mails e segurança total contra roubo de marca. Veja como registrar: [link]",
        commissionSummary: "Comissão específica para domínios ainda não definida no SGA; valide a condição antes da indicação.",
        detailsUrl: "/dominios-e-hospedagem",
      },
      {
        id: "sites-landing-pages",
        name: "Criação de Sites e Landing Pages",
        badge: "Engenharia Web sob Medida",
        category: "custom",
        tagline: "Sites institucionais e páginas de vendas modernas em Astro e TypeScript com carregamento instantâneo e SEO para o Google.",
        targetAudience: "Empresas que não têm site, têm um site antigo/lento ou páginas que não passam credibilidade profissional.",
        painSolved: "Sites desatualizados ou lentos podem prejudicar a experiência de navegação e a apresentação da empresa.",
        keyBenefits: [
          "Arquitetura Astro com foco em carregamento eficiente e menor dependência de JavaScript no navegador.",
          "Design 100% responsivo para celulares e alinhado à identidade visual da marca.",
          "Otimizado para o Google (SEO técnico e metadados estruturados schema.org).",
          "Sem vulnerabilidades de plugins pesados ou brechas de segurança.",
        ],
        pitchScript: "Oi [Nome]! Reparei no site da sua empresa e acho que dá para deixá-lo muito mais moderno e rápido no celular. A AllLogic Online desenvolve sites de altíssima performance que ajudam a passar muito mais credibilidade e converter visitantes em clientes. Quer ver alguns exemplos do portfólio deles? Dá uma olhada: [link]",
        commissionSummary: "10% pontual sobre o valor elegível do projeto efetivamente recebido e liquidado pela AllLogic Online, conforme os Termos.",
        detailsUrl: "/#portfolio",
      },
      {
        id: "sistemas-automacao",
        name: "Sistemas Web & Automação de Processos",
        badge: "Engenharia de Software & APIs",
        category: "custom",
        tagline: "Desenvolvimento de softwares corporativos, painéis administrativos e automações inteligentes entre sistemas e APIs.",
        targetAudience: "Médias empresas e negócios com rotinas manuais pesadas em planilhas que precisam de um software próprio para escalar.",
        painSolved: "Gargalos operacionais, erros humanos em digitação repetitiva e falta de relatórios em tempo real para a tomada de decisões.",
        keyBenefits: [
          "Software desenhado 100% sob medida para a regra de negócio exclusiva da empresa.",
          "Integração de APIs com gateways, ERPs, CRMs e bancos de dados.",
          "Redução drástica de custos com mão de obra manual e retrabalho.",
          "Código próprio, escalável e documentado.",
        ],
        pitchScript: "Oi [Nome]! Se sua equipe ainda perde horas preenchendo planilhas manuais ou se o software atual não atende o modelo do seu negócio, a AllLogic Online desenvolve sistemas sob medida e automações de processos. Eles fazem um diagnóstico técnico gratuito: [link]",
        commissionSummary: "10% pontual sobre o valor elegível do projeto efetivamente recebido e liquidado pela AllLogic Online, conforme os Termos.",
        detailsUrl: "/#diagnostico",
      },
    ],
  },
  register: {
    badge: "Credenciamento Oficial",
    title: "Link exclusivo de Afiliado",
    subtitle:
      "Preencha o formulário a seguir para solicitar sua participação no Programa de Afiliados da AllLogic Online.",
    fields: {
      name: {
        label: "Nome Completo ou Razão Social",
        placeholder: "Seu nome ou nome da sua empresa",
        requiredMessage: "Informe seu nome completo ou razão social.",
      },
      email: {
        label: "E-mail Profissional",
        placeholder: "seuemail@exemplo.com.br",
        requiredMessage: "Informe um e-mail válido para comunicações do programa.",
      },
      phone: {
        label: "WhatsApp de Contato",
        placeholder: "(11) 99999-9999",
        requiredMessage: "Informe seu WhatsApp com DDD.",
      },
      personType: {
        label: "Tipo de Pessoa",
        options: {
          pf: "Pessoa Física (CPF)",
          pj: "Pessoa Jurídica (CNPJ)",
        },
      },
      termsNote:
        "Ao se cadastrar, você concorda com os termos e regras operacionais do Programa de Afiliados AllLogic Online.",
    },
    submitLabel: "Cadastrar-se no programa",
    submittingLabel: "Enviando solicitação...",
    success: {
      badge: "Cadastro Concluído",
      title: "Seu cadastro foi concluído!",
      subtitle:
        "Sua conta é ativada automaticamente. Enviamos por e-mail o login e uma senha provisória; após alterá-la no primeiro acesso, seu código e link de divulgação serão liberados.",
      codeLabel: "Seu Código Exclusivo de Afiliado",
      linkLabel: "Seu Link Oficial de Indicação",
      copyLabel: "Copiar Link",
      copiedLabel: "Link Copiado!",
      commissionHighlight: "Comissões exibidas após confirmação do pagamento e apuração do ciclo",
      trackingHighlight: "Janela de atribuição de 60 dias, conforme a regra de último clique",
    },
  },
  faq: {
    badge: "Tire suas Dúvidas",
    title: "Perguntas frequentes sobre o programa",
    items: [
      {
        question: "Quanto custa para me tornar um afiliado?",
        answer:
          "A adesão é 100% gratuita. Você não paga nenhuma taxa de inscrição, mensalidade ou manutenção para participar do programa AllLogic Partners.",
      },
      {
        question: "Como e quando recebo as minhas comissões?",
        answer:
          "As comissões são apuradas mensalmente. O repasse ocorre no dia 10 (ou próximo dia útil), desde que o saldo elegível alcance R$ 100,00, a conciliação esteja concluída e os dados cadastrais, fiscais e bancários estejam válidos. Retenções legais aplicáveis serão demonstradas. No encerramento da participação, o saldo positivo incontroverso inferior ao mínimo será liquidado conforme os Termos.",
      },
      {
        question: "Quando preciso informar minha chave Pix?",
        answer:
          "A chave Pix não é solicitada no formulário inicial. Depois de concluir o primeiro acesso e alterar a senha provisória, você poderá cadastrá-la no painel autenticado. Para cadastrar ou alterar a chave, será exigida sua senha atual e enviaremos um aviso de segurança ao e-mail da conta.",
      },
      {
        question: "Preciso ter empresa aberta (CNPJ) para receber?",
        answer:
          "Aceitamos pessoas físicas maiores de 18 anos e pessoas jurídicas. O cadastro é ativado automaticamente, sem prejuízo de verificações posteriores e da possibilidade de suspensão ou encerramento em caso de irregularidade. Poderemos solicitar dados e documentos de identificação, fiscais e de titularidade da chave de recebimento. As retenções legais aplicáveis dependem do enquadramento do afiliado.",
      },
      {
        question: "Como funciona a janela do cookie de 60 dias?",
        answer:
          "Quando alguém acessa um link válido de afiliado, o código é gravado em um cookie com duração de 60 dias. Se acessar outro link de afiliado nesse período, o novo código substitui o anterior e reinicia a contagem. No checkout, vale a indicação do último clique válido.",
      },
      {
        question: "E se o cliente começar pelo teste gratuito de 14 dias?",
        answer:
          "O trial gratuito de 14 dias não gera comissão. A comissão passa a ser devida somente após o primeiro pagamento elegível ser efetivamente recebido e liquidado pela AllLogic Online.",
      },
      {
        question: "Existe valor mínimo para saque?",
        answer:
          "Durante a participação, o mínimo para repasse é de R$ 100,00 e o saldo elegível inferior acumula. No encerramento, o saldo positivo incontroverso abaixo do mínimo será liquidado em até 30 dias após a conciliação final, sem direito a comissões sobre renovações futuras após a saída, observadas as condições dos Termos.",
      },
      {
        question: "Como funciona o registro manual quando o cliente fecha fora do link?",
        answer:
          "Se o cliente for atendido de forma consultiva fora do link oficial, você deve registrar a indicação manualmente no Painel do Afiliado antes do envio de proposta ou contratação. A AllLogic Online valida a elegibilidade em até 2 dias úteis (não pode ser cliente ou lead ativo nos últimos 90 dias). Se aceito, o lead fica protegido por 60 dias corridos (prorrogável por até 30 dias com proposta formal) e prevalece sobre cliques posteriores, respeitando eventual Last-Click anterior ao registro.",
      },
      {
        question: "Qual é a empresa responsável pelos pagamentos?",
        answer:
          "O programa é administrado por Wellington Lucas Lima Dresler - ME (AllLogic Online), CNPJ 08.784.339/0001-38, com sede na Rua Feitiço da Vila, 425, Bloco 6B, Apartamento 01, Chácara Santa Maria, São Paulo/SP, CEP 05879-000.",
      },
      {
        question: "Eu preciso prestar suporte técnico ao cliente que indicar?",
        answer:
          "Não. Sua atuação se limita a divulgar materiais oficiais e encaminhar interessados. A AllLogic Online conduz qualificação, diagnóstico, preços, escopo, prazos, propostas, negociação, contratação, cobrança e suporte. O afiliado não pode negociar condições, aceitar pedidos ou receber pagamentos em nome da empresa.",
      },
    ],
  },
  cta: {
    title: "Comece a lucrar com o ecossistema da AllLogic Online hoje mesmo.",
    description:
      "Solicite sua participação gratuitamente para divulgar seu link de afiliado e encaminhar interessados à AllLogic Online.",
    buttonLabel: "Cadastrar Gratuitamente",
    buttonHref: "#cadastro",
    note: "",
  },
};
