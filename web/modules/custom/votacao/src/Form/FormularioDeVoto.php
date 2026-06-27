<?php

declare(strict_types=1);

namespace Drupal\votacao\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\votacao\Entity\PerguntaInterface;
use Drupal\votacao\Exception\VotacaoException;
use Drupal\votacao\GerenciadorDeVotacaoInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Formulário de voto no CMS.
 */
final class FormularioDeVoto extends FormBase {

  public function __construct(
    private readonly GerenciadorDeVotacaoInterface $gerenciador,
    private readonly AccountInterface $usuarioAtual,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('votacao.gerenciador'),
      $container->get('current_user'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'votacao_voto';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?PerguntaInterface $pergunta = NULL): array {
    $opcoes = [];
    foreach ($pergunta->getOpcoes() as $opcao) {
      $opcoes[(int) $opcao->id()] = $opcao->getTitulo();
    }

    $form['pergunta_id'] = [
      '#type' => 'value',
      '#value' => (int) $pergunta->id(),
    ];
    $form['pergunta_uuid'] = [
      '#type' => 'value',
      '#value' => (string) $pergunta->uuid(),
    ];

    $form['opcao'] = [
      '#type' => 'radios',
      '#title' => $this->t('Escolha uma opção'),
      '#options' => $opcoes,
      '#required' => TRUE,
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['votar'] = [
      '#type' => 'submit',
      '#value' => $this->t('Votar'),
      '#button_type' => 'primary',
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $perguntaId = (int) $form_state->getValue('pergunta_id');
    $opcaoId = (int) $form_state->getValue('opcao');

    // Recarrega pelo UUID para garantir consistência no momento do voto.
    $pergunta = $this->gerenciador->obterPergunta((string) $form_state->getValue('pergunta_uuid'));
    if (!$pergunta instanceof PerguntaInterface) {
      $this->messenger()->addError($this->t('Pergunta não encontrada.'));
      return;
    }

    try {
      $this->gerenciador->registrarVoto($pergunta, $opcaoId, $this->usuarioAtual);
      $this->messenger()->addStatus($this->t('Seu voto foi registrado. Obrigado!'));
    }
    catch (VotacaoException $e) {
      $this->messenger()->addError($this->mensagemDeErro($e));
    }

    $form_state->setRedirectUrl(Url::fromRoute('votacao.pergunta.ver', [
      'votacao_pergunta' => $perguntaId,
    ]));
  }

  /**
   * Traduz uma exceção de regra de negócio em mensagem amigável.
   */
  private function mensagemDeErro(VotacaoException $e): string {
    return match ($e->getCodigoErro()) {
      'votacao_desabilitada' => (string) $this->t('A votação está indisponível no momento.'),
      'anonimo_nao_permitido' => (string) $this->t('É necessário entrar na sua conta para votar nesta pergunta.'),
      'opcao_invalida' => (string) $this->t('Opção inválida.'),
      'ja_votou' => (string) $this->t('Você já votou nesta pergunta.'),
      'limite_excedido' => (string) $this->t('Muitas tentativas em pouco tempo. Tente novamente mais tarde.'),
      default => (string) $this->t('Não foi possível registrar o voto.'),
    };
  }

}
