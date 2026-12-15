# Pixel Loop

One workspace for issues, projects, and releases. Laravel, Inertia, and Vue. It stays up without Redis and without Reverb.

## Requirements

- PHP 8.3+ with `pdo_sqlite` or `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`
- Composer 2
- Node 20+ and npm, for the front-end build
- SQLite for local use, or MySQL 8+ / MariaDB for production

## Install

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan tracker:install --email=you@example.com --admin="Your Name"
npm install
npm run build
php artisan serve
```

`tracker:install` prints a password once when you omit `--password`. It is not written to the repository. Change it after the first sign-in.

Sign in at `/login`. The account named in `ADMIN_NAME` gets a username made of the letters and digits in that name, lowercased. `Flick God` becomes `flickgod`.

## Environment

| Variable | Purpose |
| --- | --- |
| `APP_URL` | Public URL, used in notification links |
| `DB_CONNECTION` | `sqlite` locally, `mysql` in production |
| `BROADCAST_CONNECTION` | `null` until Reverb is running. `log` discards events the same way for a single server |
| `QUEUE_CONNECTION` | `database`. The app does not dispatch jobs, so a worker is optional |
| `TRACKER_WORKSPACE_NAME` | Name of the workspace created by `tracker:install` |
| `ADMIN_EMAIL`, `ADMIN_NAME` | Used when `tracker:install` is run without flags |
| `ATTACHMENT_DISK` | `local`, or `s3` when files live on Cloudflare R2 |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_BUCKET`, `AWS_ENDPOINT` | R2 S3 credentials. `AWS_DEFAULT_REGION` is `auto`. Leave the values empty to keep files on disk |
| `ATTACHMENT_MAX_KB` | Upload limit, default 20480 |
| `TRELLO_API_KEY`, `TRELLO_TOKEN` | Only for downloading attachment bytes. Leave empty to record files as unavailable |
| `REVERB_*` | Required only when `BROADCAST_CONNECTION=reverb` |

Leave `REVERB_SCALING_ENABLED` false. Scaling is the only path that wants Redis.

## Database

Local SQLite uses `database/database.sqlite`. File connections set a 5 second busy timeout and `BEGIN IMMEDIATE`, so two issue creates cannot take the same number. `journal_mode=WAL` is set for file SQLite only.

Production:

```bash
# .env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=tracker
DB_USERNAME=tracker
DB_PASSWORD=
```

```bash
php artisan migrate --force
```

Issue numbers come from `project_sequences`, locked inside a transaction. The counter only increments. Deleting an issue does not reuse its number. Moving an issue to another project allocates a new identifier and keeps the old one in `issue_identifiers`, so the old URL still opens the issue.

See `docs/DATABASE.md` for the tables.

## Reverb

Real-time updates are optional. With `BROADCAST_CONNECTION=null` the interface reloads on the next visit and nothing else changes.

To turn it on:

```bash
php artisan reverb:install
```

Set `BROADCAST_CONNECTION=reverb` and the `REVERB_APP_ID`, `REVERB_APP_KEY`, and `REVERB_APP_SECRET` values. Rebuild the front end so `VITE_REVERB_*` is baked in. Then:

```bash
php artisan reverb:start
```

The browser subscribes to `private-workspace.{id}`. Events are small (`id`, `identifier`, `kind`) and the client ignores events it sent itself, then reloads the Inertia page. A down Reverb process does not fail the request that caused the event.

### systemd

`/etc/systemd/system/tracker-reverb.service`:

```ini
[Unit]
Description=Tracker Reverb
After=network.target

[Service]
User=www-data
WorkingDirectory=/var/www/tracker
ExecStart=/usr/bin/php artisan reverb:start
Restart=always
RestartSec=3

[Install]
WantedBy=multi-user.target
```

### Supervisor

```ini
[program:tracker-reverb]
command=php /var/www/tracker/artisan reverb:start
directory=/var/www/tracker
user=www-data
autostart=true
autorestart=true
stopwaitsecs=10
stdout_logfile=/var/log/tracker-reverb.log
```

## Web server

Point the document root at `public/`. PHP-FPM serves `index.php`. Do not expose `storage/` or `.env`.

