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
        'company_name' => 'EB Technologies',
        'company_tagline' => 'ES fondu un valsts atbalsta piesaiste, projektu vadība un inovāciju attīstība kopš 2020. gada.',
        'company_reg' => 'LV40203255838',
        'contact_phone' => '+371 29 179 536',
        'contact_email' => 'edgars.babris@ebtechnologies.lv',
        'contact_x' => '@EdgarsBabris',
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

function ebt_site_detail_keys(): array
{
    return ['company_name', 'company_tagline', 'company_reg', 'contact_phone', 'contact_email', 'contact_x'];
}

function ebt_site_details_changed(): bool
{
    $settings = ebt_settings();
    $defaults = ebt_settings_defaults();
    foreach (ebt_site_detail_keys() as $key) {
        if (trim((string) ($settings[$key] ?? '')) !== (string) $defaults[$key]) {
            return true;
        }
    }
    return false;
}

function ebt_apply_site_details_to_dom(DOMDocument $dom): void
{
    if (!ebt_site_details_changed()) {
        return;
    }
    $settings = ebt_settings();
    $defaults = ebt_settings_defaults();
    $company = trim((string) $settings['company_name']);
    $tagline = trim((string) $settings['company_tagline']);
    $reg = trim((string) $settings['company_reg']);
    $phone = trim((string) $settings['contact_phone']);
    $email = trim((string) $settings['contact_email']);
    $handleInput = trim((string) $settings['contact_x']);
    $handle = '@' . ltrim($handleInput, '@');
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    $tel = (strpos($phone, '+') === 0 ? '+' : '') . $digits;

    $replacements = [];
    foreach ([
        [(string) $defaults['company_name'], $company],
        [(string) $defaults['company_tagline'], $tagline],
        [(string) $defaults['company_reg'], $reg],
        [(string) $defaults['contact_phone'], $phone],
        [(string) $defaults['contact_email'], $email],
        ['@EdgarsBabris', $handle],
    ] as $pair) {
        if ($pair[0] !== '' && $pair[1] !== '' && $pair[0] !== $pair[1]) {
            $replacements[$pair[0]] = $pair[1];
        }
    }
    if (!$replacements) {
        return;
    }

    $walk = static function (DOMNode $node) use (&$walk, $replacements): void {
        if ($node instanceof DOMElement) {
            $tag = strtolower($node->nodeName);
            if (in_array($tag, ['script', 'style', 'noscript', 'template'], true)) {
                return;
            }
        }
        if ($node instanceof DOMText) {
            $node->nodeValue = strtr((string) $node->nodeValue, $replacements);
            return;
        }
        foreach ($node->childNodes as $child) {
            $walk($child);
        }
    };
    if ($dom->documentElement !== null) {
        $walk($dom->documentElement);
    }

    foreach ($dom->getElementsByTagName('*') as $element) {
        $href = $element->getAttribute('href');
        if ($href !== '') {
            $newHref = $href;
            if (strpos($href, 'tel:') === 0 && $tel !== '') {
                $newHref = 'tel:' . $tel;
            } elseif (strpos($href, 'mailto:') === 0 && $email !== '') {
                $newHref = 'mailto:' . $email;
            } elseif (strpos($href, 'https://wa.me/') === 0 && $digits !== '') {
                $newHref = 'https://wa.me/' . $digits;
            } elseif (preg_match('#^https://x\.com/[A-Za-z0-9_]+/?$#', $href)) {
                $newHref = 'https://x.com/' . ltrim($handle, '@');
            }
            if ($newHref !== $href) {
                $element->setAttribute('href', $newHref);
            }
        }
        foreach (['content', 'title', 'placeholder'] as $attr) {
            $value = $element->getAttribute($attr);
            if ($value !== '') {
                $newValue = strtr($value, $replacements);
                if ($newValue !== $value) {
                    $element->setAttribute($attr, $newValue);
                }
            }
        }
    }
}

function ebt_apply_site_details_to_html(string $html): string
{
    if (!ebt_site_details_changed()) {
        return $html;
    }
    $dom = ebt_dom_load($html);
    if ($dom === null) {
        return $html;
    }
    ebt_apply_site_details_to_dom($dom);
    $rendered = $dom->saveHTML();
    return $rendered !== false ? $rendered : $html;
}
