<?php

declare(strict_types=1);

namespace Drupal\votacao\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\votacao\VotoStorageSchema;

/**
 * Define a entidade de conteúdo Voto.
 *
 * A unicidade (um voto por eleitor por pergunta) é garantida no banco pela
 * chave única (pergunta_id, chave_eleitor), definida no storage schema.
 */
#[ContentEntityType(
  id: 'votacao_voto',
  label: new TranslatableMarkup('Voto'),
  handlers: [
    'storage_schema' => VotoStorageSchema::class,
  ],
  base_table: 'votacao_voto',
  admin_permission: 'administrar votacao',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
)]
final class Voto extends ContentEntityBase implements VotoInterface {

  /**
   * {@inheritdoc}
   */
  public function getPerguntaId(): ?int {
    $valor = $this->get('pergunta_id')->target_id;
    return $valor !== NULL ? (int) $valor : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getOpcaoId(): ?int {
    $valor = $this->get('opcao_id')->target_id;
    return $valor !== NULL ? (int) $valor : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getChaveEleitor(): string {
    return (string) $this->get('chave_eleitor')->value;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['pergunta_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Pergunta'))
      ->setSetting('target_type', 'votacao_pergunta')
      ->setRequired(TRUE);

    $fields['opcao_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Opção'))
      ->setSetting('target_type', 'votacao_opcao')
      ->setRequired(TRUE);

    $fields['uid'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Usuário'))
      ->setSetting('target_type', 'user')
      ->setDefaultValue(0);

    $fields['chave_eleitor'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Chave do eleitor'))
      ->setDescription(t('Identificador único do eleitor: uid:<n> ou anon:<token>.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 100);

    $fields['ip'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Endereço IP'))
      ->setDescription(t('Metadado de auditoria.'))
      ->setSetting('max_length', 45);

    $fields['sessao'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Hash da sessão'))
      ->setDescription(t('Metadado de auditoria (hash, nunca o ID em texto puro).'))
      ->setSetting('max_length', 64);

    $fields['criado'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Registrado em'));

    return $fields;
  }

}
