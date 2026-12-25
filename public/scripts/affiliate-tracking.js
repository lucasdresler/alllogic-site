(() => {
  const validCode = (value) => /^AL-(?:[A-F0-9]{8}|[0-9]{5})$/.test(value || "");
  const readCookie = (name) => {
    const prefix = name + "=";
    const item = document.cookie.split("; ").find((part) => part.startsWith(prefix));
    return item ? decodeURIComponent(item.slice(prefix.length)) : "";
  };
  const writeCookie = (name, value, maxAge = 5184000) => {
    document.cookie = name + "=" + encodeURIComponent(value) +
      "; Max-Age=" + maxAge + "; Path=/; Domain=.alllogiconline.com.br; Secure; SameSite=Lax";
  };
  const clearCookie = (name) => writeCookie(name, "", 0);
  const queryCode = (new URLSearchParams(window.location.search).get("ref") || "").trim().toUpperCase();
  let code = validCode(queryCode) ? queryCode : readCookie("alllogic_partner_ref_client").toUpperCase();
  let clickedAt = "";
  let clickProof = "";
  let trackingPending = false;
  let trackingPromise = Promise.resolve();
  if (!validCode(code)) return;

  if (validCode(queryCode)) {
    // A referência nova substitui a anterior imediatamente; a prova assinada chega do servidor.
    writeCookie("alllogic_partner_ref_client", code);
    clearCookie("alllogic_partner_ref_client_clicked_at");
    clearCookie("alllogic_partner_ref_client_click_proof");
  } else {
    clickedAt = readCookie("alllogic_partner_ref_client_clicked_at");
    clickProof = readCookie("alllogic_partner_ref_client_click_proof");
  }

  const isTrackedHost = (hostname) => hostname === "hub.agillex.com.br" ||
    hostname === "hub.alllogiconline.com.br" ||
    hostname === "agillex.com.br" ||
    hostname === "www.agillex.com.br";
  const decorateLink = (anchor) => {
    if (!anchor || !anchor.href) return;
    try {
      const url = new URL(anchor.href, window.location.href);
      if (isTrackedHost(url.hostname)) {
        url.searchParams.set("ref", code);
        if (clickedAt && clickProof) {
          url.searchParams.set("ref_at", clickedAt);
          url.searchParams.set("ref_proof", clickProof);
        } else {
          url.searchParams.delete("ref_at");
          url.searchParams.delete("ref_proof");
        }
        anchor.href = url.toString();
      }
    } catch (_) {}
  };
  const decorateAll = () => document.querySelectorAll("a[href]").forEach(decorateLink);

  decorateAll();
  document.addEventListener("click", (event) => {
    const target = event.target;
    const anchor = target instanceof Element ? target.closest("a[href]") : null;
    if (!anchor) return;
    let isTarget = false;
    try {
      const url = new URL(anchor.href, window.location.href);
      isTarget = isTrackedHost(url.hostname);
    } catch (_) {}
    if (isTarget && trackingPending) {
      event.preventDefault();
      trackingPromise.finally(() => {
        decorateLink(anchor);
        window.location.assign(anchor.href);
      });
      return;
    }
    decorateLink(anchor);
  }, true);

  if (validCode(queryCode)) {
    trackingPending = true;
    trackingPromise = fetch("/api/track.php", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ code, path: window.location.pathname }),
      keepalive: true,
    }).then((response) => response.json()).then((data) => {
      if (!data?.ok || typeof data.clickedAt !== "string" || typeof data.clickProof !== "string") return;
      clickedAt = data.clickedAt;
      clickProof = data.clickProof;
      writeCookie("alllogic_partner_ref_client_clicked_at", clickedAt);
      writeCookie("alllogic_partner_ref_client_click_proof", clickProof);
      decorateAll();
    }).catch(() => {}).finally(() => {
      trackingPending = false;
      decorateAll();
    });
  }
})();
