<?php

declare(strict_types=1);

namespace Drupal\votacao\Exception;

/**
 * Lançada quando o eleitor já votou na pergunta.
 */
final class JaVotouException extends VotacaoException {

  public function getStatusHttp(): int {
    return 409;
  }

  public function getCodigoErro(): string {
    return 'ja_votou';
  }

}
