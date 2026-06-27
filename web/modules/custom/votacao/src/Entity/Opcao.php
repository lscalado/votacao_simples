<?php

declare(strict_types=1);

namespace Drupal\votacao\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\votacao\Access\ControladorDeAcessoPergunta;

/**
 * Define a entidade de conteúdo Opção (resposta de uma pergunta).
 */
#[ContentEntityType(
  id: 'votacao_opcao',
  label: new TranslatableMarkup('Opção'),
  label_collection: new TranslatableMarkup('Opções'),
  handlers: [
    'access' => ControladorDeAcessoPergunta::class,
  ],
  base_table: 'votacao_opcao',
  admin_permission: 'administrar votacao',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'titulo',
  ],
)]
final class Opcao extends ContentEntityBase implements OpcaoInterface {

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
  public function getTitulo(): string {
    return (string) $this->get('titulo')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getDescricao(): string {
    return (string) $this->get('descricao')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getPeso(): int {
    return (int) $this->get('peso')->value;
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

    $fields['titulo'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Título'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255);

    $fields['descricao'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Descrição'));

    $fields['imagem'] = BaseFieldDefinition::create('image')
      ->setLabel(t('Imagem'))
      ->setSetting('file_extensions', 'png jpg jpeg gif webp')
      ->setSetting('alt_field', TRUE)
      ->setSetting('alt_field_required', FALSE);

    $fields['peso'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Peso'))
      ->setDescription(t('Ordenação da opção na pergunta.'))
      ->setDefaultValue(0);

    $fields['criado'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Criada em'));

    return $fields;
  }

}
