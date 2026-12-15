# Community Cup

Web app (PHP/MySQL) for SimGrid championships in which several communities field teams.

## Step 1 (this version)

- Login with username and password. One **super-admin** creates events, communities and community admins.
- **Event**: name, teams per community, drivers per team, rating cap per team (default drivers × 2,000), minimum starts (default 12).
- **Community**: name, tag (e.g. BOB, HWG) and number 1–9. Teams are created automatically (`BOB 1` … `BOB 4`).
- **Community admins** (up to 3 per community) only see and edit their own community.
- **Drivers** are added by pasting a SimGrid driver link. Name, photo, Grid Rating and starts are read from the public profile and **frozen** at entry. Manual entry is available if SimGrid cannot be reached.
- **Start numbers** have three digits: community, team, driver. BOB (1), team 1, driver 1 = `111`.
- **Validity**: a driver needs the minimum starts; a team is valid when all seats are filled, all drivers are valid and the rating sum is within the cap. Green ✔ / red ✘.
- **Public page** (`index.php`): grid with one row per team and one column per driver. The "Wertung" tab is a placeholder for step 2.

## Installation on All-Inkl

1. In KAS create a MySQL database.
2. Copy `app/config.sample.php` to `app/config.php` and enter the database data.
3. Upload everything via FTP (the folders `app/`, `sql/`, `tests/` are blocked from the web by `.htaccess`).
4. Open `https://<domain>/install.php`, create the super-admin, then delete `install.php` from the server.
5. Test SimGrid access from the server: add a driver by link. If SimGrid/Cloudflare blocks the server, the page says so and drivers can be entered manually.

## Local test

```
cp app/config.sample.php app/config.php   # switch db_dsn to the sqlite line
mkdir -p data && php -S localhost:8080
# open http://localhost:8080/install.php, then optionally: php tests/seed_demo.php
```

`php -r 'require "app/SimGridDriver.php"; print_r(simgrid_parse_driver_html(file_get_contents("tests/fixtures/driver_219980.html")));'`

## Files

- `index.php` public grid · `login.php` / `logout.php` · `install.php` setup
- `admin/` management (events, communities, teams/drivers, users)
- `app/` bootstrap, model (rules, start numbers), layout, SimGrid scraper
- `sql/` schema for MySQL and SQLite
