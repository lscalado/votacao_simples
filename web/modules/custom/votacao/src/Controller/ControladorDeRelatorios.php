<?php

declare(strict_types=1);

namespace Drupal\votacao\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Url;
use Drupal\votacao\Entity\PerguntaInterface;
use Drupal\votacao\GerenciadorDeVotacaoInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Relatórios administrativos da votação.
 */
final class ControladorDeRelatorios extends ControllerBase {

  public function __construct(
    private readonly GerenciadorDeVotacaoInterface $gerenciador,
    private readonly Connection $database,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('votacao.gerenciador'),
      $container->get('database'),
      $container->get('date.formatter'),
    );
  }

  /**
   * Visão geral de todas as perguntas.
   */
  public function visaoGeral(): array {
    $linhas = [];
    foreach ($this->gerenciador->obterPerguntas(FALSE, 0, 100) as $pergunta) {
      $resultado = $this->gerenciador->obterResultados($pergunta);
      $linhas[] = [
        $pergunta->getTitulo(),
        $pergunta->estaHabilitada() ? $this->t('Habilitada') : $this->t('Desabilitada'),
        count($pergunta->getOpcoes()),
        $resultado['total'],
        [
          'data' => [
            '#type' => 'link',
            '#title' => $this->t('Ver detalhe'),
            '#url' => Url::fromRoute('votacao.relatorios.detalhe', ['votacao_pergunta' => $pergunta->id()]),
          ],
        ],
      ];
    }

    return [
      'tabela' => [
        '#type' => 'table',
        '#header' => [
          $this->t('Pergunta'),
          $this->t('Status'),
          $this->t('Opções'),
          $this->t('Total de votos'),
          $this->t('Relatório'),
        ],
        '#rows' => $linhas,
        '#empty' => $this->t('Nenhuma pergunta cadastrada.'),
      ],
    ];
  }

  /**
   * Detalhe do relatório de uma pergunta.
   */
  public function detalhe(PerguntaInterface $votacao_pergunta): array {
    $resultado = $this->gerenciador->obterResultados($votacao_pergunta);

    $build['resumo'] = [
      '#type' => 'item',
      '#markup' => $this->t('Total de votos: <strong>@n</strong>', ['@n' => $resultado['total']]),
    ];

    // Resultados por opção.
    $linhasOpcoes = [];
    foreach ($resultado['opcoes'] as $opcao) {
      $linhasOpcoes[] = [
        $opcao['titulo'],
        $opcao['votos'],
        $opcao['percentual'] . '%',
      ];
    }
    $build['opcoes'] = [
      '#type' => 'table',
      '#caption' => $this->t('Resultados por opção'),
      '#header' => [$this->t('Opção'), $this->t('Votos'), $this->t('Percentual')],
      '#rows' => $linhasOpcoes,
      '#empty' => $this->t('Sem opções.'),
    ];

    // Proporção anônimo x autenticado.
    $build['origem'] = [
      '#type' => 'table',
      '#caption' => $this->t('Origem dos votos'),
      '#header' => [$this->t('Tipo'), $this->t('Votos')],
      '#rows' => [
        [$this->t('Autenticados'), $this->contar((int) $votacao_pergunta->id(), TRUE)],
        [$this->t('Anônimos'), $this->contar((int) $votacao_pergunta->id(), FALSE)],
      ],
    ];

    // Distribuição temporal (por dia).
    $build['temporal'] = [
      '#type' => 'table',
      '#caption' => $this->t('Distribuição por dia'),
      '#header' => [$this->t('Dia'), $this->t('Votos')],
      '#rows' => $this->distribuicaoTemporal((int) $votacao_pergunta->id()),
      '#empty' => $this->t('Sem votos registrados.'),
    ];

    // Indicador de anomalia: votos por IP (top 10).
    $build['anomalia'] = [
      '#type' => 'table',
      '#caption' => $this->t('Concentração por IP (possível anomalia)'),
      '#header' => [$this->t('IP'), $this->t('Votos')],
      '#rows' => $this->votosPorIp((int) $votacao_pergunta->id()),
      '#empty' => $this->t('Sem dados.'),
    ];

    $build['csv'] = [
      '#type' => 'link',
      '#title' => $this->t('Exportar CSV'),
      '#url' => Url::fromRoute('votacao.relatorios.csv', ['votacao_pergunta' => $votacao_pergunta->id()]),
      '#attributes' => ['class' => ['button']],
    ];

    return $build;
  }

  /**
   * Exporta os resultados da pergunta em CSV.
   */
  public function exportarCsv(PerguntaInterface $votacao_pergunta): Response {
    $resultado = $this->gerenciador->obterResultados($votacao_pergunta);

    $linhas = "opcao;votos;percentual\n";
    foreach ($resultado['opcoes'] as $opcao) {
      $titulo = str_replace(['"', "\n", ';'], ['""', ' ', ','], $opcao['titulo']);
      $linhas .= sprintf("\"%s\";%d;%s\n", $titulo, $opcao['votos'], $opcao['percentual']);
    }

    $resposta = new Response($linhas);
    $resposta->headers->set('Content-Type', 'text/csv; charset=utf-8');
    $resposta->headers->set('Content-Disposition', 'attachment; filename="relatorio-pergunta-' . $votacao_pergunta->id() . '.csv"');
    return $resposta;
  }

  /**
   * Conta votos autenticados (uid > 0) ou anônimos (uid = 0).
   */
  private function contar(int $perguntaId, bool $autenticados): int {
    $consulta = $this->database->select('votacao_voto', 'v')
      ->condition('v.pergunta_id', $perguntaId);
    if ($autenticados) {
      $consulta->condition('v.uid', 0, '>');
    }
    else {
      $consulta->condition('v.uid', 0);
    }
    return (int) $consulta->countQuery()->execute()->fetchField();
  }

  /**
   * Distribuição de votos por dia.
   */
  private function distribuicaoTemporal(int $perguntaId): array {
    // Agrupa por dia em PHP para evitar expressões SQL específicas de banco
    // (a função FLOOR/divisão não é portável entre MySQL e SQLite e quebra a
    // citação de identificadores do GROUP BY do Drupal).
    $criados = $this->database->select('votacao_voto', 'v')
      ->fields('v', ['criado'])
      ->condition('v.pergunta_id', $perguntaId)
      ->execute()
      ->fetchCol();

    $porDia = [];
    foreach ($criados as $criado) {
      $dia = intdiv((int) $criado, 86400);
      $porDia[$dia] = ($porDia[$dia] ?? 0) + 1;
    }
    ksort($porDia);

    $linhas = [];
    foreach ($porDia as $dia => $total) {
      $linhas[] = [
        $this->dateFormatter->format($dia * 86400, 'custom', 'd/m/Y'),
        $total,
      ];
    }
    return $linhas;
  }

  /**
   * Top 10 de IPs por número de votos (auditoria/anomalia).
   */
  private function votosPorIp(int $perguntaId): array {
    $consulta = $this->database->select('votacao_voto', 'v');
    $consulta->fields('v', ['ip']);
    $consulta->addExpression('COUNT(*)', 'total');
    $consulta->condition('v.pergunta_id', $perguntaId);
    $consulta->groupBy('v.ip');
    $consulta->orderBy('total', 'DESC');
    $consulta->range(0, 10);

    $linhas = [];
    foreach ($consulta->execute() as $registro) {
      $linhas[] = [$registro->ip ?: $this->t('(desconhecido)'), (int) $registro->total];
    }
    return $linhas;
  }

}
