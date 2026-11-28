#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export DB_PASSWORD="$(openssl rand -hex 24)"
export COMPOSE_PROJECT_NAME="qotbimehcheck$$"
trap 'docker compose down -v' EXIT
docker compose up -d --wait
docker compose exec -T wordpress sh -ec 'find wp-content/themes/qotbimeh wp-content/plugins/qotbimeh-core -name "*.php" -exec php -l {} \; | tee /tmp/lint; ! grep -E "Errors parsing|Parse error" /tmp/lint'
docker compose exec -T wordpress php < tests/lifecycle.php
page=$(curl -fsS http://127.0.0.1:3000/)
[[ "$page" == *'dir="rtl"'* && "$page" == *'خدمات بیمه'* ]]
curl -fsS http://127.0.0.1:3000/wp-content/themes/qotbimeh/assets/fonts/Vazirmatn.woff2 >/dev/null
