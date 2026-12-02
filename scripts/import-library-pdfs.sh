#!/usr/bin/env bash
# Importe les PDF déposés dans inbox/library vers la bibliothèque Jiloul Jadid.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
mkdir -p "$ROOT/inbox/library"
chmod 775 "$ROOT/inbox/library" || true

echo "Dossier de dépôt : $ROOT/inbox/library"
echo "Fichiers présents :"
ls -lh "$ROOT/inbox/library"/*.pdf 2>/dev/null || echo "  (aucun PDF)"

cd "$ROOT"
docker compose exec -T app php artisan resources:import-library-pdfs "$@"
