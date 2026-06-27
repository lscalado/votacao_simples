<?php

declare(strict_types=1);

namespace Drupal\Tests\votacao\Functional;

use Drupal\Tests\BrowserTestBase;

/**
 * Testes funcionais do fluxo de voto no CMS.
 *
 * @group votacao
 */
final class VotacaoCmsTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['votacao'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Pergunta de teste.
   */
  private $pergunta;

  /**
   * IDs das opções.
   */
  private array $opcaoIds = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $armazenamentoPergunta = $this->container->get('entity_type.manager')->getStorage('votacao_pergunta');
    $this->pergunta = $armazenamentoPergunta->create([
      'titulo' => 'Qual a melhor linguagem?',
      'exibir_resultados' => TRUE,
      'permitir_anonimo' => FALSE,
      'status' => TRUE,
    ]);
    $this->pergunta->save();

    $armazenamentoOpcao = $this->container->get('entity_type.manager')->getStorage('votacao_opcao');
    foreach (['PHP', 'Python'] as $peso => $titulo) {
      $opcao = $armazenamentoOpcao->create([
        'pergunta_id' => $this->pergunta->id(),
        'titulo' => $titulo,
        'peso' => $peso,
      ]);
      $opcao->save();
      $this->opcaoIds[$titulo] = (int) $opcao->id();
    }
  }

  /**
   * Usuário vota uma vez; segundo voto é bloqueado; resultados aparecem.
   */
  public function testFluxoDeVotoUnico(): void {
    $eleitor = $this->drupalCreateUser(['votar em perguntas', 'ver resultados']);
    $this->drupalLogin($eleitor);

    $url = '/votacao/' . $this->pergunta->id();
    $this->drupalGet($url);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Qual a melhor linguagem?');

    $this->submitForm(['opcao' => $this->opcaoIds['PHP']], 'Votar');
    $this->assertSession()->pageTextContains('Seu voto foi registrado');

    // Após votar, o formulário some e os resultados aparecem.
    $this->drupalGet($url);
    $this->assertSession()->pageTextContains('Você já votou nesta pergunta.');
    $this->assertSession()->pageTextContains('Resultados');
  }

  /**
   * Desabilitar a votação globalmente bloqueia o voto no CMS.
   */
  public function testDisableGlobalBloqueiaVoto(): void {
    $this->config('votacao.configuracoes')->set('votacao_habilitada', FALSE)->save();

    $eleitor = $this->drupalCreateUser(['votar em perguntas']);
    $this->drupalLogin($eleitor);

    $this->drupalGet('/votacao/' . $this->pergunta->id());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('A votação está indisponível no momento.');
  }

  /**
   * Fallback de admin: limpa o próprio voto e refaz o fluxo de votação.
   */
  public function testFallbackAdminRefazFluxo(): void {
    $admin = $this->drupalCreateUser([
      'administrar votacao',
      'votar em perguntas',
      'ver resultados',
    ]);
    $this->drupalLogin($admin);

    $url = '/votacao/' . $this->pergunta->id();
    $this->drupalGet($url);
    $this->submitForm(['opcao' => $this->opcaoIds['PHP']], 'Votar');
    $this->assertSession()->pageTextContains('Seu voto foi registrado');

    // O botão de fallback aparece para o admin que já votou.
    $this->drupalGet($url);
    $this->assertSession()->pageTextContains('Você já votou nesta pergunta.');
    $this->assertSession()->linkExists('Limpar meu voto (teste de administrador)');

    // Usa o fallback (link protegido por token CSRF) e revota.
    $this->clickLink('Limpar meu voto (teste de administrador)');
    $this->assertSession()->pageTextContains('Seu voto de teste foi removido');
    $this->assertSession()->buttonExists('Votar');

    $this->submitForm(['opcao' => $this->opcaoIds['Python']], 'Votar');
    $this->assertSession()->pageTextContains('Seu voto foi registrado');
  }

  /**
   * Sem permissão administrativa, o fallback de limpar voto é negado.
   */
  public function testFallbackNegadoSemPermissaoAdmin(): void {
    $eleitor = $this->drupalCreateUser(['votar em perguntas']);
    $this->drupalLogin($eleitor);

    $this->drupalGet('/votacao/' . $this->pergunta->id() . '/limpar-meu-voto');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Sem a permissão de voto, o acesso à página é negado.
   */
  public function testSemPermissaoAcessoNegado(): void {
    $usuario = $this->drupalCreateUser([]);
    $this->drupalLogin($usuario);

    $this->drupalGet('/votacao/' . $this->pergunta->id());
    $this->assertSession()->statusCodeEquals(403);
  }

}
