<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$events = get_events();
$event = isset($_GET['event']) ? get_event((int)$_GET['event']) : ($events[0] ?? null);
$tab = ($_GET['tab'] ?? 'grid') === 'wertung' ? 'wertung' : 'grid';

page_header($event ? $event['name'] : 'Community Cup', 'public');

if (!$event): ?>
  <h1>Community Cup</h1>
  <p class="muted">Noch kein Event angelegt.</p>
<?php page_footer(); exit; endif;

$grid = event_grid($event);
$link = fn($t) => base_url('index.php?event=' . $event['id'] . '&tab=' . $t);
?>
<div class="event-head">
  <h1><?= h($event['name']) ?></h1>
  <?php if (count($events) > 1): ?>
    <form method="get"><select name="event" onchange="this.form.submit()">
      <?php foreach ($events as $e): ?><option value="<?= (int)$e['id'] ?>" <?= $e['id'] == $event['id'] ? 'selected' : '' ?>><?= h($e['name']) ?></option><?php endforeach; ?>
    </select></form>
  <?php endif; ?>
</div>
<nav class="tabs">
  <a href="<?= h($link('grid')) ?>" class="<?= $tab === 'grid' ? 'active' : '' ?>">Teams &amp; Fahrer</a>
  <a href="<?= h($link('wertung')) ?>" class="<?= $tab === 'wertung' ? 'active' : '' ?>">Wertung</a>
</nav>

<?php if ($tab === 'wertung'): ?>
  <p class="muted">Die Wertung kommt im nächsten Schritt: Teamergebnisse werden von SimGrid gelesen und pro Community zusammengezählt.</p>
<?php else: ?>
  <p class="muted legend">Limit pro Team: <?= format_rating($event['rating_cap']) ?> Rating ·
    Fahrer brauchen mindestens <?= (int)$event['min_starts'] ?> Starts · Startnummer = Community, Team, Fahrer</p>
  <?php if (!$grid): ?><p class="muted">Noch keine Communities.</p><?php endif; ?>
  <div class="grid-wrap">
  <table class="grid">
    <?php foreach ($grid as $c): ?>
      <tr class="community-row"><th colspan="<?= (int)$event['drivers_per_team'] + 2 ?>"><?= h($c['tag']) ?> · <?= h($c['name']) ?></th></tr>
      <?php foreach ($c['teams'] as $t): $st = $t['status']; ?>
        <tr class="<?= $st['valid'] ? 'valid' : 'invalid' ?>">
          <th class="team-cell">
            <div class="team-title"><?= h($t['name']) ?></div>
          </th>
          <?php for ($s = 1; $s <= (int)$event['drivers_per_team']; $s++):
              $no = start_number((int)$c['number'], (int)$t['number'], $s);
              $d = $t['drivers'][$s] ?? null; ?>
            <td class="driver <?= $d ? '' : 'empty' ?>">
              <span class="startno">#<?= h($no) ?></span>
              <?php if ($d): ?>
                <?= avatar($d['avatar_url'], 48) ?>
                <div class="dname"><?php if ($d['simgrid_url']): ?><a href="<?= h($d['simgrid_url']) ?>" target="_blank" rel="noopener"><?= h($d['name']) ?></a><?php else: ?><?= h($d['name']) ?><?php endif; ?></div>
                <div class="drating"><?= format_rating($d['grid_rating']) ?>
                  <?= status_icon(driver_is_valid($d, $event), (int)$d['starts'] . ' Starts, mindestens ' . (int)$event['min_starts'] . ' nötig') ?></div>
              <?php else: ?>
                <?= avatar(null, 48) ?><div class="dname muted">frei</div>
              <?php endif; ?>
            </td>
          <?php endfor; ?>
          <td class="team-status">
            <div class="status-icon"><?= status_icon($st['valid'], implode(', ', $st['reasons'])) ?></div>
            <div class="team-sum <?= $st['sum'] > (int)$event['rating_cap'] ? 'bad' : '' ?>"><?= format_rating($st['sum']) ?> / <?= format_rating($event['rating_cap']) ?></div>
            <?= cap_left($st['sum'], (int)$event['rating_cap']) ?>
          </td>
        </tr>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </table>
  </div>
<?php endif;
page_footer();
