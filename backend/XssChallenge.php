<?php
declare(strict_types=1);

namespace Market;

final class XssChallenge
{
    public static function status(): array
    {
        // The flag is returned only by a successful verification POST.
        return ['solved' => false, 'flag' => null];
    }

    public static function submit(array $input): array
    {
        Http::allowed($input, ['path']);
        $path = Http::string($input, 'path', 1, 4096, 'URL do desafio');
        // Only a relative catalog URL is accepted; the bot never trusts a supplied host.
        if (!preg_match('~^/produtos(?:\?[^\r\n#]*)?$~D', $path)) {
            throw new ApiError(422, 'Envie um caminho como /produtos?q=...');
        }
        if (microtime(true) - ($_SESSION['xss_attempt_at'] ?? 0) < 2) {
            throw new ApiError(429, 'Tente novamente em instantes.');
        }
        $_SESSION['xss_attempt_at'] = microtime(true);
        // Keep the session lock while verifying so a concurrent login/logout
        // cannot change the owner of this attempt.
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nConnection: close\r\n",
            'content' => json_encode(['path' => $path], JSON_THROW_ON_ERROR),
            'timeout' => 30,
            'ignore_errors' => true,
            'follow_location' => 0,
        ]]);
        $result = @file_get_contents('http://xss-bot:3000/verify', false, $context);
        $verification = $result === false ? null : json_decode($result, true);
        if (!is_array($verification) || !isset($verification['solved']) || !is_bool($verification['solved'])) {
            throw new ApiError(503, 'O verificador está indisponível. Tente novamente em instantes.');
        }
        if (!$verification['solved']) return self::status();
        return ['solved' => true, 'flag' => getenv('XSS_FLAG') ?: 'ESQUENTA["alerta_inesperado":"' . hash('sha256', 'alerta_inesperado') . '"]'];
    }
}
