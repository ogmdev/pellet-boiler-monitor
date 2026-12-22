# Pellet Boiler Monitor

Read-only monitoring and analysis for ÖkoFEN Pellematic pellet boilers driven by a Touch controller with firmware V02.00m.

Pellet Boiler Monitor downloads the boiler's minute-by-minute log files every hour and turns them into answers: why the burner starts so often, what a settings change actually changed, whether the hot water schedule adds burner starts, how much pellet is left in the silo.

> **Not affiliated with ÖkoFEN.** ÖkoFEN, Pellematic and Touch are trademarks of their owner. This is an independent project, provided as is.

The application lives in `suivi/` (French for *monitoring*). Its user interface and its detailed documentation ([suivi/README.md](suivi/README.md)) are in French.

## What it does

- **Burner cycles and starts**: ignition, combustion and burnout per cycle, starts per day and per pump hour, auger time per phase and per degree-day.
- **Settings journal**: every setting read on the boiler is recorded when it changes, and a before/after page compares the days around each change.
- **Heating circuits**: flow setpoint against the heating curve, time spent stuck at the minimum or maximum flow temperature.
- **Domestic hot water**: tank charges, whether they trigger burner starts, weekly legionella rise to 65 °C.
- **Pellets**: deliveries, consumption between known silo levels, estimated stock and order date.
- **Live view and Home Assistant**: current readings in the browser, and an optional MQTT publication with Home Assistant discovery.

## Compatibility

Pellet Boiler Monitor is built and tested against one installation, and published as is:

- ÖkoFEN Pellematic with a **Touch controller on firmware V02.00m**, reached over **Ethernet** on the local network;
- **two heating circuits**, one hot water tank, **no solar** and **no buffer tank**.

Another installation (more circuits, solar, buffer tank, other log columns) will need code changes. **Firmware 4.x is not supported**: it no longer serves the web interface Pellet Boiler Monitor reads from.

## Read-only

Pellet Boiler Monitor never writes to the boiler. It logs in, reads variables and downloads log files, the same requests the manufacturer's web interface makes to display its pages. It sends no setting, no time change and no command, and the MQTT integration subscribes to nothing: Home Assistant cannot reach the boiler through it.

## Installation with Docker

Build the production image from the `suivi/` directory:

```bash
docker build --pull --target prod -t suivi -f suivi/docker/php/Dockerfile suivi
```

Write the configuration to an env file, `suivi.env`, kept out of version control:

```dotenv
APP_SECRET=<32 random characters>
TOUCH_URL=http://192.0.2.10:88
TOUCH_USERNAME=<boiler web interface account>
TOUCH_PASSWORD=<its password>
TOUCH_TIMEZONE=Europe/Paris
PELLET_GRAMS_PER_AUGER_SECOND=1.0
TRUSTED_PROXIES=private_ranges
LOCK_DSN=flock:///app/data/locks
MQTT_DSN=
```

`PELLET_GRAMS_PER_AUGER_SECOND` converts auger seconds into grams for the silo stock. 1.0 is an arbitrary starting value: calibrate it on your own auger; it must be positive and written with a decimal point. `MQTT_DSN` stays empty unless you publish to Home Assistant.

Run the web application and the worker from the same image, sharing one volume:

```bash
docker volume create suivi-data
docker network create suivi
docker run -d --name suivi --restart unless-stopped --network suivi \
  --env-file suivi.env -v suivi-data:/app/data suivi
docker run -d --name suivi-worker --restart unless-stopped --network suivi \
  --env-file suivi.env -v suivi-data:/app/data suivi \
  sh -c 'php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration && exec php bin/console messenger:consume scheduler_default async --time-limit=86400'
```

The worker applies the database migrations, collects the logs every hour and, with `MQTT_DSN`, publishes to MQTT every minute. It must consume both transports: `scheduler_default` triggers the tasks, and `async` runs the hourly collect, which is retried when the boiler does not answer. The application answers on port 80 of the `suivi` container, at `/`. No port is published: attach your reverse proxy to the `suivi` network and forward the requests to `http://suivi:80`.

**Place it behind a reverse proxy** that terminates HTTPS. Do not expose the container, nor the boiler, directly to the internet.

The application does not know the path it is served under. To serve it under a path such as `/heating/`, the proxy removes that prefix from the request, sends it in the `X-Forwarded-Prefix` header and limits the cookies to that path (with nginx: `proxy_cookie_path / /heating/;`). The application then writes its links, redirects and assets with the prefix. The address of the proxy must be in `TRUSTED_PROXIES`, or the header is ignored.

The proxy must always set `X-Forwarded-Prefix` itself. When it serves the application at `/`, it sends the header empty (with nginx: `proxy_set_header X-Forwarded-Prefix "";`). A proxy that forwards the header as the visitor sent it lets the visitor choose the prefix written in every link of the page.

Every page requires a login at `/login`. Accounts live in the database and are managed from the console, in an interactive terminal; the admin role is required to record deliveries, silo checks and settings. The first command applies the migrations the worker may still be running, so the accounts table exists:

```bash
docker exec suivi-worker php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
docker exec -it suivi-worker php bin/console app:user:save admin --admin
docker exec -it suivi-worker php bin/console app:user:save reader
```

## Development

The development stack runs from `suivi/` with Docker Compose: a FrankenPHP container that mounts the sources, and an
optional MQTT broker.

```bash
cd suivi
docker compose up -d
docker compose exec php composer install
docker compose exec php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec -it php bin/console app:user:save admin --admin
```

The application answers on http://127.0.0.1:8000/. Compose reads `SUIVI_PORT` from the shell, not from
`.env.local`: `SUIVI_PORT=8080 docker compose up -d` publishes another port. Without a boiler on the network, import
log files already downloaded with `bin/console app:logfiles:import <file or directory>`.

To try the MQTT publication, start the broker with `docker compose --profile mqtt up -d` and set
`MQTT_DSN=mqtt://mqtt:1883` in `suivi/.env.local`.

Run the checks the CI runs, inside the container:

```bash
docker compose exec php bin/console cache:warmup --env=dev
docker compose exec php vendor/bin/phpstan analyse --no-progress --memory-limit=1G
docker compose exec php vendor/bin/phpstan analyse --no-progress --memory-limit=1G --configuration=phpstan.tests.dist.neon
docker compose exec php vendor/bin/php-cs-fixer fix --dry-run --diff
docker compose exec php bin/phpunit
```

The maintainer's setup, with [Castor](https://castor.jolicode.com) and a shared Traefik ingress, is described in
[suivi/README.md](suivi/README.md#démarrage) (in French).

## Compared with okovision

[okovision](https://github.com/stawen/okovision), and its maintained fork [okovision_2023](https://github.com/Domotrique/okovision_2023), cover the same boilers and read the same log files: history, seasons, summaries and, in okovision_2023, controls that change the boiler's settings. Choose okovision for a long-standing history viewer or to drive the boiler.

Pellet Boiler Monitor takes another angle: it never writes to the boiler, and it focuses on analysis (why the burner starts, what a setting changed, hot water and legionella, pellet stock) and on Home Assistant through MQTT. It is a Symfony application with a test suite and static analysis.

## License

Copyright 2026 Olivier Grandmougin. Licensed under [Apache-2.0](LICENSE). Security issues: see [SECURITY.md](SECURITY.md).
