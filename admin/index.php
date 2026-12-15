<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_event' && is_superadmin()) {
        $name    = trim((string)($_POST['name'] ?? ''));
        $teams   = max(1, min(9, (int)($_POST['teams_per_community'] ?? 4)));
        $drivers = max(1, min(9, (int)($_POST['drivers_per_team'] ?? 5)));
        if ($name === '') {
            flash('Bitte einen Namen für das Event angeben.', 'err');
        } else {
            q('INSERT INTO events (name, teams_per_community, drivers_per_team, rating_cap, min_starts) VALUES (?, ?, ?, ?, 12)',
                [$name, $teams, $drivers, $drivers * DEFAULT_RATING_PER_DRIVER]);
            $id = (int)db()->lastInsertId();
            flash('Event angelegt.');
            redirect(base_url('admin/event.php?id=' . $id));
        }
    }

    if ($action === 'demo' && is_superadmin()) {
        $id = create_demo_event();
        flash('Demo-Event angelegt: 3 Communities, 12 Teams, 3 Rennen. Du kannst es jederzeit wieder löschen.');
        redirect(base_url('admin/event.php?id=' . $id));
    }

    if ($action === 'localize_images' && is_superadmin()) {
        [$done, $failed] = localize_all_images();
        flash("$done Bilder auf den Server geholt." . ($failed ? " $failed konnten nicht geladen werden, die bleiben verlinkt." : ''), $failed ? 'err' : 'ok');
    }

    if ($action === 'password') {
        $row = q('SELECT password_hash FROM users WHERE id = ?', [$user['id']])->fetch();
        $new = (string)($_POST['new'] ?? '');
        if (!password_verify((string)($_POST['old'] ?? ''), $row['password_hash'])) {
            flash('Altes Passwort stimmt nicht.', 'err');
        } elseif (strlen($new) < 8) {
            flash('Neues Passwort: mindestens 8 Zeichen.', 'err');
        } else {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            flash('Passwort geändert.');
        }
    }
    redirect(base_url('admin/index.php'));
}

page_header('Verwaltung', 'admin');
?>
<h1>Verwaltung</h1>

<?php if (is_superadmin()): ?>
  <section>
    <h2>Events</h2>
    <?php $events = get_events(); ?>
    <?php if (!$events): ?><p class="muted">Noch kein Event angelegt.</p><?php endif; ?>
    <ul class="list">
      <?php foreach ($events as $e): ?>
        <li><a href="<?= h(base_url('admin/event.php?id=' . $e['id'])) ?>"><?= h(event_title($e['name'])) ?></a>
          <span class="muted"><?= (int)$e['teams_per_community'] ?> Teams × <?= (int)$e['drivers_per_team'] ?> Fahrer, Limit <?= format_rating($e['rating_cap']) ?></span>
          <span class="small">
            <?php foreach (get_communities((int)$e['id']) as $c): ?>
              <a class="tag tag<?= (int)$c['number'] ?>" href="<?= h(base_url('admin/community.php?id=' . $c['id'])) ?>"><?= h($c['tag']) ?></a>
            <?php endforeach; ?>
            <a href="<?= h(base_url('admin/event.php?id=' . $e['id'])) ?>">+ Community anlegen</a>
          </span></li>
      <?php endforeach; ?>
    </ul>
    <form method="post" class="card inline">
      <?= csrf_field() ?><input type="hidden" name="action" value="create_event">
      <label>Neues Event: <?= h(CUP_PREFIX) ?> – <input name="name" placeholder="z. B. Spring 27" required></label>
      <label>Teams pro Community <input type="number" name="teams_per_community" value="4" min="1" max="9"></label>
      <label>Fahrer pro Team <input type="number" name="drivers_per_team" value="5" min="1" max="9"></label>
      <button>Event einrichten</button>
    </form>
    <p class="muted">Das Rating-Limit wird automatisch auf Fahrer × 2.000 gesetzt und kann im Event geändert werden.</p>
    <form method="post" class="inline-plain">
      <?= csrf_field() ?><input type="hidden" name="action" value="demo">
      <button class="small">Demo-Daten anlegen</button>
      <span class="muted small">Legt ein Event „<?= h(event_title('Demo')) ?>“ mit ausgedachten Fahrern und 3 Rennen an. Löschen geht über „Event löschen“.</span>
    </form>
    <?php $remote = (int)q("SELECT (SELECT COUNT(*) FROM drivers WHERE avatar_url LIKE 'https://%') + (SELECT COUNT(*) FROM communities WHERE logo_url LIKE 'https://%')")->fetchColumn(); ?>
    <?php if ($remote): ?>
      <form method="post" class="inline-plain" style="margin-top:.6rem">
        <?= csrf_field() ?><input type="hidden" name="action" value="localize_images">
        <button class="small">Bilder auf eigenen Server holen</button>
        <span class="muted small"><?= $remote ?> Fotos/Logos werden noch von fremden Seiten geladen.</span>
      </form>
    <?php endif; ?>
  </section>
<?php else: ?>
  <section>
    <h2>Deine Communities</h2>
    <?php $mine = q('SELECT c.*, e.name AS event_name FROM communities c
                     JOIN community_admins ca ON ca.community_id = c.id
                     JOIN events e ON e.id = c.event_id
                     WHERE ca.user_id = ? ORDER BY e.created_at DESC, c.number', [$user['id']])->fetchAll(); ?>
    <?php if (!$mine): ?><p class="muted">Dir ist noch keine Community zugewiesen. Frag den Super-Admin.</p><?php endif; ?>
    <ul class="list">
      <?php foreach ($mine as $c): ?>
        <li><a href="<?= h(base_url('admin/community.php?id=' . $c['id'])) ?>"><?= h($c['tag']) ?> · <?= h($c['name']) ?></a>
          <span class="muted"><?= h(event_title($c['event_name'])) ?></span></li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>

<section>
  <h2>Passwort ändern</h2>
  <form method="post" class="card inline">
    <?= csrf_field() ?><input type="hidden" name="action" value="password">
    <label>Altes Passwort <input type="password" name="old" required></label>
    <label>Neues Passwort <input type="password" name="new" required minlength="8"></label>
    <button>Ändern</button>
  </form>
</section>
<?php page_footer();
