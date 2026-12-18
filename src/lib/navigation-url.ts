import { siteConfig } from "./site.config";

const localPartnerRoutes = [
  "/afiliados",
  "/painel-afiliado",
  "/painel-admin-afiliados",
  "/termos-de-afiliados",
];

export function siteHref(path: string): string {
  return new URL(path, siteConfig.site.url).href;
}

export function resolveNavigationHref(href: string | undefined): string | undefined {
  if (!href || !href.startsWith("/") || href.startsWith("//")) return href;

  const url = new URL(href, siteConfig.site.url);
  const isLocalPartnerRoute = localPartnerRoutes.some(
    (route) => url.pathname === route || url.pathname.startsWith(`${route}/`),
  );

  return isLocalPartnerRoute
    ? `${url.pathname}${url.search}${url.hash}`
    : url.href;
}
