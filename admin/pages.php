<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/bootstrap.php';
require EBT_ROOT . '/inc/auth.php';
require EBT_ROOT . '/inc/admin-layout.php';
require EBT_ROOT . '/inc/pages.php';

ebt_require_login();
ebt_admin_head('Lapas', 'pages');

$urls = ebt_page_urls();
?>

    <p class="lead">Katra lapa tiek rediģēta atsevišķi. Sadaļas, izkārtojums un saišu adreses ir fiksētas, mainīt var virsrakstus, tekstus un pogu nosaukumus. Uzņēmuma un kontaktu dati kopīgi visām lapām ir atsevišķi zemāk.</p>

    <table class="table">
      <thead>
        <tr><th>Lapa</th><th>Adrese</th><th></th></tr>
      </thead>
      <tbody>
<?php foreach (ebt_page_names() as $name => $label): ?>
        <tr>
          <td><?= e($label) ?></td>
          <td><a href="<?= e($urls[$name]) ?>" target="_blank" rel="noopener"><?= e($urls[$name]) ?></a></td>
          <td class="actions"><a class="button button--small" href="/admin/page.php?p=<?= e(rawurlencode($name)) ?>">Labot tekstu</a></td>
        </tr>
<?php endforeach; ?>
        <tr>
          <td>Jaunumu lapa</td>
          <td><a href="/jaunumi/" target="_blank" rel="noopener">/jaunumi/</a></td>
          <td class="actions"><a class="button button--small" href="/admin/settings.php">Labot tekstu</a></td>
        </tr>
        <tr>
          <td>Kontakti un uzņēmums</td>
          <td>Visās lapās</td>
          <td class="actions"><a class="button button--small" href="/admin/details.php">Labot datus</a></td>
        </tr>
      </tbody>
    </table>

<?php
ebt_admin_foot();
