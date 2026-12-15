<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $u = q('SELECT * FROM users WHERE username = ?', [trim((string)($_POST['username'] ?? ''))])->fetch();
    if ($u && password_verify((string)($_POST['password'] ?? ''), $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$u['id'];
        $next = (string)($_POST['next'] ?? '');
        $safe = $next !== '' && $next[0] === '/' && substr($next, 0, 2) !== '//' && strpos($next, '\\') === false;
        redirect($safe ? $next : base_url('admin/index.php'));
    }
    usleep(500000); // slow down guessing
    $error = 'Benutzername oder Passwort falsch.';
}

page_header('Anmelden');
?>
<h1>Anmelden</h1>
<?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>
<form method="post" class="card narrow">
  <?= csrf_field() ?><input type="hidden" name="next" value="<?= h($_GET['next'] ?? ($_POST['next'] ?? '')) ?>">
  <label>Benutzername <input name="username" required autofocus></label>
  <label>Passwort <input type="password" name="password" required></label>
  <button>Anmelden</button>
</form>
<?php page_footer();
