<?php

declare(strict_types=1);

namespace Drupal\votacao\Exception;

/**
 * Lançada quando um anônimo tenta votar em pergunta sem voto anônimo.
 */
final class AnonimoNaoPermitidoException extends VotacaoException {

  public function getStatusHttp(): int {
    return 403;
  }

  public function getCodigoErro(): string {
    return 'anonimo_nao_permitido';
  }

}
