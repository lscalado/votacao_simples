<?php

/**
 * @file
 * Semente de dados para os testes de carga (Locust).
 *
 * Cria uma pergunta com opções e um pool de usuários autenticados,
 * gravando as credenciais em tests/load/users.csv.
 *
 * Uso:
 *   lando drush scr tests/load/seed_dados.php
 *   QTD_USUARIOS=200 lando drush scr tests/load/seed_dados.php
 */

use Drupal\user\Entity\User;
use Drupal\user\RoleInterface;

$qtd = (int) (getenv('QTD_USUARIOS') ?: 100);
$senha = getenv('SENHA_CARGA') ?: 'carga123';
$etm = \Drupal::entityTypeManager();

// Garante permissões necessárias para autenticados e anônimos.
$grant = function (string $rid, array $perms): void {
  if ($papel = \Drupal::entityTypeManager()->getStorage('user_role')->load($rid)) {
    foreach ($perms as $p) {
      $papel->grantPermission($p);
    }
    $papel->save();
  }
};
$grant(RoleInterface::AUTHENTICATED_ID, ['acessar api votacao', 'votar em perguntas', 'ver resultados']);
$grant(RoleInterface::ANONYMOUS_ID, ['acessar api votacao', 'votar em perguntas', 'ver resultados']);

// Cria (ou reutiliza) a pergunta de carga.
$existentes = $etm->getStorage('votacao_pergunta')->loadByProperties(['titulo' => 'Pergunta de carga']);
$pergunta = $existentes ? reset($existentes) : NULL;
if (!$pergunta) {
  $pergunta = $etm->getStorage('votacao_pergunta')->create([
    'titulo' => 'Pergunta de carga',
    'descricao' => 'Pergunta usada nos testes de carga com Locust.',
    'exibir_resultados' => TRUE,
    'permitir_anonimo' => TRUE,
    'status' => TRUE,
  ]);
  $pergunta->save();

  foreach (['Opção A', 'Opção B', 'Opção C', 'Opção D'] as $peso => $titulo) {
    $etm->getStorage('votacao_opcao')->create([
      'pergunta_id' => $pergunta->id(),
      'titulo' => $titulo,
      'peso' => $peso,
    ])->save();
  }
}

$opcaoIds = array_map(static fn ($o) => (int) $o->id(), $pergunta->getOpcoes());

// Cria o pool de usuários.
$linhas = ["username,password"];
for ($i = 0; $i < $qtd; $i++) {
  $nome = 'carga_' . $i;
  $usuarios = $etm->getStorage('user')->loadByProperties(['name' => $nome]);
  if (!$usuarios) {
    $usuario = User::create([
      'name' => $nome,
      'pass' => $senha,
      'status' => 1,
    ]);
    $usuario->addRole(RoleInterface::AUTHENTICATED_ID);
    $usuario->save();
  }
  $linhas[] = $nome . ',' . $senha;
}

$caminho = DRUPAL_ROOT . '/../tests/load/users.csv';
file_put_contents($caminho, implode("\n", $linhas) . "\n");

echo "Pergunta UUID: " . $pergunta->uuid() . "\n";
echo "Opções: " . implode(',', $opcaoIds) . "\n";
echo "Usuários criados: {$qtd} (senha: {$senha})\n";
echo "Credenciais: {$caminho}\n";
echo "\nExporte para o Locust:\n";
echo "  export LOCUST_UUID=" . $pergunta->uuid() . "\n";
echo "  export LOCUST_OPCOES=" . implode(',', $opcaoIds) . "\n";
