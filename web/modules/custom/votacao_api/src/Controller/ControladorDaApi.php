<?php

declare(strict_types=1);

namespace Drupal\votacao_api\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\votacao\Entity\PerguntaInterface;
use Drupal\votacao\Exception\VotacaoException;
use Drupal\votacao\GerenciadorDeVotacaoInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Endpoints REST manuais da votação (sem JSON:API).
 *
 * Princípios de segurança aplicados:
 * - Identidade do eleitor nunca vem do cliente (derivada da sessão/uid).
 * - Autorização e regras no serviço de domínio (server-side).
 * - Respostas JSON sem campos de auditoria (ip, sessao, uid).
 * - Erros padronizados e genéricos (sem detalhes internos).
 */
final class ControladorDaApi extends ControllerBase {

  public function __construct(
    private readonly GerenciadorDeVotacaoInterface $gerenciador,
    private readonly AccountProxyInterface $usuarioAtual,
    private readonly FileUrlGeneratorInterface $geradorUrlArquivo,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('votacao.gerenciador'),
      $container->get('current_user'),
      $container->get('file_url_generator'),
    );
  }

  /**
   * GET /api/votacao/perguntas — lista perguntas habilitadas (paginado).
   */
  public function listar(Request $request): JsonResponse {
    $pagina = max(0, (int) $request->query->get('pagina', 0));
    $porPagina = (int) $request->query->get('por_pagina', 20);

    $perguntas = $this->gerenciador->obterPerguntas(TRUE, $pagina, $porPagina);
    $dados = [];
    foreach ($perguntas as $pergunta) {
      $dados[] = [
        'uuid' => $pergunta->uuid(),
        'titulo' => $pergunta->getTitulo(),
        'pode_votar' => $this->podeVotar($pergunta),
      ];
    }

    return new JsonResponse([
      'dados' => $dados,
      'paginacao' => ['pagina' => $pagina, 'por_pagina' => max(1, min($porPagina, 100))],
    ]);
  }

  /**
   * GET /api/votacao/perguntas/{uuid} — pergunta com opções.
   */
  public function mostrar(string $uuid): JsonResponse {
    $pergunta = $this->gerenciador->obterPergunta($uuid);
    if (!$pergunta instanceof PerguntaInterface) {
      return $this->erro(404, 'nao_encontrada', 'Pergunta não encontrada.');
    }

    return new JsonResponse($this->serializarPergunta($pergunta));
  }

  /**
   * POST /api/votacao/perguntas/{uuid}/voto — registra um voto.
   */
  public function votar(string $uuid, Request $request): JsonResponse {
    $pergunta = $this->gerenciador->obterPergunta($uuid);
    if (!$pergunta instanceof PerguntaInterface) {
      return $this->erro(404, 'nao_encontrada', 'Pergunta não encontrada.');
    }

    $corpo = $this->lerJson($request);
    if ($corpo === NULL) {
      return $this->erro(400, 'json_invalido', 'Corpo da requisição inválido (JSON esperado).');
    }
    if (!isset($corpo['opcao']) || !is_numeric($corpo['opcao'])) {
      return $this->erro(422, 'opcao_invalida', 'Informe um identificador de opção válido.');
    }

    try {
      $this->gerenciador->registrarVoto($pergunta, (int) $corpo['opcao'], $this->usuarioAtual);
    }
    catch (VotacaoException $e) {
      return $this->erro($e->getStatusHttp(), $e->getCodigoErro(), $this->mensagem($e->getCodigoErro()));
    }

    return new JsonResponse(['sucesso' => TRUE], 201);
  }

  /**
   * GET /api/votacao/perguntas/{uuid}/resultados — resultados (se visíveis).
   */
  public function resultados(string $uuid): JsonResponse {
    $pergunta = $this->gerenciador->obterPergunta($uuid);
    if (!$pergunta instanceof PerguntaInterface) {
      return $this->erro(404, 'nao_encontrada', 'Pergunta não encontrada.');
    }

    if (!$pergunta->exibirResultados() && !$this->usuarioAtual->hasPermission('ver resultados')) {
      return $this->erro(403, 'resultados_ocultos', 'Os resultados desta pergunta não estão disponíveis.');
    }

    $resultado = $this->gerenciador->obterResultados($pergunta);
    return new JsonResponse([
      'uuid' => $pergunta->uuid(),
      'total' => $resultado['total'],
      'opcoes' => $resultado['opcoes'],
    ]);
  }

  /**
   * Monta a representação JSON pública de uma pergunta.
   */
  private function serializarPergunta(PerguntaInterface $pergunta): array {
    $opcoes = [];
    foreach ($pergunta->getOpcoes() as $opcao) {
      $arquivo = $opcao->get('imagem')->entity;
      $opcoes[] = [
        'id' => (int) $opcao->id(),
        'titulo' => $opcao->getTitulo(),
        'descricao' => $opcao->getDescricao(),
        'imagem' => $arquivo ? $this->geradorUrlArquivo->generateAbsoluteString($arquivo->getFileUri()) : NULL,
      ];
    }

    return [
      'uuid' => $pergunta->uuid(),
      'titulo' => $pergunta->getTitulo(),
      'descricao' => $pergunta->getDescricao(),
      'exibir_resultados' => $pergunta->exibirResultados(),
      'permitir_anonimo' => $pergunta->permitirAnonimo(),
      'pode_votar' => $this->podeVotar($pergunta),
      'opcoes' => $opcoes,
    ];
  }

  /**
   * Indica se a pergunta aceita votos no momento.
   */
  private function podeVotar(PerguntaInterface $pergunta): bool {
    return $this->gerenciador->votacaoHabilitada()
      && $pergunta->estaHabilitada()
      && ($this->usuarioAtual->isAuthenticated() || $pergunta->permitirAnonimo());
  }

  /**
   * Lê e decodifica o corpo JSON da requisição.
   */
  private function lerJson(Request $request): ?array {
    $conteudo = $request->getContent();
    if ($conteudo === '' || strlen($conteudo) > 10000) {
      return NULL;
    }
    $dados = json_decode($conteudo, TRUE);
    return is_array($dados) ? $dados : NULL;
  }

  /**
   * Resposta de erro JSON padronizada.
   */
  private function erro(int $status, string $codigo, string $mensagem): JsonResponse {
    return new JsonResponse(['erro' => ['codigo' => $codigo, 'mensagem' => $mensagem]], $status);
  }

  /**
   * Mensagens amigáveis por código de erro de negócio.
   */
  private function mensagem(string $codigo): string {
    return match ($codigo) {
      'votacao_desabilitada' => 'A votação está indisponível no momento.',
      'anonimo_nao_permitido' => 'Autenticação necessária para votar nesta pergunta.',
      'opcao_invalida' => 'Opção inválida para esta pergunta.',
      'ja_votou' => 'Este eleitor já votou nesta pergunta.',
      'limite_excedido' => 'Muitas tentativas em pouco tempo. Tente novamente mais tarde.',
      default => 'Não foi possível registrar o voto.',
    };
  }

}
