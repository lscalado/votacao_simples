<?php

declare(strict_types=1);

namespace Drupal\votacao\Entity;

use Drupal\Core\Entity\ContentEntityInterface;

/**
 * Interface da entidade Opção.
 */
interface OpcaoInterface extends ContentEntityInterface {

  /**
   * Retorna o ID da pergunta à qual a opção pertence.
   */
  public function getPerguntaId(): ?int;

  /**
   * Retorna o título da opção.
   */
  public function getTitulo(): string;

  /**
   * Retorna a descrição da opção.
   */
  public function getDescricao(): string;

  /**
   * Retorna o peso (ordenação) da opção.
   */
  public function getPeso(): int;

}
