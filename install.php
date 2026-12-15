<?php
// One-time setup: creates the tables and the super-admin account.
// Locks itself as soon as a super-admin exists. You can delete this file afterwards.
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$driver = db()->getAttribute(PDO::ATTR_DRIVER_NAME);
$schema = file_get_contents(__DIR__ . '/sql/schema.' . ($driver === 'sqlite' ? 'sqlite' : 'mysql') . '.sql');
foreach (array_filter(array_map('trim', explode(';', $schema))) as $stmt) {
    db()->exec($stmt);
}

$hasSuper = (bool)q("SELECT 1 FROM users WHERE role = 'superadmin'")->fetchColumn();
$error = '';

if (!$hasSuper && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = trim((string)($_POST['username'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');
    if ($user === '' || strlen($pass) < 8) {
        $error = 'Benutzername angeben, Passwort mindestens 8 Zeichen.';
    } else {
        q("INSERT INTO users (username, password_hash, role) VALUES (?, ?, 'superadmin')",
            [$user, password_hash($pass, PASSWORD_DEFAULT)]);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)db()->lastInsertId();
        flash('Installation fertig. Du bist als Super-Admin angemeldet. Lösche install.php am besten vom Server.');
        redirect(base_url('admin/index.php'));
    }
}

page_header('Installation');
?>
<h1>Installation</h1>
<?php if ($hasSuper): ?>
  <p>Bereits installiert. Die Tabellen sind aktuell. <a href="<?= h(base_url('login.php')) ?>">Zur Anmeldung</a></p>
<?php else: ?>
  <p>Die Datenbanktabellen sind angelegt. Lege jetzt den Super-Admin an.</p>
  <?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>
  <form method="post" class="card narrow">
    <label>Benutzername <input name="username" required autofocus></label>
    <label>Passwort <input type="password" name="password" required minlength="8"></label>
    <button>Super-Admin anlegen</button>
  </form>
<?php endif;
page_footer();
