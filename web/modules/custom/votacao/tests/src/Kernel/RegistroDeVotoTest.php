<?php

declare(strict_types=1);

namespace Drupal\Tests\votacao\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use Drupal\votacao\Exception\JaVotouException;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Testes de integração (kernel) do registro de voto e contagem.
 *
 * @group votacao
 */
#[RunTestsInSeparateProcesses]
final class RegistroDeVotoTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'filter',
    'text',
    'votacao',
  ];

  /**
   * Serviço de votação.
   */
  private $gerenciador;

  /**
   * Pergunta de teste.
   */
  private $pergunta;

  /**
   * Opções de teste.
   */
  private array $opcoes = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('votacao_pergunta');
    $this->installEntitySchema('votacao_opcao');
    $this->installEntitySchema('votacao_voto');
    $this->installSchema('votacao', ['votacao_contagem']);
    $this->installConfig(['votacao']);

    $this->gerenciador = $this->container->get('votacao.gerenciador');

    $armazenamentoPergunta = $this->container->get('entity_type.manager')->getStorage('votacao_pergunta');
    $this->pergunta = $armazenamentoPergunta->create([
      'titulo' => 'Pergunta de teste',
      'exibir_resultados' => TRUE,
      'permitir_anonimo' => FALSE,
      'status' => TRUE,
    ]);
    $this->pergunta->save();

    $armazenamentoOpcao = $this->container->get('entity_type.manager')->getStorage('votacao_opcao');
    foreach (['A', 'B'] as $peso => $titulo) {
      $opcao = $armazenamentoOpcao->create([
        'pergunta_id' => $this->pergunta->id(),
        'titulo' => $titulo,
        'peso' => $peso,
      ]);
      $opcao->save();
      $this->opcoes[$titulo] = $opcao;
    }
  }

  /**
   * Cria um usuário autenticado.
   */
  private function criarUsuario(): User {
    $usuario = User::create(['name' => $this->randomMachineName()]);
    $usuario->save();
    return $usuario;
  }

  /**
   * Voto registra e incrementa a contagem agregada.
   */
  public function testVotoIncrementaContagem(): void {
    $usuario = $this->criarUsuario();
    $this->gerenciador->registrarVoto($this->pergunta, (int) $this->opcoes['A']->id(), $usuario);

    $resultado = $this->gerenciador->obterResultados($this->pergunta);
    $this->assertSame(1, $resultado['total']);

    $votosA = array_values(array_filter($resultado['opcoes'], static fn ($o) => $o['titulo'] === 'A'))[0];
    $this->assertSame(1, $votosA['votos']);
    $this->assertSame(100.0, $votosA['percentual']);
  }

  /**
   * Segundo voto do mesmo eleitor é bloqueado (unicidade).
   */
  public function testVotoDuplicadoBloqueado(): void {
    $usuario = $this->criarUsuario();
    $this->gerenciador->registrarVoto($this->pergunta, (int) $this->opcoes['A']->id(), $usuario);

    $this->expectException(JaVotouException::class);
    $this->gerenciador->registrarVoto($this->pergunta, (int) $this->opcoes['B']->id(), $usuario);
  }

  /**
   * Eleitores distintos somam votos corretamente.
   */
  public function testVotosDeEleitoresDistintos(): void {
    $this->gerenciador->registrarVoto($this->pergunta, (int) $this->opcoes['A']->id(), $this->criarUsuario());
    $this->gerenciador->registrarVoto($this->pergunta, (int) $this->opcoes['B']->id(), $this->criarUsuario());
    $this->gerenciador->registrarVoto($this->pergunta, (int) $this->opcoes['A']->id(), $this->criarUsuario());

    $resultado = $this->gerenciador->obterResultados($this->pergunta);
    $this->assertSame(3, $resultado['total']);
  }

  /**
   * Limpar o voto remove o registro, ajusta a contagem e permite revotar.
   */
  public function testLimparVotoPermiteRevotar(): void {
    $usuario = $this->criarUsuario();
    $this->gerenciador->registrarVoto($this->pergunta, (int) $this->opcoes['A']->id(), $usuario);
    $this->assertSame(1, $this->gerenciador->obterResultados($this->pergunta)['total']);

    $removidos = $this->gerenciador->limparVoto($this->pergunta, $usuario);
    $this->assertSame(1, $removidos);

    $chave = $this->gerenciador->chaveDoEleitor($this->pergunta, $usuario);
    $this->assertFalse($this->gerenciador->jaVotou($this->pergunta, $chave));
    $this->assertSame(0, $this->gerenciador->obterResultados($this->pergunta)['total']);

    // Sem voto registrado, é possível votar de novo sem exceção.
    $this->gerenciador->registrarVoto($this->pergunta, (int) $this->opcoes['B']->id(), $usuario);
    $this->assertSame(1, $this->gerenciador->obterResultados($this->pergunta)['total']);
  }

  /**
   * Limpar voto inexistente não falha e informa zero remoções.
   */
  public function testLimparVotoInexistente(): void {
    $usuario = $this->criarUsuario();
    $this->assertSame(0, $this->gerenciador->limparVoto($this->pergunta, $usuario));
  }

  /**
   * A chave única no banco impede duplicidade mesmo sem checagem prévia.
   */
  public function testChaveUnicaNoBanco(): void {
    $usuario = $this->criarUsuario();
    $armazenamento = $this->container->get('entity_type.manager')->getStorage('votacao_voto');

    $dados = [
      'pergunta_id' => $this->pergunta->id(),
      'opcao_id' => $this->opcoes['A']->id(),
      'uid' => $usuario->id(),
      'chave_eleitor' => 'uid:' . $usuario->id(),
    ];
    $armazenamento->create($dados)->save();

    $this->expectException(\Exception::class);
    $armazenamento->create($dados)->save();
  }

}
