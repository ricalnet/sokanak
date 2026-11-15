#!/bin/bash
set -euo pipefail

TARGET_DIR="/var/www/sokanak"
SOURCE_DIR="$(pwd)"
BACKUP_ROOT="/var/backups/sokanak"
BACKUP_DIR="${BACKUP_ROOT}/$(date +%Y%m%d-%H%M%S)"
BACKUP_KEEP=5
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-www-data}"

PHP_VERSION=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null || \
    ls /run/php/php*-fpm.sock 2>/dev/null | head -1 | sed -E 's/.*php([0-9]+\.[0-9]+).*/\1/' || echo "8.4")

PHP_FPM_SOCK="${PHP_FPM_SOCK:-/run/php/php${PHP_VERSION}-fpm.sock}"
PHP_INI_PATH="${PHP_INI_PATH:-/etc/php/${PHP_VERSION}/fpm/php.ini}"
PHP_CONF_DIR="/etc/php/${PHP_VERSION}/fpm/conf.d"

SMOKE_BASE="http://127.0.0.1:8088"
SMOKE_RETRIES=5
STEP="init"

log_info()  { echo -e "\033[1;34m[INFO]\033[0m  $*"; }
log_ok()    { echo -e "\033[1;32m[ OK ]\033[0m  $*"; }
log_warn()  { echo -e "\033[1;33m[WARN]\033[0m  $*"; }
log_error() { echo -e "\033[1;31m[FAIL]\033[0m  $*"; }

cleanup() {
    local exit_code=$?
    if [[ $exit_code -ne 0 ]]; then
        log_error "Deploy failed at step: $STEP (exit: $exit_code)"
        if [[ -n "${BACKUP_DIR:-}" ]] && [[ -d "$BACKUP_DIR" ]]; then
            log_info "Rollback command:"
            log_info "  ${SUDO:-} rsync -a --delete '$BACKUP_DIR/www/' '$TARGET_DIR/'"
            log_info "  ${SUDO:-} systemctl reload php${PHP_VERSION}-fpm"
            log_info "  ${SUDO:-} systemctl reload nginx"
        fi
    fi
    exit $exit_code
}
trap cleanup EXIT

if [[ $EUID -ne 0 ]]; then
    if ! sudo -n true 2>/dev/null; then
        log_error "This script requires root or passwordless sudo."
        exit 1
    fi
    SUDO="sudo -n"
else
    SUDO=""
fi

echo "============================================================"
log_info "Starting deployment of sokanak"
log_info "Timestamp    : $(date '+%Y-%m-%d %H:%M:%S')"
log_info "Source dir   : $SOURCE_DIR"
log_info "Target dir   : $TARGET_DIR"
log_info "Running user : $(whoami)"
log_info "PHP Version  : $PHP_VERSION"
echo "============================================================"

STEP="validate-source"
log_info "Validating source files..."
for path in index.php assets config includes; do
    if [[ ! -e "$SOURCE_DIR/$path" ]]; then
        log_error "Required path missing: $path"
        exit 1
    fi
    log_ok "Found: $path"
done

STEP="check-php-fpm"
log_info "Checking PHP-FPM and extensions..."
if [[ ! -S "$PHP_FPM_SOCK" ]]; then
    log_error "PHP-FPM socket not found: $PHP_FPM_SOCK"
    exit 1
fi

REQUIRED_EXTS=("mysqli" "mbstring" "gd" "fileinfo")
MISSING_EXTS=0
FPM_EXT_CMD="php-fpm${PHP_VERSION} -m"
if ! $FPM_EXT_CMD >/dev/null 2>&1; then
    FPM_EXT_CMD="php${PHP_VERSION} -m"
fi

for ext in "${REQUIRED_EXTS[@]}"; do
    if ! $FPM_EXT_CMD 2>/dev/null | grep -iqE "^$ext$"; then
        log_error "PHP extension missing in FPM: $ext"
        MISSING_EXTS=$((MISSING_EXTS+1))
    fi
done

if [[ "$MISSING_EXTS" -gt 0 ]]; then
    log_error "Please install missing PHP extensions first."
    exit 1
fi
log_ok "PHP-FPM socket and required extensions OK"

STEP="validate-nginx-socket"
log_info "Validating Nginx fastcgi_pass against PHP version..."
NGINX_CONF_DUMP=$($SUDO nginx -T 2>/dev/null || true)
NGINX_SOCK=$(echo "$NGINX_CONF_DUMP" | grep -m1 "fastcgi_pass" | awk '{print $2}' | tr -d ';')
if [[ -n "$NGINX_SOCK" ]] && [[ "$NGINX_SOCK" != *"php${PHP_VERSION}"* ]] && [[ "$NGINX_SOCK" != "php_fpm" ]]; then
    log_error "Nginx uses $NGINX_SOCK but PHP is $PHP_VERSION"
    log_error "  Fix: update fastcgi_pass or upstream block in Nginx config to match $PHP_FPM_SOCK"
    exit 1
