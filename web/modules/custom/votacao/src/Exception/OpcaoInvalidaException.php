<?php

declare(strict_types=1);

namespace Drupal\votacao\Exception;

/**
 * Lançada quando a opção não existe ou não pertence à pergunta.
 */
final class OpcaoInvalidaException extends VotacaoException {

  public function getStatusHttp(): int {
    return 422;
  }

  public function getCodigoErro(): string {
    return 'opcao_invalida';
  }

}
