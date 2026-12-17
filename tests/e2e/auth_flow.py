#!/usr/bin/env python3
"""Browser-level smoke flow for the Qidus identity slice (synthetic test data only)."""
from __future__ import annotations

import http.cookiejar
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
    def assert_strict_csp_html(page: str, label: str) -> None:
        assert re.search(r'<script\b|\sstyle\s*=|\son[a-z]+\s*=', page, re.I) is None, f"CSP violation on {label}"
        assert "/admin/overview" not in page and "/finance" not in page, f"Isolation leak on {label}"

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
    status, _, html_new = request(asset, "/asset/register/new")
    assert status == 200 and "Register New Asset" in html_new
    assert_strict_csp_html(html_new, "/asset/register/new")
    # Invalid Ethiopian date must return 422 without advancing sequence.
    status, _, html_bad = request(asset, "/asset/register/new", {
        "_csrf": csrf(html_new), "intent": "submit", "source_type": "manual",
        "acquisition_date_ec": "06/13/2018", "category_id": "1",
        "lines[0][name]": "Bad Date", "lines[0][qty]": "1", "lines[0][unit_cost]": "1000",
    })
    assert status == 422 and "Invalid day 6" in html_bad, status

    assert_redirect(request(asset, "/asset/register/new", {
        "_csrf": csrf(html_new), "intent": "submit", "source_type": "manual",
        "source_reference": "OPEN-01", "supplier_name": "Addis Tech",
        "acquisition_date_ec": "08/04/2019", "condition_label": "New",
        "category_id": "1", "default_location_id": "1",
        "depreciation_method": "straight_line", "useful_life_months": "60",
        "residual_value": "2000", "opening_accumulated_depreciation": "0",
        "lines[0][name]": "ProBook 450", "lines[0][qty]": "2",
        "lines[0][unit_cost]": "45000.50", "lines[0][custodian_name]": "Hana B.",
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
    status, _, html_det = request(asset, "/asset/items/1")
    assert status == 200 and "AST-000001" in html_det and "ProBook 450 (#1)" in html_det and "In service" in html_det
    assert_strict_csp_html(html_det, "/asset/items/1")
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

    # 5. Super Administrator & default-deny staff are blocked from every new Asset endpoint.
    for protected in ("/asset/register", "/asset/register/export.csv", "/asset/register/new", "/asset/items/1", "/asset/items/1/qr.svg", "/asset/items/1/label", "/asset/locations", "/asset/categories", "/asset/numbering"):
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
