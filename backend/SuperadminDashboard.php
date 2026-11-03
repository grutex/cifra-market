<?php
declare(strict_types=1);

namespace Market;

final class SuperadminDashboard
{
    private const FLAG = 'ESQUENTA[“inside_job”:”3328186d9e8741d5a5236f629837fab20be183da418220118401de4d063e85bd”]';

    public static function render(): string
    {
        $page = file_get_contents(__DIR__ . '/templates/superadmin-dashboard.html');
        if ($page === false) throw new ApiError(500, 'Painel indisponível.');
        return str_replace('<!-- AUDIT_FLAG -->', htmlspecialchars(self::FLAG, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $page);
    }
}
