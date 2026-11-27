<?php
declare(strict_types=1);

namespace Market;

/** Finite CTF decoys. No account access, flag material, jobs or recursive links. */
final class LegacyArchive
{
    public static function response(string $path): ?array
    {
        return match ($path) {
            '/api/legacy/manifest' => [
                'revision' => 'CM-2019-04',
                'service' => 'operational-archive',
                'records' => '/api/legacy/records',
                'console' => '/arquivo-operacional',
                'snapshot' => '/cm-inventory-snapshot.json',
            ],
            '/api/legacy/records' => [
                'items' => [
                    ['id' => 'CM-019', 'description' => 'Migração do console', 'state' => 'archived'],
                    ['id' => 'CM-024', 'description' => 'Validação de integração', 'state' => 'retired'],
                ],
                'validation' => '/api/legacy/validation',
                'exports' => ['/cm-export-receipt.txt', '/cm-inventory-snapshot.json'],
            ],
            '/api/legacy/validation' => [
                'state' => 'retired',
                'message' => 'Integração desativada. Não há credenciais, recompensa ou procedimento de recuperação neste arquivo.',
                'next' => null,
            ],
            default => null,
        };
    }
}
