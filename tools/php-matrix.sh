#!/usr/bin/env bash

#  _____                _  __   __
# /__  /  ___   ____   (_)/ /_ / /_
#   / /  / _ \ / __ \ / // __// __ \
#  / /__/  __// / / // // /_ / / / /
# /____/\___//_/ /_//_/ \__//_/ /_/
#
#
# This program is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version.
#
# @author Xiaoao
# @link https://github.com/Xiaoao5297/Zenith
#
#

# Run PHP syntax lint and the offline test suite for a PHP version matrix.
# Usage: bash tools/php-matrix.sh [php-binary ...]
set -uo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."

if [ "$#" -gt 0 ]; then
	versions=("$@")
else
	versions=(php73 php80 php81 php82 php83)
fi

overall=0
for php_bin in "${versions[@]}"; do
	printf '\n== %s ==\n' "$php_bin"
	if ! command -v -- "$php_bin" >/dev/null; then
		printf 'SKIP: PHP CLI not found\n' >&2
		overall=1
		continue
	fi

	version=$("$php_bin" -r 'echo PHP_VERSION;' 2>/dev/null || true)
	printf 'PHP %s\n' "$version"

	if bash tools/lint-core.sh "$php_bin"; then
		printf 'lint: PASS\n'
	else
		printf 'lint: FAIL\n'
		overall=1
	fi

	tmp_out=$(mktemp "${TMPDIR:-/tmp}/zenith-php-matrix.XXXXXX")
	if "$php_bin" -d error_reporting=-1 -d display_errors=1 -d display_startup_errors=1 tests/run-tests.php >"$tmp_out" 2>&1; then
		printf 'tests: PASS (%s)\n' "$(tail -n 1 "$tmp_out")"
	else
		printf 'tests: FAIL\n' >&2
		tail -n 20 "$tmp_out" >&2
		overall=1
	fi

	if grep -Eq '^(PHP )?(Deprecated|Warning|Notice|Fatal error|Parse error):' "$tmp_out"; then
		printf 'WARN: PHP diagnostics found in test output:\n' >&2
		grep -En '^(PHP )?(Deprecated|Warning|Notice|Fatal error|Parse error):' "$tmp_out" | head -20 >&2
		overall=1
	fi
	rm -f "$tmp_out"
done

if [ "$overall" -eq 0 ]; then
	printf '\nAll selected PHP versions passed.\n'
else
	printf '\nOne or more PHP versions failed.\n' >&2
fi
exit "$overall"
