<?php

/**
 * @file
 * Cria perguntas de exemplo para a votação (idempotente).
 *
 * Uso:
 *   lando drush php:script scripts/seed_exemplos.php
 *
 * Perguntas já existentes (mesmo título) são ignoradas.
 */

declare(strict_types=1);

use Drupal\votacao\Entity\Opcao;
use Drupal\votacao\Entity\Pergunta;

/**
 * Cria uma pergunta com suas opções, se ainda não existir.
 */
$criar_pergunta = static function (array $dados): void {
  $armazenamento = \Drupal::entityTypeManager()->getStorage('votacao_pergunta');
  $existentes = $armazenamento->loadByProperties(['titulo' => $dados['titulo']]);
  if ($existentes) {
    echo "= ignorada (já existe): {$dados['titulo']}\n";
    return;
  }

  $pergunta = Pergunta::create([
    'titulo' => $dados['titulo'],
    'descricao' => $dados['descricao'] ?? '',
    'status' => TRUE,
    'exibir_resultados' => $dados['exibir_resultados'] ?? TRUE,
    'permitir_anonimo' => $dados['permitir_anonimo'] ?? FALSE,
  ]);
  $pergunta->save();

  $peso = 0;
  foreach ($dados['opcoes'] as $opcao) {
    Opcao::create([
      'pergunta_id' => $pergunta->id(),
      'titulo' => $opcao[0],
      'descricao' => $opcao[1] ?? '',
      'peso' => $peso++,
    ])->save();
  }

  echo "+ criada: {$dados['titulo']} (id {$pergunta->id()}, " . count($dados['opcoes']) . " opções)\n";
};

$exemplos = [
  [
    'titulo' => 'Qual seu sistema operacional preferido para desenvolver?',
    'descricao' => 'Considerando o seu dia a dia de trabalho.',
    'permitir_anonimo' => TRUE,
    'opcoes' => [
      ['Linux', 'Distribuições como Ubuntu, Fedora, Arch.'],
      ['macOS', 'O sistema da Apple.'],
      ['Windows', 'Com ou sem WSL.'],
    ],
  ],
  [
    'titulo' => 'Qual editor de código você usa no dia a dia?',
    'descricao' => 'Seu ambiente principal de trabalho.',
    'permitir_anonimo' => FALSE,
    'opcoes' => [
      ['VS Code', 'Editor da Microsoft, leve e extensível.'],
      ['JetBrains (PhpStorm/IntelliJ)', 'IDEs completas da JetBrains.'],
      ['Vim / Neovim', 'No terminal, orientado a teclado.'],
      ['Emacs', 'O editor extensível por excelência.'],
    ],
  ],
  [
    'titulo' => 'Qual banco de dados você prefere?',
    'descricao' => 'Para projetos novos, sem restrições externas.',
    'permitir_anonimo' => TRUE,
    'opcoes' => [
      ['PostgreSQL', 'Relacional robusto e cheio de recursos.'],
      ['MySQL / MariaDB', 'Clássico do mundo PHP/Drupal.'],
      ['SQLite', 'Leve, embarcado, ótimo para testes.'],
      ['MongoDB', 'Orientado a documentos.'],
    ],
  ],
  [
    'titulo' => 'Café ou chá durante o expediente?',
    'descricao' => 'A pergunta mais importante do dia.',
    'permitir_anonimo' => TRUE,
    'opcoes' => [
      ['Café', 'O combustível clássico.'],
      ['Chá', 'Para os mais zen.'],
      ['Nenhum', 'Apenas água, obrigado.'],
    ],
  ],
  [
    'titulo' => 'Qual metodologia ágil sua equipe usa?',
    'descricao' => 'A abordagem predominante no seu time.',
    'permitir_anonimo' => FALSE,
    'opcoes' => [
      ['Scrum', 'Sprints, cerimônias e papéis definidos.'],
      ['Kanban', 'Fluxo contínuo e limites de WIP.'],
      ['Scrumban', 'Uma mistura das duas.'],
      ['Nenhuma formal', 'Cada um no seu ritmo.'],
    ],
  ],
];

foreach ($exemplos as $dados) {
  $criar_pergunta($dados);
}

echo "Concluído.\n";
