#!/usr/bin/env python3
"""Simulação local e limitada do desafio Clube Cesar na própria conta de teste.

Coloque este arquivo em tests/ ao lado de coupon_race_pilot.py.
Não salva nem imprime senha. Não usa nem modifica contas de terceiros.
"""
from __future__ import annotations

import argparse
import getpass
import re
from urllib.parse import urlparse

from coupon_race_pilot import LocalClient, parallel_attempt

FLAG = re.compile(r'ESQUENTA\["corrida_promocional":"[0-9a-f]{64}"\]')


def request_ok(client: LocalClient, path: str, method: str = 'GET', body: dict | None = None) -> dict:
    status, payload = client.request(path, method, body)
    if status != 200 or not payload.get('ok') or not isinstance(payload.get('data'), dict):
        raise RuntimeError(f'{method} {path}: HTTP {status}; {payload.get("message", payload)}')
    return payload['data']


def claim(client: LocalClient) -> None:
    prize = request_ok(client, '/api/club/reward', 'POST', {})
    flag = prize.get('flag', '')
    if not isinstance(flag, str) or not FLAG.fullmatch(flag):
        raise RuntimeError('Formato de recompensa inesperado. Verifique a API.')
    print('\nRECOMPENSA LIBERADA NA CONTA!')
    print('Flag da instalação local:', flag)
    print('Abra http://localhost:8081/conta, atualize a página e clique em "Revelar recompensa".')
    print('Os 200 pontos foram preservados para o teste visual.')


def cancel(client: LocalClient) -> None:
    cancelled = request_ok(client, '/api/club/redemption', 'DELETE', {})
    if cancelled.get('campaign_points') != 0 or cancelled.get('redemptions') != 0:
        raise RuntimeError(f'O estorno não zerou a campanha: {cancelled}')
    print(f'Estorno realizado: {cancelled.get("cancelled_points", 0)} pontos.')


def main() -> None:
    parser = argparse.ArgumentParser(description='Simula somente no Cesar Market local com uma conta existente.')
    parser.add_argument('--login', required=True, help='Login da conta local de teste.')
    parser.add_argument('--parallel', type=int, default=6)
    parser.add_argument('--trials', type=int, default=10)
    args = parser.parse_args()
    if args.parallel != 6 or not 1 <= args.trials <= 10:
        parser.error('Para este teste, use 6 solicitações paralelas e até 10 rodadas.')

    base = 'http://127.0.0.1:8081'
    uri = urlparse(base)
    assert uri.hostname in {'127.0.0.1', 'localhost'}

    client = LocalClient(base)
    boot = request_ok(client, '/api/bootstrap')
    client.csrf = boot['csrf']
    password = getpass.getpass('Senha da conta de teste (não será exibida): ')
    status, response = client.request('/api/auth/login', 'POST', {'login': args.login, 'password': password})
    del password
    if status != 200 or not response.get('ok'):
        raise RuntimeError(f'Falha no login: HTTP {status} - {response.get("message", "resposta inesperada")}')
    identity = response['data']['user']
    if identity.get('login') != args.login:
        raise RuntimeError('A sessão retornou um usuário diferente do informado. Interrompendo.')
    print(f'Autenticado: {identity["login"]} (conta local).')

    progress = request_ok(client, '/api/club/points')
    print(f'Estado inicial: {progress["campaign_points"]} pontos; {progress["redemptions"]} resgates.')
    if progress.get('reward_eligible'):
        claim(client)
        return

    if progress['redemptions']:
        answer = input('Cancelar os resgates atuais desta conta para testar a corrida? [s/N] ').strip().lower()
        if answer != 's':
            print('Nenhum resgate foi alterado.')
            return
        cancel(client)

    for round_number in range(1, args.trials + 1):
        responses = parallel_attempt(base, client.fixed_headers(), args.parallel)
        codes = [code for code, _ in responses]
        unexpected = [code for code in codes if code not in (200, 422)]
        if unexpected:
            raise RuntimeError(f'Respostas inesperadas na rodada {round_number}: {codes}. O saldo foi preservado.')
        accepted = codes.count(200)
        progress = request_ok(client, '/api/club/points')
        points = progress['campaign_points']
        if points != accepted * 100 or progress['redemptions'] != accepted:
            raise RuntimeError(f'Estado inconsistente: HTTP={codes}, progresso={progress}')
        print(f'Rodada {round_number}: {accepted} resgate(s) aceito(s), {points} pontos.')
        if progress['reward_eligible']:
            claim(client)
            return
        cancel(client)

    print('\nA corrida não ocorreu nessas rodadas; a conta terminou com 0 pontos promocionais.')
    print('É possível executar novamente o mesmo teste local, sem recriar a conta.')


if __name__ == '__main__':
    main()
