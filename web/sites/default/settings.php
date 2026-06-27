<?php

// Configuração do Drupal para o ambiente local do Lando (recipe drupal11).
// As credenciais são as do serviço MySQL do Lando e só resolvem dentro dos
// contêineres, onde o host do banco se chama "database". Não use estes valores
// em produção.

$databases['default']['default'] = [
  'database' => 'drupal11',
  'username' => 'drupal11',
  'password' => 'drupal11',
  'prefix' => '',
  'host' => 'database',
  'port' => '3306',
  'isolation_level' => 'READ COMMITTED',
  'driver' => 'mysql',
  'namespace' => 'Drupal\\mysql\\Driver\\Database\\mysql',
  'autoload' => 'core/modules/mysql/src/Driver/Database/mysql/',
];

// Salt usado em links de uso único, tokens e CSRF. Este é um valor de
// desenvolvimento; defina um segredo próprio em produção.
$settings['hash_salt'] = 'votacao-simples-lando-dev-hash-salt';

// Diretório de sincronização de configuração (drush cex / cim).
$settings['config_sync_directory'] = 'sites/default/files/config/sync';

// Permite sobrescrever variáveis sem alterar este arquivo, útil para staging e
// produção. O arquivo settings.local.php não é versionado.
if (file_exists($app_root . '/' . $site_path . '/settings.local.php')) {
  include $app_root . '/' . $site_path . '/settings.local.php';
}
