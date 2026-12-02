# Run the full project with Docker

One command builds the web image and starts MySQL. On first start, MySQL loads the full backup:
database, all tables, all data and the session-ID triggers. Nothing else needs installing,
not even PHP, Composer or MySQL.

| Container | Image | What it does | Port on your machine |
|-----------|-------|--------------|----------------------|
| `liquiditybuddy-app` | `liquiditybuddy-app` (built from `Dockerfile`) | PHP 8.3 + Apache, serves `public/` | **8080** â†’ http://localhost:8080 |
| `liquiditybuddy-mysql` | `mysql:8.4` | Database `liquiditybuddy` | **3307** (for HeidiSQL / Workbench) |

To set it up without Docker (XAMPP or `php spark serve`), see [LOCAL_SETUP.md](LOCAL_SETUP.md).

---

## 1. Prerequisites

- **Docker Desktop**, running (Windows / macOS), or Docker Engine with the Compose plugin (Linux).
  Check with `docker compose version`.
- The **full backup file** at `DBBackup/Full/liquiditybuddy_full_2026-11-30.sql`.
  It is **not in git** (it holds real users, balances and password hashes). Copy it in from
  whoever gave you the project, or make one yourself (section 5).

## 2. Start everything

From the project root:

```bash
docker compose up -d --build
```

The first run takes a few minutes: it downloads the images, installs the PHP extensions and
Composer packages, and imports the backup. Then:

```bash
docker compose ps          # both containers "running"; mysql shows "(healthy)"
```

Open **http://localhost:8080** and sign in with an account that exists in the backup. Its
password is the one it had when the backup was taken.

### What happens on start

1. `db` starts MySQL with an empty volume (`lb-mysql-data`). Because the volume is empty, MySQL runs
   the backup mounted at `/docker-entrypoint-initdb.d/`. That creates `liquiditybuddy` with its
   36 tables (including the transaction summaries), the data and 28 triggers.
2. The health check waits until MySQL accepts connections, so the import has finished.
3. `app` starts. Its database settings come from environment variables in `docker-compose.yml`
   (host `db`, port 3306). These override the repo's `.env`, which is not copied into the image.

The import runs **only on the first start of an empty volume**. Restarts and rebuilds keep your
data. To load a backup again, see section 6.

## 3. Settings

Put any of these in a `.env`-style shell variable, or in a file named `.env` beside
`docker-compose.yml` (Compose reads it). Defaults are in brackets.

| Variable | Default | Meaning |
|----------|---------|---------|
| `LB_APP_PORT` | `8080` | Port of the web app on your machine. Also used for `app.baseURL`. |
| `LB_DB_PORT` | `3307` | Port of MySQL on your machine (3306 is often taken by a local MySQL). |
| `LB_DB_ROOT_PASSWORD` | `root` | MySQL root password. Set it **before the first start**; it is fixed in the volume afterwards. |
| `LB_DB_DUMP` | `./DBBackup/Full/liquiditybuddy_full_2026-11-30.sql` | The backup loaded on first start. |
| `LB_ENVIRONMENT` | `development` | CodeIgniter environment (`development` shows errors; use `production` when the app is shared). |

Example: port 8000 instead of 8080, and a newer backup:

```bash
# Git Bash / Linux / macOS
LB_APP_PORT=8000 LB_DB_DUMP=./DBBackup/Full/liquiditybuddy_full_2026-12-15.sql docker compose up -d --build
```

```powershell
# PowerShell
$env:LB_APP_PORT = '8000'; $env:LB_DB_DUMP = './DBBackup/Full/liquiditybuddy_full_2026-12-15.sql'
docker compose up -d --build
```

> **Important:** the repo's `.env` is also read by Compose for `${...}` values. It only sets
> `database.default.*` and `CI_ENVIRONMENT`, which Compose ignores, so it doesn't conflict. Don't add
> `LB_*` values there if the app outside Docker should keep its own settings.

## 4. Everyday commands

