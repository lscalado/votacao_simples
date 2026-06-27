<?php

declare(strict_types=1);

namespace Drupal\votacao\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Formulário de configurações globais da votação.
 */
final class FormularioDeConfiguracoes extends ConfigFormBase {

  private const NOME_CONFIG = 'votacao.configuracoes';

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'votacao_configuracoes';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return [self::NOME_CONFIG];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config(self::NOME_CONFIG);

    $form['votacao_habilitada'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Votação habilitada globalmente'),
      '#description' => $this->t('Desmarque para bloquear toda a votação (CMS e API). A leitura de perguntas e resultados continua disponível.'),
      '#default_value' => $config->get('votacao_habilitada'),
    ];

    $form['padroes'] = [
      '#type' => 'details',
      '#title' => $this->t('Padrões para novas perguntas'),
      '#open' => TRUE,
    ];
    $form['padroes']['exibir_resultados_padrao'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Exibir resultados por padrão'),
      '#default_value' => $config->get('exibir_resultados_padrao'),
    ];
    $form['padroes']['permitir_anonimo_padrao'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Permitir voto anônimo por padrão'),
      '#default_value' => $config->get('permitir_anonimo_padrao'),
    ];

    $form['limite'] = [
      '#type' => 'details',
      '#title' => $this->t('Proteção contra abuso (rate limit por IP)'),
      '#open' => FALSE,
    ];
    $form['limite']['limite_votos_por_ip'] = [
      '#type' => 'number',
      '#title' => $this->t('Máximo de tentativas de voto por IP'),
      '#min' => 1,
      '#default_value' => $config->get('limite_votos_por_ip'),
    ];
    $form['limite']['janela_limite_segundos'] = [
      '#type' => 'number',
      '#title' => $this->t('Janela de tempo (segundos)'),
      '#min' => 1,
      '#default_value' => $config->get('janela_limite_segundos'),
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config(self::NOME_CONFIG)
      ->set('votacao_habilitada', (bool) $form_state->getValue('votacao_habilitada'))
      ->set('exibir_resultados_padrao', (bool) $form_state->getValue('exibir_resultados_padrao'))
      ->set('permitir_anonimo_padrao', (bool) $form_state->getValue('permitir_anonimo_padrao'))
      ->set('limite_votos_por_ip', (int) $form_state->getValue('limite_votos_por_ip'))
      ->set('janela_limite_segundos', (int) $form_state->getValue('janela_limite_segundos'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
