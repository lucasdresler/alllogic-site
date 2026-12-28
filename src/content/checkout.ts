export type AllLogicModuleId = 'dominio' | 'hospedagem' | 'vps' | 'sites';
export type AllLogicBillingCycle = 'monthly' | 'yearly';

export interface AllLogicPlanItem {
  id: string;
  name: string;
  module: AllLogicModuleId;
  badge?: string;
  tagline: string;
  priceMonthly: number;
  priceYearlyMonthly: number;
  annualTotal: number;
  freeDomain?: boolean;
  features: string[];
}

export interface AllLogicModuleMeta {
  id: AllLogicModuleId;
  label: string;
  title: string;
  subtitle: string;
}

export const ALLLOGIC_MODULES: AllLogicModuleMeta[] = [
  {
    id: 'hospedagem',
    label: 'Hospedagem cPanel',
    title: 'Contratação Segura de Hospedagem cPanel',
    subtitle:
      'Ativação automatizada em servidores CloudLinux NVMe com SSL grátis e gestão técnica de DNS inclusa.',
  },
  {
    id: 'dominio',
    label: 'Registro de Domínio',
    title: 'Contratação Segura de Domínio Oficial',
    subtitle:
      'Registro oficial sob seu CPF ou CNPJ com configuração completa de DNS (SPF, DKIM, DMARC) pela AllLogic Online.',
  },
  {
    id: 'vps',
    label: 'VPS & Nuvem Dedicada',
    title: 'Contratação Segura de Servidor VPS & Cloud',
    subtitle:
      'Infraestrutura Linux/Docker gerenciada com backups automatizados, WAF, firewall e monitoramento 24/7.',
  },
  {
    id: 'sites',
    label: 'Sites & Sistemas',
    title: 'Desenvolvimento de Sites, Lojas e Sistemas sob Medida',
    subtitle:
      'Projetos de engenharia web desenvolvidos sob medida para a realidade operacional e comercial da sua empresa.',
  },
];

