<?php
declare(strict_types=1);

/* PDO storage for client-editable content, settings and blog posts.
 *
 * Configure MySQL in private/config.php:
 *   'db' => ['driver' => 'mysql', 'host' => 'localhost', 'name' => '...',
 *            'user' => '...', 'pass' => '...', 'prefix' => 'ebt_']
 * Without a db config the site uses private/data/site.sqlite, which keeps
 * local previews and the Hostinger preview working with no setup.
 * Tables are created automatically on first connection. */

function ebt_db_config(): array
{
    $config = ebt_config();
    return isset($config['db']) && is_array($config['db']) ? $config['db'] : [];
}

function ebt_db_prefix(): string
{
    $db = ebt_db_config();
    $prefix = isset($db['prefix']) && is_string($db['prefix']) ? $db['prefix'] : 'ebt_';
    return preg_match('/^[A-Za-z0-9_]+$/', $prefix) ? $prefix : 'ebt_';
}

function ebt_db_connect(): PDO
{
    $db = ebt_db_config();
    $driver = isset($db['driver']) && is_string($db['driver']) ? strtolower($db['driver']) : '';
    $user = isset($db['user']) ? (string) $db['user'] : null;
    $pass = isset($db['pass']) ? (string) $db['pass'] : null;

    if (isset($db['dsn']) && is_string($db['dsn']) && $db['dsn'] !== '') {
        $dsn = $db['dsn'];
        if ($driver === '') {
            $driver = strpos($dsn, 'sqlite:') === 0 ? 'sqlite' : 'mysql';
        }
    } elseif (isset($db['name']) && is_string($db['name']) && $db['name'] !== '') {
        $host = isset($db['host']) && is_string($db['host']) ? $db['host'] : 'localhost';
        $port = isset($db['port']) ? (int) $db['port'] : 3306;
        $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $db['name'] . ';charset=utf8mb4';
        $driver = 'mysql';
    } else {
        $dataDir = EBT_DATA;
        if (!is_dir($dataDir) && !mkdir($dataDir, 0770, true) && !is_dir($dataDir)) {
            throw new RuntimeException('Cannot create data directory ' . $dataDir);
        }
        $dsn = 'sqlite:' . $dataDir . '/site.sqlite';
        $driver = 'sqlite';
        $user = null;
        $pass = null;
    }

    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if ($driver === 'sqlite') {
        $pdo->exec('PRAGMA busy_timeout = 5000');
    }
    return $pdo;
}

function ebt_db_migrate(PDO $pdo, string $driver, string $prefix): void
{
    if ($driver === 'sqlite') {
        $pdo->exec("CREATE TABLE IF NOT EXISTS {$prefix}content (
            page_name TEXT NOT NULL,
            field_key TEXT NOT NULL,
            value_text TEXT NOT NULL,
            updated_at TEXT NOT NULL DEFAULT (datetime('now')),
            PRIMARY KEY (page_name, field_key)
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS {$prefix}settings (
            setting_key TEXT NOT NULL PRIMARY KEY,
            value_text TEXT NOT NULL
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS {$prefix}posts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            slug TEXT NOT NULL UNIQUE,
            title TEXT NOT NULL,
            post_date TEXT NOT NULL,
            category TEXT NOT NULL DEFAULT '',
            excerpt TEXT NOT NULL,
            keywords_json TEXT NOT NULL DEFAULT '[]',
            body TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            updated_at TEXT NOT NULL DEFAULT (datetime('now'))
        )");
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS {$prefix}content (
            page_name VARCHAR(32) NOT NULL,
            field_key VARCHAR(100) NOT NULL,
            value_text TEXT NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (page_name, field_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS {$prefix}settings (
            setting_key VARCHAR(64) NOT NULL,
            value_text TEXT NOT NULL,
            PRIMARY KEY (setting_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS {$prefix}posts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            slug VARCHAR(191) NOT NULL,
            title VARCHAR(255) NOT NULL,
            post_date DATE NOT NULL,
            category VARCHAR(120) NOT NULL DEFAULT '',
            excerpt TEXT NOT NULL,
            keywords_json TEXT NOT NULL,
            body MEDIUMTEXT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY {$prefix}posts_slug_unique (slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    ebt_db_seed_posts($pdo, $prefix);
}

function ebt_db_seed_posts(PDO $pdo, string $prefix): void
{
    $existing = $pdo->query("SELECT setting_key FROM {$prefix}settings WHERE setting_key = 'posts_seeded'")->fetchColumn();
    if ($existing !== false) {
        return;
    }

    $seedFile = __DIR__ . '/posts-seed.php';
    $posts = is_file($seedFile) ? require $seedFile : [];
    if (!is_array($posts)) {
        $posts = [];
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("INSERT INTO {$prefix}posts (slug, title, post_date, category, excerpt, keywords_json, body)
            VALUES (:slug, :title, :post_date, :category, :excerpt, :keywords_json, :body)");
        foreach ($posts as $post) {
            $keywords = isset($post['keywords']) && is_array($post['keywords']) ? array_values($post['keywords']) : [];
            $stmt->execute([
                ':slug' => (string) ($post['slug'] ?? ''),
                ':title' => (string) ($post['title'] ?? ''),
                ':post_date' => (string) ($post['date'] ?? ''),
                ':category' => (string) ($post['category'] ?? ''),
                ':excerpt' => (string) ($post['excerpt'] ?? ''),
                ':keywords_json' => json_encode($keywords, JSON_UNESCAPED_UNICODE),
                ':body' => (string) ($post['body'] ?? ''),
            ]);
        }
        $flag = $pdo->prepare("INSERT INTO {$prefix}settings (setting_key, value_text) VALUES ('posts_seeded', '1')");
        $flag->execute();
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function ebt_db(): ?PDO
{
    static $pdo = null;
    static $attempted = false;
    if ($attempted) {
        return $pdo;
    }
    $attempted = true;
    try {
        $pdo = ebt_db_connect();
        $prefix = ebt_db_prefix();
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        try {
            $pdo->query("SELECT 1 FROM {$prefix}settings LIMIT 1");
        } catch (Throwable $missing) {
            ebt_db_migrate($pdo, $driver, $prefix);
        }
        return $pdo;
    } catch (Throwable $error) {
        error_log('EB Technologies database error: ' . $error->getMessage());
        $pdo = null;
        return null;
    }
}

/* Run the schema/seed step explicitly, e.g. from tools/setup-db.php. */
function ebt_db_setup(): bool
{
    try {
        $pdo = ebt_db_connect();
        $prefix = ebt_db_prefix();
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        ebt_db_migrate($pdo, $driver, $prefix);
        return true;
    } catch (Throwable $error) {
        error_log('EB Technologies database setup failed: ' . $error->getMessage());
        return false;
    }
}

function ebt_db_error_message(): string
{
    return 'Datubāze nav pieejama. Pārbaudiet privātās mapes config.php datubāzes iestatījumus.';
}
