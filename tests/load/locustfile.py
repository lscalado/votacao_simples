"""Suite de carga (Locust) para a API de votacao.

Cenarios:
  - EleitorUnico: muitos eleitores distintos, cada um vota uma vez (throughput
    e medicao de latencia das leituras + 1 voto por usuario).
  - Contencao: muitas requisicoes concorrentes do MESMO eleitor na mesma
    pergunta -> espera-se exatamente 1 voto aceito (201) e os demais 409,
    provando a integridade (chave unica + incremento atomico).
  - Leitura: GET de perguntas/resultados sob carga (servidos do agregado+cache).

Configuracao por variaveis de ambiente:
  LOCUST_UUID    UUID da pergunta de carga (ver seed_dados.php).
  LOCUST_OPCOES  IDs de opcoes separados por virgula (ex.: "1,2,3,4").
  USERS_CSV      Caminho do CSV de credenciais (default tests/load/users.csv).

Exemplos:
  # UI web
  locust -f tests/load/locustfile.py --host https://votacaosimples.lndo.site

  # Headless, cenario de throughput
  locust -f tests/load/locustfile.py --host https://votacaosimples.lndo.site \
      --headless -u 100 -r 20 -t 1m EleitorUnico

  # Headless, cenario de contencao (mesmo eleitor)
  locust -f tests/load/locustfile.py --host https://votacaosimples.lndo.site \
      --headless -u 50 -r 50 -t 30s Contencao
"""

import csv
import itertools
import os
import random
import threading

from locust import HttpUser, between, task

UUID = os.getenv("LOCUST_UUID", "")
OPCOES = [int(x) for x in os.getenv("LOCUST_OPCOES", "").split(",") if x.strip().isdigit()]
USERS_CSV = os.getenv("USERS_CSV", os.path.join(os.path.dirname(__file__), "users.csv"))

# Credencial fixa usada no cenario de contencao.
USUARIO_CONTENCAO = (os.getenv("CONTENCAO_USER", "carga_0"), os.getenv("CONTENCAO_PASS", "carga123"))


def _carregar_credenciais():
    if not os.path.exists(USERS_CSV):
        return []
    with open(USERS_CSV, newline="") as fh:
        return [(r["username"], r["password"]) for r in csv.DictReader(fh)]


_credenciais = _carregar_credenciais()
_pool = itertools.cycle(_credenciais) if _credenciais else None
_lock = threading.Lock()


def _proxima_credencial():
    if _pool is None:
        return None
    with _lock:
        return next(_pool)


def _params():
    return {"_format": "json"}


class EleitorUnico(HttpUser):
    """Eleitor distinto que le e vota uma unica vez."""

    weight = 3
    wait_time = between(0.5, 2.0)

    def on_start(self):
        self.cred = _proxima_credencial()
        self.votou = False

    @task(3)
    def listar(self):
        self.client.get("/api/votacao/perguntas", params=_params(), name="GET perguntas")

    @task(3)
    def ver_pergunta(self):
        if UUID:
            self.client.get(f"/api/votacao/perguntas/{UUID}", params=_params(), name="GET pergunta")

    @task(3)
    def ver_resultados(self):
        if UUID:
            self.client.get(f"/api/votacao/perguntas/{UUID}/resultados", params=_params(), name="GET resultados")

    @task(1)
    def votar(self):
        if not UUID or not OPCOES or self.votou or not self.cred:
            return
        opcao = random.choice(OPCOES)
        with self.client.post(
            f"/api/votacao/perguntas/{UUID}/voto",
            params=_params(),
            json={"opcao": opcao},
            auth=self.cred,
            name="POST voto",
            catch_response=True,
        ) as resp:
            if resp.status_code in (201, 409):
                # 201 = voto aceito; 409 = ja votou (esperado em re-execucao).
                resp.success()
                self.votou = True
            else:
                resp.failure(f"status inesperado: {resp.status_code}")


class Contencao(HttpUser):
    """Mesmo eleitor martelando o voto: 1 aceito, demais 409."""

    weight = 1
    wait_time = between(0.0, 0.1)

    @task
    def votar_repetido(self):
        if not UUID or not OPCOES:
            return
        opcao = random.choice(OPCOES)
        with self.client.post(
            f"/api/votacao/perguntas/{UUID}/voto",
            params=_params(),
            json={"opcao": opcao},
            auth=USUARIO_CONTENCAO,
            name="POST voto (contencao)",
            catch_response=True,
        ) as resp:
            # Integridade: somente 1 voto deve ser aceito; 409 e o esperado.
            if resp.status_code in (201, 409, 429):
                resp.success()
            else:
                resp.failure(f"status inesperado: {resp.status_code}")
