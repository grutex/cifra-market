FROM python:3.13-alpine
RUN adduser -D -u 10001 flag
COPY infra/flag-server/server.py /app/server.py
USER flag
CMD ["python", "-u", "/app/server.py"]
