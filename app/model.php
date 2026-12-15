<?php
// Data access and rules (start numbers, team validity).
declare(strict_types=1);

const DEFAULT_RATING_PER_DRIVER = 2000;
const CUP_PREFIX = 'Community Cup';
const MAX_ADMINS = 3;

/** Make a user admin of a community (max MAX_ADMINS per community). Returns false if not possible. */
function assign_admin(int $communityId, int $userId): bool
{
    $ok = q("SELECT 1 FROM users WHERE id = ? AND role = 'admin'", [$userId])->fetchColumn()
        && get_community($communityId)
        && !q('SELECT 1 FROM community_admins WHERE community_id = ? AND user_id = ?', [$communityId, $userId])->fetchColumn()
        && (int)q('SELECT COUNT(*) FROM community_admins WHERE community_id = ?', [$communityId])->fetchColumn() < MAX_ADMINS;
    if ($ok) {
        q('INSERT INTO community_admins (community_id, user_id) VALUES (?, ?)', [$communityId, $userId]);
    }
    return (bool)$ok;
}

/** Full display name of an event: "Community Cup – Spring 27". The event only stores "Spring 27". */
function event_title(string $name): string
{
    return CUP_PREFIX . ' – ' . $name;
}

/** Start number: community digit, team digit, driver digit. BOB(1) team 1 driver 1 = 111. */
function start_number(int $communityNumber, int $teamNumber, int $slot): string
{
    return $communityNumber . $teamNumber . $slot;
}

function get_event(int $id): ?array
{
    return q('SELECT * FROM events WHERE id = ?', [$id])->fetch() ?: null;
}

function get_events(): array
{
    return q('SELECT * FROM events ORDER BY created_at DESC, id DESC')->fetchAll();
}

function get_community(int $id): ?array
{
    return q('SELECT * FROM communities WHERE id = ?', [$id])->fetch() ?: null;
}

function get_communities(int $eventId): array
{
    return q('SELECT * FROM communities WHERE event_id = ? ORDER BY number', [$eventId])->fetchAll();
}

function get_teams(int $communityId): array
{
    return q('SELECT * FROM teams WHERE community_id = ? ORDER BY number', [$communityId])->fetchAll();
}

/** Drivers of a team, keyed by slot (1..n). */
function get_team_drivers(int $teamId): array
{
    $out = [];
    foreach (q('SELECT * FROM drivers WHERE team_id = ? ORDER BY slot', [$teamId])->fetchAll() as $d) {
        $out[(int)$d['slot']] = $d;
    }
    return $out;
}

function driver_is_valid(array $driver, array $event): bool
{
    return (int)$driver['starts'] >= (int)$event['min_starts'];
}

/**
 * Team status: valid only if all slots are filled, every driver has enough starts
 * and the rating sum is within the cap.
 */
function team_status(array $drivers, array $event): array
{
    $sum = 0;
    $reasons = [];
    foreach ($drivers as $d) {
        $sum += (int)$d['grid_rating'];
    }
    $missing = (int)$event['drivers_per_team'] - count($drivers);
    if ($missing > 0) {
        $reasons[] = $missing === 1 ? '1 Fahrer fehlt' : "$missing Fahrer fehlen";
    }
    $invalid = array_filter($drivers, fn($d) => !driver_is_valid($d, $event));
    if ($invalid) {
        $reasons[] = count($invalid) . ' Fahrer mit unter ' . (int)$event['min_starts'] . ' Starts';
    }
    if ($sum > (int)$event['rating_cap']) {
        $reasons[] = 'Rating-Summe ' . number_format($sum, 0, ',', '.') . ' über Limit ' . number_format((int)$event['rating_cap'], 0, ',', '.');
    }
    return ['valid' => !$reasons, 'sum' => $sum, 'reasons' => $reasons];
}

/** Make sure every community of the event has exactly teams_per_community teams (empty extra teams are removed). */
function sync_teams(int $eventId): void
{
    $event = get_event($eventId);
    $want = (int)$event['teams_per_community'];
    foreach (get_communities($eventId) as $c) {
        $teams = get_teams((int)$c['id']);
        $have = array_column($teams, 'number');
        for ($n = 1; $n <= $want; $n++) {
            if (!in_array($n, array_map('intval', $have), true)) {
                q('INSERT INTO teams (community_id, number, name) VALUES (?, ?, ?)', [$c['id'], $n, $c['tag'] . ' ' . $n]);
            }
        }
        foreach ($teams as $t) {
            if ((int)$t['number'] > $want && !get_team_drivers((int)$t['id'])) {
                q('DELETE FROM teams WHERE id = ?', [$t['id']]);
            }
        }
    }
}

