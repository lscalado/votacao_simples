"""Verifica o login do admin (usuário 1) pelo formulário /user/login."""
import os
from playwright.sync_api import sync_playwright

BASE = "https://votacaosimples.lndo.site"
USER = os.environ.get("ADMIN_USER", "leonardo")
PWD = os.environ.get("ADMIN_PASS", "calado")
DIR = os.path.dirname(__file__)

with sync_playwright() as p:
    browser = p.chromium.launch()
    ctx = browser.new_context(ignore_https_errors=True, viewport={"width": 1100, "height": 900})
    page = ctx.new_page()

    page.goto(f"{BASE}/user/login", wait_until="networkidle")
    page.fill('input[name="name"]', USER)
    page.fill('input[name="pass"]', PWD)
    page.click('input[value="Log in"], input#edit-submit, button:has-text("Log in")')
    page.wait_for_load_state("networkidle")

    corpo = page.inner_text("body")
    erro = ("not been activated" in corpo or "Unrecognized" in corpo
            or "incorreto" in corpo or "não reconhec" in corpo)
    sucesso = ("/user/" in page.url) and not erro
    print("URL APOS LOGIN:", page.url)
    print("LOGIN OK:", sucesso)
    page.screenshot(path=f"{DIR}/shots/10_login_admin.png", full_page=True)

    ctx.close()
    browser.close()
