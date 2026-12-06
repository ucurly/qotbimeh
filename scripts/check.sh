#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export DB_PASSWORD="$(openssl rand -hex 24)"
export COMPOSE_PROJECT_NAME="qotbimehcheck$$"
trap 'docker compose down -v' EXIT
docker compose up -d --wait
docker compose exec -T wordpress install -d -o www-data -g www-data -m 700 /var/lib/qotbimeh/documents
curl --retry 20 --retry-all-errors --retry-delay 1 -fsS http://127.0.0.1:3000/wp-admin/install.php >/dev/null
docker compose exec -T wordpress sh -ec 'find wp-content/themes/qotbimeh wp-content/plugins/qotbimeh-core -name "*.php" -print0 | xargs -0 -n 1 php -l'
docker compose exec -T wordpress php < tests/lifecycle.php
for stage in deactivate activate; do
    docker compose exec -T -e QB_DISPOSABLE_TEST=1 -e QB_INSTALL_STEP="$stage" wordpress php < tests/install-order.php
done
page=$(curl -fsS http://127.0.0.1:3000/)
[[ "$page" == *'dir="rtl"'* && "$page" == *'خدمات بیمه'* ]]
curl -fsS http://127.0.0.1:3000/wp-content/themes/qotbimeh/assets/fonts/Vazirmatn.woff2 >/dev/null
docker compose exec -T -e QOTBIMEH_SEED=1 wordpress php < scripts/seed.php
docker compose exec -T -e QB_DISPOSABLE_TEST=1 wordpress php < tests/corporate.php
docker compose exec -T -e QB_DISPOSABLE_TEST=1 wordpress php < tests/provisioning.php
page=$(curl -fsS http://127.0.0.1:3000/)
[[ "$page" == *'class="cover-copy"'* && "$page" == *'بیمه خودرو'* ]]
docker compose exec -T -e QB_DISPOSABLE_TEST=1 wordpress php < tests/identity.php
docker compose exec -T -e QB_DISPOSABLE_TEST=1 wordpress php < tests/case_storage.php
docker compose exec -T -e QB_DISPOSABLE_TEST=1 wordpress php < tests/workspace.php
docker compose exec -T -e QB_DISPOSABLE_TEST=1 wordpress php < tests/forms.php
docker compose exec -T -e QB_DISPOSABLE_TEST=1 wordpress php < tests/sms.php
docker compose exec -T -e QB_DISPOSABLE_TEST=1 wordpress php < tests/finance.php
docker compose exec -T -e QB_DISPOSABLE_TEST=1 wordpress php < tests/setup-upgrade.php
python3 tests/tariff_fixture.py | docker compose exec -T wordpress sh -c "cat > /tmp/qb-tariff.xlsx"
docker compose exec -T -e QB_DISPOSABLE_TEST=1 wordpress php < tests/pricing.php
python3 tests/tariff_fixture.py --large | docker compose exec -T wordpress sh -c "cat > /tmp/qb-tariff-large.xlsx"
docker compose exec -T -e QB_DISPOSABLE_TEST=1 wordpress php < tests/pricing_v2.php
docker compose exec -T -e QB_DISPOSABLE_TEST=1 wordpress php < tests/products.php
docker compose exec -T -e QB_DISPOSABLE_TEST=1 wordpress php < tests/product-providers.php
if [[ -n "${QB_SCREENSHOT_DIR:-}" ]]; then
    python3 tests/account_browser.py
fi
docker compose exec -T -e QB_DISPOSABLE_TEST=1 wordpress php < tests/native-recovery.php
