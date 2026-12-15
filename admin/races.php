<?php
// Races of an event and the team positions per race (manual entry; SimGrid import comes later).
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
require_superadmin();

$event = get_event((int)($_GET['event'] ?? 0));
if (!$event) {
    http_response_code(404);
    exit('Event nicht gefunden.');
}
$eid  = (int)$event['id'];
$self = base_url('admin/races.php?event=' . $eid);
$teams = event_teams($eid);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_race') {
        $track = trim((string)($_POST['track'] ?? ''));
        $date  = (string)($_POST['race_date'] ?? '');
        $round = (int)q('SELECT COALESCE(MAX(round), 0) + 1 FROM races WHERE event_id = ?', [$eid])->fetchColumn();
        if ($track === '') {
            flash('Bitte die Strecke angeben.', 'err');
        } else {
            q('INSERT INTO races (event_id, round, track, race_date, simgrid_url) VALUES (?, ?, ?, ?, ?)',
                [$eid, $round, $track, preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null, trim((string)($_POST['simgrid_url'] ?? '')) ?: null]);
            flash("Rennen $round angelegt.");
        }
    }

    if ($action === 'results') {
        $race = q('SELECT * FROM races WHERE id = ? AND event_id = ?', [(int)$_POST['race_id'], $eid])->fetch();
        $teamIds = array_map('intval', array_column($teams, 'id'));
        $given = [];
        foreach ((array)($_POST['pos'] ?? []) as $tid => $pos) {
            if (in_array((int)$tid, $teamIds, true) && trim((string)$pos) !== '') {
                $given[(int)$tid] = (int)$pos;
            }
        }
        $dupes = array_diff_assoc($given, array_unique($given));
        if (!$race) {
            flash('Rennen nicht gefunden.', 'err');
        } elseif ($dupes) {
            flash('Platz ' . implode(', ', array_unique($dupes)) . ' ist doppelt vergeben.', 'err');
        } elseif (array_filter($given, fn($p) => $p < 1 || $p > count($teams))) {
            flash('Plätze müssen zwischen 1 und ' . count($teams) . ' liegen.', 'err');
        } else {
            db()->beginTransaction();
            q('DELETE FROM race_results WHERE race_id = ?', [$race['id']]);
            foreach ($given as $tid => $pos) {
                q('INSERT INTO race_results (race_id, team_id, position) VALUES (?, ?, ?)', [$race['id'], $tid, $pos]);
            }
            db()->commit();
            flash('Ergebnis für ' . $race['track'] . ' gespeichert.');
        }
    }

    if ($action === 'edit_race') {
        $track = trim((string)($_POST['track'] ?? ''));
        $date  = (string)($_POST['race_date'] ?? '');
        if ($track !== '') {
            q('UPDATE races SET track = ?, race_date = ?, simgrid_url = ? WHERE id = ? AND event_id = ?',
                [$track, preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null, trim((string)($_POST['simgrid_url'] ?? '')) ?: null, (int)$_POST['race_id'], $eid]);
            flash('Rennen gespeichert.');
        }
    }

    if ($action === 'delete_race') {
        q('DELETE FROM races WHERE id = ? AND event_id = ?', [(int)$_POST['race_id'], $eid]);
        flash('Rennen gelöscht.');
    }

    if ($action === 'scheme') {
        $parts = array_filter(array_map('trim', explode(',', (string)($_POST['points_scheme'] ?? ''))), 'strlen');
        if (!$parts || array_filter($parts, fn($p) => !ctype_digit($p))) {
            flash('Punkte bitte als Zahlen mit Komma trennen, z. B. 16,13,11,9.', 'err');
        } else {
            q('UPDATE events SET points_scheme = ? WHERE id = ?', [implode(',', $parts), $eid]);
            flash('Punkteschema gespeichert.');
        }
    }
    redirect($self . (isset($_POST['race_id']) && $action !== 'delete_race' ? '#race' . (int)$_POST['race_id'] : ''));
}

$races = get_races($eid);
$scheme = points_scheme($event);
page_header('Rennen · ' . event_title($event['name']), 'admin');
?>
<p><a href="<?= h(base_url('admin/event.php?id=' . $eid)) ?>">← <?= h(event_title($event['name'])) ?></a> ·
   <a href="<?= h(base_url('index.php?event=' . $eid . '&tab=wertung')) ?>">Öffentliche Wertung ansehen</a></p>
<h1>Rennen und Ergebnisse</h1>
<p class="muted">Trage pro Rennen den Platz jedes Teams aus dem SimGrid-Teamergebnis ein. Leer lassen = nicht gestartet (0 Punkte).
  Der automatische Import von SimGrid kommt als Nächstes.</p>

<?php foreach ($races as $r):
    $res = [];
    foreach (q('SELECT team_id, position FROM race_results WHERE race_id = ?', [$r['id']])->fetchAll() as $row) {
        $res[(int)$row['team_id']] = $row['position'];
    } ?>
  <section class="card" id="race<?= (int)$r['id'] ?>">
    <form method="post" class="inline-plain">
      <?= csrf_field() ?><input type="hidden" name="action" value="edit_race"><input type="hidden" name="race_id" value="<?= (int)$r['id'] ?>">
      <strong class="round-label">R<?= (int)$r['round'] ?></strong>
      <input name="track" value="<?= h($r['track']) ?>" required>
      <input type="date" name="race_date" value="<?= h($r['race_date']) ?>">
      <input type="url" name="simgrid_url" value="<?= h($r['simgrid_url']) ?>" placeholder="SimGrid-Ergebnislink (optional)" size="40">
      <button class="small">Speichern</button>
    </form>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="results"><input type="hidden" name="race_id" value="<?= (int)$r['id'] ?>">
      <table class="table results-entry">
        <tr><th>Team</th><th>Platz</th><th>Punkte</th></tr>
        <?php foreach ($teams as $t): $pos = $res[(int)$t['id']] ?? null; ?>
          <tr>
            <td><span class="tag tag<?= (int)$t['community_number'] ?>"><?= h($t['tag']) ?></span> <?= h($t['name']) ?></td>
            <td><input type="number" name="pos[<?= (int)$t['id'] ?>]" value="<?= h($pos) ?>" min="1" max="<?= count($teams) ?>"></td>
            <td class="muted"><?= $pos !== null ? points_for((int)$pos, $scheme) : '' ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
      <button>Ergebnis speichern</button>
    </form>
    <form method="post" onsubmit="return confirm('Rennen <?= h(addslashes($r['track'])) ?> mit Ergebnis löschen?')">
      <?= csrf_field() ?><input type="hidden" name="action" value="delete_race"><input type="hidden" name="race_id" value="<?= (int)$r['id'] ?>">
      <button class="link danger">Rennen löschen</button>
    </form>
  </section>
<?php endforeach; ?>

<h2>Rennen hinzufügen</h2>
<form method="post" class="card inline">
  <?= csrf_field() ?><input type="hidden" name="action" value="add_race">
  <label>Strecke <input name="track" placeholder="z. B. Sebring" required></label>
  <label>Datum <input type="date" name="race_date"></label>
  <label>SimGrid-Ergebnislink (optional) <input type="url" name="simgrid_url" size="40"></label>
  <button>Rennen anlegen</button>
</form>

<h2>Punkteschema</h2>
<form method="post" class="card inline">
  <?= csrf_field() ?><input type="hidden" name="action" value="scheme">
  <label>Punkte für Platz 1, 2, 3 … <input name="points_scheme" value="<?= h($event['points_scheme']) ?>" size="40"></label>
  <button>Speichern</button>
</form>
<?php page_footer();
