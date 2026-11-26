FROM debian:bookworm-slim
RUN apt-get update \
    && apt-get install -y --no-install-recommends socat libc6-i386 \
    && rm -rf /var/lib/apt/lists/* \
    && useradd -m -u 1001 ctf
WORKDIR /app
COPY frontend/html/diagnostico-sensor-pdv9999.bin /app/diagnostico-sensor-pdv9999.bin
COPY infra/documentos-src/diagnostico-pdv/entrypoint-flag.sh /entrypoint-flag.sh
RUN chmod 0755 /entrypoint-flag.sh /app/diagnostico-sensor-pdv9999.bin
EXPOSE 9999
ENTRYPOINT ["/entrypoint-flag.sh"]
