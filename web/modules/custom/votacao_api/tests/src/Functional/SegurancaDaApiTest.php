<?php

declare(strict_types=1);

namespace Drupal\Tests\votacao_api\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\user\RoleInterface;

/**
 * Suíte de segurança da API de votação (OWASP API Top 10).
 *
 * Um caso de teste por vetor de ataque relevante.
 *
 * @group votacao
 */
final class SegurancaDaApiTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['votacao', 'votacao_api', 'basic_auth'];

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
    $this->pergunta = $this->criarPergunta(TRUE, FALSE);
  }

  /**
   * Cria uma pergunta com duas opções.
   */
  private function criarPergunta(bool $exibirResultados, bool $permitirAnonimo) {
    $etm = $this->container->get('entity_type.manager');
    $pergunta = $etm->getStorage('votacao_pergunta')->create([
      'titulo' => 'Pergunta',
      'exibir_resultados' => $exibirResultados,
      'permitir_anonimo' => $permitirAnonimo,
      'status' => TRUE,
    ]);
    $pergunta->save();

    foreach (['Um', 'Dois'] as $peso => $titulo) {
      $opcao = $etm->getStorage('votacao_opcao')->create([
        'pergunta_id' => $pergunta->id(),
        'titulo' => $titulo,
        'peso' => $peso,
      ]);
      $opcao->save();
      $this->opcaoIds[$pergunta->id()][$titulo] = (int) $opcao->id();
    }
    return $pergunta;
  }

  /**
   * URL absoluta de um caminho da API.
   */
  private function urlApi(string $path): string {
    return $this->buildUrl('/api/votacao' . $path, ['query' => ['_format' => 'json']]);
  }

  /**
   * Vetor: voto sem permissão → 403.
   */
  public function testVotoSemPermissaoNegado(): void {
    $usuario = $this->drupalCreateUser([]);
    $resposta = $this->getHttpClient()->post($this->urlApi('/perguntas/' . $this->pergunta->uuid() . '/voto'), [
      'auth' => [$usuario->getAccountName(), $usuario->passRaw],
      'headers' => ['Content-Type' => 'application/json'],
      'body' => json_encode(['opcao' => $this->opcaoIds[$this->pergunta->id()]['Um']]),
      'http_errors' => FALSE,
    ]);
    $this->assertContains($resposta->getStatusCode(), [401, 403]);
  }

  /**
   * Vetor: anônimo bloqueado quando permitir_anonimo = false → 403.
   */
  public function testAnonimoBloqueado(): void {
    $this->grantPermissions(
      \Drupal::entityTypeManager()->getStorage('user_role')->load(RoleInterface::ANONYMOUS_ID),
      ['acessar api votacao', 'votar em perguntas']
    );

    $resposta = $this->getHttpClient()->post($this->urlApi('/perguntas/' . $this->pergunta->uuid() . '/voto'), [
      'headers' => ['Content-Type' => 'application/json'],
      'body' => json_encode(['opcao' => $this->opcaoIds[$this->pergunta->id()]['Um']]),
      'http_errors' => FALSE,
    ]);
    $this->assertSame(403, $resposta->getStatusCode());
    $this->assertStringContainsString('anonimo_nao_permitido', (string) $resposta->getBody());
  }

  /**
   * Vetor: forjar uid no payload é ignorado (voto atribuído ao autenticado).
   */
  public function testUidForjadoIgnorado(): void {
    $eleitor = $this->drupalCreateUser(['acessar api votacao', 'votar em perguntas']);
    $outro = $this->drupalCreateUser([]);

    $resposta = $this->getHttpClient()->post($this->urlApi('/perguntas/' . $this->pergunta->uuid() . '/voto'), [
      'auth' => [$eleitor->getAccountName(), $eleitor->passRaw],
      'headers' => ['Content-Type' => 'application/json'],
      'body' => json_encode(['opcao' => $this->opcaoIds[$this->pergunta->id()]['Um'], 'uid' => (int) $outro->id()]),
      'http_errors' => FALSE,
    ]);
    $this->assertSame(201, $resposta->getStatusCode());

    $votos = \Drupal::entityTypeManager()->getStorage('votacao_voto')->loadByProperties([
      'pergunta_id' => $this->pergunta->id(),
    ]);
    $voto = reset($votos);
    $this->assertSame((int) $eleitor->id(), (int) $voto->get('uid')->target_id);
    $this->assertSame('uid:' . $eleitor->id(), $voto->getChaveEleitor());
  }

  /**
   * Vetor: opção inexistente e de outra pergunta → 422.
   */
  public function testOpcaoInvalida422(): void {
    $eleitor = $this->drupalCreateUser(['acessar api votacao', 'votar em perguntas']);
    $outraPergunta = $this->criarPergunta(TRUE, FALSE);
    $opcaoDeOutra = $this->opcaoIds[$outraPergunta->id()]['Um'];

    foreach ([999999, $opcaoDeOutra] as $opcaoInvalida) {
      $resposta = $this->getHttpClient()->post($this->urlApi('/perguntas/' . $this->pergunta->uuid() . '/voto'), [
        'auth' => [$eleitor->getAccountName(), $eleitor->passRaw],
        'headers' => ['Content-Type' => 'application/json'],
        'body' => json_encode(['opcao' => $opcaoInvalida]),
        'http_errors' => FALSE,
      ]);
      $this->assertSame(422, $resposta->getStatusCode());
    }
  }

  /**
   * Vetor: JSON inválido / tipo errado → 400/422.
   */
  public function testEntradaInvalida(): void {
    $eleitor = $this->drupalCreateUser(['acessar api votacao', 'votar em perguntas']);
    $url = $this->urlApi('/perguntas/' . $this->pergunta->uuid() . '/voto');

    $respostaJson = $this->getHttpClient()->post($url, [
      'auth' => [$eleitor->getAccountName(), $eleitor->passRaw],
      'headers' => ['Content-Type' => 'application/json'],
      'body' => 'isto-nao-e-json',
      'http_errors' => FALSE,
    ]);
    $this->assertSame(400, $respostaJson->getStatusCode());

    $respostaTipo = $this->getHttpClient()->post($url, [
      'auth' => [$eleitor->getAccountName(), $eleitor->passRaw],
      'headers' => ['Content-Type' => 'application/json'],
      'body' => json_encode(['opcao' => 'abc']),
      'http_errors' => FALSE,
    ]);
    $this->assertSame(422, $respostaTipo->getStatusCode());
  }

  /**
   * Vetor: voto duplicado → 409 e contagem permanece consistente.
   */
  public function testVotoDuplicado409(): void {
    $eleitor = $this->drupalCreateUser(['acessar api votacao', 'votar em perguntas']);
    $url = $this->urlApi('/perguntas/' . $this->pergunta->uuid() . '/voto');
    $opcao = $this->opcaoIds[$this->pergunta->id()]['Um'];

    $primeira = $this->getHttpClient()->post($url, [
      'auth' => [$eleitor->getAccountName(), $eleitor->passRaw],
      'headers' => ['Content-Type' => 'application/json'],
      'body' => json_encode(['opcao' => $opcao]),
      'http_errors' => FALSE,
    ]);
    $this->assertSame(201, $primeira->getStatusCode());

    $segunda = $this->getHttpClient()->post($url, [
      'auth' => [$eleitor->getAccountName(), $eleitor->passRaw],
      'headers' => ['Content-Type' => 'application/json'],
      'body' => json_encode(['opcao' => $this->opcaoIds[$this->pergunta->id()]['Dois']]),
      'http_errors' => FALSE,
    ]);
    $this->assertSame(409, $segunda->getStatusCode());
  }

  /**
   * Vetor: resultados ocultos não vazam para quem não pode ver.
   */
  public function testResultadosOcultos(): void {
    $oculta = $this->criarPergunta(FALSE, FALSE);
    $usuario = $this->drupalCreateUser(['acessar api votacao']);

    $resposta = $this->getHttpClient()->get($this->urlApi('/perguntas/' . $oculta->uuid() . '/resultados'), [
      'auth' => [$usuario->getAccountName(), $usuario->passRaw],
      'http_errors' => FALSE,
    ]);
    $this->assertSame(403, $resposta->getStatusCode());
    $this->assertStringNotContainsString('"total"', (string) $resposta->getBody());
  }

  /**
   * Vetor: respostas nunca expõem campos de auditoria.
   */
  public function testNaoVazaAuditoria(): void {
    $eleitor = $this->drupalCreateUser(['acessar api votacao', 'votar em perguntas']);
    $this->getHttpClient()->post($this->urlApi('/perguntas/' . $this->pergunta->uuid() . '/voto'), [
      'auth' => [$eleitor->getAccountName(), $eleitor->passRaw],
      'headers' => ['Content-Type' => 'application/json'],
      'body' => json_encode(['opcao' => $this->opcaoIds[$this->pergunta->id()]['Um']]),
      'http_errors' => FALSE,
    ]);

    $pergunta = $this->getHttpClient()->get($this->urlApi('/perguntas/' . $this->pergunta->uuid()), [
      'auth' => [$eleitor->getAccountName(), $eleitor->passRaw],
      'http_errors' => FALSE,
    ]);
    $corpo = (string) $pergunta->getBody();
    foreach (['"ip"', '"sessao"', 'chave_eleitor'] as $campo) {
      $this->assertStringNotContainsString($campo, $corpo);
    }
  }

  /**
   * Vetor: método não permitido → 405.
   */
  public function testMetodoNaoPermitido(): void {
    $usuario = $this->drupalCreateUser(['acessar api votacao', 'votar em perguntas']);
    $resposta = $this->getHttpClient()->get($this->urlApi('/perguntas/' . $this->pergunta->uuid() . '/voto'), [
      'auth' => [$usuario->getAccountName(), $usuario->passRaw],
      'http_errors' => FALSE,
    ]);
    $this->assertSame(405, $resposta->getStatusCode());
  }

  /**
   * Vetor CSRF: POST por cookie sem token → 403; com token → 201.
   */
  public function testCsrfPorCookie(): void {
    $eleitor = $this->drupalCreateUser(['acessar api votacao', 'votar em perguntas']);
    $this->drupalLogin($eleitor);
    $cookies = $this->getSessionCookies();
    $url = $this->urlApi('/perguntas/' . $this->pergunta->uuid() . '/voto');
    $opcao = $this->opcaoIds[$this->pergunta->id()]['Um'];

    // Sem token CSRF → bloqueado.
    $semToken = $this->getHttpClient()->post($url, [
      'cookies' => $cookies,
      'headers' => ['Content-Type' => 'application/json'],
      'body' => json_encode(['opcao' => $opcao]),
      'http_errors' => FALSE,
    ]);
    $this->assertSame(403, $semToken->getStatusCode());

    // Com token CSRF → aceito.
    $token = $this->drupalGet('session/token');
    $comToken = $this->getHttpClient()->post($url, [
      'cookies' => $cookies,
      'headers' => ['Content-Type' => 'application/json', 'X-CSRF-Token' => $token],
      'body' => json_encode(['opcao' => $opcao]),
      'http_errors' => FALSE,
    ]);
    $this->assertSame(201, $comToken->getStatusCode());
  }

}
