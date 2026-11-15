#!/bin/bash
set -euo pipefail

TARGET_DIR="/var/www/sokanak"
SOURCE_DIR="$(pwd)"
BACKUP_ROOT="/var/backups/sokanak"
BACKUP_DIR="${BACKUP_ROOT}/$(date +%Y%m%d-%H%M%S)"
BACKUP_KEEP=5
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-www-data}"
PHP_FPM_SOCK="${PHP_FPM_SOCK:-/run/php/php8.4-fpm.sock}"
PHP_INI_PATH="${PHP_INI_PATH:-/etc/php/8.4/fpm/php.ini}"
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
            log_info "  ${SUDO:-} rsync -a --delete '$BACKUP_DIR/' '$TARGET_DIR/'"
            log_info "  ${SUDO:-} systemctl reload php8.4-fpm"
            log_info "  ${SUDO:-} systemctl reload nginx"
        fi
    fi
    exit $exit_code
}
trap cleanup EXIT

if [[ $EUID -ne 0 ]]; then
    if ! sudo -n true 2>/dev/null; then
        log_error "This script requires root or passwordless sudo."
        log_info "Options:"
        log_info "  1. Run as root: sudo $0"
        log_info "  2. Setup NOPASSWD:"
        log_info "     echo '$USER ALL=(ALL) NOPASSWD: ALL' | sudo tee /etc/sudoers.d/sokanak-deploy"
        log_info "     sudo chmod 0440 /etc/sudoers.d/sokanak-deploy"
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
log_info "Sudo mode    : ${SUDO:-direct-root}"
echo "============================================================"

STEP="validate-source"
log_info "Step 1/10: Validating source files..."
for path in index.php assets config includes; do
    if [[ ! -e "$SOURCE_DIR/$path" ]]; then
        log_error "Required path missing: $path"
        exit 1
    fi
    log_ok "Found: $path"
done

STEP="check-php-fpm"
log_info "Step 2/10: Checking PHP-FPM socket..."
if [[ ! -S "$PHP_FPM_SOCK" ]]; then
    log_error "PHP-FPM socket not found: $PHP_FPM_SOCK"
    log_info "Check: systemctl status php8.4-fpm"
    exit 1
fi
log_ok "PHP-FPM socket exists: $PHP_FPM_SOCK"

STEP="check-php-ini"
log_info "Step 3/10: Checking PHP-FPM configuration..."
read_fpm_ini() {
    local key="$1"
    local default="$2"
    local ini="$3"
    local val
    val=$(grep -E "^${key}\s*=" "$ini" 2>/dev/null | awk -F'=' '{print $2}' | tr -d ' \r' | head -1)
    [[ -z "$val" ]] && val="$default"
    echo "$val"
}

if [[ -f "$PHP_INI_PATH" ]]; then
    PHP_EXPOSE=$(read_fpm_ini "expose_php" "On" "$PHP_INI_PATH")
    PHP_UPLOAD=$(read_fpm_ini "upload_max_filesize" "2M" "$PHP_INI_PATH")
    PHP_POST=$(read_fpm_ini "post_max_size" "8M" "$PHP_INI_PATH")
    PHP_MEM=$(read_fpm_ini "memory_limit" "128M" "$PHP_INI_PATH")
else
    log_warn "PHP-FPM ini not found: $PHP_INI_PATH"
    PHP_EXPOSE="unknown"
    PHP_UPLOAD="unknown"
    PHP_POST="unknown"
    PHP_MEM="unknown"
fi

log_info "expose_php          = $PHP_EXPOSE"
log_info "upload_max_filesize = $PHP_UPLOAD"
log_info "post_max_size       = $PHP_POST"
log_info "memory_limit        = $PHP_MEM"

PHP_INI_ISSUES=0

if [[ "$PHP_EXPOSE" == "On" ]]; then
    log_warn "expose_php = On (leaks PHP version)"
    log_warn "  Fix: ${SUDO:-} sed -i 's/^expose_php = On/expose_php = Off/' $PHP_INI_PATH"
    PHP_INI_ISSUES=$((PHP_INI_ISSUES+1))
fi