fi
log_ok "Nginx socket matches PHP $PHP_VERSION"

STEP="fix-php-ini"
log_info "Checking and fixing PHP-FPM ini configuration..."
FPM_NEEDS_RESTART=0
PHP_INI_ISSUES=0

check_and_fix_ini() {
    local key="$1" expected="$2" regex="$3" file="$4"
    local current=$(grep -E "^${key}\s*=" "$file" 2>/dev/null | awk -F'=' '{print $2}' | sed 's/;.*//' | tr -d ' \r' | head -1)
    if [[ -n "$current" && "$current" != "$expected" && "$current" =~ $regex ]]; then
        log_warn "Fixing $key = $current to $expected in $file"
        $SUDO sed -i "s/^${key}\s*=.*/${key} = ${expected}/" "$file"
        FPM_NEEDS_RESTART=1
        PHP_INI_ISSUES=$((PHP_INI_ISSUES+1))
    fi
}

if [[ -f "$PHP_INI_PATH" ]]; then
    check_and_fix_ini "upload_max_filesize" "8M" "^(2M|1M)$" "$PHP_INI_PATH"
    check_and_fix_ini "post_max_size" "10M" "^(8M|2M)$" "$PHP_INI_PATH"
    
    if [[ -d "$PHP_CONF_DIR" ]]; then
        for conf_file in "$PHP_CONF_DIR"/*.ini; do
            [[ -e "$conf_file" ]] || continue
            check_and_fix_ini "upload_max_filesize" "8M" "^(2M|1M)$" "$conf_file"
            check_and_fix_ini "post_max_size" "10M" "^(8M|2M)$" "$conf_file"
        done
    fi

    PHP_DISPLAY=$(grep -E "^display_errors\s*=" "$PHP_INI_PATH" | awk -F'=' '{print $2}' | tr -d ' \r' | head -1)
    if [[ "$PHP_DISPLAY" == "On" ]]; then
        log_error "display_errors = On (info disclosure risk in production)"
        $SUDO sed -i 's/^display_errors\s*=.*/display_errors = Off/' "$PHP_INI_PATH"
        FPM_NEEDS_RESTART=1
    fi
    
    PHP_MAX_EXEC=$(grep -E "^max_execution_time\s*=" "$PHP_INI_PATH" | awk -F'=' '{print $2}' | tr -d ' \r' | head -1)
    if [[ "$PHP_MAX_EXEC" =~ ^[0-9]+$ ]] && [[ "$PHP_MAX_EXEC" -lt 60 ]]; then
        log_warn "Fixing max_execution_time = ${PHP_MAX_EXEC}s to 60s in $PHP_INI_PATH"
        $SUDO sed -i 's/^max_execution_time\s*=.*/max_execution_time = 60/' "$PHP_INI_PATH"
        FPM_NEEDS_RESTART=1
    fi
fi

if [[ "$FPM_NEEDS_RESTART" -eq 1 ]]; then
    log_info "Restarting PHP-FPM to apply ini changes..."
    $SUDO systemctl restart php${PHP_VERSION}-fpm
    log_ok "PHP-FPM restarted"
else
    log_ok "PHP-FPM ini configuration is optimal"
fi

STEP="setup-logrotate"
log_info "Configuring logrotate..."
if [[ ! -f /etc/logrotate.d/sokanak ]]; then
    $SUDO bash -c 'cat > /etc/logrotate.d/sokanak <<EOF
/var/log/nginx/sokanak_*.log {
    daily
    missingok
    rotate 14
    compress
    delaycompress
    notifempty
    create 0640 www-data adm
    sharedscripts
    postrotate
        [ -f /var/run/nginx.pid ] && kill -USR1 \$(cat /var/run/nginx.pid)
    endscript
}
EOF'
    log_ok "Logrotate configured"
else
    log_ok "Logrotate already configured"
fi

STEP="backup-rotate"
log_info "Rotating old backups (keep $BACKUP_KEEP recent)..."
if [[ -d "$BACKUP_ROOT" ]]; then
    BACKUP_COUNT=$($SUDO find "$BACKUP_ROOT" -maxdepth 1 -mindepth 1 -type d 2>/dev/null | wc -l)
    if [[ "$BACKUP_COUNT" -gt "$BACKUP_KEEP" ]]; then
        $SUDO find "$BACKUP_ROOT" -maxdepth 1 -mindepth 1 -type d -printf '%T@ %p\n' \
            | sort -n | head -n -"$BACKUP_KEEP" | awk '{print $2}' \
            | while read -r old; do
                $SUDO rm -rf "$old"
                log_info "Removed old backup: $old"
            done
    fi
