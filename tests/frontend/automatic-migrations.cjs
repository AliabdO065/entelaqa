const { test } = require('node:test');
const assert = require('node:assert/strict');
const { spawnSync } = require('node:child_process');
const php = process.env.PHP_BINARY || '.tools/php/php.exe';
const bash = process.env.BASH_BINARY || 'C:/Program Files/Git/bin/bash.exe';
const fixture = `#!/usr/bin/env bash
set -euo pipefail
case "\${SSH_ORIGINAL_COMMAND:-}" in
  deploy-entelaqa) ;;
  *) exit 44 ;;
esac
migrations_started=0
artisan() { printf '%s\\n' "$*"; }
migration_needed=0
if ! diff -qr "$app/database/migrations" "$new/database/migrations"; then
  if [ ! -f "$HOME/deploy/entelaqa-migrate-once" ]; then
    echo "Database migrations changed. Explicit approval is required."
    exit 1
  fi
  rm "$HOME/deploy/entelaqa-migrate-once"
  migration_needed=1
fi
artisan down --retry=30
if (( migration_needed == 1 )); then
  migrations_started=1
  artisan migrate --force
fi
artisan config:cache
artisan route:cache
artisan view:cache
artisan up
`;
function transform(source) {
  return spawnSync(php, ['-r', "require 'scripts/enable-auto-migrations.php'; try { echo automaticMigrationScript(stream_get_contents(STDIN)); } catch (Throwable $e) { fwrite(STDERR, $e->getMessage()); exit(1); }"], { input: source, encoding: 'utf8' });
}
const patched = transform(fixture);
function run(source, command = 'deploy-entelaqa') {
  return spawnSync(bash, ['-s'], { input: source, encoding: 'utf8', env: { ...process.env, SSH_ORIGINAL_COMMAND: command } });
}
test('known script patches idempotently with migration and caches preserved', () => {
  assert.equal(patched.status, 0, patched.stderr);
  assert(!patched.stdout.includes('entelaqa-migrate-once'));
  assert.equal(transform(patched.stdout).stdout, patched.stdout);
  assert(patched.stdout.endsWith('artisan up\n'));
});
test('unknown, ambiguous and destructive layouts fail closed', () => {
  for (const source of [fixture.replace('    exit 1', '    unexpected'), fixture + 'migration_needed=0\n', fixture.replace('artisan migrate --force', 'artisan migrate:fresh')]) assert.notEqual(transform(source).status, 0);
});
for (const changed of [false, true]) {
  test(`migration runs exactly once when file diff is ${changed}`, () => {
    const source = patched.stdout.replace('if ! diff -qr "$app/database/migrations" "$new/database/migrations"; then', `if ${changed ? 'true' : 'false'}; then`);
    const result = run(source);
    assert.equal(result.status, 0, result.stderr);
    assert.equal(result.stdout.split('\n').filter(line => line === 'migrate --force').length, 1);
    assert(result.stdout.endsWith('view:cache\nup\n'));
    assert.equal(run(source, 'arbitrary-command').status, 44);
  });
}
test('migration failure stops before caches and site activation', () => {
  const source = patched.stdout.replace('if ! diff -qr "$app/database/migrations" "$new/database/migrations"; then', 'if false; then').replace('artisan() { printf', 'artisan() { if [[ "$1" == migrate ]]; then return 23; fi; printf');
  const result = run(source);
  assert.equal(result.status, 23);
  assert(!result.stdout.includes('config:cache'));
  assert(!result.stdout.includes('\nup\n'));
});