| Task | Command |
|------|---------|
| Start (after the first time) | `docker compose up -d` |
| Stop (data kept) | `docker compose stop` |
| Rebuild after code changes | `docker compose up -d --build app` |
| App logs (Apache) | `docker compose logs -f app` |
| CodeIgniter logs | `docker compose exec app ls writable/logs` |
| MySQL shell | `docker compose exec db mysql -uroot -proot liquiditybuddy` |
| Run a Spark command | `docker compose exec app php spark routes` |
| Monthly plan roll-forward | `docker compose exec app php spark plan:roll` |
| Bank rates sync | `docker compose exec app php spark bankrates:sync` |

Code is **copied into the image**, so a change to PHP, views, CSS or JS needs
`docker compose up -d --build app`. It takes seconds, because the Composer step is cached.

## 5. Take a full backup

`scripts/backup-db.sh` runs `mysqldump` inside a MySQL container and copies the file out. It
covers schema, data, triggers, routines and events. Run it from Git Bash on Windows, or from a
terminal on Linux / macOS:

```bash
scripts/backup-db.sh liquiditybuddy-mysql     # the Docker Compose database
scripts/backup-db.sh mysql-container          # a standalone MySQL container
DB_PASS=secret scripts/backup-db.sh liquiditybuddy-mysql
```

It writes `DBBackup/Full/liquiditybuddy_full_YYYY-MM-DD.sql` and prints the table and trigger
counts (36 and 28 today). It stops with an error if the dump didn't finish.

## 6. Start over from a backup

Starting over **deletes the current database volume**, so take a backup first (section 5).

```bash
docker compose down -v                    # removes containers and the data volume
docker compose up -d                      # empty volume -> the LB_DB_DUMP backup is imported again
```

To load a backup into the running database **without** deleting the volume:

```bash
# works in PowerShell, Git Bash, Linux and macOS
docker compose cp DBBackup/Full/liquiditybuddy_full_2026-11-30.sql db:/tmp/restore.sql
docker compose exec db sh -c 'mysql -uroot -p$MYSQL_ROOT_PASSWORD < /tmp/restore.sql && rm /tmp/restore.sql'
```

The backup drops and recreates each table, so this replaces the data in `liquiditybuddy`.

## 7. Check it worked

```bash
docker compose exec db mysql -uroot -proot -N -e "
  SELECT 'tables',   COUNT(*) FROM information_schema.tables   WHERE table_schema   = 'liquiditybuddy'
  UNION ALL SELECT 'triggers', COUNT(*) FROM information_schema.triggers WHERE trigger_schema = 'liquiditybuddy';"
```

You should see `tables 36` and `triggers 28`. Then sign in at http://localhost:8080. **Payments**,
**Cash flow** and **Monthly Plan** should all open.

## 8. Troubleshooting

| Symptom | Cause / fix |
|---------|-------------|
| `Bind for 0.0.0.0:8080 failed: port is already allocated` | Something else uses 8080 (often `php spark serve`). Stop it or set `LB_APP_PORT=8090`. |
| Same for 3307 | Set `LB_DB_PORT` to a free port. |
| App shows *Unable to connect to the database* | MySQL is still importing on the first start. Wait for `docker compose ps` to show `(healthy)`. Check `docker compose logs db`. |
| Database is empty, or tables missing | The backup file wasn't there on first start (Docker then mounts an empty folder). Put the file in place, then `docker compose down -v && docker compose up -d`. |
| Buttons do nothing / requests go to the wrong port | `app.baseURL` follows `LB_APP_PORT`. Open the app on that same port. |
| Sign-in says the password is wrong | Passwords are the ones in the backup. To reset one, use **Reset password** (the link is written to `writable/logs` in development). |
| Changes to code don't show | Rebuild: `docker compose up -d --build app`. |
| Dates a day off | The containers use `Asia/Colombo`, matching `app/Config/App.php`. Change `TZ` in `docker-compose.yml` and `appTimezone` together. |

## Files

| File | Role |
|------|------|
| `Dockerfile` | Web image: PHP 8.3 + Apache, extensions `intl mbstring mysqli curl zip`, Composer packages (no dev), docroot `public/` with rewrites on |
| `.dockerignore` | Keeps `.env`, `vendor/`, `writable/`, `DBBackup/`, docs and tests out of the image |
| `docker-compose.yml` | The `db` and `app` services, ports, the backup mount, health check and volumes |
| `DBBackup/Full/*.sql` | Full backups (git-ignored) |
| `scripts/backup-db.sh` | Makes a full backup from any MySQL container |
