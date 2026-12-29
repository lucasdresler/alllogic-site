// Conteúdo textual e dados da página /agillex-destrava, isolados da camada de apresentação.
//
// Solução comercial: Agillex Destrava (Combo Captação & Conversão Local: Agillex Atende Pro + Agillex Agenda Pro + CRM Kanban + Agillex Reputação Pro).
// Rota pública: /agillex-destrava/
// Organização: AllLogic Online — Engenharia de Soluções Digitais

export interface DestravaCTA {
  label: string;
  href: string;
  target?: string;
  rel?: string;
}

export interface DestravaHeroContent {
  badge: string;
  title: string;
  highlight: string;
  description: string;
  actions: {
    primary: DestravaCTA;
    secondary: DestravaCTA;
  };
  trust: string;
}

export interface DestravaAudienceItem {
  icon: string;
  title: string;
  description: string;
}

export interface DestravaPillarItem {
  badge: string;
  title: string;
  tagline: string;
  description: string;
  highlights: string[];
}

export interface DestravaPricingTier {
  id: string;
  name: string;
  badge: string;
  popular?: boolean;
  tagline: string;
  standaloneTotal: string;
  priceMonthly: string;
  priceMonthlyVal: number;
  priceYearlyMonthly: string;
  priceYearlyMonthlyVal: number;
  periodMonthly: string;
  periodYearly: string;
  yearlyDiscount: string;
  description: string;
  features: string[];
  cta: DestravaCTA;
}

