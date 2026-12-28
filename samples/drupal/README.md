# Drupal sample — the stack matrix's fourth real row

A deliberately small Drupal project, with one custom module, whose only job is to run the
[Drupal stack profile](../../instructions/stacks/drupal.md)'s documented commands **for real**
in CI, so a profile that goes stale fails loudly instead of silently degrading the kit for the
stack (issue #50, following the pattern of the [PHP](../php/README.md),
[Python](../python/README.md) and [WordPress](../wordpress/README.md) rows; the completeness
lint in `scripts/stack-profiles.test.mjs` is the other half).

What the CI job (`.github/workflows/stacks.yml`, job `drupal`) proves on every run, once on
Drupal 11.5 and once on Drupal 12:

| Gate | Command (from the profile) | Enforced how |
|---|---|---|
| Install | `composer install` | job fails on error — it also puts Drupal in `web/` |
| Lint | `vendor/bin/phpcs` | job fails on findings (Drupal and DrupalPractice standards) |
| Static analysis | `vendor/bin/phpstan analyse` | job fails on findings (level 6, with phpstan-drupal) |
| Unit and kernel tests | `vendor/bin/phpunit` | job fails on failure |
| Coverage ≥ 95% per file | `vendor/bin/phpunit --coverage-clover coverage.xml` under **PCOV** | `scripts/check-clover.mjs coverage.xml 95` |
| E2E | — | **not applicable** and reported as such: the module has no screen, only two JSON routes, which the kernel tests call through Drupal's HTTP kernel; the adaptive-gates doctrine forbids scaffolding a framework to fake one |

Notes:

- **One sample, two majors.** Both versions satisfy `composer.json`, and Composer takes the
  newest one the PHP version allows: Drupal 11.5 on PHP 8.3, Drupal 12 on PHP 8.5.
- **`drupal/core` is installed from source** (`preferred-install` in `composer.json`). Drupal 12
  leaves its test classes out of the packaged core, so PHPUnit and PHPStan can't run on it. In a
  project that is deployed, that setting would reach production: set it on the machines that
  run the tests instead (`composer config --global preferred-install.drupal/core source`).
- **`composer.lock` is deliberately not committed**, as for the PHP row. Core and
  `drupal/core-dev`, which brings PHPUnit, Coder and PHPStan, are held to the same release
  lines instead. Move all three constraints in one change.
- **The routes are covered by kernel tests, not functional ones.** A functional test would
  request the same routes over HTTP and leave the controller at 0%: the code would run in the
  web server's process, where PHPUnit doesn't measure it.
- **No database service.** Kernel tests get a SQLite database in memory
  (`phpunit.xml.dist`); set `SIMPLETEST_DB` to run them on MySQL, MariaDB or PostgreSQL.
- `phpunit.xml.dist` is a short version of core's, and its `<source>` names the custom modules
  only. With core's own file, the same report lists more than 4,000 files.
- The classes under test mirror the kit's own coverage gate, like the other samples', which
  keeps the rows comparable. Here the bar is a configuration object and the verdict a cacheable
  response, so the tests exercise Drupal, not plain PHP.
- PCOV reports no branch data, so `check-clover.mjs` prints branches as n/a, as for the PHP
  row.

Run it locally (PHP 8.3 or later with PCOV or Xdebug, `gd` and `pdo_sqlite`, and Composer):

```bash
cd samples/drupal
composer install
vendor/bin/phpcs
vendor/bin/phpstan analyse
vendor/bin/phpunit --coverage-clover coverage.xml
node ../../scripts/check-clover.mjs coverage.xml 95
```
