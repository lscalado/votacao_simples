<?php

declare(strict_types=1);

namespace Drupal\votacao;

use Drupal\Component\Utility\Crypt;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\IntegrityConstraintViolationException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\votacao\Entity\OpcaoInterface;
use Drupal\votacao\Entity\PerguntaInterface;
use Drupal\votacao\Entity\VotoInterface;
use Drupal\votacao\Exception\AnonimoNaoPermitidoException;
use Drupal\votacao\Exception\JaVotouException;
use Drupal\votacao\Exception\LimiteExcedidoException;
use Drupal\votacao\Exception\OpcaoInvalidaException;
use Drupal\votacao\Exception\VotacaoDesabilitadaException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Implementa as regras de negócio da votação.
 */
final class GerenciadorDeVotacao implements GerenciadorDeVotacaoInterface {

  private const EVENTO_FLOOD = 'votacao.voto';
  private const NOME_CONFIG = 'votacao.configuracoes';

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly FloodInterface $flood,
    private readonly RequestStack $requestStack,
    private readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    private readonly LoggerInterface $logger,
    private readonly CacheBackendInterface $cache,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function votacaoHabilitada(): bool {
    return (bool) $this->configFactory->get(self::NOME_CONFIG)->get('votacao_habilitada');
  }

  /**
   * {@inheritdoc}
   */
  public function obterPerguntas(bool $somenteHabilitadas = TRUE, int $pagina = 0, int $porPagina = 50): array {
    $armazenamento = $this->entityTypeManager->getStorage('votacao_pergunta');
    $consulta = $armazenamento->getQuery()
      ->accessCheck(FALSE)
      ->sort('criado', 'DESC');

    if ($somenteHabilitadas) {
      $consulta->condition('status', TRUE);
    }

    $porPagina = max(1, min($porPagina, 100));
    $inicio = max(0, $pagina) * $porPagina;
    $consulta->range($inicio, $porPagina);

    $ids = $consulta->execute();
    return $ids ? array_values($armazenamento->loadMultiple($ids)) : [];
  }

