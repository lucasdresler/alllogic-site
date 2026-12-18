#!/usr/bin/env python3
"""Teste local do painel administrativo AllLogic Partners; aceita somente localhost."""
import json
import sys
import urllib.error
import urllib.parse
import urllib.request
import uuid

if len(sys.argv) != 3:
    raise SystemExit("Uso: partners-admin-smoke-test.py http://127.0.0.1:18766 senha-admin-de-teste")
BASE, PASSWORD = sys.argv[1].rstrip("/"), sys.argv[2]
if not (BASE.startswith("http://127.0.0.1:") or BASE.startswith("http://localhost:")):
    raise SystemExit("Por segurança, este teste só aceita localhost/127.0.0.1.")
cookie = ""

def request(path, payload=None, csrf=None):
    global cookie
    data = None if payload is None else json.dumps(payload).encode()
    headers = {"Content-Type": "application/json"}
    if csrf: headers["X-CSRF-Token"] = csrf
    if cookie: headers["Cookie"] = cookie
    req = urllib.request.Request(BASE + path, data=data, headers=headers)
    try:
        response = urllib.request.urlopen(req, timeout=10)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        raw = response.read().decode()
        set_cookie = response.headers.get("Set-Cookie")
        if set_cookie:
            cookie = set_cookie.split(";", 1)[0]
        return response.status, json.loads(raw) if raw else {}

status, csrf_data = request("/admin.php?action=csrf")
assert status == 200 and csrf_data.get("csrf"), (status, csrf_data)
csrf = csrf_data["csrf"]
status, denied = request("/admin.php?action=list")
assert status == 401 and not denied.get("ok"), (status, denied)
status, wrong = request("/admin.php?action=login", {"password": "wrong-password"}, csrf)
assert status == 401 and not wrong.get("ok"), (status, wrong)
status, login = request("/admin.php?action=login", {"password": PASSWORD}, csrf)
assert status == 200 and login.get("ok") and login.get("csrf"), (status, login)
csrf = login["csrf"]
status, pending = request("/admin.php?action=list&status=pending_approval")
assert status == 200 and pending.get("ok"), (status, pending)
if not pending["affiliates"]:
    raise AssertionError("O teste precisa de pelo menos um afiliado pending_approval no banco temporário.")
code = pending["affiliates"][0]["code"]
status, changed = request("/admin.php?action=status", {"code": code, "operation": "approve", "note": "Teste automatizado de aprovação administrativa"}, csrf)
assert status == 200 and changed.get("status") == "active", (status, changed)
csrf = changed["csrf"]
status, active = request("/admin.php?action=list&status=active")
assert status == 200 and any(row["code"] == code for row in active["affiliates"]), (status, active)
status, legacy = request("/admin.php?action=list&status=legacy_pending")
assert status == 200 and legacy.get("ok") and legacy["affiliates"], (status, legacy)
legacy_code = legacy["affiliates"][0]["code"]
status, legacy_approval = request("/admin.php?action=status", {"code": legacy_code, "operation": "approve", "note": "Não permitir ativação sem senha inicial"}, csrf)
assert status == 409 and not legacy_approval.get("ok"), (status, legacy_approval)
status, logout = request("/admin.php?action=logout", {}, csrf)
assert status == 200 and logout.get("ok"), (status, logout)
print(json.dumps({"admin_csrf": "PASS", "unauthenticated_access_denied": "PASS", "invalid_password_denied": "PASS", "admin_login": "PASS", "affiliate_listing": "PASS", "audited_approval": "PASS", "legacy_without_password_blocked": "PASS", "admin_logout": "PASS"}, ensure_ascii=False))
