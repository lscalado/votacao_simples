<?php

/**
 * @file
 * Validação de integridade após os testes de carga.
 *
 * Verifica que:
 *  - A soma de votacao_contagem == total de votos em votacao_voto.
 *  - Não há duplicados por (pergunta_id, chave_eleitor).
 *
 * Uso: lando drush scr tests/load/validacao_pos_carga.php
 */

$db = \Drupal::database();

$totalVotos = (int) $db->select('votacao_voto', 'v')->countQuery()->execute()->fetchField();

$totalContagem = (int) $db->query('SELECT COALESCE(SUM(votos), 0) FROM {votacao_contagem}')->fetchField();

$duplicados = $db->query(
  'SELECT pergunta_id, chave_eleitor, COUNT(*) AS n
   FROM {votacao_voto}
   GROUP BY pergunta_id, chave_eleitor
   HAVING n > 1'
)->fetchAll();

echo "Total de votos (votacao_voto):      {$totalVotos}\n";
echo "Soma de contagem (votacao_contagem): {$totalContagem}\n";
echo "Eleitores duplicados:                " . count($duplicados) . "\n";

$ok = ($totalVotos === $totalContagem) && (count($duplicados) === 0);
echo $ok ? "\nINTEGRIDADE OK\n" : "\nFALHA DE INTEGRIDADE\n";

if (!$ok && $duplicados) {
  foreach ($duplicados as $linha) {
    echo "  pergunta {$linha->pergunta_id} eleitor {$linha->chave_eleitor}: {$linha->n} votos\n";
  }
}
