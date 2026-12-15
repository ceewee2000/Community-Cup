<?php
// Local demo data (CLI only): php tests/seed_demo.php
// Creates an event with BOB and HWG, admins and fictional drivers. Do not run on the live server.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../app/bootstrap.php';

q('INSERT INTO events (name, teams_per_community, drivers_per_team, rating_cap, min_starts) VALUES (?, 4, 5, 10000, 12)', ['Community Cup Demo']);
$eid = (int)db()->lastInsertId();
$comms = [['Bad Old Boys', 'BOB', 1], ['Hot Wheelers Germany', 'HWG', 2], ['Gast-Community', 'GST', 3]];
foreach ($comms as [$name, $tag, $num]) {
    q('INSERT INTO communities (event_id, name, tag, number) VALUES (?, ?, ?, ?)', [$eid, $name, $tag, $num]);
}
sync_teams($eid);
foreach (['bob_admin', 'hwg_admin'] as $i => $u) {
    q("INSERT INTO users (username, password_hash, role) VALUES (?, ?, 'admin')", [$u, password_hash('demo-passwort', PASSWORD_DEFAULT)]);
    q('INSERT INTO community_admins (community_id, user_id) SELECT id, ? FROM communities WHERE event_id = ? AND number = ?', [db()->lastInsertId(), $eid, $i + 1]);
}
mt_srand(7);
$first = ['Max', 'Jonas', 'Lukas', 'Felix', 'Tim', 'Jan', 'Paul', 'Nico', 'Leon', 'Ben', 'Tom', 'Erik', 'Kai', 'Lars', 'Sven', 'Uwe', 'Dirk', 'Rene'];
$last  = ['Becker', 'Wolf', 'Krause', 'Hahn', 'Vogel', 'Lang', 'Franke', 'Roth', 'Busch', 'Kuhn', 'Graf', 'Berg', 'Brandt', 'Lorenz'];
foreach (get_communities($eid) as $c) {
    foreach (get_teams((int)$c['id']) as $t) {
        $n = ($c['number'] == 2 && $t['number'] == 4) ? 3 : 5; // one incomplete team
        for ($s = 1; $s <= $n; $s++) {
            $rating = mt_rand(1650, 2350);
            if ($c['number'] == 1 && $t['number'] == 2 && $s == 1) { $rating = 3103; } // over cap
            $starts = mt_rand(0, 9) === 0 ? mt_rand(2, 11) : mt_rand(12, 60);
            q('INSERT INTO drivers (team_id, slot, name, grid_rating, starts) VALUES (?, ?, ?, ?, ?)',
                [$t['id'], $s, $first[mt_rand(0, count($first) - 1)] . ' ' . $last[mt_rand(0, count($last) - 1)], $rating, $starts]);
        }
    }
}
// Three races with shuffled team results
$teamIds = array_column(event_teams($eid), 'id');
foreach ([['Spa-Francorchamps', '2027-01-12'], ['Daytona', '2027-01-26'], ['Le Mans', '2027-02-09']] as $i => [$track, $date]) {
    q('INSERT INTO races (event_id, round, track, race_date) VALUES (?, ?, ?, ?)', [$eid, $i + 1, $track, $date]);
    $rid = (int)db()->lastInsertId();
    $order = $teamIds;
    shuffle($order);
    foreach ($order as $pos => $tid) {
        q('INSERT INTO race_results (race_id, team_id, position) VALUES (?, ?, ?)', [$rid, $tid, $pos + 1]);
    }
}
echo "Demo-Daten angelegt (Event $eid).\n";
