#!/usr/bin/env sh
set -e

APP_DIR="/var/www/html"
SSOT_DIR="${APP_DIR}/storage/app/ssot"
SQLITE_DIR="${APP_DIR}/storage/database"
WWW_HOME="/var/www"

echo "[entrypoint] Preparando directorios persistentes y permisos..."
mkdir -p \
    "${SSOT_DIR}" \
    "${SQLITE_DIR}" \
    "${APP_DIR}/storage/app/private" \
    "${APP_DIR}/storage/app/public" \
    "${APP_DIR}/storage/framework/cache/data" \
    "${APP_DIR}/storage/framework/sessions" \
    "${APP_DIR}/storage/framework/views" \
    "${APP_DIR}/storage/logs" \
    "${APP_DIR}/bootstrap/cache" \
    "${WWW_HOME}/.ssh" \
    /run/nginx

# Configuración de SSH para git push/pull desde el usuario www-data
if [ -f "/etc/ssot-ssh/id_ed25519" ]; then
    cp /etc/ssot-ssh/id_ed25519 "${WWW_HOME}/.ssh/id_ed25519"
elif [ -n "${SSOT_GIT_SSH_PRIVATE_KEY:-}" ]; then
    printf "%s\n" "${SSOT_GIT_SSH_PRIVATE_KEY}" | tr -d '\r' > "${WWW_HOME}/.ssh/id_ed25519"
fi

if [ -f "${WWW_HOME}/.ssh/id_ed25519" ]; then
    chmod 700 "${WWW_HOME}/.ssh"
    chmod 600 "${WWW_HOME}/.ssh/id_ed25519"
    cat > "${WWW_HOME}/.ssh/config" <<'EOF'
Host *
    IdentityFile /var/www/.ssh/id_ed25519
    IdentitiesOnly yes
    StrictHostKeyChecking accept-new
    UserKnownHostsFile /var/www/.ssh/known_hosts
EOF
    chmod 600 "${WWW_HOME}/.ssh/config"
    chown -R www-data:www-data "${WWW_HOME}/.ssh"
fi

# Evita errores "dubious ownership" de Git en volúmenes Docker montados
su -s /bin/sh www-data -c "git config --global --add safe.directory '${SSOT_DIR}'" || true

# Si SSOT_GIT_ENABLED=true, hay remoto configurado y el volumen SSOT está vacío, clona inicialmente
if [ "${SSOT_GIT_ENABLED:-false}" = "true" ] && [ -n "${SSOT_GIT_REMOTE_URL:-}" ]; then
    if [ ! -d "${SSOT_DIR}/.git" ] && [ -z "$(ls -A "${SSOT_DIR}" 2>/dev/null)" ]; then
        echo "[entrypoint] Clonando repositorio inicial SSOT desde ${SSOT_GIT_REMOTE_URL}..."
        chown -R www-data:www-data "${SSOT_DIR}"
        su -s /bin/sh www-data -c "GIT_TERMINAL_PROMPT=0 git clone --branch '${SSOT_GIT_BRANCH:-main}' '${SSOT_GIT_REMOTE_URL}' '${SSOT_DIR}'" || \
            echo "[entrypoint] Aviso: no se pudo clonar el remoto inicial (puede ser un repositorio vacío); GitSyncService lo inicializará al guardar el primer documento."
    fi
fi

# Si se usa SQLite en contenedor, asegura la existencia del archivo persistente
if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    DB_TARGET="${DB_DATABASE:-${SQLITE_DIR}/database.sqlite}"
    mkdir -p "$(dirname "${DB_TARGET}")"
    touch "${DB_TARGET}"
fi

chown -R www-data:www-data \
    "${APP_DIR}/storage" \
    "${APP_DIR}/bootstrap/cache" \
    "${SQLITE_DIR}"

cd "${APP_DIR}"

if [ -z "${APP_KEY:-}" ]; then
    echo "[entrypoint] ADVERTENCIA: APP_KEY no está definida en las variables de entorno."
fi

echo "[entrypoint] Ejecutando migraciones, seeder de roles, reindexación SSOT y caché Laravel..."
su -s /bin/sh www-data -c "php artisan migrate --force --no-interaction"
su -s /bin/sh www-data -c "php artisan db:seed --class=RoleAndAdminSeeder --force --no-interaction"
su -s /bin/sh www-data -c "php artisan ssot:reindex --no-interaction"
su -s /bin/sh www-data -c "php artisan config:cache"
su -s /bin/sh www-data -c "php artisan route:cache"

echo "[entrypoint] Iniciando Nginx + PHP-FPM con soporte SSE en puerto 80..."
exec "$@"
