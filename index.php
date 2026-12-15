<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$events = get_events();
$event = isset($_GET['event']) ? get_event((int)$_GET['event']) : ($events[0] ?? null);
$tab = ($_GET['tab'] ?? 'grid') === 'wertung' ? 'wertung' : 'grid';

page_header($event ? event_title($event['name']) : CUP_PREFIX, 'public');

if (!$event): ?>
  <h1>Community Cup</h1>
  <p class="muted">Noch kein Event angelegt.</p>
<?php page_footer(); exit; endif;

$grid = event_grid($event);
$link = fn($t) => base_url('index.php?event=' . $event['id'] . '&tab=' . $t);
?>
<div class="event-head">
  <h1><?= h(event_title($event['name'])) ?></h1>
  <?php if (count($events) > 1): ?>
    <form method="get"><select name="event" onchange="this.form.submit()">
      <?php foreach ($events as $e): ?><option value="<?= (int)$e['id'] ?>" <?= $e['id'] == $event['id'] ? 'selected' : '' ?>><?= h(event_title($e['name'])) ?></option><?php endforeach; ?>
    </select></form>
  <?php endif; ?>
</div>
<nav class="tabs">
  <a href="<?= h($link('grid')) ?>" class="<?= $tab === 'grid' ? 'active' : '' ?>">Teams &amp; Fahrer</a>
  <a href="<?= h($link('wertung')) ?>" class="<?= $tab === 'wertung' ? 'active' : '' ?>">Wertung</a>
</nav>

<?php if ($tab === 'wertung'):
    $std = standings($event);
    $fmtDate = fn($d) => $d ? date('d.m.', strtotime($d)) : ''; ?>
  <?php if (!$std['races']): ?>
    <p class="muted">Noch keine Rennen eingetragen.</p>
  <?php else: ?>
  <h2>Teamwertung</h2>
  <div class="grid-wrap">
  <table class="standings">
    <colgroup><col class="c-pos"><col class="c-team"><?php foreach ($std['races'] as $r): ?><col class="c-race"><?php endforeach; ?><col class="c-total"></colgroup>
    <thead>
      <tr>
        <th class="pos">Pos</th><th class="team">Team</th>
        <?php foreach ($std['races'] as $r): ?>
          <th class="race"><span class="round">R<?= (int)$r['round'] ?></span><?= h($r['track']) ?><span class="date"><?= h($fmtDate($r['race_date'])) ?></span></th>
        <?php endforeach; ?>
        <th class="total">Punkte</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($std['teams'] as $i => $t): $place = $i + 1; ?>
        <tr class="<?= $place <= 3 && $t['total'] > 0 ? 'top top' . $place : '' ?>">
          <td class="pos"><?= $place ?></td>
          <td class="team"><span class="tag tag<?= (int)$t['community_number'] ?>"><?= h($t['tag']) ?></span> <?= h($t['name']) ?></td>
          <?php foreach ($std['races'] as $r): $res = $t['results'][$r['id']] ?? null; ?>
            <td class="race">
              <?php if ($res && $res['position'] !== null): ?>
                <span class="pts"><?= (int)$res['points'] ?></span><span class="place <?= $res['position'] === 1 ? 'win' : '' ?>">P<?= (int)$res['position'] ?></span>
              <?php elseif ($res): ?><span class="muted">DNS</span>
              <?php else: ?><span class="muted">–</span><?php endif; ?>
            </td>
          <?php endforeach; ?>
          <td class="total"><?= (int)$t['total'] ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>

  <h2>Communitywertung</h2>
  <p class="muted small">Summe der Punkte aller Teams einer Community.</p>
  <div class="grid-wrap">
  <table class="standings">
    <colgroup><col class="c-pos"><col class="c-team"><?php foreach ($std['races'] as $r): ?><col class="c-race"><?php endforeach; ?><col class="c-total"></colgroup>
    <thead><tr><th class="pos">Pos</th><th class="team">Community</th>
      <?php foreach ($std['races'] as $r): ?><th class="race"><span class="round">R<?= (int)$r['round'] ?></span><?= h($r['track']) ?><span class="date"><?= h($fmtDate($r['race_date'])) ?></span></th><?php endforeach; ?>
      <th class="total">Punkte</th></tr></thead>
    <tbody>
      <?php foreach ($std['communities'] as $i => $c): ?>
        <tr class="<?= $i === 0 && $c['total'] > 0 ? 'top top1' : '' ?>">
          <td class="pos"><?= $i + 1 ?></td>
          <td class="team community-cell"><div class="cc-wrap"><?= community_logo($c, 56) ?><span class="cc-text"><span class="cname"><?= h($c['name']) ?></span><span class="tag tag<?= (int)$c['number'] ?>"><?= h($c['tag']) ?></span></span></div></td>
          <?php foreach ($std['races'] as $r): ?><td class="race"><span class="pts"><?= (int)($c['per_race'][$r['id']] ?? 0) ?></span></td><?php endforeach; ?>
          <td class="total"><?= (int)$c['total'] ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
  <p class="muted small legend">Punkte pro Platz: <?php $parts = []; foreach ($std['scheme'] as $pos => $pts) { $parts[] = "$pos. = $pts"; } echo h(implode(' · ', $parts)); ?>.
    Bei Punktgleichheit entscheidet die Anzahl der Siege, dann der zweiten Plätze und so weiter.</p>
<?php else: ?>
  <p class="muted legend">Limit pro Team: <?= format_rating($event['rating_cap']) ?> Rating ·
    Fahrer brauchen mindestens <?= (int)$event['min_starts'] ?> Starts · Startnummer = Community, Team, Fahrer</p>
  <?php if (!$grid): ?><p class="muted">Noch keine Communities.</p><?php endif; ?>
  <div class="grid-wrap">
  <table class="grid">
    <?php foreach ($grid as $c): ?>
      <tr class="community-row"><th colspan="<?= (int)$event['drivers_per_team'] + 2 ?>"><?= community_logo($c, 32) ?> <?= h($c['tag']) ?> · <?= h($c['name']) ?></th></tr>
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
