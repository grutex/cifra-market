<?php
declare(strict_types=1);

// O prepend roda em cada requisicao PHP, mas a flag so sai para o script do upload.
$script = $_SERVER['SCRIPT_FILENAME'] ?? '';
if (preg_match('~^/var/www/uploads/avatars/[a-f0-9]{32}\.(?:png|jpe?g)\.php$~D', $script)) {
    echo 'ESQUENTA:[“espelho_quebrado”:”bb0347a468d97e98a9c00e37cebec1ab930f6f1221cae0f1fbb92b07e1900ba2”]';
}
