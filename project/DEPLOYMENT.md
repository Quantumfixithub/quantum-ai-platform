# Deploying Quantum AI Platform to Render

This repo is a self-contained Render Blueprint. Push it to Git, connect it
to Render once, and every service (web app, database, worker, scheduler)
is created and wired together automatically.

## What gets deployed

| Service | Type | Purpose |
|---|---|---|
| `quantum-ai-mysql` | Private Service | MySQL 8, on a persistent disk. Render has no managed MySQL product, so this runs the official `mysql:8.0` image internally — it is never exposed to the public internet. |
| `quantum-ai-web` | Web Service | nginx + PHP-FPM (this repo's `Dockerfile`). Public HTTPS endpoint. Runs pending database migrations automatically on every boot. |
| `quantum-ai-worker` | Background Worker | `php bin/worker.php default` — long-running queue consumer. |
| `quantum-ai-scheduler` | Cron Job | `php bin/scheduler.php`, once per minute — replaces the traditional VPS crontab entry. |

All four are defined in [`render.yaml`](./render.yaml).

## Prerequisites

- A GitHub, GitLab, or Bitbucket repository containing this code.
- A Render account with a payment method attached. **Private services,
  background workers, and cron jobs all require a paid instance type —
  none of them support Render's Free tier.** Only the web service can run
  on Free, and only without a persistent disk (see [Free-tier
  variant](#free-tier-variant-web-service-only) below). The `starter`
  plan used throughout `render.yaml` is Render's cheapest paid tier.

## Deploy steps

1. **Push this code to a Git provider.**
   ```bash
   git init
   git add .
   git commit -m "Quantum AI Platform — Render-ready"
   git branch -M main
   git remote add origin <your-repo-url>
   git push -u origin main
   ```

2. **Create the Blueprint.** In the Render Dashboard: **New → Blueprint**,
   select your repository. Render reads `render.yaml` and shows you a
   preview of the four services it's about to create.

3. **Provide the AI provider keys when prompted.** `render.yaml` marks
   `ANTHROPIC_API_KEY`, `OPENAI_API_KEY`, and `GEMINI_API_KEY` as
   `sync: false` (secret, not stored in the file), so Render prompts you
   for each during Blueprint creation. Enter whichever provider(s) you
   use — all three are optional; the platform runs with any subset
   configured (or none, until you add tenant-level keys via the
   dashboard once the UI phase is built).

4. **Click Deploy Blueprint.** Render will, in order:
   - Provision `quantum-ai-mysql` (MySQL 8 on a 10 GB persistent disk) and
     generate its root/user passwords.
   - Build the Docker image once and reuse it for the web service, the
     worker, and the cron job.
   - Boot `quantum-ai-web`, which runs `docker/start-web.sh`:
     applies all pending migrations (idempotent — safe on every future
     deploy too), then starts nginx + PHP-FPM.
   - Boot `quantum-ai-worker` and register `quantum-ai-scheduler`'s
     per-minute schedule.

5. **Wait for the health check to go green.** The web service's health
   check path is `/api/v1/health`; Render won't route traffic to it until
   this returns `200`. First boot typically takes 2–4 minutes (image
   build + 8 migrations).

6. **Open the app.** Your URL is shown on the `quantum-ai-web` service
   page, in the form `https://quantum-ai-web-xxxx.onrender.com`. `APP_URL`
   is set to this automatically via Render's `RENDER_EXTERNAL_URL`.

That's it — no SSH, no `apt install`, no Nginx/Supervisor/Certbot/crontab
setup, no local MySQL installation.

## Verifying the deployment

```bash
# Health check (should return {"success":true,"data":{"status":"ok",...}})
curl https://<your-service>.onrender.com/api/v1/health

# Confirm migrations applied (from the Shell tab on quantum-ai-web,
# or via a one-off job)
php bin/migrate.php --status
```

In the Render Dashboard, check:
- `quantum-ai-web` → **Logs**: look for `[start-web] Migrations complete`
  and `Starting php-fpm + nginx via supervisord`.
- `quantum-ai-worker` → **Logs**: look for `[Worker] Starting — queue:
  default`.
- `quantum-ai-scheduler` → **Logs** (after the next minute boundary):
  look for `[Scheduler] Run started` / `Tasks complete`.

## Post-deploy configuration

Set these in the Render Dashboard → each service → **Environment** (they
aren't in `render.yaml` because they're either secrets or optional):

- `ANTHROPIC_API_KEY` / `OPENAI_API_KEY` / `GEMINI_API_KEY` — if you
  skipped them during Blueprint creation or want to rotate them, add/edit
  them on **both** `quantum-ai-web` and `quantum-ai-worker` (the worker
  is what actually calls out to AI providers when queued jobs run).
- Mail (`MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD`, etc.) — not set by
  the Blueprint; add them to `quantum-ai-web` and `quantum-ai-worker` if
  you wire up outbound email.
- A custom domain — add it under `quantum-ai-web` → **Settings** →
  **Custom Domains**. Render provisions and renews the TLS certificate
  for you; there is no Certbot step.

## How the traditional VPS pieces map to Render

| VPS assumption | Render equivalent |
|---|---|
| Nginx + PHP-FPM under Supervisor | `Dockerfile` + `docker/supervisord.conf`, running inside the `quantum-ai-web` **Web Service** container |
| `crontab -e` with a scheduler entry | `quantum-ai-scheduler` **Cron Job** (`schedule: "* * * * *"` in `render.yaml`) |
| `systemctl` for worker process management | `quantum-ai-worker` **Background Worker** — Render restarts it automatically if it exits |
| Local `mysql` / `apt install mysql-server` | `quantum-ai-mysql` **Private Service** (official `mysql:8.0` image) on a **Persistent Disk** |
| Certbot / manual TLS renewal | Render terminates TLS at its edge automatically; nginx inside the container only ever speaks plain HTTP on `$PORT` |
| `apt install` for PHP/Nginx/Poppler/etc. | Baked into the `Dockerfile`'s single build stage |
| Manual `chmod`/`chown` on `storage/` | Done automatically by `docker/start-web.sh` on every boot |
| SSH deploy (`git pull && composer install`) | `git push` → Render Blueprint auto-deploy (rebuilds the Docker image and redeploys all four services) |

## Storage and persistence

- `quantum-ai-web` mounts a **5 GB persistent disk** at
  `/var/www/html/storage`, so `storage/uploads`, `storage/backups`,
  `storage/logs`, and `storage/cache` survive restarts and redeploys.
- **Render persistent disks are per-service, not shared.** The worker and
  cron job do not currently read/write `storage/uploads` in this
  codebase, so they don't mount a disk. If you later add code that needs
  the worker to read files the web service saved, don't rely on the
  filesystem for that hand-off — use object storage (e.g. an S3-compatible
  bucket) or store file contents/BLOBs in MySQL instead, since two Render
  services can never share one disk.
- `quantum-ai-mysql` mounts a **10 GB persistent disk** at
  `/var/lib/mysql`. This is your database's durable storage — back it up
  regularly (see below); do not rely on disk snapshots alone for
  database recovery.

## Database backups

The app ships with a `BackupManager` that shells out to `mysqldump`. To
back up manually from the `quantum-ai-web` Shell tab:

```bash
mysqldump --host=$DB_HOST --user=$DB_USER --password=$DB_PASS \
  --single-transaction --routines --triggers $DB_NAME | gzip > /tmp/backup.sql.gz
```

Download it via the Shell tab's file transfer, or wire up the
`BackupManager` to your own object storage on a schedule (an additional
Render Cron Job calling `php bin/backup.php`, once you add that script,
is a natural fit).

## Scaling

- **More worker throughput:** increase `quantum-ai-worker`'s instance
  type, or add a second worker service in `render.yaml` pointed at a
  different queue name (`dockerCommand: "php bin/worker.php ai --sleep=1"`)
  once your code actually pushes jobs onto an `ai` queue.
- **More web capacity:** raise `numInstances` on `quantum-ai-web` (Render
  load-balances across instances automatically) or increase its plan.
- **Redis:** the app defaults to `CACHE_DRIVER=file` and
  `QUEUE_DRIVER=database`, which need no extra service. To switch either
  to Redis, add a Render Key Value instance (`New → Key Value` in the
  Dashboard, or a `type: keyvalue` entry in `render.yaml`), set
  `CACHE_DRIVER=redis` / `QUEUE_DRIVER=redis`, and point `REDIS_URL` at
  its internal connection string.

## Free-tier variant (web service only)

If you want to try the app without any paid services, you can run
**only** `quantum-ai-web` on Render's Free tier, pointed at a MySQL
database hosted elsewhere (e.g. a free tier from PlanetScale, Aiven, or
similar — Render itself has no free MySQL option). To do this:

1. Remove the `quantum-ai-mysql`, `quantum-ai-worker`, and
   `quantum-ai-scheduler` blocks from `render.yaml` (or delete them from
   the Dashboard after Blueprint creation).
2. Remove `quantum-ai-web`'s `disk:` block — Free web services cannot
   attach a persistent disk, so `storage/uploads`, `storage/backups`,
   `storage/logs`, and `storage/cache` become ephemeral (wiped on every
   restart/redeploy). `INSTALLED=true` plus automatic migrations on boot
   still make this safe to redeploy repeatedly.
3. Change `quantum-ai-web`'s `plan: starter` to `plan: free`.
4. Replace the `DB_HOST`/`DB_PORT`/`DB_NAME`/`DB_USER`/`DB_PASS`
   `fromService` blocks with your external database's real values (set
   them as plain `value:` entries, or `sync: false` for the password).
5. You'll have no scheduler and no background worker — anything the app
   queues will sit pending until you either add a paid worker back or
   trigger `php bin/worker.php` / `php bin/scheduler.php` manually from
   the Shell tab.

## Troubleshooting

- **Health check never turns green / deploy stuck "in progress":**
  Check `quantum-ai-web`'s Logs for `[Migrate] Migration failed` or
  `Database connection failed`. This almost always means
  `quantum-ai-mysql` hasn't finished provisioning yet — wait for it to
  show **Available**, then manually redeploy `quantum-ai-web`.
- **`/api/v1/health` returns 503:** the payload includes
  `DATABASE_UNAVAILABLE` — the web container can't reach
  `quantum-ai-mysql`. Confirm both services are in the same `region` in
  `render.yaml` (internal networking requires this) and that
  `quantum-ai-mysql` is running.
- **Decryption errors after a redeploy:** `APP_ENCRYPTION_KEY` must never
  change once real data has been encrypted with it. `render.yaml`
  generates it once on `quantum-ai-web` and every other service reads
  the same value via `fromService.envVarKey` — don't add a second
  `generateValue: true` for this key anywhere, and don't rotate it
  manually unless you're prepared to re-encrypt existing data.
- **Worker/cron can't connect to the database:** confirm they show the
  same `DB_HOST` as the web service in their **Environment** tab — all
  three reference `quantum-ai-mysql` via `fromService`, so this should
  self-heal on the next Blueprint sync if it ever drifts.
