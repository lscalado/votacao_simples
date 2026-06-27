<?php

declare(strict_types=1);

namespace Drupal\votacao\Entity;

use Drupal\Core\Entity\ContentEntityInterface;

/**
 * Interface da entidade Pergunta.
 */
interface PerguntaInterface extends ContentEntityInterface {

  /**
   * Retorna o título da pergunta.
   */
  public function getTitulo(): string;

  /**
   * Retorna a descrição da pergunta.
   */
  public function getDescricao(): string;

  /**
   * Indica se os resultados devem ser exibidos ao público após o voto.
   */
  public function exibirResultados(): bool;

  /**
   * Indica se o voto anônimo é permitido nesta pergunta.
   */
  public function permitirAnonimo(): bool;

  /**
   * Indica se a pergunta está habilitada para votação.
   */
  public function estaHabilitada(): bool;

  /**
   * Retorna as opções desta pergunta, ordenadas por peso.
   *
   * @return \Drupal\votacao\Entity\OpcaoInterface[]
   *   Lista de opções.
   */
  public function getOpcoes(): array;

}
