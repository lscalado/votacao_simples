<?php

declare(strict_types=1);

namespace Drupal\votacao\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\votacao\Access\ControladorDeAcessoPergunta;
use Drupal\votacao\Form\FormularioDePergunta;
use Drupal\votacao\ListaDePerguntas;

/**
 * Define a entidade de conteúdo Pergunta.
 */
#[ContentEntityType(
  id: 'votacao_pergunta',
  label: new TranslatableMarkup('Pergunta'),
  label_collection: new TranslatableMarkup('Perguntas'),
  label_singular: new TranslatableMarkup('pergunta'),
  label_plural: new TranslatableMarkup('perguntas'),
  handlers: [
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => ListaDePerguntas::class,
    'access' => ControladorDeAcessoPergunta::class,
    'form' => [
      'default' => FormularioDePergunta::class,
      'add' => FormularioDePergunta::class,
      'edit' => FormularioDePergunta::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  base_table: 'votacao_pergunta',
  admin_permission: 'administrar votacao',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'titulo',
  ],
  links: [
    'collection' => '/admin/votacao/perguntas',
    'add-form' => '/admin/votacao/perguntas/adicionar',
    'edit-form' => '/admin/votacao/perguntas/{votacao_pergunta}/editar',
    'delete-form' => '/admin/votacao/perguntas/{votacao_pergunta}/excluir',
  ],
)]
final class Pergunta extends ContentEntityBase implements PerguntaInterface {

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
  public function exibirResultados(): bool {
    return (bool) $this->get('exibir_resultados')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function permitirAnonimo(): bool {
    return (bool) $this->get('permitir_anonimo')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function estaHabilitada(): bool {
    return (bool) $this->get('status')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getOpcoes(): array {
    $armazenamento = $this->entityTypeManager()->getStorage('votacao_opcao');
    $ids = $armazenamento->getQuery()
      ->accessCheck(FALSE)
      ->condition('pergunta_id', $this->id())
      ->sort('peso')
      ->sort('id')
      ->execute();

    return $ids ? array_values($armazenamento->loadMultiple($ids)) : [];
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['titulo'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Título'))
      ->setDescription(t('O enunciado da pergunta.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE);

    $fields['descricao'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Descrição'))
      ->setDescription(t('Texto opcional explicando a pergunta.'))
      ->setDisplayOptions('form', ['type' => 'text_textarea', 'weight' => 1])
      ->setDisplayConfigurable('form', TRUE);

    $fields['exibir_resultados'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Exibir resultados após o voto'))
      ->setDescription(t('Se marcado, o total de votos é mostrado ao usuário depois que ele vota.'))
      ->setDefaultValue(TRUE)
      ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 10])
      ->setDisplayConfigurable('form', TRUE);

    $fields['permitir_anonimo'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Permitir voto anônimo'))
      ->setDescription(t('Se marcado, usuários não autenticados podem votar (proteção best-effort por sessão e IP).'))
      ->setDefaultValue(FALSE)
      ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 11])
      ->setDisplayConfigurable('form', TRUE);

    $fields['status'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Habilitada'))
      ->setDescription(t('Se desmarcada, a pergunta não aceita votos.'))
      ->setDefaultValue(TRUE)
      ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 12])
      ->setDisplayConfigurable('form', TRUE);

    $fields['criado'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Criada em'));

    $fields['alterado'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Alterada em'));

    return $fields;
  }

}
