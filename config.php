<?php
declare(strict_types=1);

// Les mots de passe ne sont JAMAIS dans ce fichier (le dépôt est public).
// Ils sont lus, dans cet ordre, depuis :
//   1) ../tabacoudon_secrets.php  (à côté de public_html : jamais touché par les déploiements, inaccessible depuis le web)
//   2) ./config.local.php          (développement local, ignoré par git)
$localConfig = [];
foreach ([dirname(__DIR__) . '/tabacoudon_secrets.php', __DIR__ . '/config.local.php'] as $configFile) {
    if (is_file($configFile)) {
        $loaded = require $configFile;
        if (is_array($loaded)) {
            $localConfig = $loaded;
            break;
        }
    }
}

function envValue(string $key, string $default = ''): string {
    global $localConfig;
    $value = getenv($key);
    if ($value !== false) {
        return (string)$value;
    }
    return array_key_exists($key, $localConfig) ? (string)$localConfig[$key] : $default;
}

define('DB_HOST', envValue('DB_HOST', 'localhost'));
define('DB_NAME', envValue('DB_NAME', 'u870017612_tabacoudon'));
define('DB_USER', envValue('DB_USER', 'u870017612_admin'));
define('DB_PASS', envValue('DB_PASS'));

define('ADMIN_PASSWORD_HASH', envValue('ADMIN_PASSWORD_HASH'));
define('ADMIN_PASSWORD', envValue('ADMIN_PASSWORD'));

define('SHOP_NAME',    envValue('SHOP_NAME', 'Tabacoudon'));
define('SHOP_TAGLINE', envValue('SHOP_TAGLINE', 'Votre spécialiste e-liquid OUDON'));

define('GROQ_API_KEY',   envValue('GROQ_API_KEY'));
define('GEMINI_API_KEY', envValue('GEMINI_API_KEY'));

function isAdminPasswordValid(string $password): bool {
    if (ADMIN_PASSWORD_HASH !== '') {
        return password_verify($password, ADMIN_PASSWORD_HASH);
    }
    return ADMIN_PASSWORD !== '' && hash_equals(ADMIN_PASSWORD, $password);
}

function csrfToken(): string {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if (!$token || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(419);
        echo json_encode(['error' => 'Jeton CSRF invalide']);
        exit;
    }
}

function requireConfigValue(string $key, string $value): void {
    if ($value === '') {
        http_response_code(500);
        die(json_encode(['error' => 'Configuration manquante: ' . $key]));
    }
}

function ensureColumn(PDO $pdo, string $table, string $column, string $definition): void {
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute([$table, $column]);
        if ((int)$stmt->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        }
    } catch (PDOException $e) {
        // Avoid taking the whole site down if the host denies INFORMATION_SCHEMA.
    }
}

function ensureSchema(PDO $pdo): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        `key`   VARCHAR(100) PRIMARY KEY,
        `value` TEXT NOT NULL DEFAULT ''
    )");

    ensureColumn($pdo, 'categories', 'color', "VARCHAR(20) DEFAULT '#e94560'");
    ensureColumn($pdo, 'products', 'size', 'VARCHAR(50) NULL AFTER `flavor`');
    ensureColumn($pdo, 'products', 'barcode', 'VARCHAR(100) NULL AFTER `size`');
    ensureColumn($pdo, 'products', 'description', 'TEXT NULL AFTER `image_url`');
    ensureColumn($pdo, 'products', 'sur_commande', 'TINYINT(1) NOT NULL DEFAULT 0');

    // « Nouveau » choisi à la main dans l'admin. À la création de la colonne,
    // les produits ajoutés depuis moins de 45 jours (ancienne règle automatique) restent « Nouveau ».
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute(['products', 'nouveau']);
        if ((int)$stmt->fetchColumn() === 0) {
            $pdo->exec('ALTER TABLE `products` ADD COLUMN `nouveau` TINYINT(1) NOT NULL DEFAULT 0');
            $pdo->exec('UPDATE `products` SET `nouveau` = 1 WHERE `created_at` >= (NOW() - INTERVAL 45 DAY)');
        }
    } catch (PDOException $e) {
        // Ne jamais faire tomber le site pour ça.
    }

    // « À l'affiche » : produits choisis dans l'admin pour la une du site, la TV et la tablette.
    // Aucun produit choisi = tout tourne automatiquement comme avant.
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute(['products', 'affiche']);
        if ((int)$stmt->fetchColumn() === 0) {
            $pdo->exec('ALTER TABLE `products` ADD COLUMN `affiche` TINYINT(1) NOT NULL DEFAULT 0');
        }
    } catch (PDOException $e) {
        // Ne jamais faire tomber le site pour ça.
    }

    // « N° de rayon » : numéro donné à la main pour retrouver l'article en boutique.
    // À la création de la colonne, les numéros écrits jusque-là dans « Marque » (JNR 1 à 36)
    // y sont déplacés, et la marque devient « JNR » pour les produits JNR.
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute(['products', 'rayon']);
        if ((int)$stmt->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE `products` ADD COLUMN `rayon` VARCHAR(10) NOT NULL DEFAULT '' AFTER `brand`");
            $pdo->exec("UPDATE `products`
                SET `rayon` = TRIM(`brand`),
                    `brand` = CASE WHEN `name` LIKE '%JNR%' THEN 'JNR' ELSE '' END
                WHERE TRIM(`brand`) REGEXP '^[0-9]+$'");
        }
    } catch (PDOException $e) {
        // Ne jamais faire tomber le site pour ça.
    }

    // Mise à jour unique des textes (descriptions manquantes, nom de rubrique)
    if (is_file(__DIR__ . '/db/maj_2026_12.php')) {
        require_once __DIR__ . '/db/maj_2026_12.php';
        majDecembre2026($pdo);
    }
}

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        requireConfigValue('DB_NAME', DB_NAME);
        requireConfigValue('DB_USER', DB_USER);
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER, DB_PASS,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                 PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
            );
        } catch (PDOException $e) {
            die(json_encode(['error' => 'Connexion BDD échouée']));
        }
        ensureSchema($pdo);
    }
    return $pdo;
}
