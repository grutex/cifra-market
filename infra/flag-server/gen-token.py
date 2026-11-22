"""Imprime o array C do token ofuscado com chave rolante.

Uso: python3 gen-token.py <token>

A chave muda a cada byte (não é um XOR fixo de 1 byte, que ferramentas como
CyberChef resolvem em segundos por força bruta/análise de frequência). O
decodificador espelhado fica em diagnostico-pdv.c (decode_token).
"""
import sys


def encode(data: bytes) -> bytes:
    key = 0x5A
    out = bytearray()
    for i, b in enumerate(data):
        out.append(b ^ key)
        key = (key * 131 + 0x2D + i) & 0xFF
    return bytes(out)


enc = encode(sys.argv[1].encode())
print("{" + ",".join(str(b) for b in enc) + "}")