if [[ "$PHP_UPLOAD" == "2M" ]]; then
    log_warn "upload_max_filesize = 2M (Sok!Anak limit 2MB, terlalu ketat)"
    log_warn "  Fix: ${SUDO:-} sed -i 's/^upload_max_filesize = .*/upload_max_filesize = 4M/' $PHP_INI_PATH"
    PHP_INI_ISSUES=$((PHP_INI_ISSUES+1))
fi

if [[ "$PHP_MEM" == "-1" ]]; then
    log_warn "memory_limit = -1 (unlimited, risk of OOM)"
    log_warn "  Fix: ${SUDO:-} sed -i 's/^memory_limit = .*/memory_limit = 256M/' $PHP_INI_PATH"
    PHP_INI_ISSUES=$((PHP_INI_ISSUES+1))
fi

if [[ "$PHP_INI_ISSUES" -gt 0 ]]; then
    log_warn "PHP-FPM configuration has $PHP_INI_ISSUES issue(s). Non-blocking but recommended."
    log_warn "  After fix: ${SUDO:-} systemctl restart php8.4-fpm"
fi

STEP="check-nginx-mime"
log_info "Checking nginx mime.types include..."
if ! $SUDO grep -qE "include\s+.*mime\.types" /etc/nginx/nginx.conf 2>/dev/null; then
    log_warn "nginx.conf does not include mime.types"
    log_warn "  Fix: add 'include /etc/nginx/mime.types;' inside http { } in /etc/nginx/nginx.conf"
else
    log_ok "mime.types included"
fi

STEP="backup-rotate"
log_info "Step 4/10: Rotating old backups (keep $BACKUP_KEEP recent)..."
if [[ -d "$BACKUP_ROOT" ]]; then
    BACKUP_COUNT=$($SUDO find "$BACKUP_ROOT" -maxdepth 1 -mindepth 1 -type d 2>/dev/null | wc -l)
    if [[ "$BACKUP_COUNT" -gt "$BACKUP_KEEP" ]]; then
        $SUDO find "$BACKUP_ROOT" -maxdepth 1 -mindepth 1 -type d -printf '%T@ %p\n' \
            | sort -n \
            | head -n -"$BACKUP_KEEP" \
            | awk '{print $2}' \
            | while read -r old; do
                $SUDO rm -rf "$old"
                log_info "Removed old backup: $old"
            done
    fi
fi
log_ok "Backup rotation done"

STEP="backup"
log_info "Step 5/10: Backing up current deployment..."
if [[ -d "$TARGET_DIR" ]] && [[ -n "$($SUDO ls -A "$TARGET_DIR" 2>/dev/null)" ]]; then
    $SUDO mkdir -p "$BACKUP_DIR"
    $SUDO cp -a "$TARGET_DIR/." "$BACKUP_DIR/"
    log_ok "Backup created: $BACKUP_DIR"
else
    log_warn "$TARGET_DIR empty or missing, no backup needed"
    BACKUP_DIR=""
fi

STEP="create-target"
log_info "Step 6/10: Ensuring target directory exists..."
$SUDO mkdir -p "$TARGET_DIR"
log_ok "Target ready: $TARGET_DIR"

STEP="rsync"
log_info "Step 7/10: Syncing files (preserving uploads/ and config/database.php)..."
$SUDO rsync -a --delete \
    --exclude='.git' \
    --exclude='.gitignore' \
    --exclude='deploy.sh' \
    --exclude='install-web-server-and-ssl.sh' \
    --exclude='node_modules' \
    --exclude='*.log' \
    --exclude='uploads' \
    --exclude='config/database.php' \
    "$SOURCE_DIR/" "$TARGET_DIR/"
log_ok "Files synced"

STEP="first-deploy-db"
if [[ ! -f "$TARGET_DIR/config/database.php" ]]; then
    if [[ -f "$SOURCE_DIR/config/database.php" ]]; then
        log_info "First deploy: copying config/database.php from source"
        $SUDO cp "$SOURCE_DIR/config/database.php" "$TARGET_DIR/config/database.php"
        $SUDO chown "$WEB_USER:$WEB_GROUP" "$TARGET_DIR/config/database.php"
        $SUDO chmod 644 "$TARGET_DIR/config/database.php"
        log_warn "config/database.php copied. Verify credentials before production!"
    else
        log_error "config/database.php not found in source or target"
        exit 1
    fi
