"""Servidor da flag do desafio fundo_de_caixa (format string).

O binário baixado pelo jogador chama GET /flag com o cabeçalho X-Token quando
`target` é sobrescrito. A flag só existe aqui, nunca no binário.
"""
import hmac
import os
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

FLAG = os.environ["FLAG"]
TOKEN = os.environ["FLAG_TOKEN"]


class Handler(BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.0"
    timeout = 5

    def do_GET(self):
        token = self.headers.get("X-Token", "")
        if self.path == "/flag" and hmac.compare_digest(token, TOKEN):
            self._send(200, FLAG)
        elif self.path == "/health":
            self._send(200, "ok")
        else:
            self._send(403, "acesso negado")

    def _send(self, code, body):
        data = (body + "\n").encode()
        self.send_response(code)
        self.send_header("Content-Type", "text/plain; charset=utf-8")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def log_message(self, *_):
        pass


ThreadingHTTPServer(("0.0.0.0", 8082), Handler).serve_forever()
