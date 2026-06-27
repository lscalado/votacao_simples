<?php

declare(strict_types=1);

namespace Drupal\Tests\votacao\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\votacao\Entity\Opcao;
use Drupal\votacao\Entity\Pergunta;

/**
 * Testa a página de detalhe do relatório de votação.
 *
 * @group votacao
 */
final class ControladorDeRelatoriosTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['votacao'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Regressão: o detalhe do relatório renderiza sem erro de SQL.
   *
   * A distribuição temporal usava uma expressão FLOOR no GROUP BY que o
   * Drupal mangleava ao citar identificadores, gerando erro de coluna
   * inexistente (HTTP 500). Agora a agregação por dia é feita em PHP.
   */
  public function testDetalheDoRelatorioRenderiza(): void {
    $pergunta = Pergunta::create([
      'titulo' => 'Pergunta para relatório',
      'status' => 1,
      'exibir_resultados' => 1,
    ]);
    $pergunta->save();

    $opcaoA = Opcao::create(['pergunta_id' => $pergunta->id(), 'titulo' => 'A']);
    $opcaoA->save();
    $opcaoB = Opcao::create(['pergunta_id' => $pergunta->id(), 'titulo' => 'B']);
    $opcaoB->save();

    $eleitor = $this->drupalCreateUser(['votar em perguntas']);
    \Drupal::service('votacao.gerenciador')
      ->registrarVoto($pergunta, (int) $opcaoA->id(), $eleitor);

    $admin = $this->drupalCreateUser(['administrar votacao', 'ver resultados']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/votacao/relatorios/' . $pergunta->id());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Resultados por opção');
    $this->assertSession()->pageTextContains('Distribuição por dia');
    $this->assertSession()->pageTextContains('Total de votos: 1');
  }

}
