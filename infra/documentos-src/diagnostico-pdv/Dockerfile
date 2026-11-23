# Compila o binario do desafio "Diagnostico PDV" (format string / %n) e o
# serve remotamente via pwn-chal (ynetd), em vez de depender do jogador
# baixar e rodar o binario na propria maquina. Ver DIAGNOSTICO-PWN-CHAL.md
# na raiz do repositorio para o desenho completo.
#
# Estagio 1: compila o binario 32-bit exatamente como build.sh faz.
FROM debian:bookworm-slim AS build
RUN apt-get update \
    && apt-get install -y --no-install-recommends gcc gcc-multilib libc6-dev-i386 \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /src
COPY infra/documentos-src/diagnostico-pdv/diagnostico-pdv.c .
RUN gcc -m32 -no-pie -fno-pie -o diagnostico-sensor-pdv9999.bin diagnostico-pdv.c

# Estagio 2: imagem que efetivamente serve o binario numa porta TCP.
FROM theflash2k/pwn-chal:x86
COPY --from=build /src/diagnostico-sensor-pdv9999.bin /app/diagnostico-sensor-pdv9999.bin
COPY infra/documentos-src/diagnostico-pdv/entrypoint-flag.sh /entrypoint-flag.sh
RUN chmod +x /entrypoint-flag.sh
ENV CHAL_NAME=diagnostico-sensor-pdv9999.bin
ENV PORT=9999
ENTRYPOINT ["/entrypoint-flag.sh"]
