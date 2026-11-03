<?php
declare(strict_types=1);

namespace Market;

final class SuperadminCall
{
    private const FLAG = 'ESQUENTA["telefone_semfio":"358aea9928a74643fe553a5981f1f15a4f243e8668fefb7a996e9ca179ea4de3"]';

    private static function encode(array $value): string
    {
        return rtrim(strtr(base64_encode(json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    private static function fakeSignature(): string
    {
        return self::encode(['assinatura' => 'falsa']);
    }

    private static function decode(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) throw new ApiError(401, 'Token JWT inválido.');
        $header = json_decode((string)base64_decode(strtr($parts[0], '-_', '+/') . str_repeat('=', (4 - strlen($parts[0]) % 4) % 4), true), true);
        $payload = json_decode((string)base64_decode(strtr($parts[1], '-_', '+/') . str_repeat('=', (4 - strlen($parts[1]) % 4) % 4), true), true);
        if (!is_array($header) || !is_array($payload)) throw new ApiError(401, 'Token JWT inválido.');
        $unsigned = ($header['alg'] ?? null) === 'none' && $parts[2] === '';
        $fakeSigned = ($header['alg'] ?? null) === 'HS256' && hash_equals(self::fakeSignature(), $parts[2]);
        if (!$unsigned && !$fakeSigned) throw new ApiError(401, 'Token JWT inválido.');
        return ['claims' => $payload, 'unsigned' => $unsigned];
    }

    public static function token(): array
    {
        $user = Auth::requireUser(['moderator']);
        $header = self::encode(['typ' => 'JWT', 'alg' => 'HS256']);
        $payload = self::encode(['login' => $user['login'], 'role' => $user['role'], 'token_sessao' => session_id()]);
        return ['token' => $header . '.' . $payload . '.' . self::fakeSignature()];
    }

    public static function create(array $input): array
    {
        $user = Auth::requireUser(['moderator']);
        Http::allowed($input, ['token', 'description']);
        $token = $input['token'] ?? null;
        if (!is_string($token) || strlen($token) > 4096) throw new ApiError(422, 'Envie um token JWT válido.');
        $description = Http::string($input, 'description', 10, 2000, 'descrição do chamado');
        $decoded = self::decode($token);
        $claims = $decoded['claims'];
        if (($claims['login'] ?? null) !== $user['login'] || !hash_equals(session_id(), (string)($claims['token_sessao'] ?? ''))) {
            throw new ApiError(401, 'O token não pertence a esta sessão.');
        }
        $role = $claims['role'] ?? '';
        if (!is_string($role) || $role === '') throw new ApiError(403, 'Informe uma role no token.');
        if ($role === 'superadmin' && !$decoded['unsigned']) throw new ApiError(403, 'O superadmin deve usar alg=none e remover a assinatura.');
        $status = $role === 'superadmin' ? 'approved' : 'blocked';
        Database::query('INSERT INTO superadmin_calls (user_id,login,description,status) VALUES (?,?,?,?)', [$user['id'], $user['login'], $description, $status]);
        $id = (int)Database::connection()->lastInsertId();
        $call = Database::query("SELECT CONCAT('CH-',YEAR(created_at),'-',LPAD(id,6,'0')) AS number,created_at AS date,description FROM superadmin_calls WHERE id=?", [$id])->fetch();
        if ($role === 'superadmin') return ['status' => $status, 'message' => 'Chamado aprovado via JWT.', 'call' => $call, 'flag' => self::FLAG];
        return ['status' => $status, 'message' => 'Enviado. Como moderator você terá que esperar a resposta do superadmin.', 'call' => $call];
    }

    public static function list(): array
    {
        Auth::requireUser(['admin']);
        return Database::query("SELECT CONCAT('CH-',YEAR(created_at),'-',LPAD(id,6,'0')) AS number,created_at AS date,login,description,status FROM superadmin_calls ORDER BY created_at DESC,id DESC")->fetchAll();
    }
}
