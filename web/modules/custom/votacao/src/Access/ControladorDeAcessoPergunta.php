<?php

declare(strict_types=1);

namespace Drupal\votacao\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Controle de acesso para Perguntas e Opções.
 */
final class ControladorDeAcessoPergunta extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    if ($account->hasPermission('administrar votacao')) {
      return AccessResult::allowed()->cachePerPermissions();
    }

    if ($operation === 'view') {
      return AccessResult::allowedIfHasPermission($account, 'votar em perguntas')
        ->orIf(AccessResult::allowedIfHasPermission($account, 'ver resultados'));
    }

    return AccessResult::forbidden()->cachePerPermissions();
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    return AccessResult::allowedIfHasPermission($account, 'administrar votacao');
  }

}
