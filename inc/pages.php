<?php
declare(strict_types=1);

require_once __DIR__ . '/settings.php';

/* Static page markup lives in inc/templates. Client edits are stored in the
   database (table <prefix>content) keyed by a hash of the original text plus
   its occurrence number. Only visible text in <main> is editable; links and
   structure stay fixed. Contact and company details are handled globally in
   inc/settings.php. */

function ebt_page_names(): array
{
    return [
        'home' => 'Sākums',
        'pakalpojumi' => 'Pakalpojumi',
        'par-mums' => 'Par mums',
        'kontakti' => 'Kontakti',
        'privatuma-politika' => 'Privātuma politika',
        'sikdatnu-politika' => 'Sīkdatņu politika',
    ];
}

function ebt_page_urls(): array
{
    return [
        'home' => '/',
        'pakalpojumi' => '/pakalpojumi/',
        'par-mums' => '/par-mums/',
        'kontakti' => '/kontakti/',
        'privatuma-politika' => '/privatuma-politika/',
        'sikdatnu-politika' => '/sikdatnu-politika/',
    ];
}

function ebt_template_file(string $name): string
{
    return EBT_ROOT . '/inc/templates/' . $name . '.html';
}

function ebt_page_load(string $name): ?DOMDocument
{
    $file = ebt_template_file($name);
    if (!is_file($file)) {
        return null;
    }
    $html = file_get_contents($file);
    if ($html === false || $html === '') {
        return null;
    }
    return ebt_dom_load($html);
}

function ebt_page_group(DOMElement $element): string
{
    $node = $element;
    while ($node instanceof DOMElement) {
        $tag = strtolower($node->nodeName);
        if (in_array($tag, ['section', 'header', 'footer'], true)) {
            $labelledBy = $node->getAttribute('aria-labelledby');
            if ($labelledBy !== '' && $node->ownerDocument !== null) {
                $label = $node->ownerDocument->getElementById($labelledBy);
                if ($label !== null && trim($label->textContent) !== '') {
                    return trim($label->textContent);
                }
            }
            foreach (['h1', 'h2', 'h3'] as $heading) {
                $found = $node->getElementsByTagName($heading);
                if ($found->length > 0 && trim($found->item(0)->textContent) !== '') {
                    return trim($found->item(0)->textContent);
                }
            }
            return 'Sadaļa';
        }
        $node = $node->parentNode;
    }
    return 'Cita informācija';
}

function ebt_field_label(DOMElement $element): string
{
    $tag = strtolower($element->nodeName);
    $class = ' ' . $element->getAttribute('class') . ' ';
    if ($tag === 'h1') {
        return 'Galvenais virsraksts';
    }
    if (in_array($tag, ['h2', 'h3', 'h4', 'h5', 'h6'], true)) {
        return 'Virsraksts';
    }
    if ($tag === 'button') {
        return 'Pogas teksts';
    }
    if ($tag === 'a') {
        return strpos($class, ' button ') !== false ? 'Pogas teksts' : 'Saites teksts';
    }
    if ($tag === 'summary') {
        return 'Jautājums';
    }
    if ($tag === 'label') {
        return 'Lauka nosaukums';
    }
    if ($tag === 'blockquote') {
        return 'Citāts';
    }
    if ($tag === 'figcaption') {
        return 'Paraksts';
    }
    if (in_array($tag, ['th', 'td'], true)) {
        return 'Tabulas teksts';
    }
    if (in_array($tag, ['dt', 'dd'], true)) {
        return 'Rekvizītu teksts';
    }
    return 'Teksts';
}

function ebt_page_key(string $text, array &$seen): string
{
    $hash = substr(sha1($text), 0, 10);
    $seen[$hash] = ($seen[$hash] ?? 0) + 1;
    return $hash . '-' . $seen[$hash];
}

/* Returns editable text nodes in DOM order. Contact and company values are
 * skipped because they are edited once under "Kontakti un uzņēmums". */
