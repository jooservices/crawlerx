# CrawlerX

Follow workspace [`AGENTS.md`](../AGENTS.md). Canonical policy is at the JOOservices workspace root.

## Engineering standard and project profile

Every change follows the workspace engineering standard, [`standards/engineering-principles.md`](../standards/engineering-principles.md): SOLID, KISS, YAGNI and DRY, the hard gates and the testing policy. The delivery tools read the project profile `.ai/project.json`; `scripts/dev/check list` prints its stages (validate, lint, deptrac, secrets, repository checks, unit, feature, coverage-unit, coverage-feature, coverage-check, sonar), `scripts/dev/check quick` runs the quick round on the changed files and `scripts/dev/check final` runs everything.

Project commands (all through Composer, PHP 8.5.13): `composer validate --strict`, `composer lint`, `composer lint:deptrac`, `composer check:manifests`, `composer check:changelog`, `composer check:fixtures-meta`, `composer check:readme-sites`, `composer test:unit`, `composer test:feature`, `composer test:coverage` then `composer coverage:check`.

PHP `^8.5` crawl/parse library for JAV catalog sites. The tooling image and coverage use PHP 8.5.13; CI also checks PHP 8.6.0 compatibility without coverage. PECL PCOV fails to load on PHP 8.6.0 with `undefined symbol: INI_BOOL`, so coverage remains measured on PHP 8.5.13 until a PCOV release supports PHP 8.6. Supports `jooservices/client` v4.6.0+ and `jooservices/dto` v3.2.0 or v4.0.0, verified by the DTO compatibility CI matrix. DTO v4 needs `ext-mbstring`.

## Configuration and runtime

Everything is configured through `.env` (see `.env.example`): `PLAYWRIGHT_URL`, `FLARESOLVERR_URL`, `CRAWLERX_PHP`, `CRAWLERX_*`. Nothing is hard-wired to Docker. In Workspaces the defaults are the shared PHP runtime (`CRAWLERX_PHP=../../../scripts/docker/runtime php@8.5`) and the Dev VM services (`scripts/docker/playwright-fetch-vm up`, `scripts/docker/flaresolverr-vm up`); do not start this project's own Docker services unless `.env` points at them.

## Docker workflow (optional)

```bash
make build
make install
make lint
make test
make ci
```

Without `CRAWLERX_PHP`, PHP commands run inside this project's Docker (`php:8.5.13-cli-bookworm`). For the PHP 8.6 compatibility image (no PCOV) clear `CRAWLERX_PHP` and set the version for one command only: `CRAWLERX_PHP= PHP_VERSION=8.6.0 make test`; `make ci` needs the default 8.5.13 image.

## Public API

```php
use JOOservices\CrawlerX\CrawlerX;

$item = CrawlerX::url('https://onejav.com/torrent/ymds282')->crawl();
```

## Testing

Tests use `ClientBuilder::fake()` with HTML fixtures under `tests/Fixtures/`. No live HTTP in CI.
