<?php
declare(strict_types=1);

namespace Market;

final class Profile
{
    public static function doubleExtensionFlag(string $path): string
    {
        if (!preg_match('~^/uploads/avatars/[a-f0-9]{32}\.(?:png|jpe?g)\.php$~D', $path)) {
            throw new ApiError(404, 'Recurso não encontrado.');
        }
        $filename = basename($path);
        $directory = rtrim(getenv('UPLOAD_DIRECTORY') ?: '/var/www/uploads', '/') . '/avatars';
        if (!is_file($directory . '/' . $filename)) {
            throw new ApiError(404, 'Recurso não encontrado.');
        }
        return require __DIR__ . '/ctf/profile_upload_flag.php';
    }

    public static function uploadPhoto(): array
    {
        $user = Auth::requireUser();
        header('X-Powered-By: PHP/' . PHP_VERSION);
        $file = $_FILES['photo'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || !is_string($file['name'] ?? null) || !is_uploaded_file($file['tmp_name'] ?? '')) {
            throw new ApiError(422, 'Selecione uma foto PNG ou JPG de até 64×64 pixels.');
        }
        if (($file['size'] ?? 0) > 262144) throw new ApiError(422, 'A foto deve ter no máximo 256 KB.');
        // CTF: valida a extensão de imagem intermediária, mas preserva .php no
        // final. O Nginx encaminha esse sufixo ao PHP-FPM somente em avatars/.
        if (!preg_match('/\.(png|jpe?g)(\.php)?$/iD', $file['name'], $matches)) {
            throw new ApiError(422, 'Envie uma foto PNG ou JPG.');
        }
        $suffix = strtolower($matches[1]) . (isset($matches[2]) ? '.php' : '');
        if (!isset($matches[2])) {
            $image = @getimagesize($file['tmp_name']);
            if (!$image || !in_array($image[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)
                || $image[0] > 64 || $image[1] > 64) {
                throw new ApiError(422, 'Envie uma foto PNG ou JPG de até 64×64 pixels.');
            }
        }
        $directory = rtrim(getenv('UPLOAD_DIRECTORY') ?: '/var/www/uploads', '/') . '/avatars';
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new ApiError(500, 'Não foi possível salvar a foto.');
        }
        $pdo = Database::connection();
        $pdo->beginTransaction();
        $temporary = null;
        try {
            // Serialize replacements for this account, including other sessions.
            $previous = Database::query('SELECT avatar_url FROM users WHERE id=? FOR UPDATE', [$user['id']])->fetchColumn();
            $previousPath = is_string($previous) ? explode('?', $previous, 2)[0] : '';
            $hasPrevious = preg_match('~^/uploads/avatars/([a-f0-9]{32})\.(?:png|jpe?g)(?:\.php)?$~D', $previousPath, $old);
            $id = $hasPrevious ? $old[1] : bin2hex(random_bytes(16));
            $filename = $id . '.' . $suffix;
            $temporary = tempnam($directory, '.upload-');
            if ($temporary === false || !move_uploaded_file($file['tmp_name'], $temporary)
                || !rename($temporary, $directory . '/' . $filename)) {
                throw new ApiError(500, 'Não foi possível salvar a foto.');
            }
            $temporary = null;
            chmod($directory . '/' . $filename, 0644);
            // Version only invalidates browser cache; the account's file ID stays fixed.
            $url = '/uploads/avatars/' . $filename . '?v=' . bin2hex(random_bytes(8));
            Database::query('UPDATE users SET avatar_url=? WHERE id=?', [$url, $user['id']]);
            if ($hasPrevious && basename($previousPath) !== $filename) {
                $oldFile = $directory . '/' . basename($previousPath);
                if (is_file($oldFile) && !unlink($oldFile)) throw new ApiError(500, 'Não foi possível substituir a foto anterior.');
            }
            $pdo->commit();
            return ['avatar_url' => $url];
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (is_string($temporary) && is_file($temporary)) unlink($temporary);
            throw $error;
        }
    }
}
