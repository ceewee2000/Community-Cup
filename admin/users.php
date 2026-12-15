<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$me = require_superadmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    $uid = (int)($_POST['user_id'] ?? 0);

    if ($action === 'create') {
        $name = trim((string)($_POST['username'] ?? ''));
        $pass = (string)($_POST['password'] ?? '');
        if ($name === '' || strlen($pass) < 8) {
            flash('Benutzername angeben, Passwort mindestens 8 Zeichen.', 'err');
        } elseif (q('SELECT 1 FROM users WHERE username = ?', [$name])->fetchColumn()) {
            flash('Den Benutzernamen gibt es schon.', 'err');
        } else {
            q("INSERT INTO users (username, password_hash, role) VALUES (?, ?, 'admin')", [$name, password_hash($pass, PASSWORD_DEFAULT)]);
            flash("Benutzer $name angelegt. Weise ihn jetzt auf der Seite einer Community zu.");
        }
    }
    if ($action === 'reset' && $uid) {
        $pass = (string)($_POST['password'] ?? '');
        if (strlen($pass) < 8) {
            flash('Passwort mindestens 8 Zeichen.', 'err');
        } else {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $uid]);
            flash('Passwort gesetzt.');
        }
    }
    if ($action === 'delete' && $uid && $uid !== (int)$me['id']) {
        q("DELETE FROM users WHERE id = ? AND role <> 'superadmin'", [$uid]);
        flash('Benutzer gelöscht.');
    }
    redirect(base_url('admin/users.php'));
}

$users = q('SELECT * FROM users ORDER BY role DESC, username')->fetchAll();
page_header('Benutzer', 'users');
?>
<h1>Benutzer</h1>
<table class="table">
  <tr><th>Benutzer</th><th>Rolle</th><th>Communities</th><th>Neues Passwort</th><th></th></tr>
  <?php foreach ($users as $u):
      $comms = q('SELECT c.tag, e.name FROM communities c JOIN community_admins ca ON ca.community_id = c.id JOIN events e ON e.id = c.event_id WHERE ca.user_id = ?', [$u['id']])->fetchAll(); ?>
    <tr>
      <td><?= h($u['username']) ?></td>
      <td><?= $u['role'] === 'superadmin' ? 'Super-Admin' : 'Community-Admin' ?></td>
      <td><?= h(implode(', ', array_map(fn($c) => $c['tag'] . ' (' . event_title($c['name']) . ')', $comms))) ?></td>
      <td>
        <form method="post" class="inline-plain">
          <?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
          <input type="password" name="password" minlength="8" required placeholder="neues Passwort" size="14"><button class="small">setzen</button>
        </form>
      </td>
      <td>
        <?php if ($u['role'] !== 'superadmin'): ?>
          <form method="post" class="inline-plain" onsubmit="return confirm('<?= h(addslashes($u['username'])) ?> löschen?')">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <button class="link danger">löschen</button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
</table>

<h2>Community-Admin anlegen</h2>
<form method="post" class="card inline">
  <?= csrf_field() ?><input type="hidden" name="action" value="create">
  <label>Benutzername <input name="username" required></label>
  <label>Passwort <input type="password" name="password" required minlength="8"></label>
  <button>Anlegen</button>
</form>
<?php page_footer();
