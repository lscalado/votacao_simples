<?php

declare(strict_types=1);

namespace Drupal\votacao\Exception;

/**
 * Lançada quando a votação está desabilitada (global ou pela pergunta).
 */
final class VotacaoDesabilitadaException extends VotacaoException {

  public function getStatusHttp(): int {
    return 403;
  }

  public function getCodigoErro(): string {
    return 'votacao_desabilitada';
  }

}
