<?php
/**
 * Community Cup – SimGrid driver scraper (proof of concept)
 *
 * Reads name, avatar URL, Grid Rating and starts from a public SimGrid
 * driver profile. SimGrid has no public API; the profile page is rendered
 * server side (Rails/Turbo), so the values are in the raw HTML and no
 * JavaScript is needed. Requires PHP >= 7.4 with ext-curl and ext-dom
 * (both standard on All-Inkl shared hosting).
 */

const SIMGRID_BASE = 'https://www.thesimgrid.com';

/**
 * Extract the numeric driver id from any SimGrid driver URL or a bare id.
 * Accepts e.g. "https://www.thesimgrid.com/drivers/219980-peidam3001/activities",
 * "/drivers/219980-peidam3001", "219980".
 */
function simgrid_driver_id(string $input): ?int
{
    $input = trim($input);
    if (ctype_digit($input)) {
        return (int)$input;
    }
    if (preg_match('~thesimgrid\.com/drivers/(\d+)~i', $input, $m)
        || preg_match('~^/?drivers/(\d+)~i', $input, $m)) {
        return (int)$m[1];
    }
    return null;
}

/**
 * Download a page with cURL. Returns ['status' => int, 'body' => string, 'url' => string, 'error' => ?string].
 */
function simgrid_http_get(string $url, int $timeout = 15): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_ENCODING       => '', // accept gzip/br if available
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
                                . '(KHTML, like Gecko) Chrome/131.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => [
            'Accept: text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
            'Accept-Language: en-US,en;q=0.9,de;q=0.8',
        ],
    ]);
    $body   = curl_exec($ch);
    $error  = $body === false ? curl_error($ch) : null;
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $final  = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);

    return ['status' => $status, 'body' => (string)$body, 'url' => $final, 'error' => $error];
}

/** Turn "3,103" / "3.103" / " 41 " into an int, or null. */
function simgrid_to_int(?string $s): ?int
{
    if ($s === null) {
        return null;
    }
    $digits = preg_replace('/[^\d]/', '', $s);
    return $digits === '' ? null : (int)$digits;
}

/**
 * Value of a stat card on the profile, looked up by its label ("Grid Rating", "Starts", ...).
 * Markup (Dec 2026):
 *   <div class="card ..."> ... <div class="fs-lg fw-bold ...">3,103</div> ...
 *     <div class="... text-uppercase">Grid Rating</div></div>
 */
function simgrid_stat(DOMXPath $xp, string $label): ?string
{
    $upper = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $lower = 'abcdefghijklmnopqrstuvwxyz';
    $q = sprintf(
        "//div[contains(@class,'text-uppercase')][translate(normalize-space(.),'%s','%s')='%s']"
        . "/ancestor::div[contains(concat(' ',normalize-space(@class),' '),' card ')][1]"
        . "//div[contains(@class,'fw-bold')][not(contains(@class,'text-uppercase'))][1]",
        $lower, $upper, strtoupper($label)
    );
    $n = $xp->query($q);
    if ($n && $n->length > 0) {
        return trim($n->item(0)->textContent);
    }
    return null;
}

/**
 * Parse a driver profile HTML page. Pure function, testable with a saved file.
 */
function simgrid_parse_driver_html(string $html): array
{
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    $xp = new DOMXPath($doc);

    $first = function (string $q) use ($xp): ?string {
        $n = $xp->query($q);
        return ($n && $n->length) ? trim($n->item(0)->nodeValue) : null;
    };

    $name     = $first("//aside[contains(@class,'profile-sidebar')]//h1");
    $username = $first("//aside[contains(@class,'profile-sidebar')]//span[starts-with(normalize-space(.),'@')]");
    $avatar   = $first("//aside[contains(@class,'profile-sidebar')]//img[contains(@class,'avatar-ring')]/@src");
    $country  = $first("//aside[contains(@class,'profile-sidebar')]//img[contains(@src,'/assets/flags/')]/@src");

    // Fallbacks via <meta>/<title> if the sidebar markup changes
    if ($username === null && ($t = $first('//title')) && preg_match('/^(.+?)\s*\|\s*Driver Profile/i', $t, $m)) {
        $username = $m[1];
    }

    $rating = simgrid_to_int(simgrid_stat($xp, 'Grid Rating'));
    $starts = simgrid_to_int(simgrid_stat($xp, 'Starts'));

    // Regex fallback in case the card structure changes but label/value stay adjacent
    if ($rating === null && preg_match('~>\s*([\d.,]+)\s*</div>(?:(?!</a>).){0,1500}?>\s*Grid Rating\s*<~si', $html, $m)) {
        $rating = simgrid_to_int($m[1]);
    }
    if ($starts === null && preg_match('~>\s*([\d.,]+)\s*</div>\s*<div[^>]*>\s*Starts\s*<~si', $html, $m)) {
        $starts = simgrid_to_int($m[1]);
    }

    // Drivers without any race show "No results yet": stats are empty or missing entirely
    $noResults = stripos($html, 'No results yet') !== false;
    if ($starts === null && $noResults) {
        $starts = 0;
    }

    if ($avatar !== null && strpos($avatar, '/') === 0) {
        $avatar = SIMGRID_BASE . $avatar;
    }
    if ($country !== null && preg_match('~/flags/([a-z]{2})[-.]~i', $country, $m)) {
        $country = strtoupper($m[1]);
    }

    return [
        'name'        => $name,
        'username'    => $username !== null ? ltrim($username, '@') : null,
        'avatar_url'  => $avatar,
        'country'     => $country,
        'grid_rating' => $rating,
        'starts'      => $starts,
        'no_results'  => $noResults,
    ];
}

