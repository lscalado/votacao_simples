<?php

declare(strict_types=1);

namespace Drupal\votacao\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Url;
use Drupal\votacao\Entity\PerguntaInterface;
use Drupal\votacao\Form\FormularioDeVoto;
use Drupal\votacao\GerenciadorDeVotacaoInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Página pública de uma pergunta: voto e/ou resultados.
 */
final class ControladorDeVotacao extends ControllerBase {

  public function __construct(
    private readonly GerenciadorDeVotacaoInterface $gerenciador,
    private readonly FormBuilderInterface $construtorDeFormularios,
    private readonly AccountProxyInterface $usuarioAtual,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('votacao.gerenciador'),
      $container->get('form_builder'),
      $container->get('current_user'),
    );
  }

  /**
   * Título da página.
   */
  public function titulo(PerguntaInterface $votacao_pergunta): string {
    return $votacao_pergunta->getTitulo();
  }

  /**
   * Renderiza a pergunta com o formulário de voto ou os resultados.
   */
  public function ver(PerguntaInterface $votacao_pergunta): array {
    $build = [
      '#cache' => [
        'tags' => ['votacao_pergunta:' . $votacao_pergunta->id()],
        'contexts' => ['user', 'session'],
      ],
    ];

    if ($descricao = $votacao_pergunta->getDescricao()) {
      $build['descricao'] = [
        '#type' => 'processed_text',
        '#text' => $descricao,
        '#format' => 'basic_html',
      ];
    }

    $build['opcoes'] = $this->renderizarOpcoes($votacao_pergunta);

    $chave = $this->gerenciador->chaveDoEleitor($votacao_pergunta, $this->usuarioAtual);
    $jaVotou = $this->gerenciador->jaVotou($votacao_pergunta, $chave);
    $podeVotar = $this->gerenciador->votacaoHabilitada()
      && $votacao_pergunta->estaHabilitada()
      && ($this->usuarioAtual->isAuthenticated() || $votacao_pergunta->permitirAnonimo());

    if ($podeVotar && !$jaVotou) {
      $build['formulario'] = $this->construtorDeFormularios->getForm(FormularioDeVoto::class, $votacao_pergunta);
    }
    else {
      if (!$this->gerenciador->votacaoHabilitada() || !$votacao_pergunta->estaHabilitada()) {
        $build['aviso'] = ['#markup' => '<p>' . $this->t('A votação está indisponível no momento.') . '</p>'];
      }
      elseif ($jaVotou) {
        $build['aviso'] = ['#markup' => '<p>' . $this->t('Você já votou nesta pergunta.') . '</p>'];
      }

      // Exibe resultados se a pergunta permite ou se o usuário pode ver tudo.
      if ($votacao_pergunta->exibirResultados() || $this->usuarioAtual->hasPermission('ver resultados')) {
        $build['resultados'] = $this->renderizarResultados($votacao_pergunta);
      }

      // Fallback de teste para administradores: refazer o fluxo de votação.
      if ($jaVotou && $this->usuarioAtual->hasPermission('administrar votacao')) {
        $build['fallback_admin'] = [
          '#type' => 'link',
          '#title' => $this->t('Limpar meu voto (teste de administrador)'),
          '#url' => Url::fromRoute('votacao.pergunta.limpar_voto', [
            'votacao_pergunta' => $votacao_pergunta->id(),
          ]),
          '#attributes' => ['class' => ['button', 'button--danger']],
          '#prefix' => '<p>',
          '#suffix' => '</p>',
        ];
      }
    }

    return $build;
  }

  /**
   * Remove o voto da conta atual para permitir refazer o fluxo (admin/teste).
   */
  public function limparMeuVoto(PerguntaInterface $votacao_pergunta): RedirectResponse {
    $removidos = $this->gerenciador->limparVoto($votacao_pergunta, $this->usuarioAtual);

    if ($removidos > 0) {
      $this->messenger()->addStatus($this->t('Seu voto de teste foi removido. Você já pode votar novamente nesta pergunta.'));
    }
    else {
      $this->messenger()->addWarning($this->t('Nenhum voto seu foi encontrado nesta pergunta.'));
    }

    $url = Url::fromRoute('votacao.pergunta.ver', [
      'votacao_pergunta' => $votacao_pergunta->id(),
    ])->toString();

    return new RedirectResponse($url);
  }

  /**
   * Render array das opções (imagem + título + descrição).
   */
  private function renderizarOpcoes(PerguntaInterface $pergunta): array {
    $itens = [];
    foreach ($pergunta->getOpcoes() as $opcao) {
      $conteudo = ['#markup' => '<strong>' . $opcao->getTitulo() . '</strong>'];

      $arquivo = $opcao->get('imagem')->entity;
      $imagem = NULL;
      if ($arquivo) {
        $imagem = [
          '#theme' => 'image',
          '#uri' => $arquivo->getFileUri(),
          '#alt' => $opcao->getTitulo(),
          '#attributes' => ['width' => 160],
        ];
      }

      $itens[] = [
        'imagem' => $imagem ?? ['#markup' => ''],
        'titulo' => ['#markup' => '<div><strong>' . $opcao->getTitulo() . '</strong></div>'],
        'descricao' => ['#markup' => '<div>' . nl2br($opcao->getDescricao()) . '</div>'],
      ];
    }

    return [
      '#theme' => 'item_list',
      '#title' => $this->t('Opções'),
      '#items' => $itens,
    ];
  }

  /**
   * Render array dos resultados com barra percentual.
   */
  private function renderizarResultados(PerguntaInterface $pergunta): array {
    $resultado = $this->gerenciador->obterResultados($pergunta);

    $linhas = [];
    foreach ($resultado['opcoes'] as $opcao) {
      $barra = '<div style="background:#eee;width:200px;display:inline-block;vertical-align:middle">'
        . '<div style="background:#1976d2;height:12px;width:' . (float) $opcao['percentual'] . '%"></div></div>';
      $linhas[] = [
        $opcao['titulo'],
        $opcao['votos'],
        $opcao['percentual'] . '%',
        ['data' => ['#markup' => $barra]],
      ];
    }

    return [
      '#type' => 'table',
      '#caption' => $this->t('Resultados (total: @n)', ['@n' => $resultado['total']]),
      '#header' => [$this->t('Opção'), $this->t('Votos'), $this->t('%'), ''],
      '#rows' => $linhas,
      '#empty' => $this->t('Ainda não há votos.'),
    ];
  }

}
