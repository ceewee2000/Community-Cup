<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
require_superadmin();

$event = get_event((int)($_GET['id'] ?? 0));
if (!$event) {
    http_response_code(404);
    exit('Event nicht gefunden.');
}
$eid = (int)$event['id'];
$self = base_url('admin/event.php?id=' . $eid);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'settings') {
        $name    = trim((string)($_POST['name'] ?? ''));
        $teams   = max(1, min(9, (int)($_POST['teams_per_community'] ?? 4)));
        $drivers = max(1, min(9, (int)($_POST['drivers_per_team'] ?? 5)));
        $cap     = max(0, (int)($_POST['rating_cap'] ?? $drivers * DEFAULT_RATING_PER_DRIVER));
        $min     = max(0, (int)($_POST['min_starts'] ?? 12));
        $maxSlot = (int)q('SELECT COALESCE(MAX(d.slot), 0) FROM drivers d JOIN teams t ON t.id = d.team_id
                           JOIN communities c ON c.id = t.community_id WHERE c.event_id = ?', [$eid])->fetchColumn();
        if ($name === '') {
            flash('Name darf nicht leer sein.', 'err');
        } elseif ($drivers < $maxSlot) {
            flash("Es sind schon Fahrer auf Platz $maxSlot eingetragen. Erst diese entfernen.", 'err');
        } else {
            q('UPDATE events SET name = ?, teams_per_community = ?, drivers_per_team = ?, rating_cap = ?, min_starts = ? WHERE id = ?',
                [$name, $teams, $drivers, $cap, $min, $eid]);
            sync_teams($eid);
            flash('Einstellungen gespeichert.');
        }
    }

    if ($action === 'add_community') {
        $name = trim((string)($_POST['name'] ?? ''));
        $tag  = strtoupper(trim((string)($_POST['tag'] ?? '')));
        $num  = (int)($_POST['number'] ?? 0);
        $used = array_map('intval', array_column(get_communities($eid), 'number'));
        $tags = array_column(get_communities($eid), 'tag');
        if ($name === '' || !preg_match('/^[A-Z0-9]{2,6}$/', $tag)) {
            flash('Name und Kürzel (2 bis 6 Buchstaben/Ziffern) angeben.', 'err');
        } elseif ($num < 1 || $num > 9 || in_array($num, $used, true)) {
            flash('Die Community-Nummer muss 1 bis 9 sein und darf noch nicht vergeben sein.', 'err');
        } elseif (in_array($tag, $tags, true)) {
            flash('Dieses Kürzel gibt es in diesem Event schon.', 'err');
        } else {
            q('INSERT INTO communities (event_id, name, tag, number) VALUES (?, ?, ?, ?)', [$eid, $name, $tag, $num]);
            $newId = (int)db()->lastInsertId();
            $logoUrl = clean_logo_url((string)($_POST['logo_url'] ?? ''));
            if ($logoUrl && ($local = store_image_from_url($logoUrl, 'logos', 'c' . $newId))) {
                q('UPDATE communities SET logo_url = ? WHERE id = ?', [$local, $newId]);
            } elseif ($logoUrl) {
                flash("Community $tag angelegt, aber das Logo konnte nicht geladen werden. Lade es auf der Community-Seite als Datei hoch.", 'err');
                redirect($self);
            }
            sync_teams($eid);
            flash("Community $tag angelegt.");
        }
    }

    if ($action === 'delete_community') {
        delete_local_image(q('SELECT logo_url FROM communities WHERE id = ? AND event_id = ?', [(int)$_POST['community_id'], $eid])->fetchColumn() ?: null);
        q('DELETE FROM communities WHERE id = ? AND event_id = ?', [(int)$_POST['community_id'], $eid]);
        flash('Community gelöscht.');
    }

    if ($action === 'delete_event') {
        q('DELETE FROM events WHERE id = ?', [$eid]);
        flash('Event gelöscht.');
        redirect(base_url('admin/index.php'));
    }
    redirect($self);
}

$communities = get_communities($eid);
$used = array_map('intval', array_column($communities, 'number'));
$nextNum = 1;
while (in_array($nextNum, $used, true) && $nextNum < 9) {
    $nextNum++;
}

