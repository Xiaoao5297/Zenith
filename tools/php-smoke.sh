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

# Start the server headless in a temporary data directory with a void world,
# wait for startup, send SIGTERM, and verify a clean shutdown.
# Usage: bash tools/php-smoke.sh [php-binary]
set -uo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."
php_bin=${1:-php73}

if ! command -v -- "$php_bin" >/dev/null; then
	printf 'PHP CLI not found: %s\n' "$php_bin" >&2
	exit 2
fi
if ! "$php_bin" -n -r 'exit(PHP_VERSION_ID >= 70300 ? 0 : 1);'; then
	printf 'PHP 7.3 or newer is required: %s\n' "$php_bin" >&2
	exit 2
fi

tmp=$(mktemp -d "${TMPDIR:-/tmp}/zenith-smoke-XXXXXX") || exit 2
cleanup(){
	rm -rf -- "$tmp"
}
trap cleanup EXIT

port=$((20000 + ($$ % 10000)))
printf 'server-ip=127.0.0.1\nserver-port=%d\nlevel-name=world\nlevel-type=void\nenable-query=false\nenable-rcon=false\n' "$port" > "$tmp/server.properties"
mkdir -p "$tmp/plugins"

"$php_bin" -d error_reporting=-1 -d display_errors=1 -d display_startup_errors=1 src/pocketmine/PocketMine.php --data="$tmp" --plugins="$tmp/plugins" --no-wizard > "$tmp/out.log" 2>&1 &
pid=$!

ready=0
for _ in $(seq 1 120); do
	if ! kill -0 "$pid" 2>/dev/null; then
		break
	fi
	if grep -qE '服务器启动成功|Server started|Done' "$tmp/out.log" 2>/dev/null; then
		ready=1
		break
	fi
	if grep -q 'Server has stopped' "$tmp/out.log" 2>/dev/null; then
		break
	fi
	sleep 0.5
done

if [ "$ready" -eq 1 ]; then
	sleep 1
	kill -TERM "$pid" 2>/dev/null || true
fi

for _ in $(seq 1 80); do
	if ! kill -0 "$pid" 2>/dev/null; then
		break
	fi
	sleep 0.25
done
if kill -0 "$pid" 2>/dev/null; then
	kill -KILL "$pid" 2>/dev/null || true
fi

wait "$pid"
rc=$?

diag=0
if grep -Eq '^(PHP )?(Deprecated|Warning|Notice|Fatal error|Parse error):' "$tmp/out.log"; then
	diag=1
fi
stopped=0
if grep -q 'Server has stopped' "$tmp/out.log"; then
	stopped=1
fi

if [ "$ready" -eq 1 ] && [ "$rc" -eq 0 ] && [ "$stopped" -eq 1 ] && [ "$diag" -eq 0 ]; then
	printf 'smoke: PASS (%s, port %d)\n' "$("$php_bin" -r 'echo PHP_VERSION;' 2>/dev/null)" "$port"
	exit 0
fi

printf 'smoke: FAIL (%s, port %d, ready=%d, exit=%d, stopped=%d, diagnostics=%d)\n' \
	"$("$php_bin" -r 'echo PHP_VERSION;' 2>/dev/null)" "$port" "$ready" "$rc" "$stopped" "$diag" >&2
tail -n 40 "$tmp/out.log" >&2
if [ "$diag" -eq 1 ]; then
	grep -En '^(PHP )?(Deprecated|Warning|Notice|Fatal error|Parse error):' "$tmp/out.log" >&2
fi
exit 1