fi
log_ok "Backup rotation done"

STEP="backup"
log_info "Backing up current deployment and database..."
if [[ -d "$TARGET_DIR" ]] && [[ -n "$($SUDO ls -A "$TARGET_DIR" 2>/dev/null)" ]]; then
    $SUDO mkdir -p "$BACKUP_DIR/www"
    $SUDO rsync -a --checksum --exclude='uploads' "$TARGET_DIR/" "$BACKUP_DIR/www/"
    
    DB_CONF="$TARGET_DIR/config/database.php"
    if [[ -f "$DB_CONF" ]]; then
        DB_NAME=$(php -r "include '$DB_CONF'; echo defined('DB_NAME') ? DB_NAME : (isset(\$db_name) ? \$db_name : (isset(\$name) ? \$name : 'sokanak'));" 2>/dev/null || echo "sokanak")
        DB_USER=$(php -r "include '$DB_CONF'; echo defined('DB_USER') ? DB_USER : (isset(\$db_user) ? \$db_user : (isset(\$user) ? \$user : ''));" 2>/dev/null || echo "")
        DB_PASS=$(php -r "include '$DB_CONF'; echo defined('DB_PASS') ? DB_PASS : (isset(\$db_pass) ? \$db_pass : (isset(\$pass) ? \$pass : ''));" 2>/dev/null || echo "")
        
        if [[ -n "$DB_USER" && -n "$DB_NAME" ]]; then
            export MYSQL_PWD="$DB_PASS"
            if $SUDO -E bash -c "mysqldump -u '$DB_USER' --single-transaction '$DB_NAME' > '$BACKUP_DIR/db.sql'" 2>/dev/null; then
                log_ok "Database backup created"
            else
                log_warn "Could not backup database via PHP config credentials"
                $SUDO rm -f "$BACKUP_DIR/db.sql"
            fi
            unset MYSQL_PWD
        else
            log_warn "Could not extract database credentials from $DB_CONF"
        fi
    else
        log_warn "No config/database.php found, skipping DB backup"
    fi
    log_ok "File backup created: $BACKUP_DIR/www"
else
    log_warn "$TARGET_DIR empty or missing, no backup needed"
    BACKUP_DIR=""
fi

STEP="create-target"
log_info "Ensuring target directory exists..."
$SUDO mkdir -p "$TARGET_DIR"
log_ok "Target ready: $TARGET_DIR"

STEP="rsync"
log_info "Syncing files (preserving uploads/ and config/database.php)..."
$SUDO rsync -a --checksum --delete \
    --exclude='.git' \
    --exclude='.gitignore' \
    --exclude='deploy.sh' \
    --exclude='install-web-server-and-ssl.sh' \
    --exclude='node_modules' \
    --exclude='*.log' \
    --exclude='uploads' \
    --exclude='config/database.php' \
    --exclude='docs' \
    --exclude='sensors' \
    --exclude='iot/mqtt' \
    --exclude='README.md' \
    --exclude='LICENSE' \
    "$SOURCE_DIR/" "$TARGET_DIR/"
log_ok "Files synced"

STEP="first-deploy-db"
log_info "Configuring database connection..."
if [[ ! -f "$TARGET_DIR/config/database.php" ]]; then
    if [[ -f "$SOURCE_DIR/config/database.php" ]]; then
        log_info "First deploy: copying config/database.php from source"
        $SUDO cp "$SOURCE_DIR/config/database.php" "$TARGET_DIR/config/database.php"
        $SUDO chown "$WEB_USER:$WEB_GROUP" "$TARGET_DIR/config/database.php"
        $SUDO chmod 640 "$TARGET_DIR/config/database.php"
        log_warn "config/database.php copied. Verify credentials!"
    else
        log_error "config/database.php not found!"
        exit 1
    fi
else
    $SUDO chmod 640 "$TARGET_DIR/config/database.php"
    log_ok "config/database.php preserved and secured"
fi

STEP="permissions"
log_info "Setting permissions..."
$SUDO chown -R "$WEB_USER:$WEB_GROUP" "$TARGET_DIR"
$SUDO find "$TARGET_DIR" -type d -exec chmod 755 {} \;
$SUDO find "$TARGET_DIR" -type f -exec chmod 644 {} \;

