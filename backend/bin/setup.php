<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Market\Database;
use Market\Http;

$pdo = Database::connection();
$schema = (string)file_get_contents(dirname(__DIR__, 2) . '/infra/database/schema.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) as $statement) {
    if (trim($statement) !== '') $pdo->exec($statement);
}
if (Database::query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='email'")->fetchColumn()) {
    $pdo->exec((string)file_get_contents(dirname(__DIR__, 2) . '/infra/database/migrations/001_email_to_login.sql'));
    echo "Identificador de acesso migrado para login; contas preservadas.\n";
}
Database::query("INSERT IGNORE INTO app_settings (setting_key,setting_value) VALUES ('initialization','pending')");
$pdo->exec((string)file_get_contents(dirname(__DIR__, 2) . '/infra/database/migrations/002_catalog_visibility.sql'));
$pdo->exec((string)file_get_contents(dirname(__DIR__, 2) . '/infra/database/migrations/003_checkout_prices.sql'));
$pdo->exec((string)file_get_contents(dirname(__DIR__, 2) . '/infra/database/migrations/004_reward_minimum_price.sql'));
$pdo->exec((string)file_get_contents(dirname(__DIR__, 2) . '/infra/database/migrations/005_clube_fidelidade.sql'));
$pdo->exec((string)file_get_contents(dirname(__DIR__, 2) . '/infra/database/migrations/006_profile_photo.sql'));
$pdo->exec((string)file_get_contents(dirname(__DIR__, 2) . '/infra/database/migrations/007_superadmin_call_description.sql'));
$pdo->exec((string)file_get_contents(dirname(__DIR__, 2) . '/infra/database/migrations/008_superadmin_call_blocked_status.sql'));
foreach (preg_split('/;\s*(?:\r?\n|$)/', (string)file_get_contents(dirname(__DIR__, 2) . '/infra/database/migrations/009_coupon_loyalty_pilot.sql')) as $statement) {
    if (trim($statement) !== '') $pdo->exec($statement);
}
$pdo->exec((string)file_get_contents(dirname(__DIR__, 2) . '/infra/database/migrations/010_coupon_visibility.sql'));
$pdo->exec((string)file_get_contents(dirname(__DIR__, 2) . '/infra/database/migrations/011_coupon_consumption.sql'));
$pdo->beginTransaction();
try {
    $state = Database::query("SELECT setting_value FROM app_settings WHERE setting_key='initialization' FOR UPDATE")->fetchColumn();
    if ($state !== 'complete') {
        $login = Http::login(['login' => getenv('ADMIN_LOGIN') ?: (getenv('ADMIN_EMAIL') ?: 'administrador')]);
        $password = getenv('ADMIN_PASSWORD') ?: '';
        if (strlen($password) < 12 || strlen($password) > 72) {
            throw new RuntimeException('Configure ADMIN_LOGIN e uma ADMIN_PASSWORD aleatória de 12 a 72 caracteres no .env.');
        }
        if (Database::query('SELECT id FROM users WHERE login=?', [$login])->fetchColumn()) {
            throw new RuntimeException('O login de bootstrap já pertence a uma conta. A inicialização não promoverá contas existentes.');
        }
        // O administrador também recebe os R$ 50,00 padrão apenas na criação.
        $credit = max(0, min(100000000, (int)(getenv('WELCOME_CREDIT_CENTS') !== false ? getenv('WELCOME_CREDIT_CENTS') : 5000)));
        Database::query("INSERT INTO users (name,login,password_hash,role,wallet_cents) VALUES (?,?,?,'admin',?)", [getenv('ADMIN_NAME') ?: 'Administrador Cesar', $login, password_hash($password, PASSWORD_DEFAULT), $credit]);
        $adminId = (int)$pdo->lastInsertId();
        Database::query('INSERT INTO carts (user_id) VALUES (?)', [$adminId]);
        if ($credit) Database::query('INSERT INTO wallet_entries (user_id,amount_cents,description) VALUES (?,?,?)', [$adminId, $credit, 'Saldo virtual inicial']);
        // Fregueses pre-cadastrados (ids 2..101) para o desafio de enumeracao; apos o admin para preservar o id 1.
        $pdo->exec((string)file_get_contents(dirname(__DIR__, 2) . '/infra/database/migrations/006_fregueses_seed.sql'));
        $data = Database::seedData();
        foreach ($data['categories'] as $index => $category) {
            Database::query('INSERT INTO categories (slug,name,description,image,sort_order) VALUES (?,?,?,?,?)', [$category['slug'], $category['name'], $category['description'], $category['image'], $index]);
        }
        foreach ($data['products'] as $index => $product) {
            $categoryId = Database::query('SELECT id FROM categories WHERE slug=?', [$product['category_slug']])->fetchColumn();
            Database::query('INSERT INTO products (category_id,created_by,slug,name,unit,price_cents,old_price_cents,stock,image,tag,sku,description,storage,featured) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
                $categoryId, $adminId, $product['slug'], $product['name'], $product['unit'],
                (int)round((float)$product['price'] * 100), $product['old'] !== '' ? (int)round((float)$product['old'] * 100) : null,
                100, $product['image'], $product['tag'], $product['sku'], $product['description'], $product['storage'], $index < 4 ? 1 : 0,
            ]);
        }
        Database::query("INSERT INTO coupons (code,percent_off) VALUES ('BEMVINDO10',10)");
        Database::query("UPDATE app_settings SET setting_value='complete' WHERE setting_key='initialization'");
        echo "Banco inicializado e administrador criado: {$login}\n";
    } else {
        echo "Banco pronto; dados e credenciais existentes preservados.\n";
    }
    Database::query("UPDATE users SET name=login WHERE role='admin' AND name<>login");
    $stockExtraName = 'estoque_extra';
    $stockExtraFlag = 'ESQUENTA["' . $stockExtraName . '":"' . hash('sha256', $stockExtraName) . '"]';
    if (!Database::query("SELECT setting_value FROM app_settings WHERE setting_key='stock_extra_v1'")->fetchColumn()) {
        $existingProduct = Database::query('SELECT * FROM products WHERE id=11 FOR UPDATE')->fetch();
        if ($existingProduct) {
            $temporaryId = bin2hex(random_bytes(12));
            Database::query('UPDATE products SET slug=?,sku=? WHERE id=11', ['migration-' . $temporaryId, 'MIG-' . $temporaryId]);
            unset($existingProduct['id']);
            $columns = implode(',', array_keys($existingProduct));
            $placeholders = implode(',', array_fill(0, count($existingProduct), '?'));
            Database::query("INSERT INTO products ({$columns}) VALUES ({$placeholders})", array_values($existingProduct));
            $replacementId = (int)$pdo->lastInsertId();
            Database::query('UPDATE cart_items SET product_id=? WHERE product_id=11', [$replacementId]);
            Database::query('UPDATE order_items SET product_id=? WHERE product_id=11', [$replacementId]);
            Database::query('DELETE FROM products WHERE id=11');
        }
        $categoryId = Database::query("SELECT id FROM categories WHERE slug='doces'")->fetchColumn();
        Database::query('INSERT INTO products (id,category_id,slug,name,unit,price_cents,stock,image,sku,description,storage,active,catalog_visible,featured) VALUES (11,?,?,?,?,?,100,?,?,?,?,1,0,0)', [
            $categoryId, 'estoque-extra', $stockExtraFlag, '1 unidade', 6553499,
            'crypto-key.png', 'CM-EXTRA-011', 'Seleção especial Cesar.', 'Conservar em local fresco.',
        ]);
        Database::query("INSERT INTO app_settings (setting_key,setting_value) VALUES ('stock_extra_v1','complete')");
    }
    Database::query('UPDATE products SET name=? WHERE id=11 AND slug=? AND name=?', [$stockExtraFlag, 'estoque-extra', 'ESQUETA{"estoque_extra":""}']);
    if (!Database::query("SELECT setting_value FROM app_settings WHERE setting_key='stock_extra_visual_v1'")->fetchColumn()) {
        $categoryId = Database::query("SELECT id FROM categories WHERE slug='doces'")->fetchColumn();
        Database::query('UPDATE products SET category_id=?,image=? WHERE id=11 AND slug=?', [$categoryId, 'crypto-key.png', 'estoque-extra']);
        Database::query("INSERT INTO app_settings (setting_key,setting_value) VALUES ('stock_extra_visual_v1','complete')");
    }
    // Idempotente no primeiro setup e nos reinícios. Os cupons de desconto permanecem iguais.
    Database::query("INSERT IGNORE INTO coupons (code,percent_off,bonus_points,max_redemptions_per_user,active) VALUES ('CLUBECESAR',0,100,1,1)");
    // Valor fixo da flag para todas as instalações e reinicializações do CTF.
    // Atenção: o código-fonte deve permanecer privado enquanto esta flag estiver ativa.
    $flag = 'ESQUENTA["corrida_promocional":"' . hash('sha256', 'clube-cesar-ctf-6827ab59a4f63c24c2adcdb244731b36be257efeb567ebb9') . '"]';
    Database::query(
        'INSERT INTO app_settings (setting_key,setting_value) VALUES (?,?) '
        . 'ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)',
        ['club_race_flag', $flag]
    );
    $pdo->commit();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $error;
}
