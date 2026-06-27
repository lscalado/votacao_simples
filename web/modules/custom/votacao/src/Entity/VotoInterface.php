<?php

declare(strict_types=1);

namespace Drupal\votacao\Entity;

use Drupal\Core\Entity\ContentEntityInterface;

/**
 * Interface da entidade Voto.
 */
interface VotoInterface extends ContentEntityInterface {

  /**
   * Retorna o ID da pergunta votada.
   */
  public function getPerguntaId(): ?int;

  /**
   * Retorna o ID da opção escolhida.
   */
  public function getOpcaoId(): ?int;

  /**
   * Retorna a chave única do eleitor (uid:<n> ou anon:<token>).
   */
  public function getChaveEleitor(): string;

}
