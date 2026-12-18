#!/usr/bin/env python3
"""Smoke test local para a API AllLogic Partners. Use somente com base localhost."""
import hashlib
import hmac
import http.cookies
import json
import sys
import sqlite3
import time
import urllib.error
import urllib.request
import uuid
from datetime import datetime, timezone

if len(sys.argv) != 4:
    raise SystemExit("Uso: partners-smoke-test.py http://127.0.0.1:18765 segredo caminho-do-banco-temporario")
BASE, SECRET, DB_PATH = sys.argv[1].rstrip("/"), sys.argv[2], sys.argv[3]
if not (BASE.startswith("http://127.0.0.1:") or BASE.startswith("http://localhost:")):
    raise SystemExit("Por segurança, este teste só aceita localhost/127.0.0.1.")

cookie = ""

def request(path, payload=None, headers=None):
    global cookie
    data = None if payload is None else json.dumps(payload, separators=(",", ":")).encode()
    request_headers = {"Content-Type": "application/json"}
    if cookie:
        request_headers["Cookie"] = cookie
    if headers:
        request_headers.update(headers)
    req = urllib.request.Request(BASE + path, data=data, headers=request_headers)
    try:
        with urllib.request.urlopen(req, timeout=10) as response:
            raw = response.read().decode()
            set_cookie = response.headers.get("Set-Cookie")
            if set_cookie:
                parsed = http.cookies.SimpleCookie()
                parsed.load(set_cookie)
                if "alllogic_partner" in parsed:
                    cookie = "alllogic_partner=" + parsed["alllogic_partner"].value
            return response.status, json.loads(raw) if raw else {}
    except urllib.error.HTTPError as error:
        raw = error.read().decode()
        return error.code, json.loads(raw) if raw else {}

status, token = request("/affiliate.php?action=csrf")
assert status == 200 and token.get("csrf"), (status, token)
email = "partners-smoke-" + uuid.uuid4().hex[:12] + "@example.test"
password = "SmokeTest!2026Secure"
status, registration = request("/affiliate.php?action=register", {
    "name": "Afiliado Smoke Test",
    "email": email,
    "phone": "11999998888",
    "personType": "pf",
    "pixType": "email",
    "pixKey": email,
    "password": password,
    "termsAccepted": True,
}, {"X-CSRF-Token": token["csrf"]})
assert status == 201 and registration.get("affiliate", {}).get("code"), (status, registration)
assert registration["affiliate"].get("status") == "pending_approval", registration
code = registration["affiliate"]["code"]
status, denied_pending_login = request("/affiliate.php?action=login", {
    "email": email,
    "password": password,
}, {"X-CSRF-Token": token["csrf"]})
assert status == 401 and not denied_pending_login.get("ok"), (status, denied_pending_login)
status, denied_pending_tracking = request("/track.php", {"code": code, "path": "/agillex-agenda/"})
assert status == 404 and not denied_pending_tracking.get("ok"), (status, denied_pending_tracking)
# O teste opera apenas sobre banco temporário descartável e ativa a conta por
# SQL para exercitar o restante do fluxo depois de validar a aprovação pendente.
with sqlite3.connect(DB_PATH) as db:
    db.execute("UPDATE affiliates SET status = 'active' WHERE code = ? AND status = 'pending_approval'", (code,))
    assert db.execute("SELECT status FROM affiliates WHERE code = ?", (code,)).fetchone() == ("active",)
status, token = request("/affiliate.php?action=csrf")
assert status == 200 and token.get("csrf"), (status, token)
status, login = request("/affiliate.php?action=login", {
    "email": email,
    "password": password,
}, {"X-CSRF-Token": token["csrf"]})
assert status == 200 and login.get("ok") and login.get("csrf"), (status, login)
csrf = login["csrf"]

status, dashboard = request("/affiliate.php?action=dashboard", {}, {"X-CSRF-Token": csrf})
assert status == 200 and dashboard["metrics"]["clicks"] == 0, (status, dashboard)

status, profile = request("/affiliate.php?action=profile", {
    "phone": "11988887777", "pixType": "email", "pixKey": email,
}, {"X-CSRF-Token": csrf})
assert status == 200 and profile.get("ok"), (status, profile)
status, dashboard = request("/affiliate.php?action=dashboard", {}, {"X-CSRF-Token": csrf})
assert status == 200 and dashboard["affiliate"]["phone"] == "11988887777" and dashboard["affiliate"]["pix_key"] == email, (status, dashboard)

status, invalid_profile = request("/affiliate.php?action=profile", {
    "phone": "123", "pixType": "invalid", "pixKey": "",
}, {"X-CSRF-Token": csrf})
assert status == 422 and not invalid_profile.get("ok"), (status, invalid_profile)

status, tracking = request("/track.php", {"code": code, "path": "/agillex-agenda/"})
assert status == 200 and tracking.get("ok"), (status, tracking)

