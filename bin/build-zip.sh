#!/usr/bin/env bash
# Crea dist/facile-atelier-woocommerce-<versione>.zip dal commit corrente, pronto da caricare
# in Plugin → Aggiungi nuovo → Carica plugin. I file esclusi sono in .gitattributes (export-ignore).
#
#   bin/build-zip.sh          dal commit corrente (HEAD)
#   bin/build-zip.sh v0.2.0   da un tag

set -euo pipefail

cd "$(dirname "$0")/.."
REF="${1:-HEAD}"
SLUG="facile-atelier-woocommerce"

VERSION=$(git show "$REF:$SLUG.php" | sed -n 's/^ \* Version: *//p' | tr -d '\r')
CONSTANT=$(git show "$REF:$SLUG.php" | sed -n "s/^define( 'FA_WC_VERSION', '\(.*\)' );/\1/p" | tr -d '\r')
if [[ -z "$VERSION" || "$VERSION" != "$CONSTANT" ]]; then
	echo "Versione dell'intestazione ($VERSION) diversa da FA_WC_VERSION ($CONSTANT)." >&2
	exit 1
fi
if [[ "$REF" == "HEAD" && -n "$(git status --porcelain)" ]]; then
	echo "Attenzione: ci sono modifiche non committate, non finiscono nello zip." >&2
fi

mkdir -p dist
OUT="dist/$SLUG-$VERSION.zip"
git archive --format=zip --prefix="$SLUG/" -o "$OUT" "$REF"
echo "$OUT"
