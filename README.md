# Sistema de Votação Simples (Drupal 11)

Sistema de votação implementado em Drupal 11 com entidades de conteúdo
customizadas (sem usar `node`), interface administrativa, fluxo de voto no CMS,
API REST escrita à mão (sem JSON:API), relatórios, observabilidade, concorrência
segura e testes automatizados. Este arquivo reúne tudo o que é preciso para
instalar, usar e avaliar o sistema, incluindo as decisões de design, o
endurecimento de segurança e as vulnerabilidades testadas.

## Stack

Drupal 11.3 sobre PHP 8.3, MySQL 8 e Apache 2.4. O ambiente local roda em
[Lando](https://lando.dev/), e a administração usa o tema Gin.

## Arquitetura e separação de módulos

São dois módulos custom em `web/modules/custom/`, com papéis bem distintos.

| Módulo        | Responsabilidade                                                           |
|---------------|----------------------------------------------------------------------------|
| `votacao`     | Entidades, interface administrativa, fluxo de voto no CMS, relatórios, o serviço de regras e o controle de acesso. |
| `votacao_api` | Endpoints REST manuais (`/api/votacao`), apoiados no serviço de domínio.   |

A separação foi proposital. Manter toda a regra de negócio dentro do serviço
`votacao.gerenciador` faz com que o CMS e a API se comportem exatamente da mesma
maneira, sem lógica duplicada nem risco de divergência entre os canais. Também
reduz a superfície de ataque, já que quem não precisa da API não habilita o
submódulo, e a permissão de acesso à API fica separada das demais. Como bônus, a
API pode evoluir ou ser trocada sem tocar no núcleo.

A escolha por uma API manual, no lugar do JSON:API, segue a mesma linha. Ela
expõe apenas o que interessa (o UUID público, as opções e os resultados) sem
revelar a estrutura interna das entidades, e deixa explícitos no controller os
pontos sensíveis de segurança: a validação de entrada, o CSRF, o limite por IP, o
formato de erro e a ausência de campos de auditoria.

## Modelo de dados

O modelo tem quatro estruturas. Três são entidades de conteúdo customizadas. A
`votacao_pergunta` guarda `titulo`, `descricao`, `exibir_resultados`,
`permitir_anonimo`, `status` e as datas de criação e alteração, e o `uuid` é o
identificador público usado na API. A `votacao_opcao` tem `pergunta_id`,
`titulo`, `descricao`, `imagem` (campo `managed_file`) e `peso`. A `votacao_voto`
registra `pergunta_id`, `opcao_id`, `uid`, `chave_eleitor`, `ip`, o hash da
`sessao` e a data de criação. A quarta estrutura é a tabela `votacao_contagem`,
criada via `hook_schema`, que mantém o total de votos por opção.

A decisão mais importante aqui foi denormalizar a contagem. Em vez de rodar um
`COUNT(*)` sobre a tabela de votos a cada leitura de resultado, caro e sujeito a
contenção sob volume, mantemos um contador agregado por opção e o incrementamos
no mesmo passo do voto. A leitura de resultados vira um `SELECT` simples e
cacheável. A linha de contagem nasce com valor zero no `hook_entity_insert` da
opção, o que evita a corrida de "linha inexistente" no primeiro voto.

## Camada de serviço

Toda a regra de negócio vive em um único serviço, `GerenciadorDeVotacao`, atrás
da interface `GerenciadorDeVotacaoInterface`. É ele quem decide se a votação está
aberta, no nível global e no da pergunta, calcula a chave do eleitor, verifica
duplicidade, aplica o limite por IP, persiste o voto junto da contagem de forma
atômica, devolve os resultados em cache e remove um voto quando o administrador
precisa refazer o fluxo de teste. Os controllers do CMS e da API ficam magros:
validam o transporte, chamam o serviço e formatam a saída.

A unicidade do voto se apoia em uma chave de eleitor sempre derivada no servidor.
Para um usuário autenticado ela é `uid:<id>`. Para um anônimo é `anon:<hash>` de
um token aleatório guardado na sessão, com recurso ao hash do IP quando não há
sessão disponível. O cliente nunca informa a própria identidade, e qualquer `uid`
que venha no corpo da requisição é ignorado.

## Integridade e concorrência

Votação é um cenário clássico de corrida, com o mesmo usuário disparando
requisições concorrentes, então a integridade é garantida em camadas. A garantia
forte e definitiva é a chave única `(pergunta_id, chave_eleitor)` no banco,
definida em `VotoStorageSchema`. Em volta dela há uma transação que envolve a
inserção do voto e o incremento da contagem, e o incremento é feito de forma
atômica com `MERGE ... expression('votos', 'votos + 1')`, sem o ciclo
ler-modificar-escrever em PHP que abriria espaço para perdas de atualização.

Se duas requisições do mesmo eleitor passarem pela checagem prévia ao mesmo
tempo, a segunda esbarra na chave única: a transação sofre rollback e o serviço
responde `JaVotouException` (HTTP 409). A checagem `jaVotou()` feita antes existe
só para melhorar a experiência; a verdade está no índice único.

## Desempenho

A contagem denormalizada faz a leitura de resultados custar O(opções) em vez de
O(votos). Os resultados ainda são guardados em cache e invalidados pela tag
`votacao_pergunta:<id>` no momento do voto. Há índices onde importam: chave
primária em `opcao_id`, índice por `pergunta_id` na contagem e índice por `ip` na
tabela de votos, este último para alimentar os relatórios de anomalia. As
listagens são paginadas com teto de cem itens por página.

## Nomenclatura em português

Classes, métodos e arquivos usam português (`GerenciadorDeVotacao`,
`registrarVoto`, `ControladorDaApi` e assim por diante). Os limites do framework
são respeitados: nomes de máquina de entidades, permissões e rotas seguem o
padrão do Drupal, em ASCII e snake_case, e os identificadores públicos da API são
neutros.

## Setup

```bash
# 1. Subir o ambiente
lando start

# 2. Instalar dependências
lando composer install

# 3a. Importar o dump do banco (recomendado)
lando db-import db/dump.sql.gz

# 3b. OU instalar do zero e habilitar os módulos
lando drush site:install -y
lando drush en votacao votacao_api -y

# 4. Limpar cache
lando drush cr

# 5. (Opcional) Criar perguntas de exemplo, de forma idempotente
lando drush php:script scripts/seed_exemplos.php
```

O dump incluído em `db/dump.sql.gz` já traz um site configurado. Para entrar na
administração, use a conta padrão do usuário 1:

| Campo    | Valor      |
|----------|------------|
| Usuário  | `leonardo` |
| Senha    | `calado`   |

Acesse `https://votacaosimples.lndo.site/user/login` (ou a URL que o
`lando info` mostrar) e faça login com essas credenciais. Quem preferir um link
de uso único pode gerar um com `lando drush uli --name=leonardo`. Esse usuário
só existe no caminho 3a (importação do dump); se você instalar do zero pelo
passo 3b, crie uma conta administrativa durante o `site:install` ou com
`lando drush user:create`.

O `web/sites/default/settings.php` já vem versionado e configurado com as
credenciais do serviço MySQL do Lando (banco, usuário e senha `drupal11`, host
`database`), que só resolvem dentro dos contêineres. A importação usa
`lando db-import`, que fala direto com o serviço do banco e dispensa o bootstrap
do Drupal. O comando `lando drush sql:cli` é evitado aqui porque o cliente
MariaDB recente tenta TLS e rejeita o certificado autoassinado do MySQL 8; se
precisar de um shell SQL, use `lando mysql`.

## Permissões

| Permissão              | Uso                                                       |
|------------------------|-----------------------------------------------------------|
| `administrar votacao`  | Criar, editar e excluir perguntas, configurar e usar o fallback de teste. |
| `votar em perguntas`   | Acessar `/votacao/{id}` e registrar votos (CMS e API).    |
| `ver resultados`       | Ver os relatórios administrativos e resultados ocultos.   |
| `acessar api votacao`  | Consumir os endpoints da API.                             |

Para habilitar o voto anônimo na web ou na API, conceda `votar em perguntas` (e
`acessar api votacao`, no caso da API) ao papel anônimo e marque
`permitir_anonimo` na pergunta.

## Interface administrativa

A listagem de perguntas fica em `/admin/votacao/perguntas`, com status, número de
opções, total de votos, as operações de cada linha e a ação "Adicionar pergunta".
A edição da pergunta traz as opções inline, numa tabela com tabledrag, AJAX para
adicionar ou remover linhas e upload de imagem, além das abas de visibilidade e
acesso. Os relatórios ficam em `/admin/votacao/relatorios`, com a visão geral e o
detalhe por pergunta (percentual por opção, distribuição temporal, anomalia por
IP e exportação CSV). E `/admin/votacao/configuracoes` permite ligar ou desligar
a votação global e definir os padrões de novas perguntas.

## Fluxo de voto no CMS

A página `/votacao/{id}` mostra a pergunta com as opções e o formulário de voto.
Depois que o usuário vota, ou se ele já tinha votado, a página exibe os
resultados conforme a configuração `exibir_resultados`.

Como o voto é único, um administrador não conseguiria reexecutar o fluxo para
testá-lo sem mexer no banco. Por isso, quem tem a permissão `administrar votacao`
vê, depois de votar, o botão "Limpar meu voto (teste de administrador)". Ele
remove o voto da conta atual, ajusta a contagem e libera o fluxo para ser refeito
do início. A rota `/votacao/{id}/limpar-meu-voto` é restrita por permissão e
protegida por token CSRF, roda em transação, nunca deixa o contador negativo e
jamais toca em votos de terceiros.

## API REST (`/api/votacao`)

A autenticação é por Basic Auth ou por cookie de sessão, e o formato é
`?_format=json`. As perguntas são endereçadas por UUID, e não pelo ID interno
sequencial, o que reduz a enumeração e o risco de acesso direto a objeto (BOLA).

| Método | Caminho                            | Permissão(ões)                               | Observações |
|--------|------------------------------------|----------------------------------------------|-------------|
| GET    | `/api/votacao/perguntas`           | `acessar api votacao`                        | paginado (`pagina`, `por_pagina` até 100) |
| GET    | `/api/votacao/perguntas/{uuid}`    | `acessar api votacao`                        | pergunta com as opções |
| POST   | `/api/votacao/perguntas/{uuid}/voto` | `acessar api votacao` e `votar em perguntas` | corpo `{ "opcao": <id> }`; CSRF no fluxo por cookie |
| GET    | `/api/votacao/perguntas/{uuid}/resultados` | `acessar api votacao`                | 403 se ocultos e sem `ver resultados` |

A rota de voto usa `_permission: 'acessar api votacao,votar em perguntas'`. A
vírgula significa "E", exigindo as duas permissões. Usar o sinal de mais (que no
Drupal significa "OU") seria uma falha de autorização, e foi exatamente o bug
encontrado e corrigido no endurecimento, descrito mais abaixo.

```bash
curl -u eleitor:senha123 -X POST \
  -H "Content-Type: application/json" \
  -d '{"opcao": 1}' \
  "https://votacaosimples.lndo.site/api/votacao/perguntas/<uuid>/voto?_format=json"
```

Com Basic Auth não é preciso token CSRF. No fluxo por cookie de sessão, o POST
exige o cabeçalho `X-CSRF-Token`, obtido em `/session/token`.

Um voto aceito devolve HTTP 201 com `{ "sucesso": true }`. Os erros vêm sempre no
mesmo formato, sem detalhes internos:

```json
{ "erro": { "codigo": "ja_votou", "mensagem": "Este eleitor já votou nesta pergunta." } }
```

| Código                  | HTTP |
|-------------------------|------|
| `nao_encontrada`        | 404  |
| `json_invalido`         | 400  |
| `opcao_invalida`        | 422  |
| `votacao_desabilitada`  | 403  |
| `anonimo_nao_permitido` | 403  |
| `ja_votou`              | 409  |
| `limite_excedido`       | 429  |
| `resultados_ocultos`    | 403  |

A coleção [`postman/votacao.postman_collection.json`](postman/votacao.postman_collection.json)
cobre os quatro endpoints com exemplos de autenticação e payload, e traz testes
de status em cada requisição. Pode ser executada no Postman ou pelo newman.

## Segurança e endurecimento

O trabalho de segurança teve como referência o
[OWASP API Security Top 10](https://owasp.org/API-Security/).

A autorização acontece sempre no servidor, e não fica só na definição da rota.
Toda rota exige permissão explícita, e a rota de voto exige as duas permissões em
conjunto. A identidade do eleitor é derivada da sessão ou do `uid`, então campos
de identidade vindos do cliente são descartados.

A entrada é validada de forma estrita. O corpo JSON é limitado a 10 KB, o campo
`opcao` precisa ser numérico, a opção tem de existir e pertencer à pergunta, e o
UUID é validado por expressão regular antes de qualquer carga ao banco. Os fluxos
por cookie exigem o cabeçalho `X-CSRF-Token`, e o serviço `flood` aplica um limite
de votos por IP, respondendo 429 quando a janela é estourada.

As respostas foram pensadas para não vazar nada. O formato de erro é padronizado
e genérico, sem stack trace nem detalhes internos, e em produção a verbosidade
fica em `hide`. Os campos de auditoria `ip`, `sessao`, `chave_eleitor` e `uid`
nunca aparecem no JSON, e resultados marcados como ocultos não revelam sequer o
total. Cada rota restringe método e formato, então um método indevido recebe 405.

Cada regra de negócio violada lança uma exceção específica que carrega o status
HTTP sugerido e um código de erro curto e estável, expostos por `getStatusHttp()`
e `getCodigoErro()`. Isso desacopla o domínio do transporte: API e CMS traduzem o
mesmo código para a resposta adequada sem repetir lógica.

| Exceção                        | HTTP | Código                  |
|--------------------------------|------|-------------------------|
| `VotacaoDesabilitadaException` | 403  | `votacao_desabilitada`  |
| `AnonimoNaoPermitidoException` | 403  | `anonimo_nao_permitido` |
| `OpcaoInvalidaException`       | 422  | `opcao_invalida`        |
| `JaVotouException`             | 409  | `ja_votou`              |
| `LimiteExcedidoException`      | 429  | `limite_excedido`       |

## Vulnerabilidades testadas e exploradas

A suíte
[`SegurancaDaApiTest`](web/modules/custom/votacao_api/tests/src/Functional/SegurancaDaApiTest.php)
tem um caso por vetor de ataque. A tabela mapeia cada um ao risco OWASP
correspondente, ao teste e ao resultado esperado.

| #  | Vetor explorado                                          | OWASP API | Teste                         | Resultado |
|----|----------------------------------------------------------|-----------|-------------------------------|-----------|
| 1  | Votar sem permissão                                      | API2/API5 | `testVotoSemPermissaoNegado`  | 401/403 |
| 2  | Votar anônimo onde não é permitido                       | API5      | `testAnonimoBloqueado`        | 403 |
| 3  | Forjar `uid` no corpo (mass assignment)                  | API3/API1 | `testUidForjadoIgnorado`      | 201, voto do autenticado |
| 4  | Votar em opção de outra pergunta ou inexistente (BOLA)   | API1      | `testOpcaoInvalida422`        | 422 |
| 5  | Enviar JSON malformado ou tipo inválido                  | API8      | `testEntradaInvalida`         | 400 / 422 |
| 6  | Voto duplicado (abuso de fluxo de negócio)               | API6      | `testVotoDuplicado409`        | 409 |
| 7  | Ler resultados ocultos                                   | API3      | `testResultadosOcultos`       | 403, sem total |
| 8  | Exfiltrar auditoria (`ip`, `sessao`, `chave_eleitor`)    | API3      | `testNaoVazaAuditoria`        | campos ausentes |
| 9  | Método HTTP indevido (GET no endpoint de voto)           | API8      | `testMetodoNaoPermitido`      | 405 |
| 10 | CSRF via cookie                                          | API5      | `testCsrfPorCookie`           | 403 sem token; 201 com token |

Dois problemas reais apareceram durante o endurecimento e foram corrigidos. O
primeiro era uma autorização frouxa na rota de voto: ela usava
`_permission: 'acessar api votacao+votar em perguntas'`, e no Drupal o sinal de
mais significa "OU", não "E". Bastava ter uma das permissões para votar, o que
permitia a um perfil com apenas a leitura registrar votos. A correção trocou o
sinal pela vírgula, que exige as duas permissões, e está coberta pelos casos 1 e
2. O segundo problema era consequência do primeiro: o papel anônimo com a
permissão de leitura conseguia votar mesmo em perguntas sem voto anônimo. A mesma
correção, somada à checagem de regra no serviço (`AnonimoNaoPermitidoException`),
fechou a brecha, validada por `testAnonimoBloqueado`.

Dois vetores do OWASP não se aplicam ao escopo: SSRF (API7) e consumo inseguro de
APIs de terceiros (API10), porque o módulo não busca recursos externos nem
consome serviços de fora.

Os testes de usabilidade com navegador real (Playwright sobre Chromium) ainda
revelaram dois defeitos que os testes sem JavaScript não capturavam, e ambos
foram corrigidos. O upload de imagem da opção retornava HTTP 500 porque o código
usava a chave legada `file_validate_extensions`, removida no Drupal 11; passamos a
usar a constraint `FileExtension`. O detalhe do relatório também retornava 500: o
`GROUP BY` com a expressão `FLOOR(...)` era corrompido pela forma como o Drupal
cita identificadores, então a agregação por dia foi reescrita em PHP, portável
entre MySQL e SQLite.

## Observabilidade

O canal de log dedicado `votacao` (visível em `admin/reports/dblog`) registra o
voto registrado, o voto duplicado, a tentativa com a votação desabilitada, o voto
anônimo bloqueado, o estouro do limite por IP e os erros. O identificador de
sessão é sempre gravado como hash SHA-256, nunca em texto puro.

```bash
lando drush watchdog:show --type=votacao --count=50
```

## Testes automatizados (PHPUnit)

A cobertura está distribuída por tipo. Os testes de unidade (em
`votacao/tests/src/Unit`) exercitam os gates e as validações do serviço. Os de
kernel (`votacao/tests/src/Kernel`) cobrem registro e contagem, a unicidade no
banco e a limpeza de voto. Os funcionais (`votacao/tests/src/Functional`)
percorrem o fluxo no CMS, o formulário administrativo, o upload, os relatórios e o
fallback. A segurança da API tem suíte própria em
`votacao_api/tests/src/Functional/SegurancaDaApiTest.php`. Requer
`drupal/core-dev`, já instalado em dev.

```bash
# Unit + Kernel
lando ssh -c 'cd /app/web/core && SIMPLETEST_DB="mysql://drupal11:drupal11@database/drupal11" \
  php ../../vendor/bin/phpunit -c phpunit.xml.dist \
  ../modules/custom/votacao/tests/src/Unit ../modules/custom/votacao/tests/src/Kernel'

# Functional (CMS + segurança da API)
lando ssh -c 'cd /app/web/core && SIMPLETEST_DB="mysql://drupal11:drupal11@database/drupal11" \
  SIMPLETEST_BASE_URL="http://localhost" BROWSERTEST_OUTPUT_DIRECTORY="/tmp" \
  php ../../vendor/bin/phpunit -c phpunit.xml.dist \
  ../modules/custom/votacao/tests/src/Functional \
  ../modules/custom/votacao_api/tests/src/Functional'
```

## Testes de carga (Locust)

A suíte em `tests/load/` valida o throughput e a integridade sob concorrência,
atendendo ao requisito de alto volume. Os cenários são escritos em Python e
exercitam a API como caixa-preta HTTP.

```bash
# Pré-requisitos: site no ar e Locust instalado
lando start
python3 -m venv .venv && source .venv/bin/activate
pip install -r tests/load/requirements.txt

# 1. Semear a pergunta de carga, o pool de usuários e o tests/load/users.csv
QTD_USUARIOS=200 lando drush scr tests/load/seed_dados.php
# o script imprime o UUID da pergunta e os IDs das opções:
export LOCUST_UUID=<uuid-impresso>
export LOCUST_OPCOES=<ids-impressos>   # ex.: 1,2,3,4

# 2a. Throughput: eleitores distintos, um voto cada
locust -f tests/load/locustfile.py --host https://votacaosimples.lndo.site \
    --headless -u 200 -r 40 -t 2m EleitorUnico

# 2b. Contenção e integridade: o mesmo eleitor concorrente.
#     Espera-se exatamente um voto aceito (201) e os demais respondendo 409.
locust -f tests/load/locustfile.py --host https://votacaosimples.lndo.site \
    --headless -u 50 -r 50 -t 30s Contencao

# 3. Validar a integridade pós-carga: SUM(votacao_contagem) == COUNT(votacao_voto)
#    e ausência de eleitores duplicados.
lando drush scr tests/load/validacao_pos_carga.php
```

A interface web do Locust fica disponível em <http://localhost:8089> quando o
`--headless` é omitido.

## Testes de usabilidade (Playwright)

Os scripts em `tests/usabilidade/` exercitam os fluxos em um navegador Chromium
headless, com captura de tela em cada etapa. Ao contrário dos testes funcionais
(BrowserKit, sem JS), aqui o JavaScript real do Drupal roda, o que cobre o AJAX
inline de opções e o auto-upload de imagens do `managed_file`. Cada script recebe
um link de login de uso único gerado pelo Drush, evitando guardar senhas.

```bash
# Pré-requisitos
python3 -m venv .venv
.venv/bin/pip install playwright
.venv/bin/playwright install chromium
sudo .venv/bin/playwright install-deps chromium
lando start

# Admin: cria pergunta com 3 opções inline e upload de imagem (AJAX real)
export ULI="$(lando drush uli --uid=1 --uri=https://votacaosimples.lndo.site | tail -1)"
.venv/bin/python tests/usabilidade/criar_pergunta.py

# Eleitor: vota no CMS, vê o resultado e tem o segundo voto bloqueado
export ULI_ELEITOR="$(lando drush uli --uid=2 --uri=https://votacaosimples.lndo.site | tail -1)"
export PID=2
.venv/bin/python tests/usabilidade/votar.py

# Admin: relatórios (visão geral e detalhe), exportação CSV e configurações
export ULI="$(lando drush uli --uid=1 --uri=https://votacaosimples.lndo.site | tail -1)"
export PID=2
.venv/bin/python tests/usabilidade/relatorios.py

# Admin: fallback para refazer o fluxo (vota, limpa o voto, revota)
export ULI="$(lando drush uli --uid=1 --uri=https://votacaosimples.lndo.site | tail -1)"
export PID=3
.venv/bin/python tests/usabilidade/fallback_admin.py
```

## Estrutura do projeto

```
votacao_simples/
├── README.md                     # este documento
├── db/dump.sql.gz                # dump do banco para importação
├── postman/                      # coleção da API REST
├── scripts/seed_exemplos.php     # perguntas de exemplo (idempotente)
├── tests/
│   ├── load/                     # suíte Locust e scripts de seed/validação
│   └── usabilidade/              # scripts Playwright
└── web/modules/custom/
    ├── votacao/                  # núcleo: entidades, serviço, UI admin, CMS, relatórios
    └── votacao_api/              # API REST manual
```

## Limitações do voto anônimo

O voto anônimo é uma garantia best-effort: a identidade vem de um token na sessão
somado ao limite por IP. Isso mitiga, mas não elimina, a fraude, já que cookies
podem ser limpos e vários usuários podem compartilhar o mesmo IP atrás de um NAT.
A limitação fica documentada para que a decisão de uso seja consciente.