event_id = "evt-smoke-" + uuid.uuid4().hex
payment_id = "pay-smoke-" + uuid.uuid4().hex
base_event = {
    "eventId": event_id,
    "eventType": "PAYMENT_CONFIRMED",
    "paymentId": payment_id,
    "subscriptionId": "sub-smoke-" + uuid.uuid4().hex,
    "affiliateCode": code,
    "planId": "agenda_pro",
    "category": "saas",
    "amount": 100.00,
    "currency": "BRL",
    "paidAt": datetime.now(timezone.utc).isoformat(),
}
def signed_event(event, secret=None, timestamp_override=None):
    raw = json.dumps(event, separators=(",", ":")).encode()
    timestamp = str(int(time.time())) if timestamp_override is None else str(timestamp_override)
    signing_secret = SECRET if secret is None else secret
    signature = hmac.new(signing_secret.encode(), timestamp.encode() + b"." + raw, hashlib.sha256).hexdigest()
    req = urllib.request.Request(
        BASE + "/affiliate-event.php",
        data=raw,
        headers={
            "Content-Type": "application/json",
            "X-AllLogic-Timestamp": timestamp,
            "X-AllLogic-Signature": signature,
        },
    )
    try:
        with urllib.request.urlopen(req, timeout=10) as response:
            return response.status, json.loads(response.read().decode())
    except urllib.error.HTTPError as error:
        raw_response = error.read().decode()
        return error.code, json.loads(raw_response) if raw_response else {}

status, event_result = signed_event(base_event)
assert status == 200 and event_result.get("recorded"), (status, event_result)

status, duplicate_result = signed_event(base_event)
assert status == 200 and duplicate_result.get("duplicate"), (status, duplicate_result)

# Eventos inválidos devem falhar fechados, sem criar comissão.
invalid_signature = dict(base_event)
invalid_signature["eventId"] = "evt-invalid-signature-" + uuid.uuid4().hex
status, invalid_result = signed_event(invalid_signature, secret="wrong-secret")
assert status == 401 and not invalid_result.get("ok"), (status, invalid_result)

expired_signature = dict(base_event)
expired_signature["eventId"] = "evt-expired-signature-" + uuid.uuid4().hex
status, expired_result = signed_event(expired_signature, timestamp_override=int(time.time()) - 600)
assert status == 401 and not expired_result.get("ok"), (status, expired_result)

unknown_affiliate = dict(base_event)
unknown_affiliate["eventId"] = "evt-unknown-affiliate-" + uuid.uuid4().hex
unknown_affiliate["paymentId"] = "pay-unknown-affiliate-" + uuid.uuid4().hex
unknown_affiliate["affiliateCode"] = "AL-FFFFFFFF"
status, unknown_result = signed_event(unknown_affiliate)
assert status == 422 and not unknown_result.get("ok"), (status, unknown_result)

partial_refund = dict(base_event)
partial_refund["eventId"] = "evt-partial-refund-" + uuid.uuid4().hex
partial_refund["eventType"] = "PAYMENT_PARTIALLY_REFUNDED"
status, partial_result = signed_event(partial_refund)
assert status == 422 and not partial_result.get("ok"), (status, partial_result)

# Um evento novo para o mesmo paymentId não pode criar segunda comissão.
duplicate_payment = dict(base_event)
duplicate_payment["eventId"] = "evt-second-event-same-payment-" + uuid.uuid4().hex
status, duplicate_payment_result = signed_event(duplicate_payment)
assert status == 200 and duplicate_payment_result.get("recorded"), (status, duplicate_payment_result)

# Valida as taxas homologadas das quatro categorias comerciais.
for category in ("hosting", "website", "custom"):
    category_event = dict(base_event)
    category_event["eventId"] = "evt-" + category + "-" + uuid.uuid4().hex
    category_event["paymentId"] = "pay-" + category + "-" + uuid.uuid4().hex
    category_event["planId"] = "test_" + category
    category_event["category"] = category
    status, category_result = signed_event(category_event)
    assert status == 200 and category_result.get("recorded"), (category, status, category_result)

status, dashboard = request("/affiliate.php?action=dashboard", {}, {"X-CSRF-Token": csrf})
assert status == 200, (status, dashboard)
assert dashboard["metrics"]["clicks"] == 1, dashboard["metrics"]
assert dashboard["metrics"]["conversions"] == 4, dashboard["metrics"]
assert round(dashboard["metrics"]["pendingCommission"], 2) == 70.00, dashboard["metrics"]

refund = dict(base_event)
refund["eventId"] = "evt-refund-" + uuid.uuid4().hex
refund["eventType"] = "PAYMENT_REFUNDED"
status, refund_result = signed_event(refund)
assert status == 200 and refund_result.get("recorded"), (status, refund_result)

