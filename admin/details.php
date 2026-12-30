<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/bootstrap.php';
require EBT_ROOT . '/inc/auth.php';
require EBT_ROOT . '/inc/admin-layout.php';
require EBT_ROOT . '/inc/settings.php';

ebt_require_login();

$errors = [];
$settings = ebt_settings();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    ebt_csrf_check();
    $values = [];
    foreach (['company_name', 'company_tagline', 'company_reg', 'contact_phone', 'contact_email', 'contact_x'] as $key) {
        $values[$key] = ebt_post_string($key);
    }

    if ($values['company_name'] === '') {
        $errors[] = 'Uzņēmuma nosaukums ir obligāts.';
    }
    if ($values['company_tagline'] === '') {
        $errors[] = 'Uzņēmuma apraksts ir obligāts.';
    }
    if ($values['company_reg'] === '') {
        $errors[] = 'Reģistrācijas numurs ir obligāts.';
    }
    if (!preg_match('/^\+?[0-9 ()-]{6,30}$/', $values['contact_phone'])) {
        $errors[] = 'Tālruņa numurs nav derīgs.';
    }
    if (!filter_var($values['contact_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'E-pasta adrese nav derīga.';
    }
    $handle = ltrim($values['contact_x'], '@');
    if (!preg_match('/^[A-Za-z0-9_]{1,15}$/', $handle)) {
        $errors[] = 'X kontam jābūt līdz 15 burtiem, cipariem vai pasvītrām.';
    } else {
        $values['contact_x'] = '@' . $handle;
    }

    if (!$errors) {
        if (ebt_settings_save($values)) {
            ebt_redirect('/admin/details.php?saved=1');
        }
        $errors[] = 'Neizdevās saglabāt datus. ' . ebt_db_error_message();
    }
    $settings = array_merge($settings, $values);
}

ebt_admin_head('Kontakti un uzņēmums', 'pages');
if ($errors) {
    echo '    <div class="flash flash--error"><strong>Lūdzu, izlabojiet:</strong><ul>';
    foreach ($errors as $error) {
        echo '<li>' . e($error) . '</li>';
    }
    echo '</ul></div>' . "\n";
}
if (isset($_GET['saved'])) {
    echo '    <p class="flash">Izmaiņas saglabātas.</p>' . "\n";
}
?>

    <div class="toolbar">
      <a class="hint" href="/admin/pages.php">← Visas lapas</a>
      <a class="hint" href="/" target="_blank" rel="noopener">Skatīt vietni</a>
    </div>

    <p class="lead">Uzņēmuma un kontaktu dati, kas redzami galvenē, kājenē un kontaktu sadaļās visās lapās.</p>

    <form method="post" action="/admin/details.php">
      <?= ebt_csrf_field() ?>

      <h2>Uzņēmums</h2>
      <label class="field">
        <span class="field-label">Uzņēmuma nosaukums</span>
        <input type="text" name="company_name" value="<?= e($settings['company_name']) ?>" required>
      </label>
      <label class="field">
        <span class="field-label">Uzņēmuma apraksts</span>
        <textarea name="company_tagline" rows="3" required><?= e($settings['company_tagline']) ?></textarea>
      </label>
      <label class="field">
        <span class="field-label">Reģistrācijas numurs</span>
        <input type="text" name="company_reg" value="<?= e($settings['company_reg']) ?>" required>
      </label>

      <h2>Kontakti</h2>
      <label class="field">
        <span class="field-label">Tālrunis</span>
        <input type="text" name="contact_phone" value="<?= e($settings['contact_phone']) ?>" required>
      </label>
      <label class="field">
        <span class="field-label">E-pasts</span>
        <input type="text" name="contact_email" value="<?= e($settings['contact_email']) ?>" required>
      </label>
      <label class="field">
        <span class="field-label">X konts</span>
        <input type="text" name="contact_x" value="<?= e($settings['contact_x']) ?>" required>
        <span class="field-hint">Konta nosaukums, piemēram, @EdgarsBabris.</span>
      </label>

      <button class="button button--solid" type="submit">Saglabāt izmaiņas</button>
    </form>

<?php
ebt_admin_foot();
