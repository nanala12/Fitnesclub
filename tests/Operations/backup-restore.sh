#!/usr/bin/env bash
# Synthetic mechanics rehearsal only; never connects to the application's databases.
set -euo pipefail
umask 077
activefit_restore_dir=$(mktemp -d /tmp/activefit-restore.XXXXXXXX)
activefit_restore_container="activefit-restore-$(basename "$activefit_restore_dir")"
cleanup() {
    docker rm -f "$activefit_restore_container" >/dev/null 2>&1 || true
    rm -rf -- "$activefit_restore_dir"
}
trap cleanup EXIT
# Reuse an existing image; no network, mounted volumes, real files or external secrets.
docker run --pull=never --rm -d --network none --name "$activefit_restore_container" \
    -e MYSQL_ROOT_PASSWORD=activefit_restore_synthetic \
    -e MYSQL_DATABASE=activefit_restore_source mysql:8.4 > /dev/null
activefit_restore_ready=false
for attempt in {1..90}; do
    if docker exec -e MYSQL_PWD=activefit_restore_synthetic "$activefit_restore_container" \
        mysql -uroot -Nse 'SELECT 1' > /dev/null 2>&1; then
        activefit_restore_ready=true
        break
    fi
    sleep 1
done
[[ "$activefit_restore_ready" == true ]] || { echo 'Disposable MySQL did not become ready.' >&2; exit 1; }
docker exec -i -e MYSQL_PWD=activefit_restore_synthetic "$activefit_restore_container" mysql -uroot activefit_restore_source <<'SQL'
CREATE TABLE restore_probe (id BIGINT PRIMARY KEY, amount_grosz INT NOT NULL, state VARCHAR(32) NOT NULL) ENGINE=InnoDB;
INSERT INTO restore_probe VALUES (1, 16000, 'pending_activation');
CREATE DATABASE activefit_restore_target;
SQL
dump_database() {
    docker exec -e MYSQL_PWD=activefit_restore_synthetic "$activefit_restore_container" \
        mysqldump -uroot --single-transaction --no-tablespaces --set-gtid-purged=OFF \
        --skip-comments --skip-dump-date --order-by-primary "$1"
}
dump_database activefit_restore_source > "$activefit_restore_dir/database.sql"
docker exec -i -e MYSQL_PWD=activefit_restore_synthetic "$activefit_restore_container" \
    mysql -uroot activefit_restore_target < "$activefit_restore_dir/database.sql"
dump_database activefit_restore_target > "$activefit_restore_dir/restored.sql"
cmp "$activefit_restore_dir/database.sql" "$activefit_restore_dir/restored.sql"
mkdir -p "$activefit_restore_dir/source/app/private/cms" "$activefit_restore_dir/source/app/membership-documents" "$activefit_restore_dir/restored"
printf 'Synthetic CMS image bytes\n' > "$activefit_restore_dir/source/app/private/cms/test.png"
printf 'Synthetic private PDF fixture bytes\n' > "$activefit_restore_dir/source/app/membership-documents/test.pdf"
tar -C "$activefit_restore_dir/source" -cf "$activefit_restore_dir/storage.tar" app
tar -C "$activefit_restore_dir/restored" -xf "$activefit_restore_dir/storage.tar"
cmp "$activefit_restore_dir/source/app/private/cms/test.png" "$activefit_restore_dir/restored/app/private/cms/test.png"
cmp "$activefit_restore_dir/source/app/membership-documents/test.pdf" "$activefit_restore_dir/restored/app/membership-documents/test.pdf"
echo 'PASS: isolated MySQL dump/import and private-file restore preserved synthetic data byte for byte.'
