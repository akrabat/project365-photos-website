# Project365

Source code for [project365.akrabat.com](https://project365.akrabat.com).

This static site displays my photo-a-day picture for each day of the year. `bin/update.php` fetches the photos from Flickr, renders an HTML page for each year, and writes it, along with the files in `assets/`, into an output directory that the web server serves.

Each year's photos come from the Flickr album titled `365: YEAR` (or `365:YEAR`). If a year has no album, `bin/update.php` uses the photos tagged `365:YEAR`.

## Configuration

`bin/update.php` reads these environment variables:

- `FLICKR_API_KEY`: Flickr API key
- `FLICKR_USER_ID`: Flickr user ID, e.g. `xxxxxxxx@N00`
- `OUTPUT_DIR`: directory to write the HTML files into

Pass `--env-file=PATH` to load them from a file of `NAME=value` lines.

## Running locally

1. Run `composer install`.
2. Copy `.env.dist` to `.env` and fill in the values.
3. Run `bin/update.php --env-file=.env` to build the current year, or `bin/update.php --env-file=.env 2024 2025` to build specific years.

## On the server

The `make` targets expect this layout under a site directory on the server:

- `SITE_DIR/app`: the code, copied from a local checkout by `make deploy`
- `SITE_DIR/project365.env`: the env file, with `OUTPUT_DIR` set to the web server's document root

They run `bin/update.php` as `www-data`. A cron job on the server runs it on a schedule to pick up new photos.

To configure the `make` targets, copy `deploy.mk.dist` to `deploy.mk` and set `SERVER`, `SSH_USER` and `SITE_DIR`. `deploy.mk` is ignored by git.

To deploy changes, run `make deploy` from your local checkout. It runs `composer install --no-dev` locally, uses rsync to copy `assets/`, `bin/`, `src/`, `templates/` and `vendor/` to the server, and rebuilds the current year. The server does not need Composer. Uncommitted local changes are deployed too.

To rebuild pages, run `make refresh` for the current year, or `make refresh YEARS="2013 2014"` for specific years.

## Making changes (e.g. for new year)

No changes are needed for a standard year roll-over.

1. Update `assets/years.html`, `assets/index.html` and possibly `templates/*.phtml`.
2. Run `make deploy`.
3. If the templates changed, rebuild every year with `make refresh YEARS="$(seq -s ' ' 2013 $(date +%Y))"`.