function ebt_page_items(DOMDocument $dom): array
{
    $root = null;
    foreach ($dom->getElementsByTagName('main') as $main) {
        if ($main->getAttribute('id') === 'content') {
            $root = $main;
            break;
        }
    }
    if ($root === null) {
        return [];
    }

    $defaults = ebt_settings_defaults();
    $skipExact = [
        (string) $defaults['company_name'],
        (string) $defaults['company_tagline'],
        (string) $defaults['company_reg'],
        (string) $defaults['contact_phone'],
        (string) $defaults['contact_email'],
    ];
    $skipTags = ['script', 'style', 'noscript', 'template'];
    $skipClasses = ['skip-link', 'breadcrumbs', 'honeypot', 'no-edit', 'visually-hidden'];
    $seen = [];
    $items = [];

    $collect = static function (DOMNode $node) use (&$collect, &$seen, &$items, $skipExact, $skipTags, $skipClasses): void {
        if ($node instanceof DOMElement) {
            if (in_array(strtolower($node->nodeName), $skipTags, true)) {
                return;
            }
            $class = ' ' . $node->getAttribute('class') . ' ';
            foreach ($skipClasses as $skipClass) {
                if (strpos($class, ' ' . $skipClass . ' ') !== false) {
                    return;
                }
            }
        }
        if ($node instanceof DOMText) {
            $text = $node->nodeValue;
            if ($text !== null && trim($text) !== '') {
                $parent = $node->parentNode;
                $original = trim($text);
                if (in_array($original, $skipExact, true)) {
                    return;
                }
                $key = ebt_page_key($original, $seen);
                $items[] = [
                    'key' => $key,
                    'node' => $node,
                    'tag' => $parent instanceof DOMElement ? strtolower($parent->nodeName) : 'text',
                    'original' => $original,
                    'label' => $parent instanceof DOMElement ? ebt_field_label($parent) : 'Teksts',
                    'group' => $parent instanceof DOMElement ? ebt_page_group($parent) : 'Cita informācija',
                ];
            }
            return;
        }
        foreach ($node->childNodes as $child) {
            $collect($child);
        }
    };
    $collect($root);
    return $items;
}

function ebt_page_overrides(string $name): array
{
    if (isset($GLOBALS['ebt_page_overrides'][$name]) && is_array($GLOBALS['ebt_page_overrides'][$name])) {
        return $GLOBALS['ebt_page_overrides'][$name];
    }
    $out = [];
    $pdo = ebt_db();
    $loaded = false;
    if ($pdo !== null) {
        try {
            $prefix = ebt_db_prefix();
            $stmt = $pdo->prepare("SELECT field_key, value_text FROM {$prefix}content WHERE page_name = ?");
            $stmt->execute([$name]);
            foreach ($stmt->fetchAll() as $row) {
                $out[(string) $row['field_key']] = (string) $row['value_text'];
            }
            $loaded = true;
        } catch (Throwable $error) {
            error_log('EB Technologies content read error: ' . $error->getMessage());
        }
    }
    if (!$loaded) {
        $legacy = ebt_json_read(EBT_DATA . '/pages.json');
        if (is_array($legacy) && isset($legacy[$name]) && is_array($legacy[$name])) {
            foreach ($legacy[$name] as $key => $value) {
                if (is_string($value)) {
                    $out[(string) $key] = $value;
                }
            }
        }
    }
    $GLOBALS['ebt_page_overrides'][$name] = $out;
    return $out;
}

function ebt_page_clear_cache(?string $name = null): void
{
    if ($name === null) {
        $GLOBALS['ebt_page_overrides'] = [];
    } else {
        unset($GLOBALS['ebt_page_overrides'][$name]);
    }
}

function ebt_page_fields(string $name): array
{
    $dom = ebt_page_load($name);
    if ($dom === null) {
        return [];
    }
    $overrides = ebt_page_overrides($name);
    $multilineTags = ['p', 'li', 'td', 'th', 'dd', 'blockquote', 'figcaption', 'textarea'];
    $fields = [];
    foreach (ebt_page_items($dom) as $item) {
        $key = $item['key'];
        $text = isset($overrides[$key]) ? $overrides[$key] : $item['original'];
        $fields[] = [
            'key' => $key,
            'tag' => $item['tag'],
            'label' => $item['label'],
            'group' => $item['group'],
            'text' => $text,
            'original' => $item['original'],
            'changed' => isset($overrides[$key]),
            'multiline' => in_array($item['tag'], $multilineTags, true) || mb_strlen($text) > 90,
        ];
    }
    return $fields;
}

