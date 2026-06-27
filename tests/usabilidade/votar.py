"""Teste de usabilidade (eleitor): vota no CMS, vê resultado e tem o 2º voto bloqueado."""
import os
from playwright.sync_api import sync_playwright

BASE = "https://votacaosimples.lndo.site"
ULI = os.environ["ULI_ELEITOR"]
PID = os.environ.get("PID", "2")
DIR = os.path.dirname(__file__)
SHOTS = f"{DIR}/shots"

with sync_playwright() as p:
    browser = p.chromium.launch()
    ctx = browser.new_context(ignore_https_errors=True, viewport={"width": 1100, "height": 900})
    page = ctx.new_page()

    page.goto(ULI, wait_until="networkidle")
    print("LOGADO COMO:", page.title())

    # Página de votação.
    page.goto(f"{BASE}/votacao/{PID}", wait_until="networkidle")
    page.screenshot(path=f"{SHOTS}/04_votacao_form.png", full_page=True)
    n_radios = page.locator('input[name="opcao"]').count()
    print("OPCOES NA TELA:", n_radios)
    assert n_radios >= 2, "form de voto não apareceu"

    # Vota na primeira opção.
    page.locator('input[name="opcao"]').first.check()
    page.click('input[value="Votar"], button:has-text("Votar")')
    page.wait_for_load_state("networkidle")
    corpo = page.inner_text("body")
    print("APOS VOTO contem 'registrado':", "registrado" in corpo)
    page.screenshot(path=f"{SHOTS}/05_apos_voto.png", full_page=True)

    # Segunda visita: deve bloquear novo voto.
    page.goto(f"{BASE}/votacao/{PID}", wait_until="networkidle")
    corpo2 = page.inner_text("body")
    tem_form = page.locator('input[name="opcao"]').count() > 0
    print("SEGUNDA VISITA tem form de voto:", tem_form)
    print("SEGUNDA VISITA contem 'já votou'/'votou':", ("já votou" in corpo2) or ("votou" in corpo2))
    page.screenshot(path=f"{SHOTS}/06_segunda_visita.png", full_page=True)

    ctx.close()
    browser.close()