/** Full grid for the public page: communities -> teams -> drivers + status. */
function event_grid(array $event): array
{
    $grid = [];
    foreach (get_communities((int)$event['id']) as $c) {
        $teams = [];
        foreach (get_teams((int)$c['id']) as $t) {
            $drivers = get_team_drivers((int)$t['id']);
            $teams[] = $t + ['drivers' => $drivers, 'status' => team_status($drivers, $event)];
        }
        $grid[] = $c + ['teams' => $teams];
    }
    return $grid;
}

function format_rating($n): string
{
    return number_format((int)$n, 0, ',', '.');
}

// ---- Races and standings --------------------------------------------------

/** Points per finishing position, e.g. [1 => 16, 2 => 13, ...]. */
function points_scheme(array $event): array
{
    $pts = array_map('intval', array_filter(array_map('trim', explode(',', (string)$event['points_scheme'])), 'strlen'));
    return $pts ? array_combine(range(1, count($pts)), $pts) : [];
}

function points_for(?int $position, array $scheme): int
{
    return $position !== null ? ($scheme[$position] ?? 0) : 0;
}

function get_races(int $eventId): array
{
    return q('SELECT * FROM races WHERE event_id = ? ORDER BY round', [$eventId])->fetchAll();
}

/** All teams of an event with their community, ordered by community and team number. */
function event_teams(int $eventId): array
{
    return q('SELECT t.*, c.tag, c.name AS community_name, c.number AS community_number, c.id AS community_id
              FROM teams t JOIN communities c ON c.id = t.community_id
              WHERE c.event_id = ? ORDER BY c.number, t.number', [$eventId])->fetchAll();
}

/**
 * Team and community standings.
 * Teams are sorted by total points, then by number of wins, 2nd places, ... (countback).
 */
function standings(array $event): array
{
    $scheme = points_scheme($event);
    $races  = get_races((int)$event['id']);
    $teams  = [];
    foreach (event_teams((int)$event['id']) as $t) {
        $teams[$t['id']] = $t + ['results' => [], 'total' => 0, 'places' => []];
    }
    $rows = q('SELECT rr.* FROM race_results rr JOIN races r ON r.id = rr.race_id WHERE r.event_id = ?', [$event['id']])->fetchAll();
    foreach ($rows as $r) {
        if (!isset($teams[$r['team_id']])) {
            continue;
        }
        $pos = $r['position'] !== null ? (int)$r['position'] : null;
        $pts = points_for($pos, $scheme);
        $teams[$r['team_id']]['results'][$r['race_id']] = ['position' => $pos, 'points' => $pts];
        $teams[$r['team_id']]['total'] += $pts;
        if ($pos !== null) {
            $teams[$r['team_id']]['places'][$pos] = ($teams[$r['team_id']]['places'][$pos] ?? 0) + 1;
        }
    }
    $maxPos = max(count($scheme), count($teams));
    usort($teams, function ($a, $b) use ($maxPos) {
        if ($a['total'] !== $b['total']) {
            return $b['total'] <=> $a['total'];
        }
        for ($p = 1; $p <= $maxPos; $p++) {
            $d = ($b['places'][$p] ?? 0) <=> ($a['places'][$p] ?? 0);
            if ($d !== 0) {
                return $d;
            }
        }
        return [$a['community_number'], $a['number']] <=> [$b['community_number'], $b['number']];
    });

    $communities = [];
    foreach ($teams as $t) {
        $c = &$communities[$t['community_id']];
        $c = $c ?? ['tag' => $t['tag'], 'name' => $t['community_name'], 'number' => $t['community_number'], 'per_race' => [], 'total' => 0];
        foreach ($t['results'] as $raceId => $res) {
            $c['per_race'][$raceId] = ($c['per_race'][$raceId] ?? 0) + $res['points'];
        }
        $c['total'] += $t['total'];
        unset($c);
    }
    usort($communities, fn($a, $b) => [$b['total'], $a['number']] <=> [$a['total'], $b['number']]);

    return ['races' => $races, 'teams' => array_values($teams), 'communities' => $communities, 'scheme' => $scheme];
}
