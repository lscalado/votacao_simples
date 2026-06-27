<?php

declare(strict_types=1);

namespace Drupal\Tests\votacao\Unit;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\votacao\Entity\PerguntaInterface;
use Drupal\votacao\Exception\AnonimoNaoPermitidoException;
use Drupal\votacao\Exception\VotacaoDesabilitadaException;
use Drupal\votacao\GerenciadorDeVotacao;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Testes unitários das regras de gate do GerenciadorDeVotacao.
 *
 * @group votacao
 * @coversDefaultClass \Drupal\votacao\GerenciadorDeVotacao
 */
final class GerenciadorDeVotacaoTest extends UnitTestCase {

  /**
   * Cria o serviço com a configuração de habilitação informada.
   */
  private function criarGerenciador(bool $habilitada): GerenciadorDeVotacao {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['votacao_habilitada', $habilitada],
      ['limite_votos_por_ip', 60],
      ['janela_limite_segundos', 60],
    ]);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturn($config);

    return new GerenciadorDeVotacao(
      $this->createMock(EntityTypeManagerInterface::class),
      $this->createMock(Connection::class),
      $configFactory,
      $this->createMock(FloodInterface::class),
      $this->createMock(RequestStack::class),
      $this->createMock(CacheTagsInvalidatorInterface::class),
      $this->createMock(LoggerInterface::class),
      $this->createMock(CacheBackendInterface::class),
    );
  }

  /**
   * @covers ::votacaoHabilitada
   */
  public function testVotacaoHabilitadaRefleteConfiguracao(): void {
    $this->assertTrue($this->criarGerenciador(TRUE)->votacaoHabilitada());
    $this->assertFalse($this->criarGerenciador(FALSE)->votacaoHabilitada());
  }

  /**
   * @covers ::registrarVoto
   */
  public function testVotoBloqueadoQuandoVotacaoDesabilitada(): void {
    $gerenciador = $this->criarGerenciador(FALSE);

    $pergunta = $this->createMock(PerguntaInterface::class);
    $pergunta->method('estaHabilitada')->willReturn(TRUE);
    $pergunta->method('id')->willReturn(1);

    $usuario = $this->createMock(AccountInterface::class);

    $this->expectException(VotacaoDesabilitadaException::class);
    $gerenciador->registrarVoto($pergunta, 1, $usuario);
  }

  /**
   * @covers ::registrarVoto
   */
  public function testVotoAnonimoBloqueadoQuandoNaoPermitido(): void {
    $gerenciador = $this->criarGerenciador(TRUE);

    $pergunta = $this->createMock(PerguntaInterface::class);
    $pergunta->method('estaHabilitada')->willReturn(TRUE);
    $pergunta->method('permitirAnonimo')->willReturn(FALSE);
    $pergunta->method('id')->willReturn(1);

    $usuario = $this->createMock(AccountInterface::class);
    $usuario->method('isAnonymous')->willReturn(TRUE);

    $this->expectException(AnonimoNaoPermitidoException::class);
    $gerenciador->registrarVoto($pergunta, 1, $usuario);
  }

}
