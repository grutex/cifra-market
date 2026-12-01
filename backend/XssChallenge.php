<?php
declare(strict_types=1);

namespace Market;

final class XssChallenge
{
    private const JOB_ID_PATTERN = '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD';
    private const REWARD_SESSION_NAME = 'xss_reward_session';
    private const REWARD_SESSION_TTL = 600;

    public static function status(): array
    {
        // The status endpoint never returns the reward; only the bot session can redeem it.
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

        // A separate server-side PHP session belongs only to this bot visit. Its
        // cookie is deliberately readable by the challenge payload; the flag
        // itself stays in that session until the player imports the cookie.
        $rewardSessionId = self::createRewardSession();

        // The bot only accepts the bounded job and returns immediately; PHP workers never wait for Chromium.
        $_SESSION['xss_attempt_at'] = $now;
        $job = self::botRequest('POST', '/enqueue', ['path' => $path, 'session_id' => $rewardSessionId]);
        $jobId = $job['job_id'] ?? null;
        if (!is_string($jobId) || !preg_match(self::JOB_ID_PATTERN, $jobId)) {
            throw new ApiError(503, 'O verificador não aceitou a tentativa. Tente novamente em instantes.');
        }
        $_SESSION['xss_job_id'] = $jobId;
        $_SESSION['xss_reward_session_id'] = $rewardSessionId;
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
            return ['job_id' => $jobId, 'state' => $state, 'solved' => false, 'session_cookie' => null];
        }
        unset($_SESSION['xss_job_id']);
        if (($job['state'] ?? '') === 'expired' || $state === 'failed' || $state !== 'complete') {
            unset($_SESSION['xss_reward_session_id']);
            return ['job_id' => $jobId, 'state' => $state === 'failed' ? 'failed' : 'expired', 'solved' => false, 'session_cookie' => null];
        }

        $rewardSessionId = $_SESSION['xss_reward_session_id'] ?? '';
        $expectedCookie = is_string($rewardSessionId) ? self::REWARD_SESSION_NAME . '=' . $rewardSessionId : '';
        $proof = $job['proof'] ?? '';
        $solved = ($job['solved'] ?? null) === true
            && $expectedCookie !== ''
            && is_string($proof)
            && hash_equals($expectedCookie, $proof);
        if ($solved) $solved = self::markRewardSessionVerified($rewardSessionId);
        unset($_SESSION['xss_reward_session_id']);
        return [
            'job_id' => $jobId, 'state' => 'complete', 'solved' => $solved,
            'session_cookie' => $solved ? $proof : null,
        ];
    }

    public static function hasVerifiedRewardSession(): bool
    {
        $sessionId = $_COOKIE[self::REWARD_SESSION_NAME] ?? '';
        if (!is_string($sessionId) || !preg_match('/^[a-f0-9]{16,128}$/iD', $sessionId)) return false;

        try {
            return self::withSession(self::REWARD_SESSION_NAME, $sessionId, static function (): bool {
                return ($_SESSION['xss_reward_verified'] ?? false) === true
                    && ($_SESSION['xss_reward_redeemed'] ?? false) !== true
                    && is_int($_SESSION['xss_reward_expires'] ?? null)
                    && $_SESSION['xss_reward_expires'] >= time()
                    && is_string($_SESSION['xss_reward_flag'] ?? null)
                    && $_SESSION['xss_reward_flag'] !== '';
            });
        } catch (ApiError) {
            return false;
        }
    }

    public static function redeem(): string
    {
        $sessionId = $_COOKIE[self::REWARD_SESSION_NAME] ?? '';
        if (!is_string($sessionId) || !preg_match('/^[a-f0-9]{16,128}$/iD', $sessionId)) {
            throw new ApiError(404, 'Sessão especial não encontrada.');
        }

        return self::withSession(self::REWARD_SESSION_NAME, $sessionId, static function (): string {
            $expiresAt = $_SESSION['xss_reward_expires'] ?? 0;
            $flag = $_SESSION['xss_reward_flag'] ?? null;
            if (!is_int($expiresAt) || $expiresAt < time() || !is_string($flag) || $flag === '' || ($_SESSION['xss_reward_verified'] ?? false) !== true || ($_SESSION['xss_reward_redeemed'] ?? false) === true) {
                throw new ApiError(404, 'Sessão especial inválida ou expirada.');
            }

            $_SESSION['xss_reward_redeemed'] = true;
            unset($_SESSION['xss_reward_flag']);
            return $flag;
        });
    }

    private static function markRewardSessionVerified(string $sessionId): bool
    {
        return self::withSession(self::REWARD_SESSION_NAME, $sessionId, static function (): bool {
            $expiresAt = $_SESSION['xss_reward_expires'] ?? 0;
            $flag = $_SESSION['xss_reward_flag'] ?? null;
            if (!is_int($expiresAt) || $expiresAt < time() || !is_string($flag) || $flag === '') return false;
            $_SESSION['xss_reward_verified'] = true;
            return true;
        });
    }

    private static function createRewardSession(): string
    {
        return self::withSession(self::REWARD_SESSION_NAME, '', static function (): string {
            $sessionId = session_id();
            $_SESSION = [
                'xss_reward_flag' => getenv('XSS_FLAG') ?: 'ESQUENTA["alerta_inesperado":"' . hash('sha256', 'alerta_inesperado') . '"]',
                'xss_reward_expires' => time() + self::REWARD_SESSION_TTL,
                'xss_reward_verified' => false,
                'xss_reward_redeemed' => false,
            ];
            return $sessionId;
        });
    }

    private static function withSession(string $name, string $id, callable $callback): mixed
    {
        $previousName = session_name();
        $previousId = session_id();
        $useCookies = (string)ini_get('session.use_cookies');
        $strictMode = (string)ini_get('session.use_strict_mode');
        $idBits = (string)ini_get('session.sid_bits_per_character');
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

        try {
            if (ini_set('session.use_cookies', '0') === false) {
                throw new ApiError(503, 'Não foi possível iniciar a sessão do desafio.');
            }
            if (ini_set('session.use_strict_mode', '1') === false) {
                throw new ApiError(503, 'Não foi possível validar a sessão do desafio.');
            }
            if (ini_set('session.sid_bits_per_character', '4') === false) {
                throw new ApiError(503, 'Não foi possível criar a sessão do desafio.');
            }
            session_name($name);
            session_id($id);
            if (!session_start()) {
                throw new ApiError(503, 'Não foi possível iniciar a sessão do desafio.');
            }
            return $callback();
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            ini_set('session.use_cookies', $useCookies);
            ini_set('session.use_strict_mode', $strictMode);
            ini_set('session.sid_bits_per_character', $idBits);
            session_name($previousName);
            session_id($previousId);
            if ($previousId !== '' && !session_start()) {
                throw new ApiError(503, 'Não foi possível restaurar a sessão da conta.');
            }
        }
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
