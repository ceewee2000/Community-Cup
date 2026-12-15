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
            $newId = (int)db()->lastInsertId();
            $cid = (int)($_POST['community_id'] ?? 0);
            if ($cid && assign_admin($cid, $newId)) {
                $c = get_community($cid);
                flash("Benutzer $name angelegt und als Admin von " . $c['tag'] . ' eingetragen.');
            } else {
                flash("Benutzer $name angelegt." . ($cid ? ' Die Community hat schon ' . MAX_ADMINS . ' Admins.' : ''));
            }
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
    if ($action === 'assign' && $uid) {
        $cid = (int)($_POST['community_id'] ?? 0);
        flash($cid && assign_admin($cid, $uid) ? 'Community zugewiesen.' : 'Zuweisung nicht möglich (schon zugewiesen oder bereits ' . MAX_ADMINS . ' Admins).', $cid ? 'ok' : 'err');
    }
    if ($action === 'unassign' && $uid) {
        q('DELETE FROM community_admins WHERE community_id = ? AND user_id = ?', [(int)($_POST['community_id'] ?? 0), $uid]);
        flash('Zuweisung entfernt.');
    }
    if ($action === 'delete' && $uid && $uid !== (int)$me['id']) {
        q("DELETE FROM users WHERE id = ? AND role <> 'superadmin'", [$uid]);
        flash('Benutzer gelöscht.');
    }
    redirect(base_url('admin/users.php'));
}

$users = q('SELECT * FROM users ORDER BY role DESC, username')->fetchAll();
$allCommunities = q('SELECT c.id, c.tag, c.name, e.name AS event_name FROM communities c JOIN events e ON e.id = c.event_id ORDER BY e.created_at DESC, e.id DESC, c.number')->fetchAll();
$communitySelect = function (string $empty) use ($allCommunities): string {
    $o = '<select name="community_id"><option value="">' . h($empty) . '</option>';
    foreach ($allCommunities as $c) {
        $o .= '<option value="' . (int)$c['id'] . '">' . h($c['tag'] . ' · ' . $c['name'] . ' (' . event_title($c['event_name']) . ')') . '</option>';
    }
    return $o . '</select>';
};
page_header('Benutzer', 'users');
?>
<h1>Benutzer</h1>
<table class="table">
  <tr><th>Benutzer</th><th>Rolle</th><th>Communities</th><th>Neues Passwort</th><th></th></tr>
  <?php foreach ($users as $u):
      $comms = q('SELECT c.id, c.tag, e.name FROM communities c JOIN community_admins ca ON ca.community_id = c.id JOIN events e ON e.id = c.event_id WHERE ca.user_id = ?', [$u['id']])->fetchAll(); ?>
    <tr>
      <td><?= h($u['username']) ?></td>
      <td><?= $u['role'] === 'superadmin' ? 'Super-Admin' : 'Community-Admin' ?></td>
      <td>
        <?php if ($u['role'] === 'superadmin'): ?><span class="muted">alle</span><?php else: ?>
          <?php foreach ($comms as $c): ?>
            <form method="post" class="inline-plain">
              <?= csrf_field() ?><input type="hidden" name="action" value="unassign"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>"><input type="hidden" name="community_id" value="<?= (int)$c['id'] ?>">
              <span class="tag"><?= h($c['tag']) ?></span><span class="muted small"><?= h(event_title($c['name'])) ?></span>
              <button class="link danger" title="Zuweisung entfernen">×</button>
            </form><br>
          <?php endforeach; ?>
          <?php if ($allCommunities): ?>
            <form method="post" class="inline-plain">
              <?= csrf_field() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
              <?= $communitySelect('Community wählen …') ?><button class="small">zuweisen</button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </td>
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
  <label>Admin von Community <?= $communitySelect('– später zuweisen –') ?></label>
  <button>Anlegen</button>
</form>
<?php if (!$allCommunities): ?>
  <p class="muted">Es gibt noch keine Community. Communities legst du im jeweiligen Event an (Verwaltung → Event anklicken → „Community anlegen“).</p>
<?php endif; ?>
<?php page_footer();
