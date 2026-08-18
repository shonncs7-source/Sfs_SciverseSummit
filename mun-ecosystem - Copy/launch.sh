#!/usr/bin/env bash
# ============================================================
#  ScienceMUN Ecosystem - cross-platform launcher
#  Works on: macOS / Linux / WSL (Windows users: launch.bat)
#
#  Usage:
#    bash launch.sh          (or make it executable: chmod +x launch.sh)
#
#  Optional environment variables:
#    PHPEXE          path to a specific php binary
#    SCIMUN_HOST     bind address        (default 127.0.0.1)
#    SCIMUN_PORT     web server port     (default 8090)
#    SCIMUN_TZ       timezone            (default: your PHP/OS default)
#
#  Examples:
#    SCIMUN_PORT=9090 bash launch.sh
#    PHPEXE=/opt/php/bin/php bash launch.sh
# ============================================================
set -e

cd "$(dirname "$0")"

HOST="${SCIMUN_HOST:-127.0.0.1}"
PORT="${SCIMUN_PORT:-8090}"
URL="http://$HOST:$PORT"

# ---- locate PHP -----------------------------------------------------------
if [ -n "${PHPEXE:-}" ]; then
  if ! command -v "$PHPEXE" >/dev/null 2>&1 && [ ! -x "$PHPEXE" ]; then
    echo "[ERROR] PHPEXE does not point to a usable php binary: $PHPEXE" >&2
    exit 1
  fi
  PHP_BIN="$PHPEXE"
else
  PHP_BIN="$(command -v php || true)"
  if [ -z "$PHP_BIN" ]; then
    for cand in /usr/bin/php /usr/local/bin/php /opt/homebrew/bin/php /usr/bin/php8.4 /usr/bin/php8.3 /usr/bin/php8.2 /usr/bin/php8.1; do
      if [ -x "$cand" ]; then PHP_BIN="$cand"; break; fi
    done
  fi
  if [ -z "$PHP_BIN" ]; then
    echo "[ERROR] PHP not found. Install PHP 8.x (sqlite3 + curl + mbstring) or set PHPEXE to its location." >&2
    echo "        macOS : brew install php" >&2
    echo "        Ubuntu: sudo apt install php-cli php-sqlite3 php-curl php-mbstring" >&2
    echo "        Fedora: sudo dnf install php-cli php-sqlite php-curl php-mbstring" >&2
    exit 1
  fi
fi

# ---- banner ---------------------------------------------------------------
echo "============================================================"
echo "  ScienceMUN Ecosystem  -  local server"
echo "============================================================"
echo "  PHP : $PHP_BIN"
echo "  DB  : data/scimun.db  (SQLite - no MySQL needed)"
echo "  URL : $URL"
echo "  Stop: press Ctrl+C"
echo "------------------------------------------------------------"

# ---- seed database --------------------------------------------------------
mkdir -p data
echo "  Seeding database (idempotent - safe to re-run)..."
"$PHP_BIN" install.php

# ---- check port -----------------------------------------------------------
if PORT="$PORT" "$PHP_BIN" -r 'exit(@fsockopen("127.0.0.1", (int)getenv("PORT"), $e, $s, 1) ? 1 : 0);'; then
  echo "  Port $PORT is free."
else
  echo "[ERROR] Port $PORT is already in use." >&2
  echo "        Pick another one, e.g.:  SCIMUN_PORT=8091 bash launch.sh" >&2
  exit 1
fi

# ---- open browser ---------------------------------------------------------
case "$(uname -s)" in
  Darwin*) OPEN=open ;;
  *)       OPEN=xdg-open ;;
esac
( sleep 1; "$OPEN" "$URL" >/dev/null 2>&1 || true ) &

# ---- run server -----------------------------------------------------------
echo "  Starting server at $URL"
"$PHP_BIN" -S "$HOST:$PORT" -t "$PWD"
echo "  Server stopped."
