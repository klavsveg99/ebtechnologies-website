<?php
declare(strict_types=1);

/* Static page markup lives in inc/templates. Client edits are stored in the
   database (table <prefix>content) keyed by a hash of the original text or link
   plus its occurrence number. Reordering or editing a template line drops the
   old key instead of moving an override onto a different line.
 *
 * Scope "main" edits visible text and link targets in <main>. Scope "shared"
 * edits the header, footer and cookie notice across every page. */

function ebt_page_names(): array
{
    return [
        'home' => 'Sākums',
        'pakalpojumi' => 'Pakalpojumi',
        'par-mums' => 'Par mums',
        'kontakti' => 'Kontakti',
        'privatuma-politika' => 'Privātuma politika',
        'sikdatnu-politika' => 'Sīkdatņu politika',
        'shared' => 'Kopīgie elementi',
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
        'shared' => '/',
    ];
}

function ebt_page_scope(string $name): string
{
    return $name === 'shared' ? 'shared' : 'main';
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

function ebt_dom_load(string $html): ?DOMDocument
{
    $dom = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $ok = $dom->loadHTML($html, LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    return $ok ? $dom : null;
}

function ebt_page_region_roots(DOMDocument $dom, string $scope): array
{
    $roots = [];
    foreach ($dom->getElementsByTagName('*') as $element) {
        $tag = strtolower($element->nodeName);
        $class = ' ' . $element->getAttribute('class') . ' ';
        if ($scope === 'main') {
            if ($tag === 'main' && ($element->getAttribute('id') === 'content' || strpos($class, ' main ') !== false)) {
                $roots[] = $element;
            }
            continue;
        }
        if ($tag === 'header' && strpos($class, ' site-header ') !== false) {
            $roots[] = $element;
        } elseif ($tag === 'footer' && strpos($class, ' site-footer ') !== false) {
            $roots[] = $element;
        } elseif ($tag === 'section' && strpos($class, ' cookie-banner ') !== false) {
            $roots[] = $element;
        } elseif ($tag === 'dialog' && $element->getAttribute('id') === 'cookie-dialog') {
            $roots[] = $element;
        }
    }
    return $roots;
}

function ebt_page_group(DOMElement $element): string
{
    $node = $element;
    while ($node instanceof DOMElement) {
        $tag = strtolower($node->nodeName);
        $class = ' ' . $node->getAttribute('class') . ' ';
        if (strpos($class, ' site-header ') !== false) {
            return 'Galvene';
        }
        if (strpos($class, ' site-footer ') !== false) {
            return 'Kājene';
        }
        if (strpos($class, ' cookie-banner ') !== false) {
            return 'Sīkdatņu paziņojums';
        }
        if ($tag === 'dialog') {
            return 'Sīkdatņu iestatījumi';
        }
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

function ebt_href_key(string $href, array &$seen): string
{
    $hash = substr(sha1($href), 0, 10);
    $seen[$hash] = ($seen[$hash] ?? 0) + 1;
    return 'href:' . $hash . '-' . $seen[$hash];
}

/* Returns editable items in DOM order. Text nodes keep the original hash key
 * format; link targets use an "href:" prefix so both can coexist. */
function ebt_page_items(DOMDocument $dom, string $scope): array
{
    $roots = ebt_page_region_roots($dom, $scope);
    $skipTags = ['script', 'style', 'noscript', 'template', 'head', 'title', 'meta', 'link'];
    $skipClasses = $scope === 'shared'
        ? ['skip-link', 'no-edit', 'visually-hidden']
        : ['skip-link', 'breadcrumbs', 'honeypot', 'no-edit', 'visually-hidden'];
    $items = [];
    $seenText = [];
    $seenHref = [];

    $collect = static function (DOMNode $node) use (&$collect, &$items, &$seenText, &$seenHref, $skipTags, $skipClasses): void {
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
            if (strtolower($node->nodeName) === 'a') {
                $href = trim($node->getAttribute('href'));
                if ($href !== '') {
                    $key = ebt_href_key($href, $seenHref);
                    $context = trim((string) $node->textContent);
                    $items[] = [
                        'kind' => 'href',
                        'key' => $key,
                        'node' => $node,
                        'tag' => 'href',
                        'attr' => 'href',
                        'original' => $href,
                        'context' => $context,
                        'group' => ebt_page_group($node),
                    ];
                }
            }
        }
        if ($node instanceof DOMText) {
            $text = $node->nodeValue;
            if ($text !== null && trim($text) !== '') {
                $parent = $node->parentNode;
                $tag = $parent instanceof DOMElement ? strtolower($parent->nodeName) : 'text';
                $original = trim($text);
                $key = ebt_page_key($original, $seenText);
                $items[] = [
                    'kind' => 'text',
                    'key' => $key,
                    'node' => $node,
                    'tag' => $tag,
                    'attr' => '',
                    'original' => $original,
                    'context' => $original,
                    'group' => $parent instanceof DOMElement ? ebt_page_group($parent) : 'Cita informācija',
                ];
            }
            return;
        }
        foreach ($node->childNodes as $child) {
            $collect($child);
        }
    };

    foreach ($roots as $root) {
        $collect($root);
    }
    return $items;
}

function ebt_page_key(string $text, array &$seen): string
{
    $hash = substr(sha1($text), 0, 10);
    $seen[$hash] = ($seen[$hash] ?? 0) + 1;
    return $hash . '-' . $seen[$hash];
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
    $template = $name === 'shared' ? 'home' : $name;
    $scope = ebt_page_scope($name);
    $dom = ebt_page_load($template);
    if ($dom === null) {
        return [];
    }
    $overrides = ebt_page_overrides($name);
    $multilineTags = ['p', 'li', 'td', 'th', 'dd', 'blockquote', 'figcaption', 'textarea'];
    $fields = [];
    foreach (ebt_page_items($dom, $scope) as $item) {
        $key = $item['key'];
        $text = isset($overrides[$key]) ? $overrides[$key] : $item['original'];
        $isHref = $item['kind'] === 'href';
        $fields[] = [
            'key' => $key,
            'kind' => $item['kind'],
            'tag' => $item['tag'],
            'group' => $item['group'],
            'text' => $text,
            'original' => $item['original'],
            'context' => $item['context'],
            'changed' => isset($overrides[$key]),
            'multiline' => !$isHref && (in_array($item['tag'], $multilineTags, true) || mb_strlen($text) > 90),
        ];
    }
    return $fields;
}

function ebt_sanitize_href(string $href): ?string
{
    $href = trim(str_replace(["\r", "\n", "\t"], '', $href));
    if ($href === '' || strlen($href) > 500 || preg_match('/[\x00-\x1F\x7F]/', $href)) {
        return null;
    }
    if (preg_match('/^([a-zA-Z][a-zA-Z0-9+.-]*):/', $href, $match)) {
        $scheme = strtolower($match[1]);
        if (!in_array($scheme, ['http', 'https', 'mailto', 'tel'], true)) {
            return null;
        }
    }
    return $href;
}

/* Returns ['saved' => int, 'errors' => string[]]. Stores only values that
 * differ from the template and removes overrides edited back to default. */
function ebt_page_save(string $name, array $values): array
{
    $template = $name === 'shared' ? 'home' : $name;
    $scope = ebt_page_scope($name);
    $dom = ebt_page_load($template);
    if ($dom === null) {
        return ['saved' => 0, 'errors' => ['Lapas teksts nav atrasts.']];
    }

    $items = [];
    foreach (ebt_page_items($dom, $scope) as $item) {
        $items[$item['key']] = $item;
    }

    $errors = [];
    $changes = [];
    $saved = 0;
    foreach ($values as $key => $value) {
        $key = (string) $key;
        if (!is_string($value) || !isset($items[$key])) {
            continue;
        }
        $item = $items[$key];
        if ($item['kind'] === 'href') {
            $clean = ebt_sanitize_href($value);
            if ($clean === null) {
                $context = $item['context'] !== '' ? ' (' . mb_substr($item['context'], 0, 40) . ')' : '';
                $errors[] = 'Nederīga saite' . $context . ': atļautas http, https, mailto, tel vai relatīvas saites.';
                continue;
            }
        } else {
            $clean = trim(str_replace(["\r\n", "\r"], "\n", $value));
        }
        if ($clean === $item['original']) {
            $changes[$key] = null;
        } else {
            $changes[$key] = $clean;
            $saved++;
        }
    }

    if ($errors) {
        return ['saved' => 0, 'errors' => $errors];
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

function ebt_apply_overrides_to_dom(DOMDocument $dom, string $scope, array $overrides): void
{
    if (!$overrides) {
        return;
    }
    foreach (ebt_page_items($dom, $scope) as $item) {
        $key = $item['key'];
        if (!isset($overrides[$key]) || !is_string($overrides[$key])) {
            continue;
        }
        $value = $overrides[$key];
        if ($item['kind'] === 'href') {
            $safe = ebt_sanitize_href($value);
            if ($safe !== null && $item['node'] instanceof DOMElement) {
                $item['node']->setAttribute('href', $safe);
            }
            continue;
        }
        if ($item['node'] instanceof DOMText) {
            $original = (string) $item['node']->nodeValue;
            preg_match('/^(\s*)(.*?)(\s*)$/s', $original, $parts);
            $item['node']->nodeValue = ($parts[1] ?? '') . $value . ($parts[3] ?? '');
        }
    }
}

function ebt_apply_shared_overrides_to_html(string $html): string
{
    $overrides = ebt_page_overrides('shared');
    if (!$overrides) {
        return $html;
    }
    $dom = ebt_dom_load($html);
    if ($dom === null) {
        return $html;
    }
    ebt_apply_overrides_to_dom($dom, 'shared', $overrides);
    $rendered = $dom->saveHTML();
    return $rendered !== false ? $rendered : $html;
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
    $shared = ebt_page_overrides('shared');

    if ($overrides || $shared) {
        $dom = ebt_dom_load($html);
        if ($dom !== null) {
            if ($overrides) {
                ebt_apply_overrides_to_dom($dom, 'main', $overrides);
            }
            if ($shared) {
                ebt_apply_overrides_to_dom($dom, 'shared', $shared);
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
