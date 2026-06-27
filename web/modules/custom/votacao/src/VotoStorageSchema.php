<?php

declare(strict_types=1);

namespace Drupal\votacao;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorageSchema;

/**
 * Storage schema do Voto: adiciona a chave única e índices de auditoria.
 */
final class VotoStorageSchema extends SqlContentEntityStorageSchema {

  /**
   * {@inheritdoc}
   */
  protected function getEntitySchema(ContentEntityTypeInterface $entity_type, $reset = FALSE): array {
    $schema = parent::getEntitySchema($entity_type, $reset);
    $tabela = $this->storage->getBaseTable();

    // Um voto por eleitor por pergunta (garantia atômica no banco).
    $schema[$tabela]['unique keys']['votacao_voto__eleitor'] = [
      'pergunta_id',
      'chave_eleitor',
    ];

    // Índice para relatórios de anomalia por IP.
    $schema[$tabela]['indexes']['votacao_voto__ip'] = ['ip'];

    return $schema;
  }

}