```nginx
server {
    listen 80;
    server_name tracker.example.com;
    root /var/www/tracker/public;
    index index.php;

    client_max_body_size 25m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Terminate TLS in nginx or Caddy. Set `APP_URL` to the `https` origin. If Reverb is on port 8080, proxy `/app` to it only when you want the websocket on the same host, and set `REVERB_HOST`, `REVERB_PORT`, and `REVERB_SCHEME` to what the browser should use.

## Queue

Import, notifications, and broadcasts run in the request or the artisan command. `php artisan queue:work` is not required. The `jobs` table is migrated so the database driver is ready if you later queue mail.

## Storage

Uploads and avatars live on the `local` disk, `storage/app/private`. They are not in `public/`. Downloads go through `/attachments/{id}` and `/avatars/{id}`, which check workspace membership and send `X-Content-Type-Options: nosniff`.

```bash
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwx storage bootstrap/cache
```

Allowed types are png, jpeg, webp, gif, pdf, txt, csv, md, zip, mp4, webm, mov, doc, docx, xls, xlsx. Anything else is rejected. The default cap is 20 MB.

## Front end

```bash
npm install
npm run build
```

`npm run dev` is for local editing. Production uses `public/build`.

## Deploy

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Reload PHP-FPM after the release. Restart Reverb if it is enabled.

## Backup and restore

Back up the database and `storage/app/private` together. Attachments are useless without the rows that point at them, and the rows are useless without the files.

SQLite, with the app stopped or using the online backup API:

```bash
sqlite3 database/database.sqlite ".backup 'tracker.sqlite.bak'"
tar -C storage/app -czf private.tgz private
```

Restore by stopping PHP-FPM, replacing the database file and `storage/app/private`, then starting PHP-FPM.

MySQL:

```bash
mysqldump --single-transaction --routines tracker > tracker.sql
tar -C storage/app -czf private.tgz private
```

```bash
mysql tracker < tracker.sql
tar -C storage/app -xzf private.tgz
```

## Memory

Do not trust a guessed RAM figure. Measure the processes you actually run:

```bash
# php-fpm workers
ps -o pid,rss,command -C php-fpm

# Reverb, while it is running
ps -o pid,rss,command -p "$(pgrep -f 'artisan reverb:start')"
```

`rss` is kilobytes. Repeat under a normal page load and while an import runs. One PHP-FPM pool and one Reverb process are enough for a single server. Add workers only after `rss` and request time say you need them.

## Trello import

Internal only. There is no import screen.

```bash
php artisan trello:import "/path/to/board.json" --map=username:person@example.com
```

`--prefix` applies only when one board is passed. Otherwise the prefix is the initials of the board name after emoji and punctuation are removed. `🐞 Bug Tracking` becomes project **Bug Tracking**, prefix **BT**.

The command is safe to re-run. Cards, comments, and attachments already stored are counted as already imported. A failure on one card is recorded and the rest continue. A JSON log is written to `storage/app/private/imports/`.

Attachment URLs in the export are not public. Without `TRELLO_API_KEY` and `TRELLO_TOKEN` each file is stored as unavailable and the source URL is kept, with the query string removed. Tokens are not written to the log. Avatar URLs are fetched without credentials. A 403 is recorded and the member is still imported.

People in the export have no email. `--map=trelloUsername:email` links an existing user. Everyone else is created as `{username}@members.invalid` with no password and cannot sign in until an administrator sets an email and a password.

### This Bug Tracking export

80 cards, 33 comments, 60 attachments, 9 labels, 0 checklists, 4 members (Flick God, BlakeyY, Sanjan Twati, Abiskar kc). No due dates, no priority field, no teams, no releases. Priorities are None. A label named BUG sets the category to Bug. Identifiers are a new sequence starting at BT-1 for the oldest card. Trello card ids are stored on the issue and are not used as primary keys. Label-change actions in this file repeat the same ids on both sides, so the timeline records the change and the card's current labels are the source of truth. Lists that match Todo, In Progress, In Review, and Done reuse the seeded statuses. Rework, In QA, Explanation, Skipped, and Discussion are added. Backlog, Blocked, and Cancelled stay available and are ordered after the Trello lists.

## Tests

```bash
php artisan test
```

`tests/fixtures/bug-tracking.json` is the board export. `tests/fixtures/checklist-board.json` covers a checklist and a downloaded attachment. Concurrent numbers are checked with two PHP processes against a file SQLite database.
