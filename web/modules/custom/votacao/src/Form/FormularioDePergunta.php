<?php

declare(strict_types=1);

namespace Drupal\votacao\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\Entity\File;

/**
 * Formulário de criação/edição de Pergunta com opções inline.
 */
final class FormularioDePergunta extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    // Define padrões da configuração para novas perguntas.
    if ($this->entity->isNew()) {
      $config = $this->configFactory()->get('votacao.configuracoes');
      $form['exibir_resultados']['widget']['value']['#default_value'] = (bool) $config->get('exibir_resultados_padrao');
      $form['permitir_anonimo']['widget']['value']['#default_value'] = (bool) $config->get('permitir_anonimo_padrao');
    }

    // Agrupa as configurações em um bloco "Visibilidade e acesso".
    $form['configuracoes'] = [
      '#type' => 'details',
      '#title' => $this->t('Visibilidade e acesso'),
      '#open' => TRUE,
      '#weight' => 5,
    ];
    foreach (['exibir_resultados', 'permitir_anonimo', 'status'] as $campo) {
      if (isset($form[$campo])) {
        $form[$campo]['#group'] = 'configuracoes';
      }
    }

    $this->construirOpcoes($form, $form_state);

    return $form;
  }

  /**
   * Monta a seção de opções (tabela com tabledrag + AJAX adicionar/remover).
   */
  private function construirOpcoes(array &$form, FormStateInterface $form_state): void {
    // Inicializa o estado dos slots na primeira renderização.
    if ($form_state->get('slots') === NULL) {
      $slots = [];
      $dados = [];
      $idsOriginais = [];
      $proximo = 0;

      if (!$this->entity->isNew()) {
        foreach ($this->entity->getOpcoes() as $opcao) {
          $fid = $opcao->get('imagem')->target_id;
          $slots[] = $proximo;
          $dados[$proximo] = [
            'id' => (int) $opcao->id(),
            'titulo' => $opcao->getTitulo(),
            'descricao' => $opcao->get('descricao')->value,
            'peso' => $opcao->getPeso(),
            'fid' => $fid ? (int) $fid : NULL,
          ];
          $idsOriginais[] = (int) $opcao->id();
          $proximo++;
        }
      }

      // Garante pelo menos uma linha em branco.
      if (!$slots) {
        $slots[] = $proximo;
        $dados[$proximo] = ['id' => NULL, 'titulo' => '', 'descricao' => '', 'peso' => 0, 'fid' => NULL];
        $proximo++;
      }

      $form_state->set('slots', $slots);
      $form_state->set('dados_iniciais', $dados);
      $form_state->set('ids_originais', $idsOriginais);
      $form_state->set('proximo_slot', $proximo);
    }

    $slots = $form_state->get('slots');
    $dados = $form_state->get('dados_iniciais');

    $form['secao_opcoes'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Opções de resposta'),
      '#description' => $this->t('Adicione ao menos duas opções. Arraste para reordenar.'),
      '#prefix' => '<div id="opcoes-wrapper">',
      '#suffix' => '</div>',
      '#weight' => 20,
    ];

    $form['secao_opcoes']['opcoes'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Opção'),
        $this->t('Imagem'),
        $this->t('Peso'),
        $this->t('Operações'),
      ],
      '#tree' => TRUE,
      '#tabledrag' => [
        [
          'action' => 'order',
          'relationship' => 'sibling',
          'group' => 'opcao-peso',
        ],
      ],
      '#empty' => $this->t('Nenhuma opção.'),
    ];

    foreach ($slots as $slot) {
      $linha = $dados[$slot] ?? ['id' => NULL, 'titulo' => '', 'descricao' => '', 'peso' => 0, 'fid' => NULL];

      $form['secao_opcoes']['opcoes'][$slot]['#attributes']['class'][] = 'draggable';

      $form['secao_opcoes']['opcoes'][$slot]['conteudo'] = [
        'id' => [
          '#type' => 'value',
          '#value' => $linha['id'],
        ],
        'titulo' => [
          '#type' => 'textfield',
          '#title' => $this->t('Título'),
          '#title_display' => 'invisible',
          '#placeholder' => $this->t('Título da opção'),
          '#default_value' => $linha['titulo'],
          '#size' => 30,
        ],
        'descricao' => [
          '#type' => 'textarea',
          '#title' => $this->t('Descrição'),
          '#title_display' => 'invisible',
          '#placeholder' => $this->t('Descrição (opcional)'),
          '#default_value' => $linha['descricao'],
          '#rows' => 2,
        ],
      ];

      $form['secao_opcoes']['opcoes'][$slot]['imagem'] = [
        '#type' => 'managed_file',
        '#title' => $this->t('Imagem'),
        '#title_display' => 'invisible',
        '#upload_location' => 'public://votacao/opcoes',
        '#default_value' => $linha['fid'] ? [$linha['fid']] : [],
        '#upload_validators' => [
          'FileExtension' => ['extensions' => 'png jpg jpeg gif webp'],
        ],
      ];

      $form['secao_opcoes']['opcoes'][$slot]['peso'] = [
        '#type' => 'weight',
        '#title' => $this->t('Peso'),
        '#title_display' => 'invisible',
        '#default_value' => $linha['peso'],
        '#attributes' => ['class' => ['opcao-peso']],
      ];

      $form['secao_opcoes']['opcoes'][$slot]['remover'] = [
        '#type' => 'submit',
        '#value' => $this->t('Remover'),
        '#name' => 'remover_' . $slot,
        '#submit' => ['::removerOpcao'],
        '#limit_validation_errors' => [],
        '#slot' => $slot,
        '#ajax' => [
          'callback' => '::recarregarOpcoes',
          'wrapper' => 'opcoes-wrapper',
        ],
      ];
    }

    $form['secao_opcoes']['adicionar'] = [
      '#type' => 'submit',
      '#value' => $this->t('Adicionar opção'),
      '#submit' => ['::adicionarOpcao'],
      '#limit_validation_errors' => [],
      '#ajax' => [
        'callback' => '::recarregarOpcoes',
        'wrapper' => 'opcoes-wrapper',
      ],
    ];
  }

  /**
   * Callback AJAX: devolve o wrapper de opções atualizado.
   */
  public function recarregarOpcoes(array $form, FormStateInterface $form_state): array {
    return $form['secao_opcoes'];
  }

  /**
   * Submit AJAX: adiciona um novo slot de opção.
   */
  public function adicionarOpcao(array $form, FormStateInterface $form_state): void {
    $slots = $form_state->get('slots');
    $proximo = $form_state->get('proximo_slot');
    $slots[] = $proximo;
    $form_state->set('slots', $slots);
    $form_state->set('proximo_slot', $proximo + 1);
    $form_state->setRebuild();
  }

  /**
   * Submit AJAX: remove o slot de opção acionado.
   */
  public function removerOpcao(array $form, FormStateInterface $form_state): void {
    $gatilho = $form_state->getTriggeringElement();
    $slot = $gatilho['#slot'] ?? NULL;
    if ($slot !== NULL) {
      $slots = array_values(array_filter(
        $form_state->get('slots'),
        static fn ($s) => $s !== $slot
      ));
      $form_state->set('slots', $slots);
    }
    $form_state->setRebuild();
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $entidade = parent::validateForm($form, $form_state);

    // Ignora validações de slots em ações AJAX de adicionar/remover.
    $gatilho = $form_state->getTriggeringElement();
    if (isset($gatilho['#submit']) && (in_array('::adicionarOpcao', $gatilho['#submit'], TRUE) || in_array('::removerOpcao', $gatilho['#submit'], TRUE))) {
      return $entidade;
    }

    $linhas = $form_state->getValue('opcoes') ?: [];
    $validas = 0;
    foreach ($linhas as $linha) {
      if (trim((string) ($linha['conteudo']['titulo'] ?? '')) !== '') {
        $validas++;
      }
    }
    if ($validas < 2) {
      $form_state->setErrorByName('opcoes', $this->t('Cadastre ao menos duas opções com título.'));
    }

    return $entidade;
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $status = parent::save($form, $form_state);
    $this->salvarOpcoes($form_state);

    $this->messenger()->addStatus($this->t('A pergunta "%titulo" foi salva.', [
      '%titulo' => $this->entity->label(),
    ]));
    $form_state->setRedirectUrl($this->entity->toUrl('collection'));

    return $status;
  }

  /**
   * Cria, atualiza e exclui as opções conforme o estado do formulário.
   */
  private function salvarOpcoes(FormStateInterface $form_state): void {
    $armazenamento = $this->entityTypeManager->getStorage('votacao_opcao');
    $linhas = $form_state->getValue('opcoes') ?: [];
    $idsOriginais = $form_state->get('ids_originais') ?: [];
    $idsSobreviventes = [];

    foreach ($linhas as $linha) {
      $titulo = trim((string) ($linha['conteudo']['titulo'] ?? ''));
      if ($titulo === '') {
        continue;
      }

      $id = $linha['conteudo']['id'] ?? NULL;
      $fids = $linha['imagem'] ?? [];
      $fid = !empty($fids) ? (int) reset($fids) : NULL;

      $opcao = $id ? $armazenamento->load($id) : NULL;
      if (!$opcao) {
        $opcao = $armazenamento->create(['pergunta_id' => $this->entity->id()]);
      }

      $opcao->set('pergunta_id', $this->entity->id());
      $opcao->set('titulo', $titulo);
      $opcao->set('descricao', $linha['conteudo']['descricao'] ?? '');
      $opcao->set('peso', (int) ($linha['peso'] ?? 0));

      if ($fid) {
        $arquivo = File::load($fid);
        if ($arquivo && !$arquivo->isPermanent()) {
          $arquivo->setPermanent();
          $arquivo->save();
        }
        $opcao->set('imagem', ['target_id' => $fid]);
      }
      else {
        $opcao->set('imagem', NULL);
      }

      $opcao->save();
      $idsSobreviventes[] = (int) $opcao->id();
    }

    // Remove as opções que foram excluídas no formulário.
    $remover = array_diff($idsOriginais, $idsSobreviventes);
    if ($remover) {
      $entidades = $armazenamento->loadMultiple($remover);
      if ($entidades) {
        $armazenamento->delete($entidades);
      }
    }
  }

}
