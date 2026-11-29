# قطبیمه · Qotbimeh
A Persian insurance services platform with an independent WordPress theme and operations plugin.

## Local setup
Requires Docker Engine with Compose v2, Bash, curl and OpenSSL. From the repository root run:

```sh
umask 077
printf 'DB_PASSWORD=%s\n' "$(openssl rand -hex 24)" > .env
docker compose up -d --wait
```

Open http://localhost:3000, select فارسی, and complete the WordPress installer using synthetic local administrator details. Activate قطبیمه in Appearance and Qotbimeh Core in Plugins. The two source directories are mounted read-only. Edit their files on the host. Run `docker compose down` to stop while retaining the installation. Generate .env only on first setup.

For a disposable activation and HTTP smoke test, free port 3000 and run `scripts/check.sh`. It uses a separate Compose project and removes its own volumes on exit.

[Requirements](docs/REQUIREMENTS.md) · [Architecture](docs/ARCHITECTURE.md) · [Roadmap](docs/ROADMAP.md) · [Progress](docs/PROGRESS.md)

## Design library
Run `scripts/preview.sh` and visit http://localhost:3000/preview/. The interactive Persian showcase runs without WordPress. Review the [desktop screenshot](preview/screenshots/home-desktop.webp), [mobile screenshot](preview/screenshots/home-mobile.webp) and [component guidance](docs/DESIGN_SYSTEM.md).

## Corporate WordPress site
For the seeded WordPress site, use the [corporate configuration and development seed instructions](docs/DEPLOYMENT.md#local-wordpress-preview). The static library remains a separate design reference. [Production theme screenshots](docs/screenshots)
