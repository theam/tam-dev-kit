# Drupal — stack profile

> **Install/lint/static analysis/tests/coverage verified in CI.** The Stacks workflow runs this profile's install, lint, static analysis, test, and coverage commands (PCOV driver) against the real module in `samples/drupal/`, on Drupal 11.5 and 12.0, on every change to either — a stale command fails loudly. Functional tests, DDEV, `drush` and E2E remain iteration zero: if you run them daily, corrections are very welcome via PR (see [README](./README.md)).

Baseline for Drupal 11 and 12: sites, modules, themes and profiles. The repo's `CLAUDE.md` and its `composer.json` scripts win over this. Builds on [`php`](./php.md), and on [`node`](./node.md) when a theme has a JS build.

## Detect
At the project root: `drupal/core-recommended` or `drupal/core` in `composer.json` (a site), or a `*.info.yml` with `type: module`, `theme` or `profile` (a repo that holds one extension). Don't search deeper: `core/` and `modules/contrib/` hold other projects' extensions.

## Commands
Run them from the project root. The docroot is usually `web/`, sometimes `docroot/`; the team's code is in its `modules/custom` and `themes/custom`. With a `.ddev/` folder, prefix each command with `ddev exec`. A repo that holds one extension needs a site around it: `ddev/ddev-drupal-contrib` builds one (`ddev poser`, `ddev symlink-project`, then `ddev phpunit`).
- Install: `composer install`. The tools below come with `drupal/core-dev`, held to the same version as core. **Drupal 12 leaves its test classes out of the packaged core**: no `KernelTestBase`, no `core/tests/bootstrap.php`. Where tests or PHPStan run, install it from source: `composer reinstall drupal/core --prefer-source`, or `composer config --global preferred-install.drupal/core source` before the install.
- Lint: `vendor/bin/phpcs` (the `Drupal` and `DrupalPractice` standards of `drupal/coder`, ruleset in `phpcs.xml.dist`).
- Static analysis: `vendor/bin/phpstan analyse` (`phpstan/extension-installer` loads `mglaman/phpstan-drupal`).
- Tests: `vendor/bin/phpunit` with a `phpunit.xml.dist` at the project root, else `vendor/bin/phpunit -c web/core web/modules/custom`. `SIMPLETEST_DB` names the database:
  - **Unit and kernel tests**: `sqlite://localhost/:memory:` is enough. Run classes with `#[ShareEnvironment]` (Drupal 12) on a file or a server instead: in memory each method starts clean, which hides a test that depends on another.
  - **Functional tests** also need a web server, its URL in `SIMPLETEST_BASE_URL`, and a database that server can open: never `:memory:`.
- Tests with coverage: `vendor/bin/phpunit --coverage-clover coverage.xml`.

## Coverage
- Report: `coverage.xml` (**Clover**); a driver is required, as in `php`.
- **Scope it with `<source>` in the project's own `phpunit.xml.dist`.** Core's covers core and contrib too: thousands of files, a handful of them the team's. Start from the `core/phpunit.xml.dist` of the installed version, whose extensions change between releases.
- **Only unit and kernel tests count.** A functional test calls the site over HTTP, so the code it reaches runs in the web server's process and reports 0%. Cover a controller, a form or an access rule with a kernel test that sends a `Request` through the `http_kernel` service (see the sample).
- **`.module`, `.install` and `.theme` files are missing from the report**, tested or not: PHPUnit only takes `.php` files unless `<source>` names the suffix (`<directory suffix=".module">`). A touched file with no entry is unmeasured, not passing.

## E2E
- Core's own runners: `FunctionalJavascript` tests (PHPUnit on `WebDriverTestBase`, chromedriver on port 4444) and Nightwatch (`yarn test:nightwatch` in `core/`). Many projects run Playwright or Cypress in its own tree, against an installed site: prefer what the repo has.

## Conventions & gotchas
- Tests live in `tests/src/{Unit,Kernel,Functional,FunctionalJavascript}` of the module, namespace `Drupal\Tests\<module>\…`. Take the lowest type that proves the behavior.
- **A kernel test installs nothing by itself.** `$modules` makes code and services available; the test calls `installEntitySchema()`, `installConfig()` or `installSchema()` for the rest.
- **Kernel and functional test classes carry `#[RunTestsInSeparateProcesses]`**: deprecated without it from Drupal 11.3, an exception in 12. PHPUnit is 11 from Drupal 11.3 and 12 on Drupal 12: attributes (`#[DataProvider]`), not annotations.
- New hooks are `#[Hook]` methods in `src/Hook/` (11.1+). Drupal 12 reports code in a `.module` file as deprecated.
- **`config/install` only reaches new installs.** An existing site gets the change from an update hook (`hook_update_N()`, `hook_post_update_NAME()`), and a setting changed in the UI counts once exported (`drush config:export`) and committed. Every config object has a schema in `config/schema`; kernel tests fail without it.
- **Cacheability is part of correctness.** What a render array or response depends on goes in its cache contexts and tags (`CacheableJsonResponse`, not `JsonResponse`, on a cacheable route). Forget one and a visitor gets a stale answer, or someone else's; kernel tests don't cache pages, so assert the metadata.
- **`drupal/core-recommended` pins core's dependencies.** When a pinned version gets a security advisory, Composer refuses it, and a fresh install or an update stops until Drupal releases a new core. Requiring `drupal/core` instead takes the fixed version now. Never turn the block off or ignore the advisory to get a green run.
- Never edit `core/`, `modules/contrib/` or `vendor/`: Composer overwrites them. Patches are listed in `composer.json`.
- Security pass: every route has a real requirement (`_permission`, `_entity_access`, `_custom_access`; `_access: 'TRUE'` is a deliberate choice); a route that changes state is a Form API form, or takes `POST` with `_csrf_request_header_token`; a link that acts has `_csrf_token`; entity queries call `accessCheck()`; SQL uses placeholders; no `Markup::create()` or Twig `|raw` on user input.

## Docs
Tests: <https://www.drupal.org/docs/testing/phpunit-in-drupal> · Test classes in Drupal 12: <https://www.drupal.org/node/3618953> · `#[RunTestsInSeparateProcesses]`: <https://www.drupal.org/node/3548485> · `.module` files: <https://www.drupal.org/node/3619765> · Coder: <https://github.com/pfrenssen/coder> · phpstan-drupal: <https://github.com/mglaman/phpstan-drupal> · One-extension repos: <https://github.com/ddev/ddev-drupal-contrib>
