const measurementId = "G-WYZ9BBQ6YW";

let analyticsLoaded = false;

export function loadAnalytics(): void {
  if (typeof window === "undefined") return;

  if (analyticsLoaded) {
    window[`ga-disable-${measurementId}`] = false;
    window.gtag?.("consent", "update", { analytics_storage: "granted" });
    return;
  }

  analyticsLoaded = true;
  window[`ga-disable-${measurementId}`] = false;
  window.dataLayer = window.dataLayer || [];
  window.gtag = function (...args: unknown[]) {
    window.dataLayer.push(args);
  };

  window.gtag("consent", "default", { analytics_storage: "denied" });
  window.gtag("consent", "update", { analytics_storage: "granted" });
  window.gtag("js", new Date());
  window.gtag("config", measurementId);

  const script = document.createElement("script");
  script.async = true;
  script.src = `https://www.googletagmanager.com/gtag/js?id=${measurementId}`;
  document.head.appendChild(script);
}

export function disableAnalytics(): void {
  if (typeof window === "undefined") return;
  window[`ga-disable-${measurementId}`] = true;
  if (window.gtag) {
    window.gtag("consent", "update", { analytics_storage: "denied" });
  }
}

declare global {
  interface Window {
    dataLayer: unknown[];
    gtag: (...args: unknown[]) => void;
    [key: `ga-disable-${string}`]: boolean | undefined;
  }
}
