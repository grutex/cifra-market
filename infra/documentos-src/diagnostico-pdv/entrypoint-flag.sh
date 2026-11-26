set -eu

: "${FLAG:?defina FLAG (normalmente via FUNDO_DE_CAIXA_FLAG no .env)}"

flag_file="${FLAG_FILE:-/app/flag.txt}"
printf '%s' "$FLAG" > "$flag_file"
chmod 0444 "$flag_file"

exec socat TCP-LISTEN:9999,reuseaddr,fork EXEC:/app/diagnostico-sensor-pdv9999.bin,su=ctf
