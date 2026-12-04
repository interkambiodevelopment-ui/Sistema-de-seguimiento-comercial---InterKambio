#!/bin/bash
# Diagnóstico para cPanel sin terminal: lista los archivos que Git ve cambiados en el servidor
# (los que impiden "Deploy HEAD Commit"). Escribe el resultado en ~/estado-git.txt.
# Úselo desde un cron job temporal:  /bin/bash /home/CUENTA/CARPETA/deploy/estado-git.sh
cd "$(dirname "$0")/.."
GIT="$(command -v git || echo /usr/local/cpanel/3rdparty/bin/git)"
{
    echo "Revisado: $(date '+%Y-%m-%d %H:%M:%S') en $(pwd)"
    echo "--- Cambios (vacío = limpio) ---"
    "$GIT" status --porcelain
} > "${HOME:-$(pwd)/..}/estado-git.txt" 2>&1
