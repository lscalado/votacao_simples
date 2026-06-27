<?php

declare(strict_types=1);

namespace Drupal\votacao\Exception;

/**
 * Lançada quando o limite de tentativas por IP (rate limit) é excedido.
 */
final class LimiteExcedidoException extends VotacaoException {

  public function getStatusHttp(): int {
    return 429;
  }

  public function getCodigoErro(): string {
    return 'limite_excedido';
  }

}
