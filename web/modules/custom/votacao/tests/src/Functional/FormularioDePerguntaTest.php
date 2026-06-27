<?php

declare(strict_types=1);

namespace Drupal\Tests\votacao\Functional;

use Drupal\Tests\BrowserTestBase;

/**
 * Testa a criação de pergunta com opções inline via formulário admin.
 *
 * @group votacao
 */
final class FormularioDePerguntaTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['votacao'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Cria uma pergunta com duas opções pela tela de edição.
   */
  public function testCriarPerguntaComOpcoesInline(): void {
    $admin = $this->drupalCreateUser(['administrar votacao']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/votacao/perguntas/adicionar');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Opções de resposta');
    $this->assertSession()->buttonExists('Adicionar opção');

    // Preenche a 1ª opção e adiciona uma 2ª linha (degradação não-JS do AJAX).
    $this->submitForm([
      'titulo[0][value]' => 'Qual framework?',
      'opcoes[0][conteudo][titulo]' => 'Drupal',
    ], 'Adicionar opção');

    // Preenche a 2ª opção e salva.
    $this->submitForm([
      'opcoes[1][conteudo][titulo]' => 'Symfony',
    ], 'Save');

    $this->assertSession()->pageTextContains('foi salva');

    // Verifica persistência da pergunta e das duas opções.
    $perguntas = \Drupal::entityTypeManager()->getStorage('votacao_pergunta')
      ->loadByProperties(['titulo' => 'Qual framework?']);
    $this->assertCount(1, $perguntas);
    $pergunta = reset($perguntas);
    $this->assertCount(2, $pergunta->getOpcoes());
  }

  /**
   * Regressão: upload de imagem na opção usa o validador de extensão do D11.
   *
   * Antes da correção o '#upload_validators' usava a chave legada
   * 'file_validate_extensions', que no Drupal 11 lança PluginNotFoundException
   * (a validação migrou para a constraint 'FileExtension').
   */
  public function testUploadDeImagemNaOpcao(): void {
    $admin = $this->drupalCreateUser(['administrar votacao']);
    $this->drupalLogin($admin);

    $imagem = $this->root . '/core/tests/fixtures/files/image-test.png';

    $this->drupalGet('/admin/votacao/perguntas/adicionar');
    $this->submitForm([
      'titulo[0][value]' => 'Pergunta com imagem',
      'opcoes[0][conteudo][titulo]' => 'Opção com imagem',
      'files[opcoes_0_imagem]' => $imagem,
    ], 'Upload');

    // O upload não pode quebrar (sem 500) e deve disponibilizar a remoção.
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->buttonExists('Remove');
  }

  /**
   * A validação exige ao menos duas opções.
   */
  public function testValidacaoMinimoDuasOpcoes(): void {
    $admin = $this->drupalCreateUser(['administrar votacao']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/votacao/perguntas/adicionar');
    $this->submitForm([
      'titulo[0][value]' => 'Pergunta sem opções suficientes',
      'opcoes[0][conteudo][titulo]' => 'Única',
    ], 'Save');

    $this->assertSession()->pageTextContains('Cadastre ao menos duas opções com título.');
  }

}
