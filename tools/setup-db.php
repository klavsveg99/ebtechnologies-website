<?php
declare(strict_types=1);

/* Creates the content, settings and posts tables and seeds the initial blog
 * archive if needed.
 *
 *   php tools/setup-db.php                create tables / seed if empty
 *   php tools/setup-db.php --import-json  also import legacy private/data/*.json
 *
 * Works with the SQLite default or a MySQL database configured under 'db' in
 * private/config.php. Safe to run more than once. */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require dirname(__DIR__) . '/inc/bootstrap.php';
require_once EBT_ROOT . '/inc/pages.php';
require_once EBT_ROOT . '/inc/posts.php';
require_once EBT_ROOT . '/inc/settings.php';

$importJson = in_array('--import-json', $argv ?? [], true);

if (!ebt_db_setup() || ebt_db() === null) {
    fwrite(STDERR, "Database setup failed. Check the 'db' section in private/config.php.\n");
    exit(1);
}

$pdo = ebt_db();
$prefix = ebt_db_prefix();
$driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
$postsCount = (int) $pdo->query("SELECT COUNT(*) FROM {$prefix}posts")->fetchColumn();
$contentCount = (int) $pdo->query("SELECT COUNT(*) FROM {$prefix}content")->fetchColumn();
$settingsCount = (int) $pdo->query("SELECT COUNT(*) FROM {$prefix}settings")->fetchColumn();

echo "Database ready ({$driver}, prefix {$prefix}).\n";
echo "Tables: {$prefix}content, {$prefix}settings, {$prefix}posts\n";
echo "Rows: {$contentCount} content overrides, {$settingsCount} settings, {$postsCount} posts\n";

if ($importJson) {
    $legacyPosts = ebt_json_read(EBT_DATA . '/posts.json');
    if (is_array($legacyPosts) && isset($legacyPosts['posts']) && is_array($legacyPosts['posts'])) {
        if (ebt_posts_save($legacyPosts['posts'])) {
            echo 'Imported ' . count($legacyPosts['posts']) . " posts from private/data/posts.json\n";
        } else {
            fwrite(STDERR, "Could not import posts.json\n");
            exit(1);
        }
    }

    $legacySettings = ebt_json_read(EBT_DATA . '/settings.json');
    if (is_array($legacySettings)) {
        ebt_settings_save($legacySettings);
        echo "Imported settings.json\n";
    }

    $legacyPages = ebt_json_read(EBT_DATA . '/pages.json');
    if (is_array($legacyPages)) {
        $imported = 0;
        foreach ($legacyPages as $page => $values) {
            if (!is_string($page) || !is_array($values)) {
                continue;
            }
            $known = ebt_page_names();
            if (!isset($known[$page])) {
                continue;
            }
            $result = ebt_page_save($page, $values);
            $imported += (int) $result['saved'];
        }
        echo "Imported {$imported} page overrides from pages.json\n";
    }
}