page_header(event_title($event['name']), 'admin');
?>
<p><a href="<?= h(base_url('admin/index.php')) ?>">← Verwaltung</a></p>
<h1><?= h(event_title($event['name'])) ?></h1>
<p><a class="btn" href="<?= h(base_url('admin/races.php?event=' . $eid)) ?>">Rennen und Ergebnisse →</a></p>

<section>
  <h2>Communities</h2>
  <table class="table">
    <tr><th>Nr.</th><th>Kürzel</th><th>Name</th><th>Admins</th><th>Teams gültig</th><th></th></tr>
    <?php foreach ($communities as $c):
        $admins = q('SELECT u.username FROM users u JOIN community_admins ca ON ca.user_id = u.id WHERE ca.community_id = ? ORDER BY u.username', [$c['id']])->fetchAll(PDO::FETCH_COLUMN);
        $teams = get_teams((int)$c['id']);
        $valid = 0;
        foreach ($teams as $t) {
            $valid += team_status(get_team_drivers((int)$t['id']), $event)['valid'] ? 1 : 0;
        } ?>
      <tr>
        <td><?= (int)$c['number'] ?></td>
        <td><?= community_logo($c, 28) ?> <strong><?= h($c['tag']) ?></strong></td>
        <td><a href="<?= h(base_url('admin/community.php?id=' . $c['id'])) ?>"><?= h($c['name']) ?></a></td>
        <td><?= $admins ? h(implode(', ', $admins)) : '<span class="muted">keiner</span>' ?></td>
        <td><?= $valid ?> / <?= count($teams) ?></td>
        <td>
          <form method="post" onsubmit="return confirm('Community <?= h($c['tag']) ?> mit allen Teams und Fahrern löschen?')">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete_community">
            <input type="hidden" name="community_id" value="<?= (int)$c['id'] ?>">
            <button class="link danger">löschen</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>

  <?php if (count($communities) < 9): ?>
  <form method="post" class="card inline">
    <?= csrf_field() ?><input type="hidden" name="action" value="add_community">
    <label>Name <input name="name" placeholder="Bad Old Boys" required></label>
    <label>Kürzel <input name="tag" placeholder="BOB" required maxlength="6" size="6"></label>
    <label>Nr. (1. Ziffer der Startnummer) <input type="number" name="number" value="<?= $nextNum ?>" min="1" max="9"></label>
    <label>Logo-URL (optional) <input type="url" name="logo_url" placeholder="https://…/logo.png" size="30"></label>
    <button>Community anlegen</button>
  </form>
  <?php endif; ?>
  <p class="muted">Admins weist du auf der Seite der Community zu. Benutzer legst du unter <a href="<?= h(base_url('admin/users.php')) ?>">Benutzer</a> an.</p>
</section>

<section>
  <h2>Einstellungen</h2>
  <form method="post" class="card inline">
    <?= csrf_field() ?><input type="hidden" name="action" value="settings">
    <label>Name (hinter „<?= h(CUP_PREFIX) ?> – “) <input name="name" value="<?= h($event['name']) ?>" required></label>
    <label>Teams pro Community <input type="number" name="teams_per_community" value="<?= (int)$event['teams_per_community'] ?>" min="1" max="9"></label>
    <label>Fahrer pro Team <input type="number" name="drivers_per_team" value="<?= (int)$event['drivers_per_team'] ?>" min="1" max="9"></label>
    <label>Rating-Limit pro Team <input type="number" name="rating_cap" value="<?= (int)$event['rating_cap'] ?>" min="0" step="100"></label>
    <label>Mindest-Starts <input type="number" name="min_starts" value="<?= (int)$event['min_starts'] ?>" min="0"></label>
    <button>Speichern</button>
  </form>
  <form method="post" onsubmit="return confirm('Event mit allen Communities, Teams und Fahrern endgültig löschen?')">
    <?= csrf_field() ?><input type="hidden" name="action" value="delete_event">
    <button class="link danger">Event löschen</button>
  </form>
</section>
<?php page_footer();