else
    log_ok "config/database.php preserved"
fi

STEP="permissions"
log_info "Step 8/10: Setting permissions..."
$SUDO chown -R "$WEB_USER:$WEB_GROUP" "$TARGET_DIR"
$SUDO find "$TARGET_DIR" -type d -exec chmod 755 {} \;
$SUDO find "$TARGET_DIR" -type f -exec chmod 644 {} \;

$SUDO mkdir -p "$TARGET_DIR/uploads/pengukuran"
$SUDO chown -R "$WEB_USER:$WEB_GROUP" "$TARGET_DIR/uploads"
$SUDO chmod 755 "$TARGET_DIR/uploads"
$SUDO chmod 755 "$TARGET_DIR/uploads/pengukuran"
log_ok "Ownership: $WEB_USER:$WEB_GROUP"
log_ok "Directories: 755, Files: 644"
log_ok "uploads/: 755"

STEP="reload-services"
log_info "Step 9/10: Reloading services..."
$SUDO systemctl reload php8.4-fpm
log_ok "PHP-FPM reloaded"

$SUDO nginx -t
$SUDO systemctl reload nginx
log_ok "Nginx reloaded"

STEP="smoke-test"
log_info "Step 10/10: Running smoke tests..."
sleep 2

smoke_test() {
    local path="$1"
    local expected="$2"
    local label="${3:-$path}"
    local code
    for i in $(seq 1 "$SMOKE_RETRIES"); do
        code=$(curl -s -o /dev/null -w "%{http_code}" -m 5 "${SMOKE_BASE}${path}" 2>/dev/null || echo "000")
        if [[ ",$expected," == *",$code,"* ]]; then
            log_ok "  ${label} → HTTP $code"
            return 0
        fi
        sleep 1
    done
    log_error "  ${label} → HTTP $code (expected: $expected)"
    return 1
}

smoke_test "/" "200,302"
smoke_test "/login" "200,302"
smoke_test "/bantuan" "200,302"

STATIC_ASSET=""
for candidate in \
    "$TARGET_DIR/assets/img/logo.webp" \
    "$TARGET_DIR/assets/img/logo.png" \
    "$TARGET_DIR/assets/favicon.ico" \
    "$TARGET_DIR/assets/css/style.css"; do
    if [[ -f "$candidate" ]]; then
        STATIC_ASSET="/${candidate#"$TARGET_DIR"/}"
        break
    fi
done

if [[ -n "$STATIC_ASSET" ]]; then
    smoke_test "$STATIC_ASSET" "200,304"
else
    log_warn "  No static asset found for smoke test, skipping"
fi

STEP="verify-content-type"
log_info "Verifying Content-Type for PHP-rendered pages..."
CT_FAIL=0
for path in "/" "/login" "/anak"; do
    CT=$(curl -s -I -m 5 "${SMOKE_BASE}${path}" 2>/dev/null | grep -i "^content-type:" | head -1 | tr -d '\r' || echo "")
    if echo "$CT" | grep -qi "text/html"; then
        log_ok "  ${path} → $CT"
    elif echo "$CT" | grep -qi "octet-stream"; then
        log_error "  ${path} → $CT (BUG: PHP served as static file)"
        log_error "  Fix: verify nginx config has @extensionless with 'rewrite ... last'"
        CT_FAIL=$((CT_FAIL+1))
    else
        log_warn "  ${path} → $CT (unexpected)"
    fi
done

if [[ "$CT_FAIL" -gt 0 ]]; then
    log_error "Content-Type verification failed for $CT_FAIL page(s)"
    log_error "Sok!Anak tidak akan berfungsi (browser akan download file, bukan render HTML)"
    exit 1
fi
log_ok "Content-Type verification passed"

echo "============================================================"
log_ok "Deployment completed successfully!"
if [[ -n "$BACKUP_DIR" ]]; then
    log_info "Backup      : $BACKUP_DIR"
fi
log_info "Finished    : $(date '+%Y-%m-%d %H:%M:%S')"
echo "============================================================"