status, dashboard = request("/affiliate.php?action=dashboard", {}, {"X-CSRF-Token": csrf})
assert status == 200, (status, dashboard)
assert dashboard["metrics"]["conversions"] == 3, dashboard["metrics"]
assert round(dashboard["metrics"]["pendingCommission"], 2) == 50.00, dashboard["metrics"]
assert dashboard["metrics"]["reversedConversions"] == 1, dashboard["metrics"]

status, logout = request("/affiliate.php?action=logout", {}, {"X-CSRF-Token": csrf})
assert status == 200 and logout.get("ok"), (status, logout)

# Login também exige CSRF para impedir login-CSRF em navegadores de terceiros.
status, token = request("/affiliate.php?action=csrf")
assert status == 200 and token.get("csrf"), (status, token)
status, denied_login = request("/affiliate.php?action=login", {
    "email": email,
    "password": password,
})
assert status == 419 and not denied_login.get("ok"), (status, denied_login)
status, login = request("/affiliate.php?action=login", {
    "email": email,
    "password": password,
}, {"X-CSRF-Token": token["csrf"]})
assert status == 200 and login.get("ok") and login.get("csrf"), (status, login)
status, dashboard = request("/affiliate.php?action=dashboard", {}, {"X-CSRF-Token": login["csrf"]})
assert status == 200 and dashboard.get("affiliate", {}).get("code") == registration.get("affiliate", {}).get("code"), (status, dashboard)

# Confere a nova fundação estrutural, os metadados de carteira e o ledger append-only.
with sqlite3.connect(DB_PATH) as db:
    tables = {row[0] for row in db.execute("SELECT name FROM sqlite_master WHERE type='table'")}
    required_tables = {"affiliate_financial_ledger", "affiliate_payment_snapshots", "affiliate_manual_leads", "affiliate_disputes"}
    assert required_tables.issubset(tables), (required_tables - tables)
    affiliate_columns = {row[1] for row in db.execute("PRAGMA table_info(affiliates)")}
    assert {"portfolio_eligibility", "termination_reason", "terminated_at", "terms_version"}.issubset(affiliate_columns)
    ledger_triggers = {row[0] for row in db.execute("SELECT name FROM sqlite_master WHERE type='trigger'")}
    assert {"trg_financial_ledger_no_update", "trg_financial_ledger_no_delete"}.issubset(ledger_triggers)
    affiliate_id = db.execute("SELECT id FROM affiliates WHERE code = ?", (code,)).fetchone()[0]
    entry = (affiliate_id, None, "commission_credit", 1.25, "smoke", "ledger-smoke-" + uuid.uuid4().hex, datetime.now(timezone.utc).isoformat(), datetime.now(timezone.utc).isoformat(), "smoke-test", "Lançamento sintético")
    db.execute("INSERT INTO affiliate_financial_ledger (affiliate_id, commission_id, entry_type, amount, source_type, source_reference, effective_at, created_at, operator, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", entry)
    before = db.execute("SELECT SUM(amount) FROM affiliate_financial_ledger").fetchone()[0]
    db.execute("INSERT OR IGNORE INTO affiliate_financial_ledger (affiliate_id, commission_id, entry_type, amount, source_type, source_reference, effective_at, created_at, operator, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", entry)
    after = db.execute("SELECT SUM(amount) FROM affiliate_financial_ledger").fetchone()[0]
    assert before == after == 1.25, (before, after)
    ledger_id = db.execute("SELECT id FROM affiliate_financial_ledger LIMIT 1").fetchone()[0]
    for sql in ("UPDATE affiliate_financial_ledger SET amount = 99 WHERE id = ?", "DELETE FROM affiliate_financial_ledger WHERE id = ?"):
        try:
            db.execute(sql, (ledger_id,))
        except sqlite3.IntegrityError:
            pass
        else:
            raise AssertionError("ledger deve bloquear UPDATE e DELETE")

print(json.dumps({
    "registration_pending_approval": "PASS",
    "pending_account_cannot_login": "PASS",
    "pending_account_cannot_track": "PASS",
    "login_after_approval": "PASS",
    "session_and_dashboard": "PASS",
    "click_tracking": "PASS",
    "signed_payment_event": "PASS",
    "event_idempotency": "PASS",
    "invalid_hmac_rejected": "PASS",
    "expired_hmac_rejected": "PASS",
    "unknown_affiliate_rejected": "PASS",
    "partial_refund_fails_closed_until_policy_is_implemented": "PASS",
    "duplicate_payment_id_does_not_duplicate_commission": "PASS",
    "commission_rates_saas_hosting_website_custom": "PASS",
    "refund_reversal": "PASS",
    "logout": "PASS",
    "csrf_protected_login": "PASS",
    "financial_schema_present": "PASS",
    "portfolio_lifecycle_columns_present": "PASS",
    "ledger_source_idempotency": "PASS",
    "ledger_append_only_triggers": "PASS",
}, ensure_ascii=False))