export const ALLLOGIC_PLANS: AllLogicPlanItem[] = [
  // Hospedagem cPanel
  {
    id: 'essencial',
    name: 'Hospedagem Essencial',
    module: 'hospedagem',
    badge: 'Entrada',
    tagline: 'Para empresas que estão começando sua presença digital.',
    priceMonthly: 29.9,
    priceYearlyMonthly: 23.9,
    annualTotal: 286.8,
    freeDomain: false,
    features: [
      '1 Site institucional ou landing page',
      '5 GB de armazenamento SSD NVMe',
      '50 GB de tráfego mensal e 5 e-mails (@suaempresa)',
      '2 Bancos de dados MySQL/MariaDB e SSL grátis',
      'Painel cPanel oficial em português com suporte técnico',
    ],
  },
  {
    id: 'profissional',
    name: 'Hospedagem Profissional',
    module: 'hospedagem',
    badge: 'Mais Escolhido',
    tagline: 'Para empresas que já precisam de estrutura profissional e domínio grátis.',
    priceMonthly: 49.9,
    priceYearlyMonthly: 39.9,
    annualTotal: 478.8,
    freeDomain: true,
    features: [
      'Até 2 Sites (1 domínio principal + 1 adicional)',
      '1º ano de Domínio .com.br grátis no plano anual',
      '10 GB de armazenamento SSD NVMe e 100 GB de tráfego',
      '10 Contas de e-mail corporativo e 5 bancos de dados',
      'Certificado SSL grátis automático e gestão técnica de DNS',
    ],
  },
  {
    id: 'avancado',
    name: 'Hospedagem Avançada',
    module: 'hospedagem',
    badge: 'Alta Performance',
    tagline: 'Para empresas em crescimento e operações com múltiplos projetos.',
    priceMonthly: 89.9,
    priceYearlyMonthly: 69.9,
    annualTotal: 838.8,
    freeDomain: true,
    features: [
      'Até 5 Sites (1 domínio principal + 4 adicionais)',
      '1º ano de Domínio .com.br grátis no plano anual',
      '25 GB de armazenamento SSD NVMe e 150 GB de tráfego',
      '20 Contas de e-mail corporativo e 10 bancos de dados',
      'Certificado SSL grátis automático e gestão técnica de DNS',
    ],
  },
  {
    id: 'empresarial',
    name: 'Hospedagem Empresarial',
    module: 'hospedagem',
    badge: 'Máxima Capacidade',
    tagline: 'Para empresas que precisam de capacidade ampliada e múltiplas marcas.',
    priceMonthly: 149.9,
    priceYearlyMonthly: 119.9,
    annualTotal: 1438.8,
    freeDomain: true,
    features: [
      'Até 10 Sites (1 domínio principal + 9 adicionais)',
      '1º ano de Domínio .com.br grátis no plano anual',
      '50 GB de armazenamento SSD NVMe e 200 GB de tráfego',
      '30 Contas de e-mail corporativo e 15 bancos de dados',
      'Certificado SSL grátis automático e gestão técnica de DNS',
    ],
  },

  // Domínios
  {
    id: 'dominio-com-br',
    name: 'Registro de Domínio .com.br',
    module: 'dominio',
    badge: 'Mais Popular',
    tagline: 'Registro oficial nacional (.com.br) sob seu CPF/CNPJ com gestão de DNS.',
    priceMonthly: 59.9,
    priceYearlyMonthly: 4.99,
    annualTotal: 59.9,
    features: [
      'Registro anual oficial no Registro.br em nome da sua empresa',
      'Configuração completa de zona DNS (A, CNAME, MX, SPF, DKIM)',
      'Apontamento assistido para sua hospedagem ou servidor VPS',
      'Aviso preventivo de renovação pelo WhatsApp oficial',
    ],
  },
  {
    id: 'dominio-net-br',
    name: 'Registro de Domínio .net.br',
    module: 'dominio',
    badge: 'Alternativa Nacional',
    tagline: 'Registro oficial nacional (.net.br) ideal para tecnologia e redes.',
    priceMonthly: 59.9,
    priceYearlyMonthly: 4.99,
    annualTotal: 59.9,
    features: [
      'Registro anual oficial no Registro.br sob seu CPF/CNPJ',
      'Configuração completa de zona DNS (A, CNAME, MX, SPF, DKIM)',
      'Apontamento assistido para sua hospedagem ou servidor VPS',
      'Aviso preventivo de renovação pelo WhatsApp oficial',
    ],
  },
  {
    id: 'dominio-com',
    name: 'Registro de Domínio .com',
    module: 'dominio',
    badge: 'Internacional',
    tagline: 'Registro internacional (.com) com proteção e gestão de DNS AllLogic Online.',
    priceMonthly: 89.9,
    priceYearlyMonthly: 7.49,
    annualTotal: 89.9,
    features: [
      'Registro anual internacional (.com) sob sua titularidade',
      'Configuração completa de zona DNS (A, CNAME, MX, SPF, DKIM)',
      'Apontamento assistido para sua hospedagem ou servidor VPS',
      'Aviso preventivo de renovação pelo WhatsApp oficial',
    ],
  },

  // VPS & Cloud
  {
    id: 'vps-start',
    name: 'VPS Start',
    module: 'vps',
    badge: 'Entrada',
    tagline: 'Para aplicações web, APIs, n8n e sites de alto tráfego.',
    priceMonthly: 149.9,
    priceYearlyMonthly: 129.9,
    annualTotal: 1558.8,
    features: [
      '2 vCPU e 4 GB de Memória RAM',
      '60 GB de armazenamento NVMe e 2 TB/mês',
      'Backup semanal automático',
      'VPS Linux / Docker gerenciada pela AllLogic Online',
      'Firewall + SSL Cloudflare inclusos',
    ],
  },
  {
    id: 'vps-pro',
    name: 'VPS Pro',
    module: 'vps',
    badge: 'Mais Escolhido',
    tagline: 'Equilíbrio ideal para sistemas SaaS, ERPs e automações contínuas.',
    priceMonthly: 249.9,
    priceYearlyMonthly: 219.9,
    annualTotal: 2638.8,
    features: [
      '4 vCPU e 8 GB de Memória RAM',
      '120 GB de armazenamento NVMe e 4 TB/mês',
      'Backup diário automatizado',
      'VPS Linux / Docker + Monitoramento 24/7',
      'WAF + Firewall + SSL inclusos',
    ],
  },
  {
    id: 'cloud-business',
    name: 'Cloud Business',
    module: 'vps',
    badge: 'Recursos Dedicados',
    tagline: 'Recursos dedicados para operações críticas sem vizinhos ruidosos.',
    priceMonthly: 449.9,
    priceYearlyMonthly: 389.9,
    annualTotal: 4678.8,
    features: [
      '8 vCPU Dedicadas e 16 GB de Memória RAM',
      '240 GB de armazenamento NVMe e 8 TB/mês',
      'Backup diário + Snapshot e Nuvem Dedicada Isolada',
      'WAF + Mitigação DDoS + Engenharia Prioritária',
    ],
  },
  {
    id: 'cloud-enterprise',
    name: 'Cloud Enterprise',
    module: 'vps',
    badge: 'Alta Disponibilidade',
    tagline: 'Infraestrutura corporativa sob medida com alta disponibilidade.',
    priceMonthly: 799.9,
    priceYearlyMonthly: 699.9,
    annualTotal: 8398.8,
    features: [
      '16 vCPU Dedicadas e 32 GB de Memória RAM',
      '500 GB de armazenamento NVMe e Tráfego Ilimitado*',
      'Backup diário + Disaster Recovery e SLA dedicado',
      'WAF + Mitigação DDoS + VPN Privada',
    ],
  },
];
