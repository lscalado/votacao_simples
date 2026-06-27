<?php

declare(strict_types=1);

namespace Drupal\votacao;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lista administrativa de perguntas.
 */
final class ListaDePerguntas extends EntityListBuilder {

  public function __construct(
    EntityTypeInterface $entity_type,
    EntityStorageInterface $storage,
    private readonly Connection $database,
    private readonly DateFormatterInterface $dateFormatter,
  ) {
    parent::__construct($entity_type, $storage);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static(
      $entity_type,
      $container->get('entity_type.manager')->getStorage($entity_type->id()),
      $container->get('database'),
      $container->get('date.formatter'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    $header['titulo'] = $this->t('Pergunta');
    $header['status'] = $this->t('Status');
    $header['opcoes'] = $this->t('Opções');
    $header['votos'] = $this->t('Votos');
    $header['visibilidade'] = $this->t('Resultados');
    $header['anonimo'] = $this->t('Anônimo');
    $header['criado'] = $this->t('Criada em');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\votacao\Entity\PerguntaInterface $entity */
    $row['titulo'] = $entity->getTitulo();
    $row['status'] = $entity->estaHabilitada() ? $this->t('Habilitada') : $this->t('Desabilitada');
    $row['opcoes'] = (string) count($entity->getOpcoes());
    $row['votos'] = (string) $this->totalDeVotos((int) $entity->id());
    $row['visibilidade'] = $entity->exibirResultados() ? $this->t('Visíveis') : $this->t('Ocultos');
    $row['anonimo'] = $entity->permitirAnonimo() ? $this->t('Sim') : $this->t('Não');
    $row['criado'] = $this->dateFormatter->format((int) $entity->get('criado')->value, 'short');
    return $row + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultOperations(EntityInterface $entity): array {
    $operations = parent::getDefaultOperations($entity);

    if ($entity->access('view')) {
      $operations['relatorio'] = [
        'title' => $this->t('Relatório'),
        'weight' => 20,
        'url' => Url::fromRoute('votacao.relatorios.detalhe', ['votacao_pergunta' => $entity->id()]),
      ];
      $operations['pagina'] = [
        'title' => $this->t('Página de voto'),
        'weight' => 30,
        'url' => Url::fromRoute('votacao.pergunta.ver', ['votacao_pergunta' => $entity->id()]),
      ];
    }

    return $operations;
  }

  /**
   * {@inheritdoc}
   */
  public function render(): array {
    $build = parent::render();
    $build['table']['#empty'] = $this->t('Nenhuma pergunta cadastrada ainda — adicione a primeira no botão acima.');
    return $build;
  }

  /**
   * Soma de votos de uma pergunta a partir da tabela de contagem.
   */
  private function totalDeVotos(int $perguntaId): int {
    $consulta = $this->database->select('votacao_contagem', 'c');
    $consulta->addExpression('COALESCE(SUM(c.votos), 0)', 'total');
    $consulta->condition('c.pergunta_id', $perguntaId);
    return (int) $consulta->execute()->fetchField();
  }

}