export const agillexDestravaContent = {
  meta: {
    title: "Agillex Destrava — Combo WhatsApp IA, Agenda e Reputação Google | AllLogic Online",
    description:
      "Combo oficial para captação e conversão local: Agillex Atende Pro (IA 24/7 no WhatsApp), Agillex Agenda Pro (até 5 profissionais), CRM Kanban e Agillex Reputação Pro (5 estrelas no Google) em um só plano.",
  },
  hero: {
    badge: "Combo Captação & Conversão Local",
    title: "Agillex Destrava: Atenda em segundos no WhatsApp, agende sem retrabalho e",
    highlight: "conquiste 5 estrelas no Google",
    description:
      "Criado pela AllLogic Online para negócios locais e empresas de serviços que querem destravar pedidos todos os dias: une Agillex Atende Pro (IA 24/7 por texto e áudio), Agillex Agenda Pro (sincronizado com Google Calendar), CRM Kanban e Agillex Reputação Pro em um combo único com economia mensal real.",
    actions: {
      primary: {
        label: "Começar 14 dias grátis",
        href: "https://hub.agillex.com.br/checkout?modulo=destrava&plano=destrava&trial=true",
        target: "_blank",
        rel: "noopener noreferrer",
      },
      secondary: {
        label: "Ver os 4 módulos inclusos",
        href: "#pilares-destrava",
        target: "_self",
        rel: "",
      },
    },
    trust:
      "Agillex Atende Pro (2.000 conv./mês) · Agillex Agenda Pro (5 prof.) · CRM Kanban · Agillex Reputação Pro · 14 dias grátis",
  } satisfies DestravaHeroContent,
  audience: {
    eyebrow: "Para quem é o Agillex Destrava",
    title: "Desenhado para empresas locais que vendem por orçamento, visita técnica ou horário marcado",
    complement:
      "Quando o cliente chama no WhatsApp enquanto a equipe está produzindo, atendendo ou na rua, cada minuto sem resposta custa um orçamento — e cada serviço bem entregue sem convite de avaliação deixa sua nota no Google estagnada.",
    description:
      "O Agillex Destrava resolve a jornada completa da captação à reputação sem obrigar você a pagar por módulos financeiros que ainda não precisa usar.",
    items: [
      {
        icon: "🪨",
        title: "Marmorarias & Sob Medida",
        description:
          "Triagem técnica de pedras, medidas, bordas e cubas 24/7 por texto e áudio, trava de medição pós-marcenaria na agenda e proteção da reputação pós-instalação.",
      },
      {
        icon: "🔧",
        title: "Oficinas, Estética Automotiva & Serviços",
        description:
          "Respostas rápidas no WhatsApp enquanto os técnicos estão no pátio, confirmação de horários de avaliação/entrega e fluxo contínuo de avaliações 5 estrelas.",
      },
      {
        icon: "⚕",
        title: "Clínicas, Estúdios & Consultórios",
        description:
          "Recepção 24/7 para dúvidas e agendamentos de até 5 profissionais, lembretes automáticos para reduzir faltas e pesquisa de satisfação pós-consulta.",
      },
      {
        icon: "🏗️",
        title: "Empresas de Reforma, Vidraçaria & Planejados",
        description:
          "Qualificação do estágio da obra antes de deslocar equipe para visita técnica, histórico organizado no Kanban e validação pública só de clientes satisfeitos.",
      },
    ] satisfies DestravaAudienceItem[],
  },
  pillars: {
    eyebrow: "4 Motores Conectados",
    title: "Tudo o que compõe o Combo Agillex Destrava",
    description:
      "Unimos os quatro recursos essenciais para transformar mensagens perdidas no WhatsApp em agendamentos confirmados e reputação crescente no Google Maps.",
    items: [
      {
        badge: "01 · Atendimento IA 24/7",
        title: "Agillex Atende Pro (2.000 conversas/mês)",
        tagline: "Lê texto e áudios de voz, qualifica o pedido e transfere com resumo pronto.",
        description:
          "Responde instantaneamente fora do horário comercial ou nos picos de produção. Treinado com os produtos, prazos e regras técnicas da sua empresa, organiza os dados do cliente e transfere para sua equipe assumir em 1 clique.",
        highlights: [
          "Compreensão natural de textos e áudios no WhatsApp Oficial",
          "Triagem estruturada sem chutar preços fechados ou inventar prazos",
          "Pausa e retomada da IA em 1 clique com histórico completo",
          "Franquia generosa de até 2.000 conversas por mês inclusa",
        ],
      },
      {
        badge: "02 · Agenda Sincronizada",
        title: "Agillex Agenda Pro (até 5 profissionais)",
        tagline: "Visitas técnicas, medições e atendimentos sincronizados ao Google Calendar.",
        description:
          "Disponibiliza horários reais sem choque de equipe, permite exigir pré-requisitos antes da visita (como obra ou marcenaria pronta) e dispara confirmações e lembretes automáticos pelo WhatsApp.",
        highlights: [
          "Até 5 profissionais ou técnicos com agendas independentes",
          "Sincronização bidirecional em tempo real com Google Calendar",
          "Página exclusiva aberta 24/7 + confirmações via WhatsApp",
          "Redução de faltas e deslocamentos improdutivos",
        ],
      },
      {
        badge: "03 · Organização Comercial",
        title: "Agillex CRM Kanban Integrado",
        tagline: "Visualize cada lead da triagem ao agendamento e pós-serviço em uma tela.",
        description:
          "Chega de orçamentos perdidos no meio de dezenas de conversas abertas. Cada contato captado pelo WhatsApp entra organizado por etapa comercial para nenhum retorno cair no esquecimento.",
        highlights: [
          "Colunas visuais personalizáveis por estágio do atendimento",
          "Registro de origem, resumo técnico e observações do cliente",
          "Visão clara de quem já recebeu proposta ou aguarda retorno",
          "Integrado nativamente ao Agillex Atende sem duplicar cadastros",
        ],
      },
      {
        badge: "04 · Prova Social & SEO Local",
        title: "Agillex Reputação Pro (250 convites/mês)",
        tagline: "Filtro inteligente de satisfação e respostas com IA no Google Maps.",
        description:
          "Após concluir o serviço ou entrega, o sistema envia uma checagem rápida no WhatsApp: clientes satisfeitos recebem o link direto para avaliar 5 estrelas no Google; insatisfações vão para canal privado interno antes de virarem reclamação pública.",
        highlights: [
          "Até 250 convites de avaliação por mês no WhatsApp",
          "Filtro protetor de marca (trata ajustes internamente primeiro)",
          "Sugestões de respostas estratégicas com IA para o Google Maps",
          "Fortalece seu posicionamento orgânico nas buscas locais",
        ],
      },
    ] satisfies DestravaPillarItem[],
  },
  pricing: {
    eyebrow: "Economia Real no Combo",
    title: "Os 3 produtos juntos por menos que o valor individual",
    subtitle:
      "Comprando avulsos no plano Pro (Atende R$ 179,90 + Agenda R$ 99,90 + Reputação R$ 89,90), o investimento seria de R$ 369,70/mês. No Combo Agillex Destrava você economiza R$ 119,80 todo mês.",
    tiers: [
      {
        id: "destrava",
        name: "Combo Agillex Destrava",
        badge: "Combo Oficial Captação & Reputação",
        popular: true,
        tagline: "Atende Pro + Agenda Pro (5 prof.) + CRM Kanban + Reputação Pro em assinatura única.",
        standaloneTotal: "De R$ 369,70/mês (soma avulsa) por:",
        priceMonthly: "R$ 249,90",
        priceMonthlyVal: 249.9,
        priceYearlyMonthly: "R$ 199,90",
        priceYearlyMonthlyVal: 199.9,
        periodMonthly: "/mês no plano mensal",
        periodYearly: "/mês no plano anual",
        yearlyDiscount:
          "Cobrado anualmente: R$ 2.398,80/ano (equivalente a R$ 199,90/mês). Economia extra de R$ 600,00 no ano.",
        description:
          "Ideal para destravar atendimento imediato no WhatsApp, agendamentos organizados e geração contínua de avaliações 5 estrelas no Google.",
        features: [
          "Agillex Atende Pro — até 2.000 conversas/mês no WhatsApp Oficial (texto e áudio)",
          "Agillex Agenda Pro — até 5 profissionais com sincronia Google Calendar",
          "Agillex CRM Kanban integrado para acompanhar todos os leads",
          "Agillex Reputação Pro — até 250 convites/mês + filtro protetor + IA no Google",
          "14 dias de teste grátis com risco zero e zero multa no plano mensal",
          "Checkout oficial Asaas (Pix, Cartão de Crédito/Débito ou Boleto)",
        ],
        cta: {
          label: "Começar 14 dias grátis",
          href: "https://hub.agillex.com.br/checkout?modulo=destrava&plano=destrava&trial=true",
          target: "_blank",
          rel: "noopener noreferrer",
        },
      },
      {
        id: "destrava-chave-na-mao",
        name: "Implantação Chave na Mão + Site",
        badge: "Opcional · Engenharia AllLogic Online",
        popular: false,
        tagline: "Quer tudo configurado pela nossa engenharia — inclusive Site/Catálogo profissional com domínio próprio?",
        standaloneTotal: "Projeto & Onboarding sob medida:",
        priceMonthly: "Sob Diagnóstico",
        priceMonthlyVal: 0,
        priceYearlyMonthly: "Sob Diagnóstico",
        priceYearlyMonthlyVal: 0,
        periodMonthly: "escopo transparente",
        periodYearly: "escopo transparente",
        yearlyDiscount: "Alinhado em diagnóstico gratuito de 30 minutos",
        description:
          "Para empresários que passam o dia na operação e preferem receber base de conhecimento RAG, fluxos, integrações no site atual (ou novo site/catálogo) entregues prontos com validação ao vivo.",
        features: [
          "Reunião de levantamento + parametrização completa pela engenharia AllLogic Online",
          "Treino da IA com catálogo de serviços/produtos, regras e prazos reais",
          "Integração com seu site existente ou criação de Site/Catálogo + domínio .com.br",
          "Roteiro de 5 testes ao vivo no celular antes do Go-Live",
          "Treinamento rápido da equipe e canal direto com suporte técnico",
        ],
        cta: {
          label: "Agendar Diagnóstico Gratuito",
          href: "/contato/#diagnostico",
          target: "_self",
          rel: "",
        },
      },
    ] satisfies DestravaPricingTier[],
    guarantee: {
      title: "14 dias grátis para testar na prática · Checkout transparente Asaas",
      description:
        "Você pode iniciar gratuitamente por 14 dias para validar o fluxo com sua equipe ou contratar diretamente via Pix, Cartão ou Boleto pelo checkout oficial AllLogic Online no Asaas — sem fidelidade no plano mensal.",
    },
  },
  faq: {
    eyebrow: "Dúvidas Frequentes",
    title: "Perguntas sobre o Combo Agillex Destrava",
    description: "Entenda a diferença para o Agillex Hub, como funciona o teste grátis e o faturamento.",
    items: [
      {
        question: "Qual a diferença entre o Agillex Destrava e o Agillex Hub?",
        answer:
          "Ambos custam R$ 249,90/mês (ou R$ 199,90/mês no anual), mas têm focos diferentes. O Agillex Hub une Atende + Agenda + CRM + Agillex Cobrança/Pay (para empresas que querem cobrar faturas e Pix dentro da plataforma). Já o Agillex Destrava troca o módulo de cobrança pelo Agillex Reputação Pro (filtro de satisfação + Google Maps 5 estrelas), sendo ideal para empresas que captam leads no WhatsApp, agendam visitas/serviços e dependem de reputação local forte.",
      },
      {
        question: "Posso testar por 14 dias grátis antes de pagar?",
        answer:
          "Sim. No checkout oficial (hub.agillex.com.br), você escolhe se deseja iniciar os 14 dias gratuitos primeiro ou já finalizar a assinatura via Pix, Cartão ou Boleto no Asaas.",
      },
      {
        question: "A criação de Site/Catálogo ou configuração Chave na Mão já está inclusa na mensalidade?",
        answer:
          "A assinatura de R$ 249,90/mês (ou R$ 199,90/mês no anual) cobre o licenciamento completo em nuvem dos módulos SaaS (Atende Pro, Agenda Pro, CRM Kanban e Reputação Pro). Caso você prefira que nossa engenharia crie um Site/Catálogo novo com domínio próprio e faça toda a implantação personalizada (Chave na Mão), alinhamos esse adicional de forma transparente em um diagnóstico gratuito.",
      },
      {
        question: "Posso contratar o Combo se eu já tiver um sistema de orçamentos ou ERP?",
        answer:
          "Sim. O Agillex Destrava atua na porta de entrada comercial (atendimento inicial no WhatsApp, qualificação e agendamento) e no pós-serviço (reputação no Google). Ele não substitui seu ERP fiscal nem seu sistema interno de produção ou orçamento.",
      },
      {
        question: "Posso adicionar o Agillex Cobrança ou Agillex GED depois?",
        answer:
          "Sim. A arquitetura da Família Agillex é modular: você pode ativar módulos complementares no seu workspace quando a operação precisar.",
      },
    ],
    support: {
      text: "Quer avaliar se o Agillex Destrava atende a rotina específica da sua empresa?",
      cta: {
        label: "Falar com especialista no WhatsApp",
        href: "https://wa.me/5511966381915?text=Ol%C3%A1!%20Quero%20conhecer%20o%20Combo%20Agillex%20Destrava%20da%20AllLogic%20Online.",
        target: "_blank",
        rel: "noopener noreferrer",
      },
    },
  },
  trial: {
    eyebrow: "Comece Hoje Sem Atrito",
    title: "Pronto para destravar atendimento, agenda e avaliações 5 estrelas?",
    description:
      "Ative seus 14 dias de teste gratuito no checkout oficial AllLogic Online ou solicite implantação assistida pela nossa engenharia.",
    points: [
      {
        label: "3 produtos estratégicos em 1 combo",
        text: "Agillex Atende Pro + Agillex Agenda Pro + CRM Kanban + Agillex Reputação Pro no mesmo painel.",
      },
      {
        label: "Economia mensal de R$ 119,80",
        text: "Valor de R$ 249,90/mês no plano mensal (ou R$ 199,90/mês no anual) frente a R$ 369,70 dos planos Pro separados.",
      },
      {
        label: "Pagamento seguro via Asaas",
        text: "Pix, Cartão de Crédito recorrente, Cartão de Débito ou Boleto com cancelamento sem multa no plano mensal.",
      },
    ],
    card: {
      highlight: "14 DIAS GRÁTIS · CHECKOUT OFICIAL",
      title: "Ativar Agillex Destrava",
      description: "Libere seu workspace em minutos no checkout oficial e comece a testar com sua equipe.",
      action: {
        label: "Começar 14 dias grátis agora",
        href: "https://hub.agillex.com.br/checkout?modulo=destrava&plano=destrava&trial=true",
        target: "_blank",
        rel: "noopener noreferrer",
      },
      note: "Sem fidelidade no mensal · Suporte AllLogic Online · Asaas",
    },
  },
};
