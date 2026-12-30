<?php
declare(strict_types=1);

/* Copy for the blog pages that is not a post: the archive intro, the note
   under the article body and the closing call to action. */

function ebt_settings_defaults(): array
{
    return [
        'news_title' => 'Atbalsta programmu jaunumi',
        'news_lead' => 'Būtiskākās izmaiņas un skaidrojumi par atbalsta iespējām uzņēmējiem. Konkrētu programmu aktuālos nosacījumus pārbaudām katram projektam atsevišķi.',
        'news_note' => 'Raksti atspoguļo situāciju publicēšanas brīdī. Pirms pieteikšanās pārbaudām aktuālos termiņus un nosacījumus.',
        'post_note' => 'Raksts atspoguļo situāciju publicēšanas brīdī. Programmu nosacījumi un termiņi laika gaitā mainās, tāpēc aktuālo informāciju pārbaudām katram projektam atsevišķi.',
        'post_cta_title' => 'Vai jūsu projektam ir pieejams atbalsts?',
        'post_cta_text' => 'Izvērtēsim situāciju un palīdzēsim saprast iespējas.',
    ];
}

function ebt_settings(): array
{
    $stored = [];
    $loaded = false;
    $pdo = ebt_db();
    if ($pdo !== null) {
        try {
            $prefix = ebt_db_prefix();
            $rows = $pdo->query("SELECT setting_key, value_text FROM {$prefix}settings")->fetchAll();
            foreach ($rows as $row) {
                $stored[(string) $row['setting_key']] = (string) $row['value_text'];
            }
            $loaded = true;
        } catch (Throwable $error) {
            error_log('EB Technologies settings read error: ' . $error->getMessage());
        }
    }
    if (!$loaded) {
        $legacy = ebt_json_read(EBT_DATA . '/settings.json');
        if (is_array($legacy)) {
            $stored = $legacy;
        }
    }
    return array_merge(ebt_settings_defaults(), $stored);
}

function ebt_setting(string $key): string
{
    $settings = ebt_settings();
    return (string) ($settings[$key] ?? '');
}

function ebt_settings_save(array $values): bool
{
    $pdo = ebt_db();
    if ($pdo === null) {
        return false;
    }
    $defaults = ebt_settings_defaults();
    try {
        $prefix = ebt_db_prefix();
        $pdo->beginTransaction();
        $delete = $pdo->prepare("DELETE FROM {$prefix}settings WHERE setting_key = ?");
        $insert = $pdo->prepare("INSERT INTO {$prefix}settings (setting_key, value_text) VALUES (?, ?)");
        foreach ($defaults as $key => $default) {
            if (!array_key_exists($key, $values)) {
                continue;
            }
            $value = (string) $values[$key];
            $delete->execute([$key]);
            if ($value !== $default) {
                $insert->execute([$key, $value]);
            }
        }
        $pdo->commit();
        return true;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('EB Technologies settings save error: ' . $error->getMessage());
        return false;
    }
}
