#!/bin/bash
# Grava a flag (recebida via env em runtime, nunca embutida na imagem) no
# arquivo que o pwn-chal espera (FLAG_FILE, default /app/flag.txt) antes de
# passar o controle pro entrypoint original da imagem pwn-chal, que aplica
# as permissoes (chown root:ctf, chmod 440) e sobe o ynetd.
set -eu

: "${FLAG:?defina FLAG (normalmente via FUNDO_DE_CAIXA_FLAG no .env)}"

flag_file="${FLAG_FILE:-/app/flag.txt}"
printf '%s' "$FLAG" > "$flag_file"

exec /docker-entrypoint.sh
