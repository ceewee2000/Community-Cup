<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
require_login();

$community = get_community((int)($_GET['id'] ?? 0));
if (!$community || !can_manage_community((int)$community['id'])) {
    http_response_code(403);
    exit('Kein Zugriff auf diese Community.');
}
$cid   = (int)$community['id'];
$event = get_event((int)$community['event_id']);
$self  = base_url('admin/community.php?id=' . $cid);

/** Team of this community, or null. Prevents editing other communities by changing ids. */
function own_team(int $teamId, int $cid): ?array
{
    return q('SELECT * FROM teams WHERE id = ? AND community_id = ?', [$teamId, $cid])->fetch() ?: null;
}


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    $team   = isset($_POST['team_id']) ? own_team((int)$_POST['team_id'], $cid) : null;
    $slot   = (int)($_POST['slot'] ?? 0);
    $slotOk = $team && $slot >= 1 && $slot <= (int)$event['drivers_per_team'] && !isset(get_team_drivers((int)$team['id'])[$slot]);

    if ($action === 'add_driver_url' && $slotOk) {
        $d = simgrid_fetch_driver((string)($_POST['url'] ?? ''));
        if (!$d['ok']) {
            flash('SimGrid: ' . $d['error'] . '. Nimm stattdessen den Knopf „Fahrer übernehmen“ in deinem Browser (siehe „Fahrer-Import“ oben) oder trag ihn manuell ein.', 'err');
        } elseif ($err = add_driver((int)$team['id'], $slot, ['simgrid_id' => $d['id']] + $d)) {
            flash($err, 'err');
        } else {
            flash($d['name'] . ' eingetragen: Rating ' . format_rating($d['grid_rating'] ?? DEFAULT_RATING_PER_DRIVER) . ', ' . $d['starts'] . ' Starts.');
        }
    } elseif ($action === 'add_driver_manual' && $slotOk) {
        $name = trim((string)($_POST['name'] ?? ''));
        $err = add_driver((int)$team['id'], $slot, [
            'simgrid_id' => simgrid_driver_id((string)($_POST['url'] ?? '')), 'name' => $name, 'username' => null,
            'avatar_url' => trim((string)($_POST['avatar_url'] ?? '')), 'country' => null,
            'grid_rating' => (int)($_POST['grid_rating'] ?? 0), 'starts' => (int)($_POST['starts'] ?? 0)]);
        flash($err ?? "$name manuell eingetragen.", $err ? 'err' : 'ok');
    } elseif (in_array($action, ['add_driver_url', 'add_driver_manual'], true)) {
        flash('Dieser Platz ist nicht frei.', 'err');
    }

    if ($action === 'remove_driver' && $team) {
        $old = q('SELECT avatar_url FROM drivers WHERE team_id = ? AND id = ?', [$team['id'], (int)$_POST['driver_id']])->fetchColumn();
        q('DELETE FROM drivers WHERE team_id = ? AND id = ?', [$team['id'], (int)$_POST['driver_id']]);
        delete_local_image($old ?: null);
        flash('Fahrer entfernt.');
    }

    if ($action === 'move_driver') {
        // Drag & drop: move a driver to another seat in this community; swap if the seat is taken
        $drv = q('SELECT d.* FROM drivers d JOIN teams t ON t.id = d.team_id WHERE d.id = ? AND t.community_id = ?',
            [(int)($_POST['driver_id'] ?? 0), $cid])->fetch();
        $to = own_team((int)($_POST['to_team_id'] ?? 0), $cid);
        $toSlot = (int)($_POST['to_slot'] ?? 0);
        if ($drv && $to && $toSlot >= 1 && $toSlot <= (int)$event['drivers_per_team']
            && !((int)$drv['team_id'] === (int)$to['id'] && (int)$drv['slot'] === $toSlot)) {
            $other = get_team_drivers((int)$to['id'])[$toSlot] ?? null;
            db()->beginTransaction();
            q('UPDATE drivers SET slot = 0 WHERE id = ?', [$drv['id']]);
            if ($other) {
                q('UPDATE drivers SET team_id = ?, slot = ? WHERE id = ?', [$drv['team_id'], $drv['slot'], $other['id']]);
            }
            q('UPDATE drivers SET team_id = ?, slot = ? WHERE id = ?', [$to['id'], $toSlot, $drv['id']]);
            db()->commit();
            flash($other ? $drv['name'] . ' und ' . $other['name'] . ' getauscht.' : $drv['name'] . ' nach ' . $to['name'] . ' verschoben.');
        }
    }

    if ($action === 'logo') {
        $raw = trim((string)($_POST['logo_url'] ?? ''));
        $upload = $_FILES['logo_file'] ?? null;
        $new = null;
        $msg = '';
        if ($upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $new = store_uploaded_image($upload, 'logos', 'c' . $cid);
            $msg = $new ? 'Logo hochgeladen.' : 'Die Datei ist kein gültiges Bild (PNG, JPG, GIF, WebP, max. 3 MB).';
        } elseif ($raw !== '' && $raw !== ($community['logo_url'] ?? '')) {
            if (!clean_logo_url($raw)) {
                $msg = 'Die Logo-URL muss mit https:// beginnen.';
            } else {
                $new = store_image_from_url($raw, 'logos', 'c' . $cid);
                $msg = $new ? 'Logo heruntergeladen und auf dem Server gespeichert.'
                            : 'Das Bild unter dieser URL konnte nicht geladen werden. Lade es stattdessen als Datei hoch.';
            }
        } elseif ($raw === '' && !empty($community['logo_url'])) {
            delete_local_image($community['logo_url']);
            q('UPDATE communities SET logo_url = NULL WHERE id = ?', [$cid]);
            $msg = 'Logo entfernt.';
        }
        if ($new) {
            delete_local_image($community['logo_url'] ?? null);
            q('UPDATE communities SET logo_url = ? WHERE id = ?', [$new, $cid]);
        }
        if ($msg !== '') {
            flash($msg, $new || $msg === 'Logo entfernt.' ? 'ok' : 'err');
        }
    }

    if ($action === 'rename_team' && $team) {
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name !== '') {
            q('UPDATE teams SET name = ? WHERE id = ?', [$name, $team['id']]);
        }
    }

    // Super-admin only: community data and admins
    if (is_superadmin()) {
        if ($action === 'add_admin') {
            if (assign_admin($cid, (int)$_POST['user_id'])) {
                flash('Admin zugewiesen.');
            } else {
                flash('Nicht möglich: schon zugewiesen oder bereits ' . MAX_ADMINS . ' Admins.', 'err');
            }
        }
        if ($action === 'remove_admin') {
            q('DELETE FROM community_admins WHERE community_id = ? AND user_id = ?', [$cid, (int)$_POST['user_id']]);
            flash('Admin entfernt.');
        }
        if ($action === 'edit_community') {
            $name = trim((string)($_POST['name'] ?? ''));
            $tag  = strtoupper(trim((string)($_POST['tag'] ?? '')));
            if ($name !== '' && preg_match('/^[A-Z0-9]{2,6}$/', $tag)) {
                try {
                    q('UPDATE communities SET name = ?, tag = ? WHERE id = ?', [$name, $tag, $cid]);
                    flash('Gespeichert.');
                } catch (PDOException $e) {
                    flash('Kürzel schon vergeben.', 'err');
                }
            }
        }
    }
    redirect($self);
}

