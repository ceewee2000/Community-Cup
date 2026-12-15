<?php
// Data access and rules (start numbers, team validity).
declare(strict_types=1);

const DEFAULT_RATING_PER_DRIVER = 2000;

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
