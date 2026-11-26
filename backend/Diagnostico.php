<?php
declare(strict_types=1);

namespace Market;

/**
 * Terminal de diagnóstico PDV (desafio de format string `fundo_de_caixa`).
 *
 * Esta classe é um RELAY BURRO: recebe os bytes do quadro (já prontos, em
 * base64, montados pelo front a partir do que o operador digita) e os repassa,
 * via socket TCP, ao binário vulnerável que roda num container interno (sem
 * porta pública). Devolve, em base64, exatamente o que o processo imprimir.
 *
 * Invariantes de segurança do desafio (ver DIAGNOSTICO-PAINEL-WEB.md):
 *  - O PHP nunca conhece a flag nem julga sucesso. Quem lê a flag é o próprio
 *    processo (flag() -> FLAG_FILE) quando o exploit funciona.
 *  - A entrada é tratada como DADO (bytes), nunca executada: sem shell, sem
 *    eval. Conexão por socket, nunca `nc`/exec. O front decide os bytes; aqui
 *    só repassamos — nenhuma validação de "conteúdo" que vire mensagem ao
 *    operador: o que vale é a resposta do binário.
 */
final class Diagnostico
{
    /** base64 de ~1 KB de entrada cabe de sobra em 4096 chars. */
    private const MAX_B64 = 4096;
    /** O binário lê no máximo 1023 bytes (INPUT_BUFSIZE-1). */
    private const MAX_INPUT = 1024;
    private const CONNECT_TIMEOUT = 5;
    private const IO_TIMEOUT = 3;
    private const MAX_OUTPUT = 65536;

    public static function exec(array $input): array
    {
        Auth::requireUser(['admin']);
        Http::allowed($input, ['payload_b64']);

        $b64 = $input['payload_b64'] ?? '';
        if (!is_string($b64) || strlen($b64) > self::MAX_B64) {
            throw new ApiError(422, 'Quadro de diagnóstico inválido.');
        }
        $raw = base64_decode($b64, true);
        if ($raw === false) {
            throw new ApiError(422, 'Quadro de diagnóstico inválido.');
        }
        $raw = substr($raw, 0, self::MAX_INPUT);

        $host = getenv('DIAGNOSTICO_HOST') ?: 'diagnostico-pdv';
        $port = getenv('DIAGNOSTICO_PORT') ?: '9999';

        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, self::CONNECT_TIMEOUT, STREAM_CLIENT_CONNECT);
        if (!$sock) {
            throw new ApiError(502, 'Sensor de diagnóstico indisponível no momento.');
        }

        try {
            stream_set_timeout($sock, self::IO_TIMEOUT);
            fwrite($sock, $raw);
            // O binário faz um único read(0,...) e sai; fechar o lado de escrita
            // sinaliza EOF para esse read retornar sem esperar o timeout.
            stream_socket_shutdown($sock, STREAM_SHUT_WR);
            $out = (string)stream_get_contents($sock);
        } finally {
            fclose($sock);
        }

        // base64 preserva bytes não-UTF8 (leaks) sem quebrar o json_encode.
        return ['output_b64' => base64_encode(substr($out, 0, self::MAX_OUTPUT))];
    }
}
