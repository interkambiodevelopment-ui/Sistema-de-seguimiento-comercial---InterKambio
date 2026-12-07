#!/bin/bash
# Deploy para cPanel sin terminal (lo ejecuta .cpanel.yml al pulsar "Deploy HEAD Commit").
# Instala dependencias, actualiza la base, crea el primer administrador (si hace falta)
# y deja la configuración en caché. La salida queda en storage/logs/deploy.log.
set -euo pipefail

cd "$(dirname "$0")/.."
RAIZ="$(pwd)"
mkdir -p storage/logs

# Todo el trabajo va en una función cuya salida se copia a deploy.log con una tubería normal
# (no "exec > >(tee …)": algunos cPanel no tienen /dev/fd y fallan con eso).
desplegar() {
echo "=== Deploy $(date '+%Y-%m-%d %H:%M:%S') en $RAIZ ==="

# 1) PHP 8.2 o superior (el "php" por defecto del servidor puede ser más antiguo).
PHP=""
for c in /usr/local/bin/php \
         /opt/cpanel/ea-php84/root/usr/bin/php /opt/cpanel/ea-php83/root/usr/bin/php /opt/cpanel/ea-php82/root/usr/bin/php \
         /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php /opt/alt/php82/usr/bin/php \
         php; do
    if command -v "$c" >/dev/null 2>&1 && "$c" -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);' >/dev/null 2>&1; then
        PHP="$(command -v "$c")"   # ruta completa: el cron no tiene el mismo PATH
        break
    fi
done
if [ -z "$PHP" ]; then
    echo "ERROR: no se encontró PHP 8.2 o superior. Actívelo en cPanel → Select PHP Version / MultiPHP Manager."
    exit 1
fi
echo "PHP: $PHP ($("$PHP" -r 'echo PHP_VERSION;'))"

# 1b) cPanel modifica public/.htaccess por su cuenta (MultiPHP Manager agrega el "handler" de PHP).
#     Git deja de vigilar ese archivo en este servidor para que no bloquee los próximos deploys.
GIT="$(command -v git || true)"
if [ -z "$GIT" ] && [ -x /usr/local/cpanel/3rdparty/bin/git ]; then
    GIT=/usr/local/cpanel/3rdparty/bin/git
fi
if [ -n "$GIT" ] && [ -d .git ]; then
    "$GIT" update-index --skip-worktree public/.htaccess || true
fi

# 2) El .env se crea a mano (nunca está en GitHub).
if [ ! -f .env ]; then
    echo "ERROR: falta el archivo .env en $RAIZ. Créelo a partir de .env.example (ver README) y vuelva a pulsar Deploy."
    exit 1
fi

# 3) Composer: el del servidor si existe; si no, se descarga composer.phar en esta carpeta.
export HOME="${HOME:-$RAIZ}"
export COMPOSER_HOME="${COMPOSER_HOME:-$HOME/.composer}"
export COMPOSER_MEMORY_LIMIT=-1
COMPOSER=""
# (Se comprueba que sea el programa real: a veces "composer" es un script envoltorio.)
if command -v composer >/dev/null 2>&1 && "$PHP" "$(command -v composer)" --version 2>/dev/null | grep -q '^Composer'; then
    COMPOSER="$(command -v composer)"
else
    if [ ! -f composer.phar ]; then
        echo "Descargando composer.phar…"
        "$PHP" -r "copy('https://getcomposer.org/download/latest-stable/composer.phar', 'composer.phar') || exit(1);"
    fi
    COMPOSER="$RAIZ/composer.phar"
fi
echo "Composer: $COMPOSER"
"$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress

# 4) Clave de la aplicación: se genera una sola vez si APP_KEY está vacío.
if ! grep -Eq '^APP_KEY=.+' .env; then
    "$PHP" artisan key:generate --force
fi

# 5) Base de datos, primer administrador y cachés.
"$PHP" artisan config:clear
"$PHP" artisan migrate --force
"$PHP" artisan usuarios:admin --inicial
"$PHP" artisan optimize

# 6) Cron del programador de Laravel (recordatorios de lunes a viernes a las 8:00, hora de Lima).
#    Se instala con "crontab" porque el formulario de Cron Jobs de cPanel no está disponible.
#    Cada 5 minutos basta: las tareas programadas están en horas exactas (08:00).
#    Solo se toca la línea marcada con MARCA; las demás tareas cron de la cuenta se conservan.
MARCA="# interkambio-seguimiento"
LINEA="*/5 * * * * cd \"$RAIZ\" && \"$PHP\" artisan schedule:run >> /dev/null 2>&1 $MARCA"
if command -v crontab >/dev/null 2>&1; then
    ACTUAL="$(crontab -l 2>/dev/null || true)"
    if [ -z "$ACTUAL" ]; then
        NUEVO="$LINEA"
    else
        NUEVO="$(printf '%s
' "$ACTUAL" | grep -vF "$MARCA" || true)"
        NUEVO="$(printf '%s
%s' "$NUEVO" "$LINEA" | sed '/./,$!d')"
    fi
    if [ "$NUEVO" = "$ACTUAL" ]; then
        echo "Cron: ya instalado."
    elif printf '%s
' "$NUEVO" | crontab -; then
        echo "Cron: instalado → $LINEA"
        "$PHP" artisan schedule:list
    else
        echo "AVISO: no se pudo instalar el cron con crontab. Los recordatorios automáticos no se enviarán; pida al hosting que agregue: $LINEA"
    fi
else
    echo "AVISO: el servidor no tiene el comando crontab. Pida al hosting que agregue este cron: $LINEA"
fi

echo "=== Deploy terminado ==="
}

desplegar 2>&1 | tee -a "$RAIZ/storage/logs/deploy.log"
