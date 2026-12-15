<?php
// Import a driver from SimGrid via the admin's own browser.
// SimGrid (Cloudflare) blocks requests from web servers, so the data is read where it is allowed:
// 1) Bookmarklet: run on a SimGrid driver page, it opens this page with the driver data in ?d=...
// 2) Fallback: paste the copied page text.
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
require_login();

/** Clean the data coming from the bookmarklet or the paste parser. */
function clean_driver(array $in): array
{
    $str = fn($k, $max) => mb_substr(trim((string)($in[$k] ?? '')), 0, $max);
    $num = fn($k) => isset($in[$k]) && $in[$k] !== '' && $in[$k] !== null ? simgrid_to_int((string)$in[$k]) : null;
    $avatar = $str('avatar_url', 500);
    if ($avatar !== '' && strpos($avatar, '/') === 0) {
        $avatar = SIMGRID_BASE . $avatar;
    }
    return [
        'simgrid_id'  => $num('simgrid_id') ?: null,
        'name'        => $str('name', 120),
        'username'    => ltrim($str('username', 120), '@'),
        'avatar_url'  => preg_match('~^https://~i', $avatar) ? $avatar : '',
        'country'     => preg_match('/^[A-Z]{2}$/', strtoupper($str('country', 2))) ? strtoupper($str('country', 2)) : '',
        'grid_rating' => $num('grid_rating'),
        'starts'      => $num('starts'),
    ];
}

$driver = null;
$error = '';

if (isset($_GET['d'])) {
    $raw = json_decode((string)$_GET['d'], true);
    if (is_array($raw)) {
        $driver = clean_driver($raw);
    } else {
        $error = 'Die Daten vom Lesezeichen konnten nicht gelesen werden.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'paste') {
        $p = simgrid_parse_driver_text((string)($_POST['text'] ?? ''));
        $p['simgrid_id'] = simgrid_driver_id((string)($_POST['url'] ?? ''));
        $driver = clean_driver($p);
        if ($driver['name'] === '' || $driver['grid_rating'] === null) {
            $error = 'Im eingefügten Text habe ich Name oder Grid Rating nicht gefunden. Bitte auf der SimGrid-Fahrerseite Strg+A und Strg+C drücken und alles einfügen.';
        }
    }

    if ($action === 'save') {
        $driver = clean_driver($_POST);
        [$teamId, $slot] = array_map('intval', explode(':', (string)($_POST['seat'] ?? '0:0')) + [0, 0]);
        $team = get_teams_row($teamId);
        if (!$team || !can_manage_community((int)$team['community_id'])) {
            $error = 'Bitte einen freien Platz in deiner Community wählen.';
        } elseif ($driver['grid_rating'] === null || $driver['starts'] === null) {
            $error = 'Grid Rating und Starts müssen angegeben sein.';
        } elseif ($err = add_driver($teamId, $slot, $driver)) {
            $error = $err;
        } else {
            flash($driver['name'] . ' in ' . $team['name'] . ' eingetragen: Rating ' . format_rating($driver['grid_rating']) . ', ' . $driver['starts'] . ' Starts.');
            redirect(base_url('admin/community.php?id=' . $team['community_id']));
        }
    }
}

