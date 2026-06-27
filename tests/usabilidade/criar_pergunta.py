"""Teste de usabilidade (admin): cria pergunta com opções inline + upload de imagem (AJAX real)."""
import os
import sys
from playwright.sync_api import sync_playwright, expect

BASE = "https://votacaosimples.lndo.site"
ULI = os.environ["ULI"]
DIR = os.path.dirname(__file__)
SHOTS = f"{DIR}/shots"
IMG = f"{DIR}/opcao_exemplo.png"

OPCOES = ["Python", "JavaScript", "Rust"]


def add_option_slot(page, slot):
    """Clica em 'Adicionar opção' e espera o novo slot aparecer."""
    page.click('input[value="Adicionar opção"]')
    page.wait_for_selector(f'input[name="opcoes[{slot}][conteudo][titulo]"]', timeout=15000)


with sync_playwright() as p:
    browser = p.chromium.launch()
    ctx = browser.new_context(ignore_https_errors=True, viewport={"width": 1366, "height": 1000})
    page = ctx.new_page()

    page.goto(ULI, wait_until="networkidle")
    assert "leonardo" in page.title(), f"login falhou: {page.title()}"

    page.goto(f"{BASE}/admin/votacao/perguntas/adicionar", wait_until="networkidle")

    # Dados da pergunta.
    page.fill('input[name="titulo[0][value]"]', "Qual sua linguagem de programação favorita?")
    page.fill('textarea[name="descricao[0][value]"]', "Escolha a linguagem que você mais gosta de usar no dia a dia.")

    # Opção 0 (linha em branco já existente) + upload de imagem real.
    page.fill('input[name="opcoes[0][conteudo][titulo]"]', OPCOES[0])
    page.fill('textarea[name="opcoes[0][conteudo][descricao]"]', "Linguagem versátil e legível.")
    page.set_input_files('input[name="files[opcoes_0_imagem]"]', IMG)
    # Auto-upload via JS do Drupal: espera o fid ser preenchido (AJAX).
    page.wait_for_function(
        """() => {
            const el = document.querySelector('input[name="opcoes[0][imagem][fids]"]');
            return el && el.value.trim() !== '';
        }""",
        timeout=20000,
    )
    print("UPLOAD OK, fids:", page.eval_on_selector('input[name="opcoes[0][imagem][fids]"]', "e => e.value"))

    # Adiciona mais duas opções via AJAX e preenche.
    add_option_slot(page, 1)
    page.fill('input[name="opcoes[1][conteudo][titulo]"]', OPCOES[1])
    add_option_slot(page, 2)
    page.fill('input[name="opcoes[2][conteudo][titulo]"]', OPCOES[2])

    page.screenshot(path=f"{SHOTS}/02_form_preenchido.png", full_page=True)

    # Salva.
    page.click('input[value="Salvar"]')
    page.wait_for_url("**/admin/votacao/perguntas", timeout=20000)

    corpo = page.inner_text("body")
    assert "foi salva" in corpo, "mensagem de sucesso não encontrada"
    print("SUCESSO: pergunta salva e redirecionou para a coleção.")
    page.screenshot(path=f"{SHOTS}/03_lista_perguntas.png", full_page=True)

    ctx.close()
    browser.close()
