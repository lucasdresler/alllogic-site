import { defineConfig } from 'astro/config';
import sitemap from '@astrojs/sitemap';

const siteUrl = process.env.ASTRO_SITE_URL || 'https://alllogiconline.com.br';
const outputDirectory = process.env.ASTRO_OUT_DIR || './dist';

export default defineConfig({
  site: siteUrl,
  outDir: outputDirectory,
  trailingSlash: 'always',
  integrations: [
    sitemap({
      filter: (page) =>
        !page.includes('/agilex-atende') &&
        !page.includes('/agillex-atendimento') &&
        !page.includes('/painel-afiliado') &&
        !page.includes('/checkout') &&
        !page.includes('/404'),
    }),
  ],
});