function get_teams_row(int $teamId): ?array
{
    return q('SELECT * FROM teams WHERE id = ?', [$teamId])->fetch() ?: null;
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$target = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . base_url('admin/import.php');
$bookmarklet = 'javascript:(function(){'
    . 'var m=location.pathname.match(/\/drivers\/(\d+)/),a=document.querySelector("aside.profile-sidebar");'
    . 'if(!m||!a){alert("Bitte auf einer SimGrid-Fahrerseite anklicken.");return;}'
    . 'function st(l){var e=[].slice.call(document.querySelectorAll("div.text-uppercase")).filter(function(x){return x.textContent.trim().toUpperCase()==l})[0];'
    . 'var c=e&&e.closest(".card"),v=c&&c.querySelector(".fw-bold:not(.text-uppercase)");return v?v.textContent.trim():""}'
    . 'function tx(s){var e=a.querySelector(s);return e?e.textContent.trim():""}'
    . 'var img=a.querySelector("img.avatar-ring"),fl=a.querySelector("img[src*=\'/assets/flags/\']"),'
    . 'cc=fl?(fl.getAttribute("src").match(/flags\/([a-z]{2})/i)||[])[1]:"",'
    . 'nr=/No results yet/i.test(document.body.innerText);'
    . 'var d={simgrid_id:m[1],name:tx("h1"),username:tx("span.badge"),avatar_url:img?img.src:"",country:cc||"",'
    . 'grid_rating:st("GRID RATING"),starts:st("STARTS")||(nr?"0":"")};'
    . 'window.open(' . json_encode($target) . '+"?d="+encodeURIComponent(JSON.stringify(d)),"_blank");'
    . '})();';

$seats = free_seats_for_current_user();
page_header('Fahrer-Import', 'import');
?>
<h1>Fahrer-Import</h1>
<?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>

<?php if ($driver && $driver['name'] !== ''): ?>
  <section class="card import-preview">
    <div class="driver-preview">
      <?= avatar($driver['avatar_url'] ?: null, 64) ?>
      <div>
        <div class="dname-big"><?= h($driver['name']) ?> <?php if ($driver['username']): ?><span class="muted">@<?= h($driver['username']) ?></span><?php endif; ?></div>
        <div>Grid Rating <strong><?= $driver['grid_rating'] !== null ? format_rating($driver['grid_rating']) : '?' ?></strong> ·
          <?= $driver['starts'] !== null ? (int)$driver['starts'] : '?' ?> Starts
          <?php if ($driver['simgrid_id']): ?> · <a href="<?= h(SIMGRID_BASE . '/drivers/' . $driver['simgrid_id']) ?>" target="_blank" rel="noopener">SimGrid-Profil</a><?php endif; ?></div>
      </div>
    </div>
    <?php if (!$seats): ?>
      <p class="muted">Kein freier Platz in deinen Communities. Entferne zuerst einen Fahrer.</p>
    <?php else: ?>
      <form method="post" class="inline">
        <?= csrf_field() ?><input type="hidden" name="action" value="save">
        <?php foreach (['simgrid_id', 'name', 'username', 'avatar_url', 'country'] as $k): ?>
          <input type="hidden" name="<?= $k ?>" value="<?= h($driver[$k]) ?>">
        <?php endforeach; ?>
        <label>Grid Rating <input type="number" name="grid_rating" value="<?= h($driver['grid_rating']) ?>" required min="0"></label>
        <label>Starts <input type="number" name="starts" value="<?= h($driver['starts']) ?>" required min="0"></label>
        <label>Platz
          <select name="seat" required>
            <?php $group = null; foreach ($seats as $s):
                if ($s['group'] !== $group): if ($group !== null) echo '</optgroup>'; $group = $s['group']; ?><optgroup label="<?= h($group) ?>"><?php endif; ?>
              <option value="<?= $s['team_id'] ?>:<?= $s['slot'] ?>"><?= h($s['label']) ?></option>
            <?php endforeach; ?></optgroup>
          </select>
        </label>
        <button>Eintragen</button>
      </form>
      <p class="muted small">Rating und Starts werden beim Eintragen eingefroren.</p>
    <?php endif; ?>
  </section>
<?php endif; ?>

<section>
  <h2>Weg 1: Knopf in der Lesezeichenleiste (empfohlen)</h2>
  <ol class="steps">
    <li>Zieh diesen Knopf mit der Maus in deine Lesezeichenleiste (einmalig):
      <a class="btn bookmarklet" href="<?= h($bookmarklet) ?>" onclick="alert('Nicht anklicken, sondern in die Lesezeichenleiste ziehen.'); return false;">➕ Fahrer übernehmen</a></li>
    <li>Öffne in deinem Browser die SimGrid-Seite eines Fahrers, z. B. <span class="muted">thesimgrid.com/drivers/219980-…</span></li>
    <li>Klick in der Lesezeichenleiste auf „Fahrer übernehmen“. Diese Seite öffnet sich mit Name, Foto, Rating und Starts. Platz wählen, „Eintragen“, fertig.</li>
  </ol>
  <p class="muted small">Lesezeichenleiste nicht sichtbar? Strg+Umschalt+B (Chrome, Edge, Firefox).</p>
</section>

<section>
  <h2>Weg 2: Seitentext einfügen</h2>
  <p class="muted">Auf der SimGrid-Fahrerseite Strg+A, dann Strg+C drücken und hier einfügen. Das Foto wird so nicht übernommen.</p>
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="paste">
    <label>SimGrid-Link des Fahrers <input type="url" name="url" placeholder="https://www.thesimgrid.com/drivers/…" size="60"></label>
    <label>Kopierter Seitentext <textarea name="text" rows="6" required></textarea></label>
    <button>Auslesen</button>
  </form>
</section>
<?php page_footer();