page_header($community['tag'] . ' · ' . $community['name'], 'admin');
$cap = (int)$event['rating_cap'];
?>
<p><a href="<?= h(is_superadmin() ? base_url('admin/event.php?id=' . $event['id']) : base_url('admin/index.php')) ?>">← <?= h(event_title($event['name'])) ?></a></p>
<div class="community-head">
  <?= community_logo($community, 72) ?>
  <h1><?= h($community['tag']) ?> · <?= h($community['name']) ?></h1>
</div>
<form method="post" id="move-form" hidden>
  <?= csrf_field() ?><input type="hidden" name="action" value="move_driver">
  <input type="hidden" name="driver_id"><input type="hidden" name="to_team_id"><input type="hidden" name="to_slot">
</form>
<p class="muted">Community-Nr. <?= (int)$community['number'] ?> · <?= (int)$event['drivers_per_team'] ?> Fahrer pro Team ·
  Rating-Limit <?= format_rating($cap) ?> · mindestens <?= (int)$event['min_starts'] ?> Starts.
  Rating und Starts werden beim Eintragen eingefroren.
  Fahrer kannst du mit der Maus auf einen anderen Platz ziehen, auch in ein anderes Team. Auf einem besetzten Platz werden die beiden getauscht.</p>
<p><a class="btn" href="<?= h(base_url('admin/import.php')) ?>">➕ Fahrer von SimGrid übernehmen</a></p>

