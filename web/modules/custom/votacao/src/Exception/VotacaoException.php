<?php

declare(strict_types=1);

namespace Drupal\votacao\Exception;

/**
 * Exceção base para erros de regra de negócio da votação.
 *
 * O código HTTP sugerido é exposto via getStatusHttp() e usado pela API.
 */
abstract class VotacaoException extends \RuntimeException {

  /**
   * Retorna o código HTTP correspondente a esta condição.
   */
  abstract public function getStatusHttp(): int;

  /**
   * Retorna um código curto e estável para o cliente da API.
   */
  abstract public function getCodigoErro(): string;

}
