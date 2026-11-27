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
            '/api/legacy/tree' => [
                'archive' => 'CM-2019-04',
                'branches' => ['/api/legacy/tree/financeiro', '/api/legacy/tree/inventario', '/api/legacy/tree/telemetria', '/api/legacy/tree/acervo'],
                'page' => '/arquivo-legado/indice',
            ],
            '/api/legacy/tree/financeiro' => [
                'branch' => 'financeiro',
                'records' => ['/api/legacy/tree/financeiro/conciliacao', '/api/legacy/tree/financeiro/retorno'],
                'page' => '/arquivo-legado/financeiro',
            ],
            '/api/legacy/tree/inventario' => [
                'branch' => 'inventario',
                'records' => ['/api/legacy/tree/inventario/lote', '/api/legacy/tree/inventario/espelho'],
                'page' => '/arquivo-legado/inventario',
            ],
            '/api/legacy/tree/telemetria' => [
                'branch' => 'telemetria',
                'records' => ['/api/legacy/tree/telemetria/sonda', '/api/legacy/tree/telemetria/encerramento'],
                'page' => '/arquivo-legado/telemetria',
            ],
            '/api/legacy/tree/financeiro/conciliacao' => ['state' => 'archived', 'ref' => 'FX-031', 'next' => null],
            '/api/legacy/tree/financeiro/retorno' => ['state' => 'unavailable', 'ref' => 'FX-032', 'next' => null],
            '/api/legacy/tree/inventario/lote' => ['state' => 'archived', 'ref' => 'IV-008', 'next' => null],
            '/api/legacy/tree/inventario/espelho' => ['state' => 'unavailable', 'ref' => 'IV-009', 'next' => null],
            '/api/legacy/tree/telemetria/sonda' => ['state' => 'retired', 'ref' => 'TM-014', 'next' => null],
            '/api/legacy/tree/telemetria/encerramento' => ['state' => 'retired', 'ref' => 'TM-015', 'next' => null],
            '/api/legacy/tree/acervo' => [
                'branch' => 'acervo-editorial',
                'records' => ['/api/legacy/tree/acervo/poemas', '/api/legacy/tree/acervo/receitas', '/api/legacy/tree/acervo/diorama'],
                'page' => '/arquivo-legado/acervo',
            ],
            '/api/legacy/tree/acervo/poemas' => ['state' => 'archived', 'ref' => 'ED-021', 'next' => null],
            '/api/legacy/tree/acervo/receitas' => ['state' => 'archived', 'ref' => 'ED-022', 'next' => null],
            '/api/legacy/tree/acervo/diorama' => ['state' => 'archived', 'ref' => 'ED-023', 'next' => null],
            default => null,
        };
    }
}
