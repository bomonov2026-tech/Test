#!/usr/bin/env bash
# SOMSA HISOB — to'liq HTTP test. Test bazasi (…_test) va lokal server kerak.
#   SOMSA_CONFIG=/path/config.test.php BOT_TOKEN=... tests/run_http_smoke.sh
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PORT="${PORT:-8099}"
: "${SOMSA_CONFIG:?SOMSA_CONFIG kerak (test konfiguratsiyasi)}"
: "${BOT_TOKEN:?BOT_TOKEN kerak (test bot tokeni)}"

OUT="$(php "$ROOT/tests/reset_db.php")"
echo "$OUT"
CODE="$(echo "$OUT" | awk '/KIRISH KODI/ {print $3}')"

php -S "127.0.0.1:${PORT}" -t "$ROOT/public_html" "$ROOT/tests/dev-router.php" >/tmp/somsa-dev-server.log 2>&1 &
SERVER_PID=$!
trap 'kill $SERVER_PID 2>/dev/null || true' EXIT
sleep 1
php "$ROOT/tests/http_smoke.php" "http://127.0.0.1:${PORT}" "$BOT_TOKEN" "$CODE"
