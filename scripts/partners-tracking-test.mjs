import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
const source = fs.readFileSync(new URL('../public/scripts/affiliate-tracking.js', import.meta.url), 'utf8');

class FakeElement {
  constructor(href) { this.href = href; }
  closest(selector) { return selector === 'a[href]' ? this : null; }
}

async function run({ search = '', cookie = '', anchors = [] } = {}) {
  let storedCookie = cookie;
  const listeners = {};
  const fetchCalls = [];
  const document = {
    get cookie() { return storedCookie; },
    set cookie(value) {
      const [pair, ...attributes] = value.split(';');
      const name = pair.split('=')[0];
      const maxAge = attributes.find((part) => part.trim().startsWith('Max-Age='));
      const rest = storedCookie.split('; ').filter((part) => !part.startsWith(name + '='));
      if (!maxAge || !maxAge.trim().endsWith('=0')) rest.push(pair);
      storedCookie = rest.join('; ');
    },
    querySelectorAll(selector) { assert.equal(selector, 'a[href]'); return anchors; },
    addEventListener(name, callback, capture) { listeners[name] = { callback, capture }; },
  };
  const window = { location: { search, pathname: '/agillex-agenda/' } };
  const context = {
    document, window, URL, URLSearchParams, Element: FakeElement,
    fetch: (...args) => {
      fetchCalls.push(args);
      return Promise.resolve({
        json: () => Promise.resolve({ ok: true, clickedAt: '2026-12-17T20:00:00-03:00', clickProof: 'a'.repeat(64) }),
      });
    },
    console,
  };
  vm.runInNewContext(source, context);
  await new Promise((resolve) => setImmediate(resolve));
  return { document, listeners, fetchCalls, anchors, cookie: () => storedCookie };
}

{
  const hub = new FakeElement('https://hub.agillex.com.br/checkout?modulo=agenda');
  const hosting = new FakeElement('https://hub.alllogiconline.com.br/checkout?modulo=hospedagem');
  const agillexSite = new FakeElement('https://agillex.com.br/#planos');
  const unrelated = new FakeElement('https://example.com/checkout');
  const state = await run({ search: '?ref=AL-A1B2C3D4', anchors: [hub, hosting, agillexSite, unrelated] });
  assert.match(state.cookie(), /alllogic_partner_ref_client=AL-A1B2C3D4/);
  assert.match(state.cookie(), /alllogic_partner_ref_client_clicked_at=2026-12-17T20%3A00%3A00-03%3A00/);
  assert.match(state.cookie(), /alllogic_partner_ref_client_click_proof=/);
  assert.equal(state.fetchCalls.length, 1);
  assert.equal(state.fetchCalls[0][0], '/api/track.php');
  assert.equal(new URL(hub.href).searchParams.get('ref'), 'AL-A1B2C3D4');
  assert.equal(new URL(hub.href).searchParams.get('ref_at'), '2026-12-17T20:00:00-03:00');
  assert.equal(new URL(hub.href).searchParams.get('ref_proof'), 'a'.repeat(64));
  assert.equal(new URL(hosting.href).searchParams.get('ref'), 'AL-A1B2C3D4');
  assert.equal(new URL(agillexSite.href).searchParams.get('ref'), 'AL-A1B2C3D4');
  assert.equal(new URL(agillexSite.href).searchParams.get('ref_proof'), 'a'.repeat(64));
  assert.equal(new URL(unrelated.href).searchParams.has('ref'), false);
  const dynamic = new FakeElement('https://hub.agillex.com.br/checkout?modulo=combo');
  state.listeners.click.callback({ target: dynamic });
  assert.equal(new URL(dynamic.href).searchParams.get('ref_proof'), 'a'.repeat(64));
}

{
  const hub = new FakeElement('https://hub.agillex.com.br/checkout');
  const state = await run({
    cookie: 'alllogic_partner_ref_client=AL-12345; alllogic_partner_ref_client_clicked_at=2026-12-10T10%3A00%3A00-03%3A00; alllogic_partner_ref_client_click_proof=' + 'b'.repeat(64),
    anchors: [hub],
  });
  assert.equal(state.fetchCalls.length, 0);
  assert.equal(new URL(hub.href).searchParams.get('ref'), 'AL-12345');
  assert.equal(new URL(hub.href).searchParams.get('ref_proof'), 'b'.repeat(64));
}

{
  const hub = new FakeElement('https://hub.agillex.com.br/checkout');
  const state = await run({ search: '?ref=invalid', cookie: 'alllogic_partner_ref_client=invalid', anchors: [hub] });
  assert.equal(state.fetchCalls.length, 0);
  assert.equal(new URL(hub.href).searchParams.has('ref'), false);
}

console.log(JSON.stringify({
  incoming_ref_cookie_and_click_registration: 'PASS',
  signed_click_timestamp_and_proof_forwarded: 'PASS',
  referral_forwarded_to_both_checkout_hosts: 'PASS',
  dynamically_created_checkout_links: 'PASS',
  existing_cookie_restores_signed_referral: 'PASS',
  invalid_codes_ignored: 'PASS',
}, null, 2));
