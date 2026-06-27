<?php

declare(strict_types=1);

namespace Drupal\votacao;

use Drupal\Core\Session\AccountInterface;
use Drupal\votacao\Entity\PerguntaInterface;
use Drupal\votacao\Entity\VotoInterface;

/**
 * Contrato do serviço de regras de negócio da votação.
 */
interface GerenciadorDeVotacaoInterface {

  /**
   * Indica se a votação está habilitada globalmente.
   */
  public function votacaoHabilitada(): bool;

  /**
   * Retorna perguntas, opcionalmente apenas as habilitadas, com paginação.
   *
   * @return \Drupal\votacao\Entity\PerguntaInterface[]
   *   Lista de perguntas.
   */
  public function obterPerguntas(bool $somenteHabilitadas = TRUE, int $pagina = 0, int $porPagina = 50): array;

  /**
   * Carrega uma pergunta pelo seu UUID (identificador público).
   */
  public function obterPergunta(string $uuid): ?PerguntaInterface;

  /**
   * Calcula a chave única do eleitor para a pergunta.
   *
   * Autenticado: "uid:<n>". Anônimo: "anon:<token-de-sessao>".
   */
  public function chaveDoEleitor(PerguntaInterface $pergunta, AccountInterface $usuario): string;

  /**
   * Indica se o eleitor (pela chave) já votou na pergunta.
   */
  public function jaVotou(PerguntaInterface $pergunta, string $chaveEleitor): bool;

  /**
   * Registra um voto de forma atômica e segura.
   *
   * @throws \Drupal\votacao\Exception\VotacaoException
   *   Quando a votação está indisponível, a opção é inválida, o eleitor já
   *   votou ou o limite por IP foi excedido.
   */
  public function registrarVoto(PerguntaInterface $pergunta, int $opcaoId, AccountInterface $usuario): VotoInterface;

  /**
   * Remove o(s) voto(s) do eleitor numa pergunta e ajusta a contagem.
   *
   * Pensado como fallback de teste: permite que uma conta administrativa
   * refaça o fluxo de votação do início sem manipular o banco manualmente.
   *
   * @return int
   *   Quantidade de votos removidos.
   */
  public function limparVoto(PerguntaInterface $pergunta, AccountInterface $usuario): int;

  /**
   * Retorna os resultados agregados de uma pergunta.
   *
   * @return array
   *   Estrutura com 'total' (int) e 'opcoes' (lista de
   *   ['opcao_id', 'titulo', 'votos', 'percentual']).
   */
  public function obterResultados(PerguntaInterface $pergunta): array;

}
