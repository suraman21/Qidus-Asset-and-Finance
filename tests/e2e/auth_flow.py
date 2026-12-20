#!/usr/bin/env python3
"""Browser-level smoke flow for the Qidus identity slice (synthetic test data only)."""
from __future__ import annotations

import html as html_lib
import http.cookiejar
import json
import os
import re
import subprocess
import urllib.error
import urllib.parse
import urllib.request

BASE = os.environ.get("QIDUS_TEST_BASE_URL", "http://127.0.0.1:8089")
INSTALL_KEY = os.environ["QIDUS_INSTALL_KEY"]
ADMIN_USERNAME = "root_admin"
ADMIN_EMAIL = "root-admin@example.invalid"
ADMIN_INITIAL_PASSWORD = "Initial Qidus passphrase 2026!"
ADMIN_RESET_PASSWORD = "Reset Qidus passphrase 2026!"
STAFF_USERNAME = "finance_user"
STAFF_PASSWORD = "Initial staff passphrase 2026!"
STAFF_RESET_PASSWORD = "Reset staff passphrase 2026!"
ASSET_USERNAME = "asset_mgr"
ASSET_PASSWORD = "Initial asset passphrase 2026!"


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


def client():
    jar = http.cookiejar.CookieJar()
    opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), NoRedirect())
    return opener


def request(opener, path, data=None):
    headers = {"Accept": "text/html", "User-Agent": "Qidus-Identity-E2E/1.0"}
    body = None if data is None else urllib.parse.urlencode(data, doseq=True).encode()
    if body is not None:
        headers["Content-Type"] = "application/x-www-form-urlencoded"
    req = urllib.request.Request(BASE + path, data=body, headers=headers)
    try:
        response = opener.open(req, timeout=10)
    except urllib.error.HTTPError as error:
        response = error
    return response.status, response.headers, response.read().decode("utf-8", "replace")


def multipart_request(opener, path, fields, file_field, filename, content_bytes, content_type):
    boundary = "----QidusE2EBoundary7MA4YWxkTrZu0gW"
    parts = []
    for k, v in fields.items():
        parts.append(
            f"--{boundary}\r\nContent-Disposition: form-data; name=\"{k}\"\r\n\r\n{v}\r\n".encode("utf-8")
        )
    parts.append(
        (
            f"--{boundary}\r\n"
            f"Content-Disposition: form-data; name=\"{file_field}\"; filename=\"{filename}\"\r\n"
            f"Content-Type: {content_type}\r\n\r\n"
        ).encode("utf-8")
        + content_bytes
        + b"\r\n"
    )
    parts.append(f"--{boundary}--\r\n".encode("utf-8"))
    body = b"".join(parts)
    headers = {
        "Accept": "text/html",
        "User-Agent": "Qidus-Identity-E2E/1.0",
        "Content-Type": f"multipart/form-data; boundary={boundary}",
    }
    req = urllib.request.Request(BASE + path, data=body, headers=headers)
    try:
        response = opener.open(req, timeout=10)
    except urllib.error.HTTPError as error:
        response = error
    return response.status, response.headers, response.read().decode("utf-8", "replace")


def raw_get(opener, path):
    headers = {"User-Agent": "Qidus-Identity-E2E/1.0"}
    req = urllib.request.Request(BASE + path, headers=headers)
    try:
        response = opener.open(req, timeout=10)
    except urllib.error.HTTPError as error:
        response = error
    return response.status, response.headers, response.read()


def csrf(html):
    match = re.search(r'name="_csrf"\s+value="([a-f0-9]{64})"', html)
    assert match, "CSRF token missing from rendered form"
    return match.group(1)


def assert_redirect(result, location):
    status, headers, body = result
    assert status in (302, 303), (status, body[:500])
    assert headers.get("Location") == location, headers.get("Location")


