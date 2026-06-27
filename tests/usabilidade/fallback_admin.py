"""Teste de usabilidade (admin): fallback para refazer o fluxo de votação."""
import os
from playwright.sync_api import sync_playwright

BASE = "https://votacaosimples.lndo.site"
ULI = os.environ["ULI"]
PID = os.environ.get("PID", "3")
DIR = os.path.dirname(__file__)
SHOTS = f"{DIR}/shots"

with sync_playwright() as p:
    browser = p.chromium.launch()
    ctx = browser.new_context(ignore_https_errors=True, viewport={"width": 1100, "height": 900})
    page = ctx.new_page()

    page.goto(ULI, wait_until="networkidle")

    # 1) Vota como admin.
    page.goto(f"{BASE}/votacao/{PID}", wait_until="networkidle")
    assert page.locator('input[name="opcao"]').count() >= 2, "form de voto não apareceu"
    page.locator('input[name="opcao"]').first.check()
    page.click('input[value="Votar"], button:has-text("Votar")')
    page.wait_for_load_state("networkidle")

    corpo = page.inner_text("body")
    tem_botao = page.get_by_role("link", name="Limpar meu voto (teste de administrador)").count() > 0
    print("APOS VOTO -> já votou:", "já votou" in corpo, "| botão de limpar visível:", tem_botao)
    page.screenshot(path=f"{SHOTS}/11_fallback_apos_voto.png", full_page=True)
    assert tem_botao, "botão de fallback não apareceu para admin"

    # 2) Usa o fallback para limpar o voto.
    page.get_by_role("link", name="Limpar meu voto (teste de administrador)").click()
    page.wait_for_load_state("networkidle")
    corpo2 = page.inner_text("body")
    voltou_form = page.locator('input[name="opcao"]').count() >= 2
    print("APOS LIMPAR -> mensagem removido:", "removido" in corpo2, "| form de voto de volta:", voltou_form)
    page.screenshot(path=f"{SHOTS}/12_fallback_apos_limpar.png", full_page=True)
    assert voltou_form, "form de voto não voltou após limpar"

    # 3) Vota de novo para confirmar que o fluxo é repetível.
    page.locator('input[name="opcao"]').nth(1).check()
    page.click('input[value="Votar"], button:has-text("Votar")')
    page.wait_for_load_state("networkidle")
    print("REVOTOU -> voto registrado:", "registrado" in page.inner_text("body"))

    ctx.close()
    browser.close()
