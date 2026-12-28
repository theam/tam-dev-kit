/*
 * The feedback watcher must read the same repo as fix-pr's steps 0 and 2 (#243).
 * Those use `gh pr view` and `gh api "repos/{owner}/{repo}/…"`, which follow GH_REPO;
 * `gh repo view` ignores it and reads the checkout's remote. Runs the real script with
 * a fake `gh` that resolves the repo the way the real one does: no network, no waits.
 * The watcher's other start-up lookup, the account's own login, is covered here too (#259).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { chmodSync, existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { delimiter, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const SCRIPT = fileURLToPath(new URL('./watch-pr-feedback.sh', import.meta.url));
const BASH = process.platform === 'win32'
  ? process.env.CLAUDE_CODE_GIT_BASH_PATH || 'C:\\Program Files\\Git\\bin\\bash.exe'
  : 'bash';
const skip = process.platform === 'win32' && !existsSync(BASH) ? 'Git Bash is not installed' : false;

/* The checkout's remote is the fork `me/widgets`. Every PR endpoint read is logged to GH_LOG. */
const FAKE_GH = `#!/usr/bin/env bash
case "$1 $2" in
  "auth status") exit 0 ;;
  "repo view") echo "me widgets"; exit 0 ;;
  "api repos/{owner}/{repo}")
    [ -n "\${FAKE_FAIL:-}" ] && { echo '{"message":"Not Found","status":"404"}'; exit 1; }
    repo="\${GH_REPO:-me/widgets}"; echo "\${repo%/*} \${repo#*/}"; exit 0 ;;
  "api user")
    case "\${FAKE_LOGIN:-}" in
      forbidden) echo '{"message":"Resource not accessible by integration","status":"403"}'; exit 1 ;;
      offline) exit 1 ;;
    esac
    echo me; exit 0 ;;
esac
echo "$2" >>"$GH_LOG"
`;

function watch(env = {}) {
  const dir = mkdtempSync(join(tmpdir(), 'watch-repo-'));
  try {
    writeFileSync(join(dir, 'gh'), FAKE_GH);
    chmodSync(join(dir, 'gh'), 0o755);
    writeFileSync(join(dir, 'baseline'), '');
    writeFileSync(join(dir, 'log'), '');
    const { GH_REPO, ...inherited } = process.env;
    const pathKey = Object.keys(inherited).find((k) => k.toUpperCase() === 'PATH') ?? 'PATH';
    const r = spawnSync(BASH, [SCRIPT, '7'], {
      encoding: 'utf8',
      timeout: 30_000,
      env: {
        ...inherited,
        [pathKey]: `${dir}${delimiter}${inherited[pathKey]}`,
        GH_LOG: join(dir, 'log'),
        BASELINE: join(dir, 'baseline'),
        SINCE: '2026-01-01T00:00:00Z',
        EXCLUDE_AUTHORS: '',
        WATCH_SCHEDULE: '0',
        SETTLE_SECONDS: '0',
        ...env,
      },
    });
    assert.equal(r.error, undefined, `could not run the watcher: ${r.error}`);
    const paths = readFileSync(join(dir, 'log'), 'utf8').split('\n').filter(Boolean);
    return { ...r, repos: [...new Set(paths.map((p) => p.split('/').slice(1, 3).join('/')))] };
  } finally {
    rmSync(dir, { recursive: true, force: true });
  }
}

test('GH_REPO decides which repo the watcher reads', { skip }, () => {
  const r = watch({ GH_REPO: 'acme/widgets' });
  assert.equal(r.status, 0, r.stderr);
  assert.deepEqual(r.repos, ['acme/widgets']);
});

test("without GH_REPO the watcher reads the checkout's repo", { skip }, () => {
  const r = watch();
  assert.equal(r.status, 0, r.stderr);
  assert.deepEqual(r.repos, ['me/widgets']);
});

test('a failed repo lookup stops the watcher instead of naming a repo after the error body', { skip }, () => {
  const r = watch({ FAKE_FAIL: '1' });
  assert.equal(r.status, 1, r.stderr);
  assert.match(r.stderr, /could not resolve owner\/repo/);
  assert.deepEqual(r.repos, []);
});

/* `undefined` leaves EXCLUDE_AUTHORS unset, as fix-pr does, so the watcher looks the login up. */
for (const failure of ['forbidden', 'offline']) {
  test(`a login that can't be read (${failure}) stops the watcher before any checkpoint`, { skip }, () => {
    const r = watch({ EXCLUDE_AUTHORS: undefined, FAKE_LOGIN: failure });
    assert.equal(r.status, 1, r.stderr);
    assert.match(r.stderr, /could not read the account's login — set EXCLUDE_AUTHORS/);
    assert.deepEqual(r.repos, []);
  });

  test(`the login isn't looked up when the caller sets EXCLUDE_AUTHORS (${failure})`, { skip }, () => {
    for (const EXCLUDE_AUTHORS of ['me', '']) {
      const r = watch({ EXCLUDE_AUTHORS, FAKE_LOGIN: failure });
      assert.equal(r.status, 0, r.stderr);
      assert.deepEqual(r.repos, ['me/widgets']);
    }
  });
}

test('a login that can be read lets the watcher run', { skip }, () => {
  const r = watch({ EXCLUDE_AUTHORS: undefined });
  assert.equal(r.status, 0, r.stderr);
  assert.deepEqual(r.repos, ['me/widgets']);
});
