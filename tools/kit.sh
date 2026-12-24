#!/bin/sh
# Refait le kit commercial. NADI_DSN / NADI_USER / NADI_PASS : base de TEST (la démo y est recréée). Python : python-pptx.
set -e
cd "$(dirname "$0")/.."
export NADI_BASE_URL=http://127.0.0.1:8089 NADI_HTTP_TEST=1 NADI_DONNEES="$(mktemp -d)"
php app/installer.php --demo
php -S 127.0.0.1:8089 -t public >"$NADI_DONNEES/serveur.log" 2>&1 &
serveur=$!
trap 'kill $serveur' EXIT
sleep 1
node tools/kit.js
python3 tools/presentation.py