<details class="logo-edit"><summary>Logo <?= empty($community['logo_url']) ? 'hinzufügen' : 'ändern' ?></summary>
  <form method="post" class="card inline" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="action" value="logo">
    <label>Logo-URL (Bild-Link, beginnt mit https://) <input type="text" name="logo_url" value="<?= h($community['logo_url'] ?? '') ?>" size="50" placeholder="https://…/logo.png"></label>
    <label>oder Bilddatei hochladen <input type="file" name="logo_file" accept="image/png,image/jpeg,image/gif,image/webp"></label>
    <button>Speichern</button>
  </form>
  <p class="muted small">Das Bild wird einmal heruntergeladen und auf deinem Server gespeichert. Tipp: Rechtsklick auf das Logo z. B. auf eurer SimGrid- oder Discord-Seite → „Bildadresse kopieren“. Feld leeren und speichern entfernt das Logo.</p>
</details>

<?php foreach (get_teams($cid) as $t):
    $drivers = get_team_drivers((int)$t['id']);
    $st = team_status($drivers, $event); ?>
  <section class="team card">
    <div class="team-head">
      <form method="post" class="inline-plain">
        <?= csrf_field() ?><input type="hidden" name="action" value="rename_team"><input type="hidden" name="team_id" value="<?= (int)$t['id'] ?>">
        <input name="name" value="<?= h($t['name']) ?>" class="team-name" aria-label="Teamname">
      </form>
      <span class="sum <?= $st['sum'] > $cap ? 'bad' : '' ?>"><?= format_rating($st['sum']) ?> / <?= format_rating($cap) ?></span>
      <?= cap_left($st['sum'], $cap) ?>
      <?= status_icon($st['valid'], implode(', ', $st['reasons'])) ?>
      <?php if ($st['reasons']): ?><span class="muted small"><?= h(implode(' · ', $st['reasons'])) ?></span><?php endif; ?>
    </div>
    <table class="table">
      <?php for ($s = 1; $s <= (int)$event['drivers_per_team']; $s++):
          $no = start_number((int)$community['number'], (int)$t['number'], $s); ?>
        <tr class="drop-row<?= isset($drivers[$s]) ? ' drag-row' : '' ?>" data-team-id="<?= (int)$t['id'] ?>" data-slot="<?= $s ?>"
            <?= isset($drivers[$s]) ? 'draggable="true" data-driver-id="' . (int)$drivers[$s]['id'] . '"' : '' ?>>
          <td class="grip"><?= isset($drivers[$s]) ? '⋮⋮' : '' ?></td>
          <td class="startno">#<?= h($no) ?></td>
          <?php if (isset($drivers[$s])): $d = $drivers[$s]; ?>
            <td><?= avatar($d['avatar_url'], 32) ?></td>
            <td><?php if ($d['simgrid_url']): ?><a href="<?= h($d['simgrid_url']) ?>" target="_blank" rel="noopener"><?= h($d['name']) ?></a><?php else: ?><?= h($d['name']) ?><?php endif; ?></td>
            <td class="num"><?= format_rating($d['grid_rating']) ?></td>
            <td class="num"><?= (int)$d['starts'] ?> Starts <?= status_icon(driver_is_valid($d, $event), 'unter ' . (int)$event['min_starts'] . ' Starts') ?></td>
            <td>
              <form method="post" onsubmit="return confirm('<?= h(addslashes($d['name'])) ?> entfernen?')">
                <?= csrf_field() ?><input type="hidden" name="action" value="remove_driver">
                <input type="hidden" name="team_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="driver_id" value="<?= (int)$d['id'] ?>">
                <button class="link danger">entfernen</button>
              </form>
            </td>
          <?php else: ?>
            <td colspan="5">
              <form method="post" class="inline-plain">
                <?= csrf_field() ?><input type="hidden" name="action" value="add_driver_url">
                <input type="hidden" name="team_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="slot" value="<?= $s ?>">
                <input type="url" name="url" placeholder="SimGrid-Fahrerlink einfügen" required size="50">
                <button>Fahrer holen</button>
              </form>
              <details class="manual"><summary>manuell eintragen</summary>
                <form method="post" class="inline-plain">
                  <?= csrf_field() ?><input type="hidden" name="action" value="add_driver_manual">
                  <input type="hidden" name="team_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="slot" value="<?= $s ?>">
                  <input name="name" placeholder="Name" required>
                  <input type="number" name="grid_rating" placeholder="Rating" required min="0">
                  <input type="number" name="starts" placeholder="Starts" required min="0">
                  <input type="url" name="url" placeholder="SimGrid-Link (optional)">
                  <input type="url" name="avatar_url" placeholder="Foto-URL (optional)">
                  <button>Eintragen</button>
                </form>
              </details>
            </td>
          <?php endif; ?>
        </tr>
      <?php endfor; ?>
    </table>
  </section>
<?php endforeach; ?>

<script>
(function () {
  var dragged = null;
  document.querySelectorAll('tr.drag-row').forEach(function (row) {
    row.addEventListener('dragstart', function (e) {
      dragged = row; row.classList.add('dragging');
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', row.dataset.driverId);
    });
    row.addEventListener('dragend', function () {
      row.classList.remove('dragging'); dragged = null;
      document.querySelectorAll('.drop-target').forEach(function (r) { r.classList.remove('drop-target'); });
    });
  });
  document.querySelectorAll('tr.drop-row').forEach(function (row) {
    row.addEventListener('dragover', function (e) {
      if (!dragged || dragged === row) return;
      e.preventDefault(); row.classList.add('drop-target');
    });
    row.addEventListener('dragleave', function () { row.classList.remove('drop-target'); });
    row.addEventListener('drop', function (e) {
      e.preventDefault();
      if (!dragged || dragged === row) return;
      var f = document.getElementById('move-form');
      f.driver_id.value = dragged.dataset.driverId;
      f.to_team_id.value = row.dataset.teamId;
      f.to_slot.value = row.dataset.slot;
      f.submit();
    });
  });
})();
</script>

<?php if (is_superadmin()):
    $admins = q('SELECT u.id, u.username FROM users u JOIN community_admins ca ON ca.user_id = u.id WHERE ca.community_id = ? ORDER BY u.username', [$cid])->fetchAll();
    $others = q("SELECT id, username FROM users WHERE role = 'admin' AND id NOT IN (SELECT user_id FROM community_admins WHERE community_id = ?) ORDER BY username", [$cid])->fetchAll(); ?>
  <section>
    <h2>Admins dieser Community</h2>
    <ul class="list">
      <?php foreach ($admins as $a): ?>
        <li><?= h($a['username']) ?>
          <form method="post" class="inline-plain">
            <?= csrf_field() ?><input type="hidden" name="action" value="remove_admin"><input type="hidden" name="user_id" value="<?= (int)$a['id'] ?>">
            <button class="link danger">entfernen</button>
          </form></li>
      <?php endforeach; ?>
      <?php if (!$admins): ?><li class="muted">Noch kein Admin.</li><?php endif; ?>
    </ul>
    <?php if (count($admins) < MAX_ADMINS): ?>
      <?php if ($others): ?>
        <form method="post" class="card inline">
          <?= csrf_field() ?><input type="hidden" name="action" value="add_admin">
          <label>Admin hinzufügen <select name="user_id"><?php foreach ($others as $o): ?><option value="<?= (int)$o['id'] ?>"><?= h($o['username']) ?></option><?php endforeach; ?></select></label>
          <button>Zuweisen</button>
        </form>
      <?php endif; ?>
      <p class="muted">Neue Benutzer legst du unter <a href="<?= h(base_url('admin/users.php')) ?>">Benutzer</a> an.</p>
    <?php endif; ?>

    <h2>Community bearbeiten</h2>
    <form method="post" class="card inline">
      <?= csrf_field() ?><input type="hidden" name="action" value="edit_community">
      <label>Name <input name="name" value="<?= h($community['name']) ?>" required></label>
      <label>Kürzel <input name="tag" value="<?= h($community['tag']) ?>" required maxlength="6" size="6"></label>
      <button>Speichern</button>
    </form>
  </section>
<?php endif;
page_footer();