  /**
   * {@inheritdoc}
   */
  public function obterPergunta(string $uuid): ?PerguntaInterface {
    if ($uuid === '' || !preg_match('/^[0-9a-f-]{36}$/i', $uuid)) {
      return NULL;
    }
    $entidades = $this->entityTypeManager->getStorage('votacao_pergunta')
      ->loadByProperties(['uuid' => $uuid]);
    $pergunta = $entidades ? reset($entidades) : NULL;
    return $pergunta instanceof PerguntaInterface ? $pergunta : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function chaveDoEleitor(PerguntaInterface $pergunta, AccountInterface $usuario): string {
    if ($usuario->isAuthenticated()) {
      return 'uid:' . (int) $usuario->id();
    }
    return 'anon:' . $this->tokenAnonimo();
  }

  /**
   * {@inheritdoc}
   */
  public function jaVotou(PerguntaInterface $pergunta, string $chaveEleitor): bool {
    $ids = $this->entityTypeManager->getStorage('votacao_voto')->getQuery()
      ->accessCheck(FALSE)
      ->condition('pergunta_id', $pergunta->id())
      ->condition('chave_eleitor', $chaveEleitor)
      ->range(0, 1)
      ->execute();
    return !empty($ids);
  }

  /**
   * {@inheritdoc}
   */
  public function registrarVoto(PerguntaInterface $pergunta, int $opcaoId, AccountInterface $usuario): VotoInterface {
    // 1. Gate de votação (global + pergunta) — bloqueia apenas a ação de votar.
    if (!$this->votacaoHabilitada() || !$pergunta->estaHabilitada()) {
      $this->logger->warning('Tentativa de voto com votação desabilitada (pergunta @p).', [
        '@p' => $pergunta->id(),
      ]);
      throw new VotacaoDesabilitadaException();
    }

    // 2. Voto anônimo só quando a pergunta permite.
    $anonimo = $usuario->isAnonymous();
    if ($anonimo && !$pergunta->permitirAnonimo()) {
      $this->logger->notice('Tentativa de voto anônimo em pergunta sem voto anônimo (pergunta @p).', [
        '@p' => $pergunta->id(),
      ]);
      throw new AnonimoNaoPermitidoException();
    }

    // 3. Rate limit por IP (anti-abuso).
    $ip = $this->ipAtual();
    $config = $this->configFactory->get(self::NOME_CONFIG);
    $limite = (int) ($config->get('limite_votos_por_ip') ?: 60);
    $janela = (int) ($config->get('janela_limite_segundos') ?: 60);
    if (!$this->flood->isAllowed(self::EVENTO_FLOOD, $limite, $janela, $ip)) {
      $this->logger->warning('Limite de votos por IP excedido (@ip).', ['@ip' => $ip]);
      throw new LimiteExcedidoException();
    }

    // 4. A opção precisa existir e pertencer à pergunta.
    $opcao = $this->validarOpcao($pergunta, $opcaoId);

    // 5. Chave única do eleitor.
    $chave = $this->chaveDoEleitor($pergunta, $usuario);

    // 6. Checagem rápida (a garantia real é a chave única no banco).
    if ($this->jaVotou($pergunta, $chave)) {
      throw new JaVotouException();
    }

    // 7. Persistência atômica: insere o voto e incrementa a contagem.
    $transacao = $this->database->startTransaction();
    try {
      /** @var \Drupal\votacao\Entity\VotoInterface $voto */
      $voto = $this->entityTypeManager->getStorage('votacao_voto')->create([
        'pergunta_id' => $pergunta->id(),
        'opcao_id' => $opcao->id(),
        'uid' => $anonimo ? 0 : (int) $usuario->id(),
        'chave_eleitor' => $chave,
        'ip' => $ip,
        'sessao' => $this->hashSessao(),
      ]);
      $voto->save();

      $this->database->merge('votacao_contagem')
        ->key('opcao_id', (int) $opcao->id())
        ->fields([
          'pergunta_id' => (int) $pergunta->id(),
          'votos' => 1,
        ])
        ->expression('votos', 'votos + 1')
        ->execute();
    }
    catch (IntegrityConstraintViolationException) {
      // Corrida: outro voto do mesmo eleitor chegou primeiro.
      $transacao->rollBack();
      throw new JaVotouException();
    }
    catch (\Throwable $e) {
      $transacao->rollBack();
      $this->logger->error('Falha ao registrar voto: @msg', ['@msg' => $e->getMessage()]);
      throw $e;
    }
    // Fim do escopo da transação → commit.
    unset($transacao);

    // 8. Pós-processamento: rate limit, cache e log.
    $this->flood->register(self::EVENTO_FLOOD, $janela, $ip);
    $this->cacheTagsInvalidator->invalidateTags(['votacao_pergunta:' . $pergunta->id()]);
    $this->logger->info('Voto registrado: pergunta @p, opção @o, eleitor @e, ip @ip.', [
      '@p' => $pergunta->id(),
      '@o' => $opcao->id(),
      '@e' => $chave,
      '@ip' => $ip,
    ]);

    return $voto;
  }

  /**
   * {@inheritdoc}
   */
  public function limparVoto(PerguntaInterface $pergunta, AccountInterface $usuario): int {
    $chave = $this->chaveDoEleitor($pergunta, $usuario);
    $armazenamento = $this->entityTypeManager->getStorage('votacao_voto');
    $ids = $armazenamento->getQuery()
      ->accessCheck(FALSE)
      ->condition('pergunta_id', $pergunta->id())
      ->condition('chave_eleitor', $chave)
      ->execute();

    if (!$ids) {
      return 0;
    }

    $votos = $armazenamento->loadMultiple($ids);

    $transacao = $this->database->startTransaction();
    try {
      foreach ($votos as $voto) {
        // Decrementa a contagem da opção sem permitir valor negativo.
        $this->database->update('votacao_contagem')
          ->condition('opcao_id', (int) $voto->getOpcaoId())
          ->expression('votos', 'CASE WHEN votos > 0 THEN votos - 1 ELSE 0 END')
          ->execute();
      }
      $armazenamento->delete($votos);
    }
    catch (\Throwable $e) {
      $transacao->rollBack();
      $this->logger->error('Falha ao limpar voto: @msg', ['@msg' => $e->getMessage()]);
      throw $e;
    }
    unset($transacao);

    $this->cacheTagsInvalidator->invalidateTags(['votacao_pergunta:' . $pergunta->id()]);
    $this->logger->notice('Voto(s) removido(s) para teste: pergunta @p, eleitor @e (@n voto(s)).', [
      '@p' => $pergunta->id(),
      '@e' => $chave,
      '@n' => count($votos),
    ]);

    return count($votos);
  }

  /**
   * {@inheritdoc}
   */
  public function obterResultados(PerguntaInterface $pergunta): array {
    $cid = 'votacao:resultados:' . $pergunta->id();
    $cacheado = $this->cache->get($cid);
    if ($cacheado) {
      return $cacheado->data;
    }

    $contagens = $this->database->select('votacao_contagem', 'c')
      ->fields('c', ['opcao_id', 'votos'])
      ->condition('c.pergunta_id', (int) $pergunta->id())
      ->execute()
      ->fetchAllKeyed();

    $total = array_sum(array_map('intval', $contagens));
    $opcoes = [];
    foreach ($pergunta->getOpcoes() as $opcao) {
      $votos = (int) ($contagens[$opcao->id()] ?? 0);
      $opcoes[] = [
        'opcao_id' => (int) $opcao->id(),
        'titulo' => $opcao->getTitulo(),
        'votos' => $votos,
        'percentual' => $total > 0 ? round($votos * 100 / $total, 2) : 0.0,
      ];
    }

    $resultado = ['total' => $total, 'opcoes' => $opcoes];
    $this->cache->set($cid, $resultado, Cache::PERMANENT, ['votacao_pergunta:' . $pergunta->id()]);

    return $resultado;
  }

  /**
   * Valida que a opção existe e pertence à pergunta.
   */
  private function validarOpcao(PerguntaInterface $pergunta, int $opcaoId): OpcaoInterface {
    if ($opcaoId <= 0) {
      throw new OpcaoInvalidaException();
    }
    $opcao = $this->entityTypeManager->getStorage('votacao_opcao')->load($opcaoId);
    if (!$opcao instanceof OpcaoInterface || $opcao->getPerguntaId() !== (int) $pergunta->id()) {
      throw new OpcaoInvalidaException();
    }
    return $opcao;
  }

  /**
   * Obtém ou gera o token anônimo persistido na sessão do navegador.
   */
  private function tokenAnonimo(): string {
    $request = $this->requestStack->getCurrentRequest();
    $session = $request?->getSession();
    if ($session === NULL) {
      // Sem sessão disponível: usa o IP como último recurso (best-effort).
      return Crypt::hashBase64('ip:' . $this->ipAtual());
    }
    $token = $session->get('votacao_anon_token');
    if (!is_string($token) || $token === '') {
      $token = Crypt::randomBytesBase64(32);
      $session->set('votacao_anon_token', $token);
    }
    return Crypt::hashBase64($token);
  }

  /**
   * Retorna o IP do cliente.
   */
  private function ipAtual(): string {
    return (string) ($this->requestStack->getCurrentRequest()?->getClientIp() ?? '');
  }

  /**
   * Retorna um hash do ID de sessão (auditoria; nunca o ID em texto puro).
   */
  private function hashSessao(): string {
    $session = $this->requestStack->getCurrentRequest()?->getSession();
    $id = $session?->getId() ?? '';
    return $id !== '' ? hash('sha256', $id) : '';
  }

}