/**
 * Fetch and parse a driver. Returns the parsed fields plus id, profile_url,
 * fetched_at and 'ok'/'error'. Never throws.
 */
function simgrid_fetch_driver(string $urlOrId): array
{
    $id = simgrid_driver_id($urlOrId);
    if ($id === null) {
        return ['ok' => false, 'error' => 'Keine gültige SimGrid-Fahrer-URL'];
    }

    // /drivers/{id} redirects to /drivers/{id}-{slug}/activities, so the slug is not needed.
    $res = simgrid_http_get(SIMGRID_BASE . '/drivers/' . $id);

    $base = ['id' => $id, 'profile_url' => $res['url'] ?: null, 'fetched_at' => gmdate('c')];

    if ($res['error'] !== null) {
        return $base + ['ok' => false, 'error' => 'HTTP-Fehler: ' . $res['error']];
    }
    if ($res['status'] === 404) {
        return $base + ['ok' => false, 'error' => 'Fahrer nicht gefunden (404)'];
    }
    // SimGrid is behind Cloudflare: detect a bot challenge instead of parsing it
    if (in_array($res['status'], [403, 429, 503], true)
        || stripos($res['body'], 'cf-chl') !== false
        || stripos($res['body'], 'Just a moment...') !== false) {
        return $base + ['ok' => false, 'error' => 'Von SimGrid/Cloudflare blockiert (HTTP ' . $res['status'] . ')'];
    }
    if ($res['status'] !== 200) {
        return $base + ['ok' => false, 'error' => 'Unerwarteter HTTP-Status ' . $res['status']];
    }

    $data = simgrid_parse_driver_html($res['body']);
    $missing = array_keys(array_filter(
        // A driver without results may have no rating shown yet; that is not a parse error
        ['name' => $data['name'], 'starts' => $data['starts']]
            + ($data['no_results'] ? [] : ['grid_rating' => $data['grid_rating']]),
        fn($v) => $v === null
    ));

    return $base + $data + [
        'ok'    => !$missing,
        'error' => $missing ? 'Felder nicht gefunden: ' . implode(', ', $missing) . ' (Seitenlayout geändert?)' : null,
    ];
}

/**
 * Parse text copied from a SimGrid driver page (Ctrl+A, Ctrl+C in the browser).
 * The page text contains e.g. "Pascal Eidam\n@peidam3001" and "3,103\nGRID RATING" and "41\nSTARTS".
 */
function simgrid_parse_driver_text(string $text): array
{
    $text = str_replace("\r", '', $text);
    $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), 'strlen'));
    $name = $username = null;
    foreach ($lines as $i => $l) {
        if ($i > 0 && preg_match('/^@([\w.\-]+)$/u', $l, $m)) {
            $name = $lines[$i - 1];
            $username = $m[1];
            break;
        }
    }
    $rating = $starts = null;
    foreach ($lines as $i => $l) {
        if ($i === 0) {
            continue;
        }
        $label = strtoupper($l);
        if ($label === 'GRID RATING' && $rating === null && preg_match('/^[\d.,]+$/', $lines[$i - 1])) {
            $rating = simgrid_to_int($lines[$i - 1]);
        }
        if ($label === 'STARTS' && $starts === null && preg_match('/^[\d.,]+$/', $lines[$i - 1])) {
            $starts = simgrid_to_int($lines[$i - 1]);
        }
    }
    if ($starts === null && stripos($text, 'No results yet') !== false) {
        $starts = 0;
    }
    return ['name' => $name, 'username' => $username, 'avatar_url' => null, 'country' => null,
            'grid_rating' => $rating, 'starts' => $starts];
}
