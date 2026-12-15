<?php
// Page frame shared by all pages.
declare(strict_types=1);

function page_header(string $title, string $active = ''): void
{
    global $CONFIG;
    $u = current_user();
    $site = $CONFIG['site_name'] ?? 'Community Cup';
    ?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h(strpos($title, $site) === 0 ? $title : $title . ' · ' . $site) ?></title>
<link rel="stylesheet" href="<?= h(base_url('assets/style.css')) ?>">
</head>
<body>
<header class="topbar">
  <a class="brand" href="<?= h(base_url('index.php')) ?>"><?= h($site) ?></a>
  <nav>
    <a href="<?= h(base_url('index.php')) ?>" class="<?= $active === 'public' ? 'active' : '' ?>">Grid</a>
    <?php if ($u): ?>
      <a href="<?= h(base_url('admin/index.php')) ?>" class="<?= $active === 'admin' ? 'active' : '' ?>">Verwaltung</a>
      <a href="<?= h(base_url('admin/import.php')) ?>" class="<?= $active === 'import' ? 'active' : '' ?>">Fahrer-Import</a>
      <?php if ($u['role'] === 'superadmin'): ?>
        <a href="<?= h(base_url('admin/users.php')) ?>" class="<?= $active === 'users' ? 'active' : '' ?>">Benutzer</a>
      <?php endif; ?>
      <span class="who"><?= h($u['username']) ?><?= $u['role'] === 'superadmin' ? ' (Super-Admin)' : '' ?></span>
      <a href="<?= h(base_url('logout.php')) ?>">Abmelden</a>
    <?php else: ?>
      <a href="<?= h(base_url('login.php')) ?>">Anmelden</a>
    <?php endif; ?>
  </nav>
</header>
<main>
<?php
    $f = flash();
    if ($f) {
        echo '<div class="flash ' . h($f['type']) . '">' . h($f['msg']) . '</div>';
    }
}

function page_footer(): void
{
    echo "</main>\n</body>\n</html>\n";
}

/** Green check or red X with a tooltip. */
function status_icon(bool $ok, string $title = ''): string
{
    return $ok
        ? '<span class="ok" title="' . h($title ?: 'gültig') . '">✔</span>'
        : '<span class="bad" title="' . h($title) . '">✘</span>';
}

function avatar(?string $url, int $size = 40): string
{
    if (!$url) {
        return '<span class="avatar placeholder" style="width:' . $size . 'px;height:' . $size . 'px"></span>';
    }
    return '<img class="avatar" src="' . h(image_url($url)) . '" width="' . $size . '" height="' . $size . '" alt="" loading="lazy" referrerpolicy="no-referrer">';
}

/** "185 frei" (green) or "170 zu viel" (red) relative to the team rating cap. */
function cap_left(int $sum, int $cap): string
{
    $diff = $cap - $sum;
    return $diff >= 0
        ? '<span class="left ok-text">' . format_rating($diff) . ' frei</span>'
        : '<span class="left bad">' . format_rating(-$diff) . ' zu viel</span>';
}
