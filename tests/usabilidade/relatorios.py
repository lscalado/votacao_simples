"""Teste de usabilidade (admin): relatórios (visão geral + detalhe), CSV e configurações."""
import os
from playwright.sync_api import sync_playwright

BASE = "https://votacaosimples.lndo.site"
ULI = os.environ["ULI"]
PID = os.environ.get("PID", "2")
DIR = os.path.dirname(__file__)
SHOTS = f"{DIR}/shots"

erros_5xx = []

with sync_playwright() as p:
    browser = p.chromium.launch()
    ctx = browser.new_context(ignore_https_errors=True, viewport={"width": 1366, "height": 1000})
    page = ctx.new_page()
    page.on("response", lambda r: erros_5xx.append((r.status, r.url)) if r.status >= 500 else None)

    page.goto(ULI, wait_until="networkidle")

    page.goto(f"{BASE}/admin/votacao/relatorios", wait_until="networkidle")
    print("OVERVIEW URL:", page.url, "| status visível:", "Relatórios" in page.inner_text("body") or "Relat" in page.inner_text("body"))
    page.screenshot(path=f"{SHOTS}/07_relatorios_visao_geral.png", full_page=True)

    page.goto(f"{BASE}/admin/votacao/relatorios/{PID}", wait_until="networkidle")
    corpo = page.inner_text("body")
    print("DETALHE tem 'Resultados':", "Resultado" in corpo, "| tem 'temporal'/'dia':", ("Distribu" in corpo or "dia" in corpo))
    page.screenshot(path=f"{SHOTS}/08_relatorio_detalhe.png", full_page=True)

    # Exportação CSV (verifica status 200 e content-type).
    resp = ctx.request.get(f"{BASE}/admin/votacao/relatorios/{PID}/csv")
    print("CSV status:", resp.status, "| content-type:", resp.headers.get("content-type"))

    page.goto(f"{BASE}/admin/votacao/configuracoes", wait_until="networkidle")
    page.screenshot(path=f"{SHOTS}/09_configuracoes.png", full_page=True)

    ctx.close()
    browser.close()

print("ERROS 5xx:", erros_5xx)