$SUDO mkdir -p "$TARGET_DIR/uploads/pengukuran"
$SUDO chown -R "$WEB_USER:$WEB_GROUP" "$TARGET_DIR/uploads"
$SUDO chmod 755 "$TARGET_DIR/uploads"
$SUDO chmod 755 "$TARGET_DIR/uploads/pengukuran"
log_ok "Ownership & Permissions set"

STEP="reload-services"
log_info "Reloading services..."
$SUDO systemctl reload php${PHP_VERSION}-fpm
log_ok "PHP-FPM ${PHP_VERSION} reloaded"

if ! $SUDO nginx -t 2>&1 | sed 's/^/    /'; then
    log_error "nginx -t failed"
    exit 1
fi
$SUDO systemctl reload nginx

if ! systemctl is-active --quiet nginx; then
    log_error "Nginx failed to reload"
    exit 1
fi
log_ok "Nginx reloaded and active"

STEP="smoke-test"
log_info "Running smoke tests..."
sleep 2

smoke_test() {
    local path="$1" expected="$2" test_label="$3" code
    for i in $(seq 1 "$SMOKE_RETRIES"); do
        code=$(curl -s -o /dev/null -w "%{http_code}" -m 5 "${SMOKE_BASE}${path}" 2>/dev/null || echo "000")
        if [[ ",$expected," == *",$code,"* ]]; then
            log_ok "  GET ${test_label} → HTTP $code"
            return 0
        fi
        sleep 1
    done
    log_error "  GET ${test_label} → HTTP $code (expected: $expected)"
    return 1
}

smoke_test_post() {
    local path="$1" expected="$2" test_label="$3" payload="$4" code
    for i in $(seq 1 "$SMOKE_RETRIES"); do
        code=$(curl -s -o /dev/null -w "%{http_code}" -X POST -d "$payload" -m 5 "${SMOKE_BASE}${path}" 2>/dev/null || echo "000")
        if [[ ",$expected," == *",$code,"* ]]; then
            log_ok "  POST ${test_label} → HTTP $code"
            return 0
        fi
        sleep 1
    done
    log_error "  POST ${test_label} → HTTP $code (expected: $expected)"
    return 1
}

if ! smoke_test "/" "200,302" "/"; then exit 1; fi
if ! smoke_test "/login" "200,302" "/login"; then exit 1; fi
if ! smoke_test_post "/login" "200,422" "/login" "email=test@test.com&password=wrongpass"; then exit 1; fi
if ! smoke_test "/signup" "200,302" "/signup"; then exit 1; fi
if ! smoke_test_post "/signup" "200,422" "/signup" "nama_lengkap=Test&email=test@test.com&password=12345678&konfirmasi_password=12345678&desa=Sukarame&kecamatan=Pacet&role=kader"; then exit 1; fi
if ! smoke_test "/bantuan" "200,302" "/bantuan"; then exit 1; fi
if ! smoke_test "/anak" "302" "/anak (unauthenticated redirect)"; then exit 1; fi

STATIC_ASSET=""
for candidate in "$TARGET_DIR/assets/img/logo.webp" "$TARGET_DIR/assets/img/logo.png" "$TARGET_DIR/assets/favicon.ico"; do
    if [[ -f "$candidate" ]]; then
        STATIC_ASSET="/${candidate#"$TARGET_DIR"/}"
        break
    fi
done
if [[ -n "$STATIC_ASSET" ]]; then
    if ! smoke_test "$STATIC_ASSET" "200,304" "$STATIC_ASSET"; then exit 1; fi
fi

STEP="verify-content-type"
log_info "Verifying Content-Type..."
CT_FAIL=0
for path in "/" "/login" "/signup"; do
    CT=$(curl -s -I -m 5 "${SMOKE_BASE}${path}" 2>/dev/null | grep -i "^content-type:" | head -1 | tr -d '\r' || echo "")
    if echo "$CT" | grep -qi "text/html"; then
        log_ok "  ${path} → $CT"
    elif echo "$CT" | grep -qi "octet-stream"; then
        log_error "  ${path} → $CT (BUG: PHP served as static file)"
        CT_FAIL=$((CT_FAIL+1))
    else
        log_warn "  ${path} → $CT (unexpected)"
    fi
done

if [[ "$CT_FAIL" -gt 0 ]]; then
    log_error "Content-Type verification failed. Check nginx config."
    exit 1
fi
log_ok "Content-Type verification passed"

echo "============================================================"
log_ok "Deployment completed successfully!"
[[ -n "$BACKUP_DIR" ]] && log_info "Backup      : $BACKUP_DIR"
log_info "Finished    : $(date '+%Y-%m-%d %H:%M:%S')"
echo "============================================================"