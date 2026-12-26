#!/usr/bin/env bash

# Check PHP syntax without loading the server or its extensions.
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."
php_bin=${1:-php73}
if ! command -v -- "$php_bin" >/dev/null; then
	printf 'PHP CLI not found: %s\n' "$php_bin" >&2
	exit 2
fi
if ! "$php_bin" -n -r 'exit(PHP_VERSION_ID >= 70300 && PHP_VERSION_ID < 70500 ? 0 : 1);'; then
	printf 'PHP 7.3 or 7.4 is required: %s\n' "$php_bin" >&2
	exit 2
fi

passed=0
failed=0
shopt -s globstar nullglob
for path in src/**/*.php tests/**/*.php; do
	if output=$("$php_bin" -n -l "$path" 2>&1); then
		passed=$((passed + 1))
	else
		printf '%s\n' "$output" >&2
		failed=$((failed + 1))
	fi
done

printf '%d/%d PHP files passed lint\n' "$passed" "$((passed + failed))"
((passed > 0 && failed == 0))
