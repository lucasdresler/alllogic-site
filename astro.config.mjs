import { defineConfig } from 'astro/config';
import sitemap from '@astrojs/sitemap';

export default defineConfig({
  site: 'https://alllogiconline.com.br',
  trailingSlash: 'always',
  integrations: [
    sitemap({
      filter: (page) =>
        !page.includes('/agilex-atende') &&
        !page.includes('/agillex-atendimento') &&
        !page.includes('/404'),
    }),
  ],
});