def main():
    admin = client()
    status, _, html = request(admin, "/install")
    assert status == 200, (status, html[:500])
    token = csrf(html)
    result = request(admin, "/install", {
        "_csrf": token, "install_key": INSTALL_KEY,
        "display_name": "Qidus Test Administrator", "username": ADMIN_USERNAME,
        "email": ADMIN_EMAIL, "password": ADMIN_INITIAL_PASSWORD,
        "password_confirmation": ADMIN_INITIAL_PASSWORD,
    })
    assert_redirect(result, "/login?setup=complete")

    # The installer is one-shot and must not recreate or override accounts.
    assert_redirect(request(admin, "/install"), "/login")

    status, _, html = request(admin, "/login")
    assert status == 200
    token = csrf(html)
    # Email is not an authentication identifier even when stored as profile data.
    status, _, _ = request(admin, "/login", {"_csrf": token, "username": ADMIN_EMAIL, "password": ADMIN_INITIAL_PASSWORD})
    assert status == 401

    status, _, html = request(admin, "/login")
    token = csrf(html)
    status, _, _ = request(admin, "/login", {"_csrf": "invalid", "username": ADMIN_USERNAME, "password": ADMIN_INITIAL_PASSWORD})
    assert status == 403
    status, _, html = request(admin, "/login")
    token = csrf(html)
    assert_redirect(request(admin, "/login", {"_csrf": token, "username": ADMIN_USERNAME, "password": ADMIN_INITIAL_PASSWORD}), "/admin/overview")

    status, _, html = request(admin, "/admin/overview")
    assert status == 200 and "System overview" in html and "Business records" in html
    assert "Platform services" in html and "Account security posture" in html
    assert "Recent technical activity" in html and "Account sign-in succeeded" in html
    assert "Installation key is still configured" in html
    assert INSTALL_KEY not in html and ADMIN_INITIAL_PASSWORD not in html and ADMIN_EMAIL not in html
    assert re.search(r'<script\b|\sstyle\s*=|\son[a-z]+\s*=', html, re.I) is None

    # Super Administrator is strictly excluded from the Asset department dashboard.
    status, headers, body = request(admin, "/asset/dashboard")
    assert status == 403 and (headers.get("X-Error-Code") or "").startswith("QIDUS-403-"), (status, headers.get("X-Error-Code"))
    assert 'href="/admin/users"' in body

    status, _, html = request(admin, "/admin/users?panel=roles")
    assert status == 200 and "User accounts" in html and "Accounts directory" in html
    assert "Add role" not in html and 'id="roles-drawer"' not in html and "Configured roles" not in html
    assert re.search(r'<script\b|\sstyle\s*=|\son[a-z]+\s*=', html, re.I) is None
    status, headers, body = request(admin, "/admin/users", {"_csrf": "invalid", "action": "create", "username": "bad"})
    assert status == 403 and headers.get("Location") is None, (status, headers.get("Location"))
    assert (headers.get("X-Error-Code") or "").startswith("QIDUS-CSRF-"), headers.get("X-Error-Code")
    assert "expired" in body.lower()
    token = csrf(html)
    # Role creation is intentionally removed from the Super Administrator dashboard.
    assert_redirect(request(admin, "/admin/users", {
        "_csrf": token, "action": "create_role", "role_name": "finance_officer",
        "role_description": "Should not be created from dashboard",
    }), "/admin/users")
    status, _, html = request(admin, "/admin/users")
    assert status == 200 and "Invalid account action." in html

    # Seed a default-deny system role directly into the disposable E2E database
    # to mirror how application roles are provisioned during development/migrations.
    seed_php = (
        "$p = new PDO("
        "'mysql:host=' . getenv('DB_HOST') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';dbname=' . getenv('DB_NAME') . ';charset=utf8mb4', "
        "getenv('DB_USER'), getenv('DB_PASSWORD'), "
        "[PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);"
        "$s = $p->prepare('INSERT IGNORE INTO roles (name, description, is_system) VALUES (:n, :d, 0)');"
        "$s->execute(['n' => 'finance_officer', 'd' => 'Seeded default-deny test role']);"
    )
    subprocess.run(["php", "-r", seed_php], check=True)

    status, _, html = request(admin, "/admin/users")
    token = csrf(html)
    assert_redirect(request(admin, "/admin/users", {
        "_csrf": token, "action": "create", "display_name": "Finance Test User",
        "username": STAFF_USERNAME, "email": "finance@example.invalid",
        "password": STAFF_PASSWORD, "password_confirmation": STAFF_PASSWORD,
        "roles[]": "finance_officer",
    }), "/admin/users")

    status, _, filtered = request(admin, "/admin/users?q=finance_user&status=active")
    assert status == 200 and "finance_user" in filtered and "@root_admin" not in filtered

    staff = client()
    status, _, html = request(staff, "/login")
    token = csrf(html)
    assert_redirect(request(staff, "/login", {"_csrf": token, "username": STAFF_USERNAME, "password": STAFF_PASSWORD}), "/admin/overview")
    status, headers, body = request(staff, "/admin/overview")
    assert status == 403, f"Default-deny role unexpectedly entered technical account screen: {status}"
    assert (headers.get("X-Error-Code") or "").startswith("QIDUS-403-"), headers.get("X-Error-Code")
    assert 'action="/logout"' in body and "Sign out" in body

    # An admin reset invalidates the account's existing browser session.
    status, _, html = request(admin, "/admin/users")
    token = csrf(html)
    assert_redirect(request(admin, "/admin/users", {
        "_csrf": token, "action": "reset_password", "user_id": "2",
        "password": STAFF_RESET_PASSWORD, "password_confirmation": STAFF_RESET_PASSWORD,
    }), "/admin/users")
    status, headers, _ = request(staff, "/admin/users")
    assert status == 303 and headers.get("Location") == "/login", (status, headers.get("Location"))

    staff = client()
    status, _, html = request(staff, "/login")
    token = csrf(html)
    status, _, _ = request(staff, "/login", {"_csrf": token, "username": STAFF_USERNAME, "password": STAFF_PASSWORD})
    assert status == 401
    status, _, html = request(staff, "/login")
    token = csrf(html)
    assert_redirect(request(staff, "/login", {"_csrf": token, "username": STAFF_USERNAME, "password": STAFF_RESET_PASSWORD}), "/admin/overview")
    status, _, _ = request(staff, "/admin/users")
    assert status == 403
    status, headers, _ = request(staff, "/asset/dashboard")
    assert status == 403 and (headers.get("X-Error-Code") or "").startswith("QIDUS-403-"), status

    # Provision a dedicated Asset department user using the built-in system role `asset_manager`.
    status, _, html = request(admin, "/admin/users")
    assert status == 200 and "asset_manager" in html
    token = csrf(html)
    assert_redirect(request(admin, "/admin/users", {
        "_csrf": token, "action": "create", "display_name": "Asset Test Manager",
        "username": ASSET_USERNAME, "email": "asset@example.invalid",
        "password": ASSET_PASSWORD, "password_confirmation": ASSET_PASSWORD,
        "roles[]": "asset_manager",
    }), "/admin/users")

    asset = client()
    status, _, html = request(asset, "/login")
    token = csrf(html)
    assert_redirect(request(asset, "/login", {"_csrf": token, "username": ASSET_USERNAME, "password": ASSET_PASSWORD}), "/asset/dashboard")
    assert_redirect(request(asset, "/asset"), "/asset/dashboard")
    status, _, html = request(asset, "/asset/dashboard")
    assert status == 200 and "Asset Dashboard" in html and "Asset &amp; Inventory" in html and "AST-000001" in html
    assert "/admin/overview" not in html and "/admin/users" not in html and "/finance" not in html
    assert "SSMS" not in html and "1,620,000" not in html
    assert re.search(r'<script\b|\sstyle\s*=|\son[a-z]+\s*=', html, re.I) is None
    status, _, html_year = request(asset, "/asset/dashboard?period=year")
    assert status == 200 and 'value="year" selected' in html_year and "Current year" in html_year

    # Fixed Assets Core end-to-end flow (categories, locations, A-02..A-04, A-21, QR, CSV, numbering).
    def assert_strict_csp_html(page: str, label: str, headers=None) -> None:
        assert re.search(r'<script\b|\sstyle\s*=|\son[a-z]+\s*=', page, re.I) is None, f"CSP violation on {label}"
        assert "/admin/overview" not in page and "/finance" not in page, f"Isolation leak on {label}"
        if headers is not None:
            csp = headers.get("Content-Security-Policy") or ""
            assert "script-src 'none'" in csp, (label, csp)

    def assert_datepicker_csp_html(page: str, headers, label: str) -> dict:
        csp = headers.get("Content-Security-Policy") or ""
        assert "script-src 'self'" in csp and "script-src 'none'" not in csp and "unsafe-inline" not in csp, (label, csp)
        assert re.search(r'\sstyle\s*=|\son[a-z]+\s*=', page, re.I) is None, f"Inline style/handler on {label}"
        scripts = re.findall(r'<script\b[^>]*>.*?</script>', page, re.I | re.S)
        assert len(scripts) == 1 and re.fullmatch(
            r'<script\s+src="/assets/js/ethiopian-datepicker\.js\?v=[0-9a-f]{64}"\s+defer></script>',
            scripts[0],
        ), (label, scripts)
        assert len(re.findall(r'<script\b', page, re.I)) == 1, f"Extra script tag on {label}"
        assert "/assets/css/ethiopian-datepicker.css?v=" in page, f"Missing datepicker CSS on {label}"
        assert page.count('id="qdp-locale-config"') == 1, f"Expected single #qdp-locale-config on {label}"
        assert "/admin/overview" not in page and "/finance" not in page, f"Isolation leak on {label}"
        m = re.search(r'id="qdp-locale-config"\s+hidden\s+data-config="([^"]+)"', page)
        assert m, f"Missing data-config on {label}"
        cfg = json.loads(html_lib.unescape(m.group(1)))
        assert len(cfg["months"]) == 13 and len(cfg["weekdays"]) == 7 and cfg["weekStart"] == 1
        assert "gregorian" not in cfg
        return cfg

    # 1. Create a category and a location.
    status, _, html_cat = request(asset, "/asset/categories?panel=create")
    assert status == 200 and "Asset Categories" in html_cat
    assert_strict_csp_html(html_cat, "/asset/categories")
    assert_redirect(request(asset, "/asset/categories", {
        "_csrf": csrf(html_cat), "action": "create", "code": "IT-EQ",
        "name": "IT & Computers", "default_useful_life_months": "60", "color_index": "1",
    }), "/asset/categories")
    status, _, html_cat = request(asset, "/asset/categories")
    assert status == 200 and "IT-EQ" in html_cat and "IT &amp; Computers" in html_cat

    status, _, html_loc = request(asset, "/asset/locations?panel=create")
    assert status == 200 and "Locations" in html_loc
    assert_strict_csp_html(html_loc, "/asset/locations")
    assert_redirect(request(asset, "/asset/locations", {
        "_csrf": csrf(html_loc), "action": "create", "code": "LAB-01",
        "name": "Computer Lab 1", "location_type": "Laboratory", "lead_name": "Tigist A.",
    }), "/asset/locations")
    status, _, html_loc = request(asset, "/asset/locations")
    assert status == 200 and "LAB-01" in html_loc and "Computer Lab 1" in html_loc

    # 2. Register 2 laptops (qty=2 expands to AST-000001 and AST-000002).
    status, headers_new, html_new = request(asset, "/asset/register/new")
    assert status == 200 and "Register New Asset" in html_new
    cfg_en = assert_datepicker_csp_html(html_new, headers_new, "/asset/register/new")
    assert cfg_en["locale"] == "en" and cfg_en["months"][12] == "Pagume"
    assert html_new.count('data-qdp="ethiopian"') == 2
    assert "01–05/13" in html_new
    # Invalid Ethiopian date must return 422 without advancing sequence, keeping datepicker CSP active.
    status, headers_bad, html_bad = request(asset, "/asset/register/new", {
        "_csrf": csrf(html_new), "intent": "submit", "source_type": "manual",
        "acquisition_date_ec": "06/13/2018", "category_id": "1",
        "lines[0][name]": "Bad Date", "lines[0][qty]": "1", "lines[0][unit_cost]": "1000",
    })
    assert status == 422 and "Invalid day 6" in html_bad, status
    assert_datepicker_csp_html(html_bad, headers_bad, "/asset/register/new [422]")

    assert_redirect(request(asset, "/asset/register/new", {
        "_csrf": csrf(html_new), "intent": "submit", "source_type": "manual",
        "source_reference": "OPEN-01", "supplier_name": "Addis Tech",
        "acquisition_date_ec": "08/04/2019", "condition_label": "New",
        "category_id": "1", "default_location_id": "1",
        "depreciation_method": "straight_line", "useful_life_months": "60",
        "residual_value": "2000", "opening_accumulated_depreciation": "0",
        "lines[0][name]": "ProBook 450", "lines[0][description]": "Silver chassis & 16 GB RAM",
        "lines[0][qty]": "2", "lines[0][unit_cost]": "45000.50",
        "lines[0][custodian_name]": "Hana B.",
    }), "/asset/register")

    # 3. Asset Register (A-02) table, cards, filter, and formula-safe CSV export.
    status, _, html_reg = request(asset, "/asset/register")
    assert status == 200 and "AST-000001" in html_reg and "AST-000002" in html_reg and "90,001.00" in html_reg
    assert_strict_csp_html(html_reg, "/asset/register")
    status, _, html_cards = request(asset, "/asset/register?view=cards&q=AST-000001")
    assert status == 200 and "AST-000001" in html_cards and "AST-000002" not in html_cards
    status, csv_headers, csv_body = request(asset, "/asset/register/export.csv")
    assert status == 200 and "text/csv" in (csv_headers.get("Content-Type") or "")
    assert "AST-000001" in csv_body and "45000.50" in csv_body

    # 4. Asset Detail (A-04): overview, QR SVG, printable label, edit, transition, disposal request.
    status, headers_det, html_det = request(asset, "/asset/items/1")
    assert status == 200 and "AST-000001" in html_det and "ProBook 450 (#1)" in html_det and "In service" in html_det
    assert "Silver chassis &amp; 16 GB RAM" in html_det
    assert_strict_csp_html(html_det, "/asset/items/1", headers_det)
    status, headers_edit, html_edit = request(asset, "/asset/items/1?panel=edit")
    assert status == 200 and "Edit asset details" in html_edit
    assert "Silver chassis &amp; 16 GB RAM" in html_edit
    assert_datepicker_csp_html(html_edit, headers_edit, "/asset/items/1?panel=edit")
    assert html_edit.count('data-qdp="ethiopian"') == 1
    status, qr_headers, qr_body = request(asset, "/asset/items/1/qr.svg")
    assert status == 200 and "image/svg+xml" in (qr_headers.get("Content-Type") or "") and "<svg" in qr_body and "<script" not in qr_body.lower()
    status, _, html_lbl = request(asset, "/asset/items/1/label")
    assert status == 200 and "QIDUS:ASSET:AST-000001" in html_lbl and "45,000" not in html_lbl
    assert_strict_csp_html(html_lbl, "/asset/items/1/label")

    assert_redirect(request(asset, "/asset/items/1", {
        "_csrf": csrf(html_det), "action": "transition",
        "transition": "mark_under_repair", "note": "Screen hinge repair",
    }), "/asset/items/1")
    status, _, html_det = request(asset, "/asset/items/1")
    assert status == 200 and "Under repair" in html_det

    assert_redirect(request(asset, "/asset/items/1", {
        "_csrf": csrf(html_det), "action": "request_disposal",
        "disposal_method": "Write-off / Scrap",
        "reason": "Chassis damaged beyond economical repair during testing.",
    }), "/asset/items/1")
    status, _, html_det = request(asset, "/asset/items/1")
    assert status == 200 and "DSP-000001" in html_det and "Disposal request pending" in html_det

    status, _, html_num = request(asset, "/asset/numbering")
    assert status == 200 and "AST-000003" in html_num and "DSP-000001" in html_num
    assert_strict_csp_html(html_num, "/asset/numbering")

    # 4b. Fixed Assets Lifecycle (v1.4.0): Custody, Maintenance, and Approvals on AST-000001 before approving DSP-000001.
    st_c, h_c, html_c = request(asset, "/asset/custody")
    assert st_c == 200 and "Custody" in html_c
    assert_strict_csp_html(html_c, "/asset/custody", h_c)
    st_ca, h_ca, html_ca = request(asset, "/asset/custody?panel=assign")
    assert st_ca == 200
    assert_datepicker_csp_html(html_ca, h_ca, "/asset/custody?panel=assign")
    assert_redirect(request(asset, "/asset/custody", {
        "_csrf": csrf(html_ca), "action": "record", "action_type": "assign",
        "asset_id": "1", "to_custodian_name": "Hana Bekele", "to_department": "Media",
        "condition_label": "Good", "handover_date_ec": "08/04/2019", "reason": "E2E custody check",
    }), "/asset/custody")
    st_c2, _, html_c2 = request(asset, "/asset/custody")
    assert st_c2 == 200 and "CST-000001" in html_c2 and "Hana Bekele" in html_c2
    assert_redirect(request(asset, "/asset/custody", {
        "_csrf": csrf(html_c2), "action": "acknowledge", "record_id": "1", "acknowledged_by": "Hana Bekele",
    }), "/asset/custody")
    st_c3, _, html_c3 = request(asset, "/asset/custody")
    assert st_c3 == 200 and "Acknowledged" in html_c3

    st_m, h_m, html_m = request(asset, "/asset/maintenance")
    assert st_m == 200 and "Maintenance" in html_m
    assert_strict_csp_html(html_m, "/asset/maintenance", h_m)
    st_mc, h_mc, html_mc = request(asset, "/asset/maintenance?panel=create")
    assert st_mc == 200
    assert_datepicker_csp_html(html_mc, h_mc, "/asset/maintenance?panel=create")
    assert_redirect(request(asset, "/asset/maintenance", {
        "_csrf": csrf(html_mc), "action": "create", "asset_id": "1",
        "title": "Hinge replacement", "problem_description": "Left display hinge cracked during E2E.",
        "priority": "high", "estimated_cost": "1500.00", "reported_date_ec": "08/04/2019",
    }), "/asset/maintenance")
    st_m2, _, html_m2 = request(asset, "/asset/maintenance")
    assert st_m2 == 200 and "MNT-000001" in html_m2
    st_mm, _, html_mm = request(asset, "/asset/maintenance?panel=manage&id=1")
    assert st_mm == 200 and "MNT-000001" in html_mm
    assert_redirect(request(asset, "/asset/maintenance", {
        "_csrf": csrf(html_mm), "action": "transition", "record_id": "1", "transition": "approve",
    }), "/asset/maintenance")
    st_mma, _, html_mma = request(asset, "/asset/maintenance?panel=manage&id=1")
    assert st_mma == 200 and "Approved" in html_mma
    assert_redirect(request(asset, "/asset/maintenance", {
        "_csrf": csrf(html_mma), "action": "transition", "record_id": "1", "transition": "start_work",
    }), "/asset/maintenance")
    st_mm2, h_mm2, html_mm2 = request(asset, "/asset/maintenance?panel=manage&id=1")
    assert st_mm2 == 200
    assert_datepicker_csp_html(html_mm2, h_mm2, "/asset/maintenance?panel=manage&id=1 [in_progress]")
    assert_redirect(request(asset, "/asset/maintenance", {
        "_csrf": csrf(html_mm2), "action": "transition", "record_id": "1", "transition": "complete",
        "actual_cost": "1650.00", "completed_date_ec": "08/04/2019", "resolution_notes": "Replaced cleanly.",
    }), "/asset/maintenance")

    st_a, h_a, html_a = request(asset, "/asset/approvals")
    assert st_a == 200 and "DSP-000001" in html_a
    assert_strict_csp_html(html_a, "/asset/approvals", h_a)
    st_ad, h_ad, html_ad = request(asset, "/asset/approvals?panel=decide&id=1")
    assert st_ad == 200 and "DSP-000001" in html_ad
    assert_datepicker_csp_html(html_ad, h_ad, "/asset/approvals?panel=decide&id=1")
    assert_redirect(request(asset, "/asset/approvals", {
        "_csrf": csrf(html_ad), "request_id": "1", "decision": "approve",
        "final_date_ec": "08/04/2019", "decision_note": "Approved in E2E.",
    }), "/asset/approvals?status=all")
    st_det_d, _, html_det_d = request(asset, "/asset/items/1")
    assert st_det_d == 200 and "Disposed" in html_det_d
    for tab_path in ("/asset/items/1?tab=custody", "/asset/items/1?tab=maintenance"):
        st_t, h_t, html_t = request(asset, tab_path)
        assert st_t == 200 and ("CST-000001" in html_t or "MNT-000001" in html_t), tab_path
        assert_strict_csp_html(html_t, tab_path, h_t)

    # 5. Super Administrator & default-deny staff are blocked from every new Asset endpoint.
    for protected in ("/asset/register", "/asset/register/export.csv", "/asset/register/new", "/asset/items/1", "/asset/items/1/qr.svg", "/asset/items/1/label", "/asset/locations", "/asset/categories", "/asset/numbering", "/asset/custody", "/asset/maintenance", "/asset/approvals"):
        st_a, h_a, _ = request(admin, protected)
        assert st_a == 403 and (h_a.get("X-Error-Code") or "").startswith("QIDUS-403-"), ("admin", protected, st_a)
        st_s, h_s, _ = request(staff, protected)
        assert st_s == 403 and (h_s.get("X-Error-Code") or "").startswith("QIDUS-403-"), ("staff", protected, st_s)

    for forbidden in ("/admin/overview", "/admin/users"):
        status, headers, body = request(asset, forbidden)
        assert status == 403 and (headers.get("X-Error-Code") or "").startswith("QIDUS-403-"), (forbidden, status)
        assert 'href="/asset/dashboard"' in body, (forbidden, "missing asset dashboard return link")

    status, headers, body = request(asset, "/logout", {"_csrf": "invalid"})
    assert status == 403 and (headers.get("X-Error-Code") or "").startswith("QIDUS-CSRF-")
    assert 'href="/asset/dashboard"' in body
    token = csrf(html)
    assert_redirect(request(asset, "/logout", {"_csrf": token}), "/login")
    status, headers, _ = request(asset, "/asset/dashboard")
    assert status == 303 and headers.get("Location") == "/login", (status, headers.get("Location"))

    # 6. Amharic i18n toggle (/locale), CSRF/validation/open-redirect hardening, and persistence across login/logout.
    i18n = client()
    status, headers_l, html_l = request(i18n, "/login")
    assert status == 200 and '<html lang="en">' in html_l and 'action="/locale"' in html_l
    assert "script-src 'none'" in (headers_l.get("Content-Security-Policy") or "")
    tok = csrf(html_l)
    # Invalid CSRF -> 403
    st_csrf, h_csrf, _ = request(i18n, "/locale", {"_csrf": "bad", "locale": "am", "next": "/login"})
    assert st_csrf == 403 and (h_csrf.get("X-Error-Code") or "").startswith("QIDUS-CSRF-"), st_csrf
    # Unsupported locale -> 422
    st_bad_loc, h_bad_loc, _ = request(i18n, "/locale", {"_csrf": tok, "locale": "fr", "next": "/login"})
    assert st_bad_loc == 422 and (h_bad_loc.get("X-Error-Code") or "").startswith("QIDUS-LOCALE-"), st_bad_loc
    # Open redirect attempts fall back to /login
    for evil in ("https://evil.example/x", "//evil.example/x", "/\\evil.example", "/logout", "/locale"):
        assert_redirect(request(i18n, "/locale", {"_csrf": tok, "locale": "en", "next": evil}), "/login")
    # Switch to Amharic -> 303 + HttpOnly SameSite=Lax cookie
    st_am, h_am, _ = request(i18n, "/locale", {"_csrf": tok, "locale": "am", "next": "/login"})
    assert st_am == 303 and h_am.get("Location") == "/login", (st_am, h_am.get("Location"))
    set_cookies = h_am.get_all("Set-Cookie") or []
    assert any("qidus_locale=am" in c and "HttpOnly" in c and "SameSite=Lax" in c for c in set_cookies), set_cookies

    status, _, html_l_am = request(i18n, "/login")
    assert status == 200 and '<html lang="am">' in html_l_am and "መግቢያ · ቅዱስ ፋይናንስና ንብረት" in html_l_am
    assert "/assets/css/i18n.css?v=" in html_l_am
    assert re.search(r'<script\b|\sstyle\s*=|\son[a-z]+\s*=', html_l_am, re.I) is None

    # Sign in as asset_mgr: Amharic locale must persist across session regeneration on login.
    assert_redirect(request(i18n, "/login", {"_csrf": csrf(html_l_am), "username": ASSET_USERNAME, "password": ASSET_PASSWORD}), "/asset/dashboard")
    st_d, h_d, html_d_am = request(i18n, "/asset/dashboard")
    assert st_d == 200 and '<html lang="am">' in html_d_am and "የንብረት አጠቃላይ እይታ" in html_d_am and "ብር" in html_d_am and "ዓ.ም." in html_d_am
    assert_strict_csp_html(html_d_am, "/asset/dashboard [am]", h_d)

    st_r, h_r, html_r_am = request(i18n, "/asset/register")
    assert st_r == 200 and '<html lang="am">' in html_r_am and "የንብረት መዝገብ" in html_r_am and "AST-000002" in html_r_am
    assert_strict_csp_html(html_r_am, "/asset/register [am]", h_r)

    st_rd, _, html_rd_am = request(i18n, "/asset/register?status=disposed")
    assert st_rd == 200 and "AST-000001" in html_rd_am

    st_csv, _, csv_am = request(i18n, "/asset/register/export.csv")
    assert st_csv == 200 and "የንብረት ቁጥር" in csv_am and "AST-000002" in csv_am

    st_n, h_n, html_n_am = request(i18n, "/asset/register/new")
    assert st_n == 200 and '<html lang="am">' in html_n_am and "አዲስ ንብረት መመዝገቢያ" in html_n_am and "መስመር 1" in html_n_am
    cfg_am = assert_datepicker_csp_html(html_n_am, h_n, "/asset/register/new [am]")
    assert cfg_am["locale"] == "am" and cfg_am["months"][3] == "ታኅሣሥ" and cfg_am["months"][12] == "ጳጉሜን" and cfg_am["era"] == "ዓ.ም."

    # Invalid Pagume date renders localized Amharic validation message under 422.
    st_nb, h_nb, html_nb_am = request(i18n, "/asset/register/new", {
        "_csrf": csrf(html_n_am), "intent": "submit", "source_type": "manual",
        "acquisition_date_ec": "06/13/2018", "category_id": "1",
        "lines[0][name]": "Bad Date", "lines[0][qty]": "1", "lines[0][unit_cost]": "1000",
    })
    assert st_nb == 422 and "13/2018" in html_nb_am and "ትክክል አይደለም" in html_nb_am and "Invalid day" not in html_nb_am
    assert_datepicker_csp_html(html_nb_am, h_nb, "/asset/register/new [am 422]")

    for path in ("/asset/items/1", "/asset/items/1/label", "/asset/locations", "/asset/categories", "/asset/numbering", "/asset/custody", "/asset/maintenance", "/asset/approvals"):
        st_p, h_p, body_p = request(i18n, path)
        assert st_p == 200 and '<html lang="am">' in body_p and 'action="/locale"' in body_p, (path, st_p)
        assert_strict_csp_html(body_p, f"{path} [am]", h_p)

    # AST-000001 is now disposed; verify Amharic edit datepicker on active AST-000002.
    st_e, h_e, body_e = request(i18n, "/asset/items/2?panel=edit")
    assert st_e == 200 and '<html lang="am">' in body_e
    assert_datepicker_csp_html(body_e, h_e, "/asset/items/2?panel=edit [am]")

    # 403 error page renders in Amharic with inline language toggle.
    st_403, h_403, body_403 = request(i18n, "/admin/overview")
    assert st_403 == 403 and '<html lang="am">' in body_403 and 'action="/locale"' in body_403 and (h_403.get("X-Error-Code") or "").startswith("QIDUS-403-")

    # Locale persists across logout via qidus_locale cookie, then resets cleanly back to en.
    assert_redirect(request(i18n, "/logout", {"_csrf": csrf(html_r_am)}), "/login")
    st_lo, _, html_lo = request(i18n, "/login")
    assert st_lo == 200 and '<html lang="am">' in html_lo, "Locale did not persist across logout"
    assert_redirect(request(i18n, "/locale", {"_csrf": csrf(html_lo), "locale": "en", "next": "/login"}), "/login")
    st_en2, _, html_en2 = request(i18n, "/login")
    assert st_en2 == 200 and '<html lang="en">' in html_en2

    # Super Admin console renders cleanly in Amharic and switches back to English.
    status, _, html_ao = request(admin, "/admin/overview")
    assert_redirect(request(admin, "/locale", {"_csrf": csrf(html_ao), "locale": "am", "next": "/admin/overview"}), "/admin/overview")
    status, h_ao_am, html_ao_am = request(admin, "/admin/overview")
    assert status == 200 and '<html lang="am">' in html_ao_am and "የሥርዓት አጠቃላይ እይታ" in html_ao_am
    assert "script-src 'none'" in (h_ao_am.get("Content-Security-Policy") or "")
    status, h_au_am, html_au_am = request(admin, "/admin/users")
    assert status == 200 and '<html lang="am">' in html_au_am and "የተጠቃሚ መለያዎች" in html_au_am
    assert "script-src 'none'" in (h_au_am.get("Content-Security-Policy") or "")
    assert_redirect(request(admin, "/locale", {"_csrf": csrf(html_au_am), "locale": "en", "next": "/admin/users"}), "/admin/users")

    # RBAC v1.5.0: /admin/roles screen (14 built-in PRD roles, locked super_admin, custom role CRUD,
    # and strict least-privilege enforcement for Auditor & Storekeeper).
    status, h_roles, html_roles = request(admin, "/admin/roles")
    assert status == 200 and "Roles &amp; permissions" in html_roles
    assert "script-src 'none'" in (h_roles.get("Content-Security-Policy") or "")
    assert re.search(r'<script\b|\sstyle\s*=|\son[a-z]+\s*=', html_roles, re.I) is None
    for prd_role in ("super_admin", "org_admin", "asset_manager", "inventory_manager", "storekeeper",
                     "department_head", "department_staff", "auditor", "management_viewer",
                     "finance_manager", "finance_officer", "cashier", "finance_approver", "procurement_officer"):
        assert f"<code>{prd_role}</code>" in html_roles, f"Missing built-in PRD role: {prd_role}"
    assert "Technical Super Administrator boundary is locked" in html_roles

    # Create a custom default-deny role, update its policy, then delete it.
    status, _, html_new = request(admin, "/admin/roles?panel=create")
    assert status == 200 and "Create custom role" in html_new
    assert_redirect(request(admin, "/admin/roles", {
        "_csrf": csrf(html_new), "action": "create_role",
        "role_name": "fleet_coordinator", "role_description": "Vehicle assets only",
    }), "/admin/roles?role=fleet_coordinator")
    status, _, html_fc = request(admin, "/admin/roles?role=fleet_coordinator")
    assert status == 200 and "0 active policy rule(s)" in html_fc
    assert_redirect(request(admin, "/admin/roles", {
        "_csrf": csrf(html_fc), "action": "save_policies",
        "role_name": "fleet_coordinator", "permissions[]": "assets:register|view",
    }), "/admin/roles?role=fleet_coordinator")
    status, _, html_fc2 = request(admin, "/admin/roles?role=fleet_coordinator")
    assert status == 200 and "1 active policy rule(s)" in html_fc2
    assert_redirect(request(admin, "/admin/roles", {
        "_csrf": csrf(html_fc2), "action": "delete_role", "role_name": "fleet_coordinator",
    }), "/admin/roles")
    status, _, html_roles_after = request(admin, "/admin/roles")
    assert "<code>fleet_coordinator</code>" not in html_roles_after

    # Amharic rendering on /admin/roles with strict CSP.
    assert_redirect(request(admin, "/locale", {"_csrf": csrf(html_roles_after), "locale": "am", "next": "/admin/roles"}), "/admin/roles")
    status, h_roles_am, html_roles_am = request(admin, "/admin/roles")
    assert status == 200 and '<html lang="am">' in html_roles_am and "ሚናዎችና ፈቃዶች" in html_roles_am
    assert "script-src 'none'" in (h_roles_am.get("Content-Security-Policy") or "")
    assert_redirect(request(admin, "/locale", {"_csrf": csrf(html_roles_am), "locale": "en", "next": "/admin/roles"}), "/admin/roles")

    # Attempting to mix super_admin with auditor is blocked.
    status, _, html_u = request(admin, "/admin/users?panel=create")
    assert_redirect(request(admin, "/admin/users", [
        ("_csrf", csrf(html_u)), ("action", "create"),
        ("username", "mixed_aud"), ("display_name", "Mixed Aud"),
        ("password", "Valid Mixed Passphrase 2026!"), ("password_confirmation", "Valid Mixed Passphrase 2026!"),
        ("roles[]", "super_admin"), ("roles[]", "auditor"),
    ]), "/admin/users")
    status, _, html_u2 = request(admin, "/admin/users")
    assert "technical-only" in html_u2

    # Provision Auditor (read-only + audit tab) and Storekeeper (lands on /asset/register, no dashboard/audit/approval).
    for uname, dname, rname, pwd in [
        ("auditor_e2e", "Hanna Auditor", "auditor", "Auditor Strong Passphrase 2026!"),
        ("store_e2e", "Dawit Storekeeper", "storekeeper", "Storekeeper Passphrase 2026!"),
    ]:
        status, _, html_uc = request(admin, "/admin/users?panel=create")
        assert_redirect(request(admin, "/admin/users", {
            "_csrf": csrf(html_uc), "action": "create",
            "username": uname, "display_name": dname,
            "password": pwd, "password_confirmation": pwd,
            "roles[]": rname,
        }), "/admin/users")

    aud = client()
    _, _, html_l = request(aud, "/login")
    assert_redirect(request(aud, "/login", {"_csrf": csrf(html_l), "username": "auditor_e2e", "password": "Auditor Strong Passphrase 2026!"}), "/asset/dashboard")
    st, _, html_ad = request(aud, "/asset/dashboard")
    assert st == 200 and "Auditor" in html_ad and 'href="/asset/register/new"' not in html_ad
    st, _, _ = request(aud, "/asset/register/new")
    assert st == 403
    st, _, html_ar = request(aud, "/asset/register")
    assert st == 200
    st, _, _ = request(aud, "/asset/items/2?tab=audit")
    assert st == 200
    st, _, _ = request(aud, "/admin/roles")
    assert st == 403

    stk = client()
    _, _, html_l = request(stk, "/login")
    assert_redirect(request(stk, "/login", {"_csrf": csrf(html_l), "username": "store_e2e", "password": "Storekeeper Passphrase 2026!"}), "/asset/register")
    st, _, html_sr = request(stk, "/asset/register")
    assert st == 200 and "Storekeeper" in html_sr and 'href="/asset/dashboard"' not in html_sr and 'href="/asset/approvals"' not in html_sr
    st, _, _ = request(stk, "/asset/dashboard")
    assert st == 403
    st, _, _ = request(stk, "/asset/approvals")
    assert st == 403
    st, _, _ = request(stk, "/asset/items/2?tab=audit")
    assert st == 403
    # Storekeeper cannot approve a maintenance work order via POST.
    st, _, html_sm = request(stk, "/asset/maintenance")
    assert st == 200
    st, _, _ = request(stk, "/asset/maintenance", {"_csrf": csrf(html_sm), "action": "transition", "record_id": "1", "transition": "approve"})
    assert st == 403

    # Inventory & Consumables v1.6.0 (PRD §5.3, INV-01..03):
    # Create inventory_manager account and verify workspace landing on /asset/inventory.
    st, _, html_u = request(admin, "/admin/users?panel=create")
    assert st == 200
    assert_redirect(request(admin, "/admin/users", {
        "_csrf": csrf(html_u), "action": "create",
        "username": "invmgr_e2e", "display_name": "Inventory Lead",
        "password": "Inventory Lead Passphrase 2026!", "password_confirmation": "Inventory Lead Passphrase 2026!",
        "roles[]": "inventory_manager",
    }), "/admin/users")

    # super_admin stays strictly isolated from Inventory routes.
    st, _, _ = request(admin, "/asset/inventory")
    assert st == 403

    # auditor can view catalogue & export CSV, but cannot create items.
    st, _, html_ai = request(aud, "/asset/inventory")
    assert st == 200 and 'href="/asset/inventory?panel=new"' not in html_ai
    st, hdr_csv, _ = request(aud, "/asset/inventory/export.csv")
    assert st == 200 and "text/csv" in hdr_csv.get("Content-Type", "")
    st, _, _ = request(aud, "/asset/inventory", {"_csrf": csrf(html_ai), "action": "create_item", "name": "Nope"})
    assert st == 403

    # inventory_manager lands directly on /asset/inventory, creates category + consumable + conversion + movements.
    inv = client()
    _, _, html_l = request(inv, "/login")
    assert_redirect(request(inv, "/login", {"_csrf": csrf(html_l), "username": "invmgr_e2e", "password": "Inventory Lead Passphrase 2026!"}), "/asset/inventory")
    st, hdr_ic, html_ic = request(inv, "/asset/inventory")
    assert st == 200 and "Inventory &amp; Consumables" in html_ic and "script-src 'none'" in hdr_ic.get("Content-Security-Policy", "")
    assert_redirect(request(inv, "/asset/inventory", {
        "_csrf": csrf(html_ic), "action": "create_category", "name": "Stationery", "code": "STAT",
    }), "/asset/inventory?panel=category")
    st, _, html_in = request(inv, "/asset/inventory?panel=new")
    assert st == 200
    assert_redirect(request(inv, "/asset/inventory", {
        "_csrf": csrf(html_in), "action": "create_item",
        "name": "A4 Paper 80gsm", "sku": "PPR-A4-E2E",
        "item_type": "consumable", "base_unit": "pcs", "min_stock_qty": "10",
        "category_id": "1", "default_location_id": "1",
    }), "/asset/inventory/items/1")
    st, _, html_id1 = request(inv, "/asset/inventory/items/1")
    assert st == 200 and "ITM-000001" in html_id1 and "A4 Paper 80gsm" in html_id1
    # Cross-dimension kg -> pcs rejected with 422.
    st, _, html_bad = request(inv, "/asset/inventory/items/1", {
        "_csrf": csrf(html_id1), "action": "add_conversion", "from_unit": "kg", "to_base_factor": "10",
    })
    assert st == 422 and "unrelated dimensions" in html_bad
    # Valid 1 box = 12 pcs conversion.
    assert_redirect(request(inv, "/asset/inventory/items/1", {
        "_csrf": csrf(html_bad), "action": "add_conversion", "from_unit": "box", "to_base_factor": "12",
    }), "/asset/inventory/items/1")
    # Receive 2 boxes (= 24 pcs) at 450 ETB/box on datepicker-enabled form.
    st, hdr_mr, html_mr = request(inv, "/asset/inventory/movements?panel=receive&item_id=1")
    assert st == 200 and "script-src 'self'" in hdr_mr.get("Content-Security-Policy", "")
    assert_redirect(request(inv, "/asset/inventory/movements", {
        "_csrf": csrf(html_mr), "action": "receive", "item_id": "1", "location_id": "1",
        "quantity": "2", "unit": "box", "date_ec": "08/04/2019", "supplier_name": "Ethio Paper", "unit_cost": "450",
    }), "/asset/inventory/movements")
    # Storekeeper issues 5 pcs -> 19 left; over-issue 30 fails 422; storekeeper submits adjustment (can't approve!).
    st, _, html_si = request(stk, "/asset/inventory/movements?panel=issue&item_id=1")
    assert st == 200
    assert_redirect(request(stk, "/asset/inventory/movements", {
        "_csrf": csrf(html_si), "action": "issue", "item_id": "1", "location_id": "1",
        "quantity": "5", "unit": "", "date_ec": "08/04/2019", "recipient_name": "Admin Office", "purpose": "Reports",
    }), "/asset/inventory/movements")
    st, _, html_so = request(stk, "/asset/inventory/movements?panel=issue&item_id=1")
    st, _, html_over = request(stk, "/asset/inventory/movements", {
        "_csrf": csrf(html_so), "action": "issue", "item_id": "1", "location_id": "1",
        "quantity": "30", "unit": "", "date_ec": "08/04/2019", "recipient_name": "Admin Office", "purpose": "Excess",
    })
    assert st == 422 and "Insufficient stock" in html_over
    st, _, html_sa = request(stk, "/asset/inventory/adjustments?panel=create")
    assert st == 200
    assert_redirect(request(stk, "/asset/inventory/adjustments", {
        "_csrf": csrf(html_sa), "action": "create", "item_id": "1", "location_id": "1",
        "direction": "decrease", "quantity": "2", "reason_code": "damage",
        "date_ec": "08/04/2019", "explanation": "Water damage on shelf corner",
    }), "/asset/inventory/adjustments")
    st, _, html_sal = request(stk, "/asset/inventory/adjustments")
    st, _, _ = request(stk, "/asset/inventory/adjustments", {
        "_csrf": csrf(html_sal), "action": "decide", "adjustment_id": "1", "decision": "approve",
    })
    assert st == 403
    # inventory_manager approves ADJ-000001 -> balance 17 pcs.
    st, _, html_iadj = request(inv, "/asset/inventory/adjustments?decide=1")
    assert st == 200 and "ADJ-000001" in html_iadj
    assert_redirect(request(inv, "/asset/inventory/adjustments", {
        "_csrf": csrf(html_iadj), "action": "decide", "adjustment_id": "1", "decision": "approve", "decision_note": "Confirmed",
    }), "/asset/inventory/adjustments")
    st, _, html_id2 = request(inv, "/asset/inventory/items/1")
    assert st == 200 and "17" in html_id2
    # Reusable item return linked to original issue.
    st, _, html_in2 = request(inv, "/asset/inventory?panel=new")
    assert_redirect(request(inv, "/asset/inventory", {
        "_csrf": csrf(html_in2), "action": "create_item",
        "name": "HDMI Cable", "item_type": "reusable", "base_unit": "pcs", "min_stock_qty": "1", "default_location_id": "1",
    }), "/asset/inventory/items/2")
    st, _, html_mr2 = request(inv, "/asset/inventory/movements?panel=receive")
    assert_redirect(request(inv, "/asset/inventory/movements", {
        "_csrf": csrf(html_mr2), "action": "receive", "item_id": "2", "location_id": "1", "quantity": "3", "date_ec": "08/04/2019",
    }), "/asset/inventory/movements")
    st, _, html_mi2 = request(inv, "/asset/inventory/movements?panel=issue")
    assert_redirect(request(inv, "/asset/inventory/movements", {
        "_csrf": csrf(html_mi2), "action": "issue", "item_id": "2", "location_id": "1", "quantity": "2", "date_ec": "08/04/2019", "recipient_name": "Hall A", "purpose": "Meeting",
    }), "/asset/inventory/movements")
    st, _, html_rtn = request(inv, "/asset/inventory/movements?panel=return")
    assert st == 200 and "ISS-000002" in html_rtn
    assert_redirect(request(inv, "/asset/inventory/movements", {
        "_csrf": csrf(html_rtn), "action": "return", "issue_movement_id": "5", "quantity": "1", "return_outcome": "returned_damaged", "date_ec": "08/04/2019",
    }), "/asset/inventory/movements")
    # Stocktake open -> save counts -> submit -> approve & post.
    st, _, html_stk = request(stk, "/asset/inventory/stocktakes?panel=create")
    assert st == 200
    assert_redirect(request(stk, "/asset/inventory/stocktakes", {
        "_csrf": csrf(html_stk), "action": "create", "location_id": "1", "title": "E2E Store Count", "scope": "location", "count_date_ec": "08/04/2019",
    }), "/asset/inventory/stocktakes?id=1")
    st, _, html_stk1 = request(stk, "/asset/inventory/stocktakes?id=1")
    assert st == 200 and "STK-000001" in html_stk1
    assert_redirect(request(stk, "/asset/inventory/stocktakes", {
        "_csrf": csrf(html_stk1), "action": "save_counts", "stocktake_id": "1",
        "counted[1]": "16", "counted[2]": "2",
    }), "/asset/inventory/stocktakes?id=1")
    st, _, html_stk1 = request(stk, "/asset/inventory/stocktakes?id=1")
    assert_redirect(request(stk, "/asset/inventory/stocktakes", {
        "_csrf": csrf(html_stk1), "action": "submit", "stocktake_id": "1",
    }), "/asset/inventory/stocktakes?id=1")
    st, _, html_stk1 = request(inv, "/asset/inventory/stocktakes?id=1")
    assert_redirect(request(inv, "/asset/inventory/stocktakes", {
        "_csrf": csrf(html_stk1), "action": "approve_post", "stocktake_id": "1", "approval_note": "Posted",
    }), "/asset/inventory/stocktakes?id=1")
    st, _, html_stk_done = request(inv, "/asset/inventory/stocktakes?id=1")
    assert st == 200 and "Posted" in html_stk_done and "ADJ-000002" in html_stk_done

    # Procurement v1.7.0 (PRD §5.4 & §6.3, OD-15 PO required, AC-14):
    # Provision procurement_officer and verify RBAC isolation, CSP, PR -> PO -> GRN -> posting -> close.
    st, _, html_pu = request(admin, "/admin/users?panel=create")
    assert st == 200
    assert_redirect(request(admin, "/admin/users", {
        "_csrf": csrf(html_pu), "action": "create",
        "username": "procmgr_e2e", "display_name": "Procurement Lead",
        "password": "Procurement Lead Passphrase 2026!", "password_confirmation": "Procurement Lead Passphrase 2026!",
        "roles[]": "procurement_officer",
    }), "/admin/users")

    # super_admin stays strictly isolated from Procurement routes.
    for proc_path in ("/asset/procurement", "/asset/procurement/orders", "/asset/procurement/receipts", "/asset/procurement/suppliers"):
        st, _, _ = request(admin, proc_path)
        assert st == 403, (proc_path, st)

    # auditor can view & export CSV, cannot create purchase requests.
    st, hdr_ap, html_ap = request(aud, "/asset/procurement")
    assert st == 200 and 'href="/asset/procurement?panel=new"' not in html_ap
    assert_strict_csp_html(html_ap, "/asset/procurement [aud]", hdr_ap)
    st, hdr_pcsv, _ = request(aud, "/asset/procurement/export.csv")
    assert st == 200 and "text/csv" in hdr_pcsv.get("Content-Type", "")
    st, _, _ = request(aud, "/asset/procurement", {"_csrf": csrf(html_ap), "action": "create_request", "title": "Nope"})
    assert st == 403

    # procurement_officer lands directly on /asset/procurement (not /asset/inventory).
    proc = client()
    _, _, html_pl = request(proc, "/login")
    assert_redirect(request(proc, "/login", {
        "_csrf": csrf(html_pl), "username": "procmgr_e2e", "password": "Procurement Lead Passphrase 2026!",
    }), "/asset/procurement")
    st, hdr_pr, html_pr = request(proc, "/asset/procurement")
    assert st == 200 and "Purchase Requests" in html_pr
    assert_strict_csp_html(html_pr, "/asset/procurement", hdr_pr)

    # Suppliers directory: add supplier SUP-000001.
    st, hdr_sup, html_sup = request(proc, "/asset/procurement/suppliers?panel=new")
    assert st == 200
    assert_strict_csp_html(html_sup, "/asset/procurement/suppliers", hdr_sup)
    assert_redirect(request(proc, "/asset/procurement/suppliers", {
        "_csrf": csrf(html_sup), "action": "create_supplier",
        "name": "Addis Office Supplies PLC", "tin_number": "0011223344", "phone": "+251911223344",
    }), "/asset/procurement/suppliers")
    st, _, html_sup_list = request(proc, "/asset/procurement/suppliers")
    assert st == 200 and "SUP-000001" in html_sup_list and "Addis Office Supplies PLC" in html_sup_list

    # Create PR #1 (datepicker CSP enabled on panel=new), add asset + inventory lines, add quotation, submit.
    st, hdr_prn, html_prn = request(proc, "/asset/procurement?panel=new")
    assert st == 200
    assert_datepicker_csp_html(html_prn, hdr_prn, "/asset/procurement?panel=new")
    assert_redirect(request(proc, "/asset/procurement", {
        "_csrf": csrf(html_prn), "action": "create_request",
        "title": "E2E Printer & Paper", "requesting_department": "Operations", "priority": "high",
        "request_date_ec": "08/04/2019", "preferred_supplier_id": "1", "target_location_id": "1",
        "reason": "Office printing expansion and paper replenishment.",
    }), "/asset/procurement/requests/1")
    st, hdr_prd, html_prd = request(proc, "/asset/procurement/requests/1")
    assert st == 200 and "PR-000001" in html_prd
    assert_strict_csp_html(html_prd, "/asset/procurement/requests/1", hdr_prd)
    assert_redirect(request(proc, "/asset/procurement/requests/1", {
        "_csrf": csrf(html_prd), "action": "add_line", "item_kind": "asset",
        "asset_category_id": "1", "description": "LaserJet Pro Printer", "requested_qty": "1", "estimated_unit_cost": "18500.00",
    }), "/asset/procurement/requests/1")
    st, _, html_prd = request(proc, "/asset/procurement/requests/1")
    assert_redirect(request(proc, "/asset/procurement/requests/1", {
        "_csrf": csrf(html_prd), "action": "add_line", "item_kind": "inventory",
        "inventory_item_id": "1", "requested_qty": "5", "estimated_unit_cost": "50.00",
    }), "/asset/procurement/requests/1")
    st, hdr_prq, html_prq = request(proc, "/asset/procurement/requests/1?panel=quotation")
    assert st == 200
    assert_datepicker_csp_html(html_prq, hdr_prq, "/asset/procurement/requests/1?panel=quotation")
    assert_redirect(request(proc, "/asset/procurement/requests/1", {
        "_csrf": csrf(html_prq), "action": "add_quotation", "supplier_id": "1",
        "quotation_ref": "QT-E2E-01", "quote_date_ec": "08/04/2019", "total_amount": "18750.00",
    }), "/asset/procurement/requests/1")
    st, _, html_prd = request(proc, "/asset/procurement/requests/1")
    assert_redirect(request(proc, "/asset/procurement/requests/1", {
        "_csrf": csrf(html_prd), "action": "submit_request",
    }), "/asset/procurement/requests/1")

    # procurement_officer cannot approve PR (separation of duties).
    st, _, html_prd_sub = request(proc, "/asset/procurement/requests/1")
    assert st == 200 and "Submitted" in html_prd_sub
    st, _, _ = request(proc, "/asset/procurement/requests/1", {
        "_csrf": csrf(html_prd_sub), "action": "decide_request", "decision": "approve",
    })
    assert st == 403

    # asset_manager logs back in and approves PR #1; mirror shows it synced.
    am_proc = client()
    _, _, html_aml = request(am_proc, "/login")
    assert_redirect(request(am_proc, "/login", {
        "_csrf": csrf(html_aml), "username": ASSET_USERNAME, "password": ASSET_PASSWORD,
    }), "/asset/dashboard")
    st, _, html_prd_am = request(am_proc, "/asset/procurement/requests/1")
    assert st == 200
    assert_redirect(request(am_proc, "/asset/procurement/requests/1", {
        "_csrf": csrf(html_prd_am), "action": "decide_request", "decision": "approve", "decision_note": "Approved in E2E",
    }), "/asset/procurement/requests/1")

    # procurement_officer issues PO #1 against approved PR #1.
    st, hdr_pon, html_pon = request(proc, "/asset/procurement/orders?panel=new&request_id=1")
    assert st == 200 and "PR-000001" in html_pon
    assert_datepicker_csp_html(html_pon, hdr_pon, "/asset/procurement/orders?panel=new&request_id=1")
    assert_redirect(request(proc, "/asset/procurement/orders", {
        "_csrf": csrf(html_pon), "action": "create_order", "request_id": "1",
        "supplier_id": "1", "quotation_id": "1", "delivery_location_id": "1", "order_date_ec": "08/04/2019",
        "tax_amount": "250.00",
        "lines[1][qty]": "1", "lines[1][unit_cost]": "18500.00",
        "lines[2][qty]": "5", "lines[2][unit_cost]": "50.00",
    }), "/asset/procurement/orders/1")
    st, hdr_pod, html_pod = request(proc, "/asset/procurement/orders/1")
    assert st == 200 and "PO-000001" in html_pod and "19,000.00" in html_pod
    assert_strict_csp_html(html_pod, "/asset/procurement/orders/1", hdr_pod)

    # Record GRN #1 with auto_post=1 -> posts asset + adds 5 pcs to inventory item #1 (16 -> 21).
    st, hdr_grn, html_grn = request(proc, "/asset/procurement/receipts?panel=new&order_id=1")
    assert st == 200 and "PO-000001" in html_grn
    assert_datepicker_csp_html(html_grn, hdr_grn, "/asset/procurement/receipts?panel=new&order_id=1")
    assert_redirect(request(proc, "/asset/procurement/receipts", {
        "_csrf": csrf(html_grn), "action": "create_receipt", "order_id": "1",
        "location_id": "1", "received_date_ec": "09/04/2019", "delivery_note_ref": "DN-E2E-1", "auto_post": "1",
        "lines[1][accepted_qty]": "1", "lines[1][condition_label]": "New",
        "lines[2][accepted_qty]": "5", "lines[2][condition_label]": "New",
    }), "/asset/procurement/receipts/1")
    st, hdr_grnd, html_grnd = request(proc, "/asset/procurement/receipts/1")
    assert st == 200 and "GRN-000001" in html_grnd and "Posted" in html_grnd and "LaserJet Pro Printer" in html_grnd
    assert_strict_csp_html(html_grnd, "/asset/procurement/receipts/1", hdr_grnd)
    st, _, html_inv_after = request(inv, "/asset/inventory/items/1")
    assert st == 200 and "21" in html_inv_after

    # Link Finance reference and close PO #1.
    st, _, html_pod = request(proc, "/asset/procurement/orders/1")
    assert_redirect(request(proc, "/asset/procurement/orders/1", {
        "_csrf": csrf(html_pod), "action": "update_finance", "finance_reference": "PV-E2E-01", "payment_status": "paid",
    }), "/asset/procurement/orders/1")
    st, _, html_pod = request(proc, "/asset/procurement/orders/1")
    assert_redirect(request(proc, "/asset/procurement/orders/1", {
        "_csrf": csrf(html_pod), "action": "close_order",
    }), "/asset/procurement/orders/1")
    st, _, html_pod_done = request(proc, "/asset/procurement/orders/1")
    assert st == 200 and "Closed" in html_pod_done and "PV-E2E-01" in html_pod_done

    # Amharic rendering check on Procurement tabs (switch proc to am, verify, switch back).
    assert_redirect(request(proc, "/locale", {"_csrf": csrf(html_pod_done), "locale": "am", "next": "/asset/procurement"}), "/asset/procurement")
    st, hdr_pam, html_pam = request(proc, "/asset/procurement")
    assert st == 200 and '<html lang="am">' in html_pam and "የግዥ ጥያቄዎች" in html_pam
    assert_strict_csp_html(html_pam, "/asset/procurement [am]", hdr_pam)
    assert_redirect(request(proc, "/locale", {"_csrf": csrf(html_pam), "locale": "en", "next": "/asset/procurement"}), "/asset/procurement")

    # Locations hierarchy & detail page (PRD §5.5, v1.8.0):
    def find_loc_id(page: str, code: str) -> str:
        m = re.search(rf'href="/asset/locations/(\d+)"[^>]*>{re.escape(code)}<', page)
        assert m, f"Could not find location link for {code}"
        return m.group(1)

    st, hdr_lt, html_lt = request(am_proc, "/asset/locations?panel=create")
    assert st == 200 and 'name="parent_id"' in html_lt and "Organization / Site" in html_lt and "Floor / Area" in html_lt
    assert_strict_csp_html(html_lt, "/asset/locations [tree create]", hdr_lt)
    assert_redirect(request(am_proc, "/asset/locations", {
        "_csrf": csrf(html_lt), "action": "create", "code": "CMP-1",
        "name": "Main Campus", "location_type": "Organization / Site", "lead_name": "Campus Director",
    }), "/asset/locations")
    st, _, html_lt = request(am_proc, "/asset/locations")
    assert st == 200 and "CMP-1" in html_lt
    cmp_id = find_loc_id(html_lt, "CMP-1")

    # Create Block A and Block B under Main Campus, and Ground Floor under Block A.
    for code, name, ltype, pid in [
        ("BLD-A", "Block A", "Building", cmp_id),
        ("BLD-B", "Block B", "Building", cmp_id),
    ]:
        _, _, h = request(am_proc, f"/asset/locations?panel=create&parent={pid}")
        assert_redirect(request(am_proc, "/asset/locations", {
            "_csrf": csrf(h), "action": "create", "code": code, "name": name, "location_type": ltype, "parent_id": pid,
        }), "/asset/locations")
    _, _, html_lt = request(am_proc, "/asset/locations")
    blda_id = find_loc_id(html_lt, "BLD-A")
    bldb_id = find_loc_id(html_lt, "BLD-B")
    lab_id = find_loc_id(html_lt, "LAB-01")

    # Same room name ("Room 101") allowed under different parents; duplicate sibling rejected with 422.
    _, _, h = request(am_proc, "/asset/locations?panel=create")
    assert_redirect(request(am_proc, "/asset/locations", {
        "_csrf": csrf(h), "action": "create", "code": "RM-A101", "name": "Room 101", "location_type": "Room", "parent_id": blda_id,
    }), "/asset/locations")
    _, _, h = request(am_proc, "/asset/locations?panel=create")
    assert_redirect(request(am_proc, "/asset/locations", {
        "_csrf": csrf(h), "action": "create", "code": "RM-B101", "name": "Room 101", "location_type": "Room", "parent_id": bldb_id,
    }), "/asset/locations")
    _, _, h = request(am_proc, "/asset/locations?panel=create")
    st_dup, _, html_dup = request(am_proc, "/asset/locations", {
        "_csrf": csrf(h), "action": "create", "code": "RM-B102", "name": "Room 101", "location_type": "Room", "parent_id": bldb_id,
    })
    assert st_dup == 422 and "same parent" in html_dup

    # Cycle attempt rejected with 422.
    _, _, h = request(am_proc, f"/asset/locations?edit={cmp_id}")
    st_cyc, _, html_cyc = request(am_proc, "/asset/locations", {
        "_csrf": csrf(h), "action": "update", "id": cmp_id, "code": "CMP-1", "name": "Main Campus", "parent_id": blda_id,
    })
    assert st_cyc == 422 and "cycle" in html_cyc

    # Move LAB-01 under Block A and return directly to Block A detail page.
    _, _, h = request(am_proc, f"/asset/locations?edit={lab_id}&return=/asset/locations/{blda_id}")
    assert_redirect(request(am_proc, "/asset/locations", {
        "_csrf": csrf(h), "action": "update", "id": lab_id, "code": "LAB-01",
        "name": "Computer Lab 1", "location_type": "Laboratory", "lead_name": "Tigist A.",
        "parent_id": blda_id, "return": f"/asset/locations/{blda_id}",
    }), f"/asset/locations/{blda_id}")

    # Deactivating Block A is blocked while active sub-locations exist.
    st, hdr_ld, html_blda = request(am_proc, f"/asset/locations/{blda_id}")
    assert st == 200 and "Block A" in html_blda and "Computer Lab 1" in html_blda and "Main Campus" in html_blda
    assert_strict_csp_html(html_blda, f"/asset/locations/{blda_id}", hdr_ld)
    assert_redirect(request(am_proc, "/asset/locations", {
        "_csrf": csrf(html_blda), "action": "deactivate", "id": blda_id, "return": f"/asset/locations/{blda_id}",
    }), f"/asset/locations/{blda_id}")
    _, _, html_blda_flash = request(am_proc, f"/asset/locations/{blda_id}")
    assert "active sub-location" in html_blda_flash

    # Tree, flat table, and cards views + real inventory stock card on /asset/locations.
    for vpath in ("/asset/locations", "/asset/locations?view=table", "/asset/locations?view=cards"):
        st_v, hdr_v, html_v = request(am_proc, vpath)
        assert st_v == 200 and "Main Campus" in html_v and "Room 101" in html_v
        assert_strict_csp_html(html_v, vpath, hdr_v)

    # Subtree vs direct scope & assets/inventory/movements tabs on Block A.
    st, hdr_a, html_la = request(am_proc, f"/asset/locations/{blda_id}?tab=assets")
    assert st == 200 and "AST-" in html_la
    assert_strict_csp_html(html_la, f"/asset/locations/{blda_id}?tab=assets", hdr_a)
    st, _, html_la_dir = request(am_proc, f"/asset/locations/{blda_id}?tab=assets&scope=direct")
    assert st == 200 and "No fixed assets found" in html_la_dir
    st, hdr_i, html_li = request(am_proc, f"/asset/locations/{blda_id}?tab=inventory")
    assert st == 200 and "A4 Paper" in html_li
    assert_strict_csp_html(html_li, f"/asset/locations/{blda_id}?tab=inventory", hdr_i)
    st, hdr_m, html_lm = request(am_proc, f"/asset/locations/{blda_id}?tab=movements")
    assert st == 200 and ("CST-" in html_lm or "RCV-" in html_lm)
    assert_strict_csp_html(html_lm, f"/asset/locations/{blda_id}?tab=movements", hdr_m)

    # 404 for unknown location & RBAC enforcement across roles.
    st_404, _, _ = request(am_proc, "/asset/locations/999999")
    assert st_404 == 404
    for blocked_client, label in ((admin, "admin"), (staff, "staff")):
        st_b, h_b, _ = request(blocked_client, f"/asset/locations/{blda_id}")
        assert st_b == 403 and (h_b.get("X-Error-Code") or "").startswith("QIDUS-403-"), (label, st_b)

    # inventory_manager: allowed overview/inventory/movements, blocked from assets tab & asset NBV on index.
    st_im, _, html_im_idx = request(inv, "/asset/locations")
    assert st_im == 200 and "Located net book value" not in html_im_idx and "Stocked inventory items" in html_im_idx
    st_im, _, _ = request(inv, f"/asset/locations/{blda_id}?tab=inventory")
    assert st_im == 200
    st_im, _, _ = request(inv, f"/asset/locations/{blda_id}?tab=movements")
    assert st_im == 200
    st_im, h_im, _ = request(inv, f"/asset/locations/{blda_id}?tab=assets")
    assert st_im == 403 and (h_im.get("X-Error-Code") or "").startswith("QIDUS-403-")

    # procurement_officer: allowed overview/inventory, blocked from assets & movements tabs.
    st_po, _, _ = request(proc, f"/asset/locations/{blda_id}?tab=inventory")
    assert st_po == 200
    for forbidden_tab in ("assets", "movements"):
        st_po, h_po, _ = request(proc, f"/asset/locations/{blda_id}?tab={forbidden_tab}")
        assert st_po == 403 and (h_po.get("X-Error-Code") or "").startswith("QIDUS-403-"), (forbidden_tab, st_po)

    # Amharic rendering + strict CSP on /asset/locations and /asset/locations/{id}.
    _, _, html_en_loc = request(am_proc, f"/asset/locations/{blda_id}")
    assert_redirect(request(am_proc, "/locale", {"_csrf": csrf(html_en_loc), "locale": "am", "next": f"/asset/locations/{blda_id}"}), f"/asset/locations/{blda_id}")
    st_am, h_am, html_am_ld = request(am_proc, f"/asset/locations/{blda_id}")
    assert st_am == 200 and '<html lang="am">' in html_am_ld and "ንዑስ ቦታዎች" in html_am_ld
    assert_strict_csp_html(html_am_ld, f"/asset/locations/{blda_id} [am]", h_am)
    st_am, h_am, html_am_li = request(am_proc, "/asset/locations")
    assert st_am == 200 and '<html lang="am">' in html_am_li and "መገኛ ቦታዎች" in html_am_li
    assert_strict_csp_html(html_am_li, "/asset/locations [am]", h_am)
    assert_redirect(request(am_proc, "/locale", {"_csrf": csrf(html_am_li), "locale": "en", "next": "/asset/locations"}), "/asset/locations")

    # Shared Documents & Document Centre (PRD §5.6, §9.2, §12.4, AC-19, v1.9.0):
    import base64
    anon = client()
    st_an, h_an, _ = request(anon, "/asset/documents")
    assert st_an == 303 and h_an.get("Location") == "/login", (st_an, h_an.get("Location"))
    st_sa, _, _ = request(admin, "/asset/documents")
    assert st_sa == 403, f"super_admin must be blocked from /asset/documents, got {st_sa}"

    st_dc, h_dc, html_dc = request(am_proc, "/asset/documents")
    assert st_dc == 200 and "Document Centre" in html_dc and 'href="/asset/documents"' in html_dc
    assert_strict_csp_html(html_dc, "/asset/documents", h_dc)

    # Upload a general PDF from Document Centre.
    pdf_bytes = b"%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n"
    st_up, h_up, html_up = request(am_proc, "/asset/documents?panel=upload")
    assert st_up == 200 and 'enctype="multipart/form-data"' in html_up
    assert_strict_csp_html(html_up, "/asset/documents?panel=upload", h_up)
    assert_redirect(multipart_request(am_proc, "/asset/documents", {
        "_csrf": csrf(html_up), "entity_type": "general", "category": "invoice",
        "title": "E2E Vendor Invoice", "return_to": "/asset/documents",
    }, "file", "vendor-invoice.pdf", pdf_bytes, "application/pdf"), "/asset/documents")

    st_dc, _, html_dc = request(am_proc, "/asset/documents")
    assert st_dc == 200 and "DOC-000001" in html_dc and "E2E Vendor Invoice" in html_dc
    m_pdf = re.search(r'/asset/documents/(\d+)/download', html_dc)
    assert m_pdf, "PDF download link missing from Document Centre"
    pdf_doc_id = m_pdf.group(1)

    # Verify authorized PDF download + strict security headers, and confirm ?inline=1 stays attachment for PDFs.
    st_dl, h_dl, raw_dl = raw_get(am_proc, f"/asset/documents/{pdf_doc_id}/download")
    assert st_dl == 200 and raw_dl == pdf_bytes, (st_dl, len(raw_dl))
    assert h_dl.get("Content-Type") == "application/pdf", h_dl.get("Content-Type")
    assert (h_dl.get("Content-Disposition") or "").startswith("attachment;"), h_dl.get("Content-Disposition")
    assert h_dl.get("X-Content-Type-Options") == "nosniff"
    assert "no-store" in (h_dl.get("Cache-Control") or "")
    assert "sandbox" in (h_dl.get("Content-Security-Policy") or "")
    st_pi, h_pi, _ = raw_get(am_proc, f"/asset/documents/{pdf_doc_id}/download?inline=1")
    assert st_pi == 200 and (h_pi.get("Content-Disposition") or "").startswith("attachment;")

    # Upload a valid 1x1 PNG attached to an existing asset from the asset detail Documents tab.
    _, _, html_reg = request(am_proc, "/asset/register")
    m_ast = re.search(r'href="/asset/items/(\d+)"', html_reg)
    assert m_ast, "Expected at least one registered asset for document attachment E2E"
    e2e_asset_id = m_ast.group(1)
    st_at, h_at, html_at = request(am_proc, f"/asset/items/{e2e_asset_id}?tab=documents")
    assert st_at == 200 and 'enctype="multipart/form-data"' in html_at
    assert_strict_csp_html(html_at, f"/asset/items/{e2e_asset_id}?tab=documents", h_at)
    png_bytes = base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNQSFgAAAHEASFiX4r9AAAAAElFTkSuQmCC")
    assert_redirect(multipart_request(am_proc, "/asset/documents", {
        "_csrf": csrf(html_at), "entity_type": "asset", "entity_id": e2e_asset_id,
        "category": "photo", "title": "Asset Front Photo",
        "return_to": f"/asset/items/{e2e_asset_id}?tab=documents",
    }, "file", "front.png", png_bytes, "image/png"), f"/asset/items/{e2e_asset_id}?tab=documents")

    _, _, html_at = request(am_proc, f"/asset/items/{e2e_asset_id}?tab=documents")
    m_png = re.search(r'/asset/documents/(\d+)/download\?inline=1', html_at)
    assert m_png and "Asset Front Photo" in html_at, "Asset PNG inline preview missing"
    png_doc_id = m_png.group(1)
    st_img, h_img, _ = raw_get(am_proc, f"/asset/documents/{png_doc_id}/download?inline=1")
    assert st_img == 200 and h_img.get("Content-Type") == "image/png"
    assert (h_img.get("Content-Disposition") or "").startswith("inline;")
    assert "sandbox" in (h_img.get("Content-Security-Policy") or "")

    # AC-19: unauthenticated, super_admin, and unauthorized module role cannot download asset photo.
    st_u1, h_u1, _ = raw_get(anon, f"/asset/documents/{png_doc_id}/download")
    assert st_u1 == 303 and h_u1.get("Location") == "/login"
    st_u2, _, _ = raw_get(admin, f"/asset/documents/{png_doc_id}/download")
    assert st_u2 == 403
    st_u3, _, _ = raw_get(proc, f"/asset/documents/{png_doc_id}/download")
    assert st_u3 == 403, f"procurement_officer lacks assets:register:view and must get 403, got {st_u3}"
    # Procurement officer CAN still see general PDF in Document Centre, not the asset photo.
    st_pd, _, html_pd = request(proc, "/asset/documents")
    assert st_pd == 200 and "E2E Vendor Invoice" in html_pd and "Asset Front Photo" not in html_pd
    # Auditor can view & download asset photo, cannot delete.
    st_ad, _, _ = raw_get(aud, f"/asset/documents/{png_doc_id}/download")
    assert st_ad == 200
    _, _, html_aud_dc = request(aud, "/asset/documents")
    assert "Upload document" not in html_aud_dc

    # Reject executable, double-extension, and spoofed uploads with 422.
    for bad_name, bad_bytes, bad_ct in [
        ("evil.php", b"<?php echo 1; ?>", "application/x-php"),
        ("shell.php.jpg", png_bytes, "image/jpeg"),
        ("fake.pdf", b"<html><script>alert(1)</script></html>", "application/pdf"),
    ]:
        _, _, h_form = request(am_proc, "/asset/documents?panel=upload")
        st_bad, _, _ = multipart_request(am_proc, "/asset/documents", {
            "_csrf": csrf(h_form), "entity_type": "general", "return_to": "/asset/documents",
        }, "file", bad_name, bad_bytes, bad_ct)
        assert st_bad == 422, f"Expected 422 for {bad_name}, got {st_bad}"

    # Delete general PDF and confirm 404 thereafter.
    _, _, html_dc = request(am_proc, "/asset/documents")
    assert_redirect(request(am_proc, f"/asset/documents/{pdf_doc_id}/delete", {
        "_csrf": csrf(html_dc), "return_to": "/asset/documents",
    }), "/asset/documents")
    st_gone, _, _ = raw_get(am_proc, f"/asset/documents/{pdf_doc_id}/download")
    assert st_gone == 404, f"Expected 404 after delete, got {st_gone}"

    # Amharic locale check on Document Centre.
    _, _, html_dc = request(am_proc, "/asset/documents")
    assert_redirect(request(am_proc, "/locale", {"_csrf": csrf(html_dc), "locale": "am", "next": "/asset/documents"}), "/asset/documents")
    st_dam, h_dam, html_dam = request(am_proc, "/asset/documents")
    assert st_dam == 200 and '<html lang="am">' in html_dam and "የሰነዶች ማዕከል" in html_dam
    assert_strict_csp_html(html_dam, "/asset/documents [am]", h_dam)
    assert_redirect(request(am_proc, "/locale", {"_csrf": csrf(html_dam), "locale": "en", "next": "/asset/documents"}), "/asset/documents")

    # 13. Activity & Audit Viewer (/asset/audit, PRD §5.6, §12.2–§12.3).
    # Unauthenticated -> 303 /login; super_admin & procurement_officer (no assets:audit:view) -> 403.
    for audit_ep in ("/asset/audit", "/asset/audit?tab=activity", "/asset/audit/export", "/asset/audit/export?tab=activity"):
        st_un, h_un, _ = request(anon, audit_ep)
        assert st_un == 303 and h_un.get("Location") == "/login", ("anon", audit_ep, st_un)
        st_sa, h_sa, _ = request(admin, audit_ep)
        assert st_sa == 403 and (h_sa.get("X-Error-Code") or "").startswith("QIDUS-403-"), ("admin", audit_ep, st_sa)
        st_pr, h_pr, _ = request(proc, audit_ep)
        assert st_pr == 403 and (h_pr.get("X-Error-Code") or "").startswith("QIDUS-403-"), ("proc", audit_ep, st_pr)

    # Auditor and Asset Manager can view /asset/audit under strict datepicker CSP, and security audit logs never leak.
    for label, cli in (("aud", aud), ("am_proc", am_proc)):
        st_au, h_au, html_au = request(cli, "/asset/audit")
        assert st_au == 200 and "Activity &amp; Audit" in html_au, (label, st_au)
        assert "identity.login.succeeded" not in html_au, f"Security audit leaked to {label}"
        assert 'href="/asset/audit"' in html_au
        assert_datepicker_csp_html(html_au, h_au, f"/asset/audit [{label}]")

    # Dashboard shows active Activity & Audit & Document Centre links for Asset Manager, and live 'View all' timeline link.
    st_db, _, html_db = request(am_proc, "/asset/dashboard")
    assert st_db == 200 and 'href="/asset/audit"' in html_db and 'href="/asset/documents"' in html_db and 'href="/asset/audit?tab=activity"' in html_db

    # Inspect before/after diff panel for an existing business audit row, and confirm unknown id returns 404.
    m_insp = re.search(r'href="/asset/audit\?inspect=(\d+)"', html_au)
    assert m_insp, "Expected at least one inspectable audit row on /asset/audit"
    st_in, h_in, html_in = request(am_proc, f"/asset/audit?inspect={m_insp.group(1)}")
    assert st_in == 200 and "Audit event details" in html_in and "Before / after field changes" in html_in
    assert_datepicker_csp_html(html_in, h_in, "/asset/audit?inspect")
    st_404, _, _ = request(am_proc, "/asset/audit?inspect=999999999")
    assert st_404 == 404, st_404

    # Asset activity timeline tab renders AST-000001 and obeys datepicker CSP.
    st_ac, h_ac, html_ac = request(aud, "/asset/audit?tab=activity")
    assert st_ac == 200 and "AST-000001" in html_ac and "Asset activity timeline" in html_ac
    assert_datepicker_csp_html(html_ac, h_ac, "/asset/audit?tab=activity")

    # Ethiopian date filter accepts a valid range and rejects reversed dates with an inline alert.
    st_dr, h_dr, html_dr = request(am_proc, "/asset/audit?from_ec=01/01/2015&to_ec=30/12/2025")
    assert st_dr == 200 and 'role="alert"' not in html_dr
    st_rv, _, html_rv = request(am_proc, "/asset/audit?from_ec=10/04/2019&to_ec=01/04/2019")
    assert st_rv == 200 and "Start date must be on or before end date." in html_rv
    assert_redirect(request(am_proc, "/asset/audit/export?from_ec=10/04/2019&to_ec=01/04/2019"), "/asset/audit")

    # Formula-safe CSV exports (audit trail & activity timeline) include UTF-8 BOM, headers, and nosniff, and are audit-logged.
    st_ce, h_ce, body_ce = request(aud, "/asset/audit/export")
    assert st_ce == 200 and "text/csv" in (h_ce.get("Content-Type") or "")
    assert "qidus-audit-trail-" in (h_ce.get("Content-Disposition") or "") and "-ec.csv" in (h_ce.get("Content-Disposition") or "")
    assert (h_ce.get("X-Content-Type-Options") or "").lower() == "nosniff"
    assert "no-store" in (h_ce.get("Cache-Control") or "")
    assert body_ce.startswith("\ufeff") and "Timestamp (E.C.)" in body_ce and "identity.login.succeeded" not in body_ce

    st_ae, h_ae, body_ae = request(aud, "/asset/audit/export?tab=activity")
    assert st_ae == 200 and "text/csv" in (h_ae.get("Content-Type") or "")
    assert "qidus-asset-activity-" in (h_ae.get("Content-Disposition") or "")
    assert body_ae.startswith("\ufeff") and "AST-000001" in body_ae

    st_log, _, html_log = request(am_proc, "/asset/audit?operation=audit.exported")
    assert st_log == 200 and "audit.exported" in html_log

    # Amharic locale on /asset/audit and /asset/items/1?tab=audit deep-link, then restore EN.
    assert_redirect(request(am_proc, "/locale", {"_csrf": csrf(html_au), "locale": "am", "next": "/asset/audit"}), "/asset/audit")
    st_aam, h_aam, html_aam = request(am_proc, "/asset/audit")
    assert st_aam == 200 and '<html lang="am">' in html_aam and "እንቅስቃሴ እና ኦዲት" in html_aam
    assert_datepicker_csp_html(html_aam, h_aam, "/asset/audit [am]")
    assert_redirect(request(am_proc, "/locale", {"_csrf": csrf(html_aam), "locale": "en", "next": "/asset/audit"}), "/asset/audit")
    st_ad, _, html_ad = request(am_proc, "/asset/items/1?tab=audit")
    assert st_ad == 200 and "Open full audit trail" in html_ad and "/asset/audit?inspect=" in html_ad

    # Reports & Exports (/asset/reports, PRD §14).
    # Unauthenticated -> 303 /login; super_admin -> 403 (even on unknown slug).
    for rpt_ep in ("/asset/reports", "/asset/reports/asset-register", "/asset/reports/asset-register/print", "/asset/reports/asset-register/export", "/asset/reports/asset-register/pdf"):
        st_ru, h_ru, _ = request(anon, rpt_ep)
        assert st_ru == 303 and h_ru.get("Location") == "/login", ("anon", rpt_ep, st_ru)
        st_rs, h_rs, _ = request(admin, rpt_ep)
        assert st_rs == 403 and (h_rs.get("X-Error-Code") or "").startswith("QIDUS-403-"), ("admin", rpt_ep, st_rs)
    st_rsu, _, _ = request(admin, "/asset/reports/no-such-report")
    assert st_rsu == 403, st_rsu

    # Hub uses strict CSP (script-src 'none') and lists all 11 reports for auditor & asset_manager.
    for label, cli in (("aud", aud), ("am_proc", am_proc)):
        st_rh, h_rh, html_rh = request(cli, "/asset/reports")
        assert st_rh == 200 and "Reports &amp; Exports" in html_rh and "RPT-AST-01" in html_rh and "RPT-PRC-03" in html_rh, (label, st_rh)
        assert_strict_csp_html(html_rh, f"/asset/reports [{label}]", h_rh)
    st_r404, _, _ = request(am_proc, "/asset/reports/no-such-report")
    assert st_r404 == 404, st_r404

    # Dashboard sidebar activates both 'Reports' and 'Asset reports' links.
    st_db2, _, html_db2 = request(am_proc, "/asset/dashboard")
    assert st_db2 == 200 and 'href="/asset/reports"' in html_db2 and 'href="/asset/reports?group=assets"' in html_db2

    # Date-filtered report uses CSP_DATEPICKER; snapshot report & print sheet use strict script-src 'none'.
    st_ar, h_ar, html_ar = request(am_proc, "/asset/reports/asset-register")
    assert st_ar == 200 and "Fixed Asset Register &amp; Valuation" in html_ar and "AST-000001" in html_ar
    assert_datepicker_csp_html(html_ar, h_ar, "/asset/reports/asset-register")

    st_rv_r, _, html_rv_r = request(am_proc, "/asset/reports/asset-register?from_ec=10/04/2019&to_ec=01/04/2019")
    assert st_rv_r == 200 and "Start date must be on or before end date." in html_rv_r
    assert_redirect(request(am_proc, "/asset/reports/asset-register/export?from_ec=10/04/2019&to_ec=01/04/2019"), "/asset/reports/asset-register")
    assert_redirect(request(am_proc, "/asset/reports/asset-register/print?from_ec=10/04/2019&to_ec=01/04/2019"), "/asset/reports/asset-register")

    st_is, h_is, html_is = request(inv, "/asset/reports/inventory-stock")
    assert st_is == 200 and "Inventory Stock on Hand &amp; Low Stock" in html_is
    assert_strict_csp_html(html_is, "/asset/reports/inventory-stock", h_is)

    st_ls, h_ls, html_ls = request(am_proc, "/asset/reports/locations-summary")
    assert st_ls == 200 and "Locations Directory &amp; Distribution" in html_ls
    assert_strict_csp_html(html_ls, "/asset/reports/locations-summary", h_ls)

    st_prn, h_prn, html_prn = request(am_proc, "/asset/reports/asset-register/print")
    assert st_prn == 200 and "Fixed Asset Register &amp; Valuation" in html_prn and "AST-000001" in html_prn
    assert_strict_csp_html(html_prn, "/asset/reports/asset-register/print", h_prn)

    # Direct PDF download uses the bundled Ethiopic font and is private/no-store.
    st_pdf, h_pdf, body_pdf = raw_get(am_proc, "/asset/reports/asset-register/pdf")
    assert st_pdf == 200 and "application/pdf" in (h_pdf.get("Content-Type") or "")
    assert body_pdf.startswith(b"%PDF-") and b"/FontFile2" in body_pdf, "PDF must embed an Ethiopic TrueType font"
    assert "qidus-asset-register-" in (h_pdf.get("Content-Disposition") or "") and ".pdf" in (h_pdf.get("Content-Disposition") or "")
    assert "no-store" in (h_pdf.get("Cache-Control") or "") and (h_pdf.get("X-Content-Type-Options") or "").lower() == "nosniff"

    # CSV export includes UTF-8 BOM, headers, nosniff, no-store, and logs report.exported to business_audit_events.
    st_rx, h_rx, body_rx = request(aud, "/asset/reports/asset-register/export")
    assert st_rx == 200 and "text/csv" in (h_rx.get("Content-Type") or "")
    assert "qidus-asset-register-" in (h_rx.get("Content-Disposition") or "") and "-ec.csv" in (h_rx.get("Content-Disposition") or "")
    assert (h_rx.get("X-Content-Type-Options") or "").lower() == "nosniff"
    assert "no-store" in (h_rx.get("Cache-Control") or "")
    assert body_rx.startswith("\ufeff") and "AST-000001" in body_rx

    st_rlog, _, html_rlog = request(am_proc, "/asset/audit?operation=report.exported&entity_type=report")
    assert st_rlog == 200 and "report.exported" in html_rlog and "RPT-AST-01" in html_rlog

    # Cross-module RBAC isolation on reports & exports.
    assert request(inv, "/asset/reports/inventory-stock/export")[0] == 200
    assert request(inv, "/asset/reports/asset-register")[0] == 403
    assert request(inv, "/asset/reports/asset-register/pdf")[0] == 403
    assert request(inv, "/asset/reports/procurement-requests")[0] == 200
    assert request(inv, "/asset/reports/procurement-requests/export")[0] == 403

    assert request(proc, "/asset/reports/procurement-orders")[0] == 200
    assert request(proc, "/asset/reports/procurement-orders/export")[0] == 200
    assert request(proc, "/asset/reports/procurement-receipts")[0] == 200
    assert request(proc, "/asset/reports/asset-register")[0] == 403
    assert request(proc, "/asset/reports/inventory-stock/export")[0] == 403

    assert request(stk, "/asset/reports/asset-register")[0] == 200
    assert request(stk, "/asset/reports/asset-register/print")[0] == 200
    assert request(stk, "/asset/reports/asset-register/export")[0] == 403
    assert request(stk, "/asset/reports/asset-register/pdf")[0] == 403
    assert request(stk, "/asset/reports/inventory-stock/export")[0] == 403

    # Amharic locale on hub & print sheet, then restore EN.
    assert_redirect(request(am_proc, "/locale", {"_csrf": csrf(html_rh), "locale": "am", "next": "/asset/reports"}), "/asset/reports")
    st_ram, h_ram, html_ram = request(am_proc, "/asset/reports")
    assert st_ram == 200 and '<html lang="am">' in html_ram and "ሪፖርቶች እና መላኪያዎች" in html_ram
    assert_strict_csp_html(html_ram, "/asset/reports [am]", h_ram)
    st_pam, h_pam, html_pam = request(am_proc, "/asset/reports/asset-register/print")
    assert st_pam == 200 and '<html lang="am">' in html_pam and "የቋሚ ንብረት መዝገብ እና ግምት" in html_pam
    assert_strict_csp_html(html_pam, "/asset/reports/asset-register/print [am]", h_pam)
    st_pdf_am, h_pdf_am, body_pdf_am = raw_get(am_proc, "/asset/reports/asset-register/pdf")
    assert st_pdf_am == 200 and body_pdf_am.startswith(b"%PDF-") and b"/FontFile2" in body_pdf_am
    assert_redirect(request(am_proc, "/locale", {"_csrf": csrf(html_ram), "locale": "en", "next": "/asset/reports"}), "/asset/reports")

    # --- PR #25: Department Settings (v1.10.0), AST-03 Transfer Approval & Unified Approvals ---
    st_sanon, h_sanon, _ = request(anon, "/asset/settings")
    assert st_sanon == 303 and "/login" in h_sanon.get("Location", ""), (st_sanon, h_sanon)
    assert request(admin, "/asset/settings")[0] == 403
    assert request(stk, "/asset/settings")[0] == 403
    assert request(proc, "/asset/settings")[0] == 403

    for label, cli in (("aud", aud), ("inv", inv)):
        st_ro, h_ro, html_ro = request(cli, "/asset/settings")
        assert st_ro == 200 and "read-only access" in html_ro, (label, st_ro)
        assert "Save settings" not in html_ro, label
        assert_strict_csp_html(html_ro, f"/asset/settings [{label}]", h_ro)
        assert request(cli, "/asset/settings", {"_csrf": "ignored", "org_name": "Blocked"})[0] == 403

    st_set, h_set, html_set = request(am_proc, "/asset/settings")
    assert st_set == 200 and "Department settings" in html_set and "Locked platform governance" in html_set
    assert "is-planned" not in html_set, "All Asset sidebar items must now be active"
    assert 'href="/asset/settings"' in html_set
    assert_strict_csp_html(html_set, "/asset/settings [am]", h_set)

    # Dashboard polish: zero disabled buttons/links; procurement, reports, and approvals links are active.
    st_dash, h_dash, html_dash = request(am_proc, "/asset/dashboard")
    assert st_dash == 200
    assert "is-disabled" not in html_dash, "Dashboard must not retain disabled placeholder controls"
    assert "is-planned" not in html_dash
    assert 'href="/asset/procurement/requests?panel=new"' in html_dash
    assert 'href="/asset/reports"' in html_dash
    assert 'href="/asset/approvals"' in html_dash
    assert_strict_csp_html(html_dash, "/asset/dashboard [polished]", h_dash)

    # Invalid email returns 422 with inline error.
    st_bad, _, html_bad_s = request(am_proc, "/asset/settings", {
        "_csrf": csrf(html_set),
        "org_email": "not-an-email",
        "default_condition": "Good",
        "default_useful_life_months": "60",
        "default_depreciation_method": "straight_line",
    })
    assert st_bad == 422 and "valid contact email" in html_bad_s, st_bad

    # Save valid settings + org identity + AST-03 transfer approval + enforced maintenance approval.
    valid_settings = {
        "_csrf": csrf(html_bad_s),
        "org_name": "Qidus Test Org",
        "org_department_name": "Property Unit",
        "org_address": "Bole, Addis Ababa",
        "org_phone": "+251 11 555 0199",
        "org_email": "assets@qidus.example",
        "require_transfer_approval": "1",
        "default_maintenance_approval": "0",
        "enforce_maintenance_approval": "1",
        "default_condition": "Fair",
        "default_useful_life_months": "84",
        "default_depreciation_method": "none",
        "low_stock_alert_enabled": "1",
    }
    assert_redirect(request(am_proc, "/asset/settings", valid_settings), "/asset/settings")
    st_set2, _, html_set2 = request(am_proc, "/asset/settings")
    assert st_set2 == 200 and "Saved " in html_set2 and "Qidus Test Org" in html_set2 and "Property Unit" in html_set2

    # Unchanged re-save reports no changes and audit trail captures settings.updated.
    valid_settings["_csrf"] = csrf(html_set2)
    valid_settings["default_maintenance_approval"] = "1"
    assert_redirect(request(am_proc, "/asset/settings", valid_settings), "/asset/settings")
    _, _, html_set3 = request(am_proc, "/asset/settings")
    assert "No changes were made" in html_set3
    st_sau, _, html_sau = request(am_proc, "/asset/audit?module=assets&entity_type=setting")
    assert st_sau == 200 and "settings.updated" in html_sau and "DEPT-SETTINGS" in html_sau

    # Organization identity flows to report preview and print sheet; defaults flow to new asset & maintenance forms.
    _, _, html_rshow = request(am_proc, "/asset/reports/asset-register")
    assert "Qidus Test Org" in html_rshow and "Property Unit" in html_rshow
    st_rprn, h_rprn, html_rprn = request(am_proc, "/asset/reports/asset-register/print")
    assert st_rprn == 200 and "Qidus Test Org" in html_rprn and "Bole, Addis Ababa" in html_rprn
    assert_strict_csp_html(html_rprn, "/asset/reports/asset-register/print [org]", h_rprn)

    _, _, html_new_a = request(am_proc, "/asset/register/new")
    assert 'value="84"' in html_new_a and 'value="Fair" selected' in html_new_a and 'value="none" selected' in html_new_a
    _, _, html_mnt_c = request(am_proc, "/asset/maintenance?panel=create")
    assert "Required by policy" in html_mnt_c

    # AST-03 transfer approval: submitting queues pending transfer without mutating asset, then approval completes it.
    st_ct, _, html_ct = request(am_proc, "/asset/custody?panel=transfer")
    assert st_ct == 200 and "Department policy requires approval for transfers" in html_ct and "Submit transfer for approval" in html_ct
    m_tr_asset = re.search(r'<select id="c-asset"[^>]*>.*?<option value="(\d+)"', html_ct, re.S)
    assert m_tr_asset, "Expected selectable asset for transfer approval E2E"
    tr_asset_id = m_tr_asset.group(1)
    assert_redirect(request(am_proc, "/asset/custody", {
        "_csrf": csrf(html_ct),
        "action": "record",
        "action_type": "transfer",
        "asset_id": tr_asset_id,
        "to_custodian_name": "E2E Pending Custodian",
        "handover_date_ec": "10/04/2019",
        "condition_label": "Fair",
        "reason": "AST-03 E2E policy test",
    }), "/asset/custody")
    _, _, html_ct_after = request(am_proc, "/asset/custody")
    assert "submitted to Approvals" in html_ct_after
    _, _, html_item_pre = request(am_proc, f"/asset/items/{tr_asset_id}")
    m_cust_pre = re.search(r"<dt>[^<]*[Cc]ustodian[^<]*</dt>\s*<dd>(.*?)</dd>", html_item_pre, re.S)
    assert m_cust_pre and "E2E Pending Custodian" not in m_cust_pre.group(1), "Asset custodian must not change before transfer approval"
    assert "ap-pill-warn" in html_item_pre and "E2E Pending Custodian" in html_item_pre, "Pending transfer request should appear in linked requests"

    st_ap_am, h_ap_am, html_ap_am = request(am_proc, "/asset/approvals?type=custody&status=pending")
    assert st_ap_am == 200 and "E2E Pending Custodian" in html_ap_am
    assert_strict_csp_html(html_ap_am, "/asset/approvals [custody]", h_ap_am)
    m_req_id = re.search(r'panel=decide(?:&amp;|&)id=(\d+)', html_ap_am)
    assert m_req_id, "Expected pending transfer request decide link"
    tr_req_id = m_req_id.group(1)
    st_apd, h_apd, html_apd = request(am_proc, f"/asset/approvals?panel=decide&id={tr_req_id}")
    assert st_apd == 200 and "Custodian change" in html_apd and "E2E Pending Custodian" in html_apd
    assert_strict_csp_html(html_apd, f"/asset/approvals?panel=decide&id={tr_req_id}", h_apd)
    assert_redirect(request(am_proc, "/asset/approvals", {
        "_csrf": csrf(html_apd),
        "request_id": tr_req_id,
        "decision": "approve",
        "decision_note": "Approved AST-03 transfer in E2E.",
    }), "/asset/approvals?status=all")
    _, _, html_item_post = request(am_proc, f"/asset/items/{tr_asset_id}")
    m_cust_post = re.search(r"<dt>[^<]*[Cc]ustodian[^<]*</dt>\s*<dd>(.*?)</dd>", html_item_post, re.S)
    assert m_cust_post and "E2E Pending Custodian" in m_cust_post.group(1), "Approved transfer must update asset custodian"

    # Unified approvals: inventory_manager can access its queues without seeing Fixed Assets requests; storekeeper stays 403.
    st_inv_ap, h_inv_ap, html_inv_ap = request(inv, "/asset/approvals")
    assert st_inv_ap == 200 and "Stock adjustments" in html_inv_ap and "Submitted stocktakes" in html_inv_ap
    assert "Pending disposals" not in html_inv_ap
    assert_strict_csp_html(html_inv_ap, "/asset/approvals [inv]", h_inv_ap)
    assert request(stk, "/asset/approvals")[0] == 403

    # Amharic locale roundtrip on /asset/settings.
    assert_redirect(request(am_proc, "/locale", {"_csrf": csrf(html_set3), "locale": "am", "next": "/asset/settings"}), "/asset/settings")
    st_sam, h_sam, html_sam = request(am_proc, "/asset/settings")
    assert st_sam == 200 and '<html lang="am">' in html_sam and "የክፍል ቅንብሮች" in html_sam
    assert_strict_csp_html(html_sam, "/asset/settings [am]", h_sam)
    assert_redirect(request(am_proc, "/locale", {"_csrf": csrf(html_sam), "locale": "en", "next": "/asset/settings"}), "/asset/settings")

    # --- PR #26: Editable Numbering Configuration (S-04, v1.11.0) & Custody Handover Certificate (A-08) ---
    st_num_aud, h_num_aud, html_num_aud = request(aud, "/asset/numbering")
    assert st_num_aud == 200 and "read-only access to numbering series" in html_num_aud and 'id="num-config-form"' not in html_num_aud
    assert_strict_csp_html(html_num_aud, "/asset/numbering [aud]", h_num_aud)
    assert request(aud, "/asset/numbering", {"_csrf": csrf(html_num_aud), "series[AST][digits]": "7"})[0] == 403

    st_num, h_num, html_num = request(am_proc, "/asset/numbering")
    assert st_num == 200 and 'id="num-config-form"' in html_num and 'name="series[AST][prefix]"' not in html_num
    assert "Locked (issued)" in html_num and "Change history" in html_num
    assert_strict_csp_html(html_num, "/asset/numbering [am]", h_num)

    m_ast_next = re.search(r'name="series\[AST\]\[next_number\]"[^>]*value="(\d+)"', html_num)
    assert m_ast_next, "Expected editable AST next_number input"
    ast_next = int(m_ast_next.group(1))
    assert ast_next >= 2

    # Tampering with issued prefix & decreasing next_number must fail with 422 and preserve DB.
    st_nbad, _, html_nbad = request(am_proc, "/asset/numbering", {
        "_csrf": csrf(html_num),
        "series[AST][prefix]": "HACK",
        "series[AST][digits]": "6",
        "series[AST][next_number]": str(ast_next - 1),
    })
    assert st_nbad == 422 and "cannot be changed after numbers have been issued" in html_nbad
    assert "cannot be less than the current value" in html_nbad

    # No-op save redirects cleanly with info flash.
    assert_redirect(request(am_proc, "/asset/numbering", {
        "_csrf": csrf(html_num),
        "series[AST][digits]": "6",
        "series[AST][next_number]": str(ast_next),
    }), "/asset/numbering")
    _, _, html_num_noop = request(am_proc, "/asset/numbering")
    assert "No changes were made" in html_num_noop

    # Advance an unissued series (prefix + digits + next_number) if available, otherwise advance AST forward.
    m_unissued = re.search(r'name="series\[([A-Z0-9]+)\]\[prefix\]"', html_num_noop)
    if m_unissued:
        target_key = m_unissued.group(1)
        new_pfx = "Q" + target_key[:6]
        assert_redirect(request(am_proc, "/asset/numbering", {
            "_csrf": csrf(html_num_noop),
            f"series[{target_key}][prefix]": new_pfx.lower(),
            f"series[{target_key}][digits]": "7",
            f"series[{target_key}][next_number]": "15",
        }), "/asset/numbering")
        _, _, html_num_ok = request(am_proc, "/asset/numbering")
        assert "Updated 1 numbering series." in html_num_ok and f"{new_pfx}-0000015" in html_num_ok
    else:
        target_key = "AST"
        assert_redirect(request(am_proc, "/asset/numbering", {
            "_csrf": csrf(html_num_noop),
            "series[AST][digits]": "7",
            "series[AST][next_number]": str(ast_next + 5),
        }), "/asset/numbering")
        _, _, html_num_ok = request(am_proc, "/asset/numbering")
        assert "Updated 1 numbering series." in html_num_ok

    # Audit log records the numbering_series update.
    st_nau, h_nau, html_nau = request(am_proc, "/asset/audit?module=assets&entity_type=numbering_series")
    assert st_nau == 200 and target_key in html_nau and "Numbering series" in html_nau
    assert_datepicker_csp_html(html_nau, h_nau, "/asset/audit [numbering]")

    # Custody Handover Certificate (A-08): A4, 60x40 label, opaque QR SVG, RBAC, 404, and Amharic roundtrip.
    st_cl, _, html_cl = request(am_proc, "/asset/custody")
    assert st_cl == 200
    m_cert = re.search(r'/asset/custody/(\d+)/certificate', html_cl)
    assert m_cert, "Expected certificate link in custody register"
    cert_id = m_cert.group(1)

    st_c4, h_c4, html_c4 = request(am_proc, f"/asset/custody/{cert_id}/certificate")
    assert st_c4 == 200 and "Asset Handover Certificate" in html_c4 and "QIDUS:CUSTODY:" in html_c4
    assert f"/asset/custody/{cert_id}/qr.svg" in html_c4
    assert_strict_csp_html(html_c4, f"/asset/custody/{cert_id}/certificate [a4]", h_c4)

    st_clbl, h_clbl, html_clbl = request(am_proc, f"/asset/custody/{cert_id}/certificate?format=label")
    assert st_clbl == 200 and "QIDUS:CUSTODY:" in html_clbl and "ap-cert-sticker-solo" in html_clbl
    assert_strict_csp_html(html_clbl, f"/asset/custody/{cert_id}/certificate [label]", h_clbl)

    st_cqr, h_cqr, body_cqr = request(am_proc, f"/asset/custody/{cert_id}/qr.svg")
    assert st_cqr == 200 and "image/svg+xml" in (h_cqr.get("Content-Type") or "") and "<svg" in body_cqr
    assert "sandbox" in (h_cqr.get("Content-Security-Policy") or "")

    assert request(inv, f"/asset/custody/{cert_id}/certificate")[0] == 403
    assert request(inv, f"/asset/custody/{cert_id}/qr.svg")[0] == 403
    assert request(am_proc, "/asset/custody/999999/certificate")[0] == 404
    assert request(am_proc, "/asset/custody/999999/qr.svg")[0] == 404

    # Amharic locale roundtrip on numbering & handover certificate.
    assert_redirect(request(am_proc, "/locale", {"_csrf": csrf(html_num_ok), "locale": "am", "next": "/asset/numbering"}), "/asset/numbering")
    st_nam, h_nam, html_nam = request(am_proc, "/asset/numbering")
    assert st_nam == 200 and '<html lang="am">' in html_nam and "የለውጥ ታሪክ" in html_nam
    assert_strict_csp_html(html_nam, "/asset/numbering [am]", h_nam)
    st_cam, h_cam, html_cam = request(am_proc, f"/asset/custody/{cert_id}/certificate")
    assert st_cam == 200 and '<html lang="am">' in html_cam and "የንብረት ርክክብ ሰርተፊኬት" in html_cam
    assert_strict_csp_html(html_cam, "/asset/custody/cert [am]", h_cam)
    assert_redirect(request(am_proc, "/locale", {"_csrf": csrf(html_cam), "locale": "en", "next": "/asset/numbering"}), "/asset/numbering")

    # --- PR #27: Global Search (Amharic-normalized, v1.12.0, AC-16, AC-19) ---
    # Super Admin is strictly blocked from /asset/search.
    assert request(admin, "/asset/search")[0] == 403
    assert request(admin, "/asset/search?q=AST")[0] == 403

    # Topbar search bar routes to /asset/search.
    assert 'action="/asset/search"' in html_num_ok

    # Empty search page lists authorized record types under strict CSP.
    st_se, h_se, html_se = request(am_proc, "/asset/search")
    assert st_se == 200 and "Global search" in html_se and "What you can search" in html_se
    assert_strict_csp_html(html_se, "/asset/search [empty]", h_se)

    # Register an Amharic-named asset and verify homophone-folded search + <mark> highlight.
    st_newa, _, html_newa = request(am_proc, "/asset/register/new")
    assert st_newa == 200
    st_crt, h_crt, _ = request(am_proc, "/asset/register/new", {
        "_csrf": csrf(html_newa), "intent": "submit", "source_type": "manual",
        "acquisition_date_ec": "08/04/2019", "condition_label": "New",
        "category_id": "1", "default_location_id": "1",
        "depreciation_method": "none",
        "lines[0][name]": "የጽሕፈት ጠረጴዛ E2E", "lines[0][qty]": "1",
        "lines[0][unit_cost]": "12500.00", "lines[0][custodian_name]": "አበበ ሠራተኛ",
    })
    assert st_crt == 303 and (h_crt.get("Location") or "").startswith("/asset/items/"), (st_crt, h_crt.get("Location"))

    # Search using Amharic homophone variants (`ፅህፈት ሰራተኛ` matches `ጽሕፈት` + `ሠራተኛ`).
    q_homophone = urllib.parse.urlencode({"q": "ፅህፈት ሰራተኛ"})
    st_sh, h_sh, html_sh = request(am_proc, f"/asset/search?{q_homophone}")
    assert st_sh == 200 and "<mark>ጽሕፈት</mark>" in html_sh and "Amharic normalization active" in html_sh
    assert "ጠረጴዛ E2E" in html_sh
    assert_strict_csp_html(html_sh, "/asset/search [homophone]", h_sh)
    m_acode = re.search(r'class="ap-code ap-srch-code">([A-Z0-9-]{4,32})</span>', html_sh)
    assert m_acode, "Expected generated asset code in search result card"
    am_asset_code = m_acode.group(1)

    # QR payload envelope detection & exact-code lookup.
    q_qr = urllib.parse.urlencode({"q": f"QIDUS:ASSET:{am_asset_code}"})
    st_sq, h_sq, html_sq = request(am_proc, f"/asset/search?{q_qr}")
    assert st_sq == 200 and "QR matched as" in html_sq and "ጠረጴዛ E2E" in html_sq
    assert_strict_csp_html(html_sq, "/asset/search [qr]", h_sq)

    # RBAC isolation: asset_manager finds PO-000001 and the asset; inventory_manager has procurement:orders:view
    # (so it sees PO-000001) but lacks assets:register:view (so the asset stays invisible even with forged type=asset).
    st_ampo, _, html_ampo = request(am_proc, "/asset/search?q=PO-000001")
    assert st_ampo == 200 and "/asset/procurement/orders/1" in html_ampo
    st_ipo, _, html_ipo = request(inv, "/asset/search?q=PO-000001")
    assert st_ipo == 200 and "/asset/procurement/orders/1" in html_ipo
    st_ia, h_ia, html_ia = request(inv, f"/asset/search?{urllib.parse.urlencode({'q': am_asset_code})}")
    assert st_ia == 200 and "No matching records" in html_ia and "/asset/items/" not in html_ia and 'class="ap-srch-card"' not in html_ia
    assert_strict_csp_html(html_ia, "/asset/search [inv asset blocked]", h_ia)
    st_iaf, _, html_iaf = request(inv, f"/asset/search?{urllib.parse.urlencode({'q': 'ፅህፈት', 'type': 'asset'})}")
    assert st_iaf == 200 and "No matching records" in html_iaf and "/asset/items/" not in html_iaf

    # Amharic locale roundtrip on /asset/search, then restore EN.
    assert_redirect(request(am_proc, "/locale", {"_csrf": csrf(html_se), "locale": "am", "next": "/asset/search"}), "/asset/search")
    st_sam2, h_sam2, html_sam2 = request(am_proc, f"/asset/search?{q_homophone}")
    assert st_sam2 == 200 and '<html lang="am">' in html_sam2 and "አጠቃላይ ፍለጋ" in html_sam2 and am_asset_code in html_sam2
    assert_strict_csp_html(html_sam2, "/asset/search [am]", h_sam2)
    assert_redirect(request(am_proc, "/locale", {"_csrf": csrf(html_sam2), "locale": "en", "next": "/asset/search"}), "/asset/search")

    # Self-reset invalidates the Super Administrator's current session too.
    status, _, html = request(admin, "/admin/users")
    token = csrf(html)
    assert_redirect(request(admin, "/admin/users", {
        "_csrf": token, "action": "reset_password", "user_id": "1",
        "password": ADMIN_RESET_PASSWORD, "password_confirmation": ADMIN_RESET_PASSWORD,
    }), "/admin/users")
    status, headers, _ = request(admin, "/admin/users")
    assert status == 303 and headers.get("Location") == "/login", (status, headers.get("Location"))

    status, _, html = request(admin, "/login")
    token = csrf(html)
    status, _, _ = request(admin, "/login", {"_csrf": token, "username": ADMIN_USERNAME, "password": ADMIN_INITIAL_PASSWORD})
    assert status == 401
    status, _, html = request(admin, "/login")
    token = csrf(html)
    assert_redirect(request(admin, "/login", {"_csrf": token, "username": ADMIN_USERNAME, "password": ADMIN_RESET_PASSWORD}), "/admin/overview")
    status, _, html = request(admin, "/admin/users")
    assert status == 200
    token = csrf(html)
    assert_redirect(request(admin, "/logout", {"_csrf": token}), "/login")
    status, headers, _ = request(admin, "/admin/users")
    assert status == 303 and headers.get("Location") == "/login"
    status, headers, _ = request(admin, "/admin/overview")
    assert status == 303 and headers.get("Location") == "/login"
    print("Identity E2E passed: installer, username login, CSRF, default-deny, admin account lifecycle, password reset and session revocation.")


if __name__ == "__main__":
    main()