/* Returns ['saved' => int, 'errors' => string[]]. Stores only values that
 * differ from the template and removes overrides edited back to default. */
function ebt_page_save(string $name, array $values): array
{
    $dom = ebt_page_load($name);
    if ($dom === null) {
        return ['saved' => 0, 'errors' => ['Lapas teksts nav atrasts.']];
    }

    $items = [];
    foreach (ebt_page_items($dom) as $item) {
        $items[$item['key']] = $item;
    }

    $changes = [];
    $saved = 0;
    foreach ($values as $key => $value) {
        $key = (string) $key;
        if (!is_string($value) || !isset($items[$key])) {
            continue;
        }
        $clean = trim(str_replace(["\r\n", "\r"], "\n", $value));
        if ($clean === $items[$key]['original']) {
            $changes[$key] = null;
        } else {
            $changes[$key] = $clean;
            $saved++;
        }
    }

    $pdo = ebt_db();
    if ($pdo === null) {
        return ['saved' => 0, 'errors' => [ebt_db_error_message()]];
    }

    try {
        $prefix = ebt_db_prefix();
        $pdo->beginTransaction();
        $delete = $pdo->prepare("DELETE FROM {$prefix}content WHERE page_name = ? AND field_key = ?");
        $insert = $pdo->prepare("INSERT INTO {$prefix}content (page_name, field_key, value_text) VALUES (?, ?, ?)");
        foreach ($changes as $key => $value) {
            $delete->execute([$name, $key]);
            if ($value !== null) {
                $insert->execute([$name, $key, $value]);
            }
        }
        $pdo->commit();
        ebt_page_clear_cache($name);
        return ['saved' => $saved, 'errors' => []];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('EB Technologies content save error: ' . $error->getMessage());
        return ['saved' => 0, 'errors' => [ebt_db_error_message()]];
    }
}

function ebt_page_reset(string $name): bool
{
    $pdo = ebt_db();
    if ($pdo === null) {
        return false;
    }
    try {
        $prefix = ebt_db_prefix();
        $stmt = $pdo->prepare("DELETE FROM {$prefix}content WHERE page_name = ?");
        $stmt->execute([$name]);
        ebt_page_clear_cache($name);
        return true;
    } catch (Throwable $error) {
        error_log('EB Technologies content reset error: ' . $error->getMessage());
        return false;
    }
}

function ebt_apply_overrides_to_dom(DOMDocument $dom, array $overrides): void
{
    if (!$overrides) {
        return;
    }
    foreach (ebt_page_items($dom) as $item) {
        $key = $item['key'];
        if (!isset($overrides[$key]) || !is_string($overrides[$key])) {
            continue;
        }
        if ($item['node'] instanceof DOMText) {
            $original = (string) $item['node']->nodeValue;
            preg_match('/^(\s*)(.*?)(\s*)$/s', $original, $parts);
            $item['node']->nodeValue = ($parts[1] ?? '') . $overrides[$key] . ($parts[3] ?? '');
        }
    }
}

function ebt_page_render(string $name): void
{
    $file = ebt_template_file($name);
    if (!is_file($file)) {
        http_response_code(404);
        echo 'Lapa nav atrasta.';
        return;
    }
    $html = (string) file_get_contents($file);
    $overrides = ebt_page_overrides($name);
    $details = ebt_site_details_changed();

    if ($overrides || $details) {
        $dom = ebt_dom_load($html);
        if ($dom !== null) {
            if ($overrides) {
                ebt_apply_overrides_to_dom($dom, $overrides);
            }
            if ($details) {
                ebt_apply_site_details_to_dom($dom);
            }
            $rendered = $dom->saveHTML();
            if ($rendered !== false) {
                $html = $rendered;
            }
        }
    }

    header('Content-Type: text/html; charset=utf-8');
    echo $html;
}
