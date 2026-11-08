<?php
declare(strict_types=1);

namespace Market;

final class XssChallenge
{
    private const JOB_ID_PATTERN = '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD';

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
        $now = microtime(true);
        if ($now - (float)($_SESSION['xss_attempt_at'] ?? 0) < 2) {
            throw new ApiError(429, 'Tente novamente em instantes.');
        }

        $existingId = $_SESSION['xss_job_id'] ?? '';
        if (is_string($existingId) && preg_match(self::JOB_ID_PATTERN, $existingId)) {
            $existing = self::botRequest('GET', '/status?id=' . rawurlencode($existingId));
            if (in_array($existing['state'] ?? '', ['queued', 'running'], true)) {
                throw new ApiError(429, 'Sua verificação anterior ainda está em andamento.');
            }
            unset($_SESSION['xss_job_id']);
        }

        // The bot only accepts the bounded job and returns immediately; PHP workers never wait for Chromium.
        $_SESSION['xss_attempt_at'] = $now;
        $job = self::botRequest('POST', '/enqueue', ['path' => $path]);
        $jobId = $job['job_id'] ?? null;
        if (!is_string($jobId) || !preg_match(self::JOB_ID_PATTERN, $jobId)) {
            throw new ApiError(503, 'O verificador não aceitou a tentativa. Tente novamente em instantes.');
        }
        $_SESSION['xss_job_id'] = $jobId;
        return ['job_id' => $jobId, 'state' => $job['state'] ?? 'queued'];
    }

    public static function poll(array $input): array
    {
        Http::allowed($input, ['job_id']);
        $jobId = Http::string($input, 'job_id', 36, 36, 'identificador da verificação');
        if (!preg_match(self::JOB_ID_PATTERN, $jobId)) {
            throw new ApiError(422, 'Identificador de verificação inválido.');
        }
        $ownedJobId = $_SESSION['xss_job_id'] ?? '';
        if (!is_string($ownedJobId) || !hash_equals($ownedJobId, $jobId)) {
            throw new ApiError(404, 'Verificação não encontrada.');
        }

        $job = self::botRequest('GET', '/status?id=' . rawurlencode($jobId));
        $state = $job['state'] ?? '';
        if (in_array($state, ['queued', 'running'], true)) {
            return ['job_id' => $jobId, 'state' => $state, 'solved' => false, 'flag' => null];
        }
        unset($_SESSION['xss_job_id']);
        if (($job['state'] ?? '') === 'expired' || $state === 'failed' || $state !== 'complete') {
            return ['job_id' => $jobId, 'state' => $state === 'failed' ? 'failed' : 'expired', 'solved' => false, 'flag' => null];
        }

        $solved = ($job['solved'] ?? null) === true;
        return [
            'job_id' => $jobId, 'state' => 'complete', 'solved' => $solved,
            'flag' => $solved ? (getenv('XSS_FLAG') ?: 'ESQUENTA["alerta_inesperado":"' . hash('sha256', 'alerta_inesperado') . '"]') : null,
        ];
    }

    private static function botRequest(string $method, string $path, ?array $body = null): array
    {
        $headers = "Accept: application/json\r\nConnection: close\r\n";
        $options = [
            'method' => $method,
            'header' => $headers,
            'timeout' => 1.0,
            'ignore_errors' => true,
            'follow_location' => 0,
        ];
        if ($body !== null) {
            $options['header'] .= "Content-Type: application/json\r\n";
            $options['content'] = json_encode($body, JSON_THROW_ON_ERROR);
        }
        $context = stream_context_create(['http' => $options]);
        $response = @file_get_contents('http://xss-bot:3000' . $path, false, $context);
        if ($response === false) {
            throw new ApiError(503, 'O verificador está indisponível. Tente novamente em instantes.');
        }
        $status = 0;
        foreach ($http_response_header ?? [] as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/', $header, $matches)) $status = (int)$matches[1];
        }
        $data = json_decode($response, true);
        if (!is_array($data)) throw new ApiError(503, 'O verificador respondeu em formato inválido.');
        if ($status === 429) throw new ApiError(429, 'O verificador está ocupado. Aguarde e tente novamente.');
        if ($status === 404) return ['state' => 'expired'];
        if ($status < 200 || $status >= 300) throw new ApiError(503, 'O verificador está indisponível. Tente novamente em instantes.');
        return $data;
    }
}
