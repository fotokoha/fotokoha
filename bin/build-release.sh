#!/bin/sh
# Builds the release ZIP: the application with its dependencies and built
# assets, ready to be unpacked and uploaded by FTP.
#
#   bin/build-release.sh <version> [output folder]
#
# Needs git, PHP with Composer, and zip. Exports the commit HEAD; set
# RELEASE_TREE to export another commit or tree.
set -eu

version="${1:?usage: bin/build-release.sh <version> [output folder]}"
output="${2:-.tmp/release}"

case "$version" in
    *[!A-Za-z0-9._-]* | [!A-Za-z0-9]*)
        echo "The version may only consist of letters, digits, dot, dash and underscore." >&2
        exit 1
        ;;
esac

root=$(cd "$(dirname "$0")/.." && pwd)
mkdir -p "$output"
output=$(cd "$output" && pwd)
build="$output/fotokoha"
archive="$output/fotokoha-$version.zip"

rm -rf "$build" "$archive"
mkdir -p "$build"

# Only what is committed, minus everything marked export-ignore.
git -C "$root" archive --format=tar "${RELEASE_TREE:-HEAD}" | tar -x -C "$build"

cd "$build"

# A release runs in the prod environment and knows its version. The
# version names the cache folder, so an update never meets an old cache.
sed -i 's/^APP_ENV=.*/APP_ENV=prod/' .env
printf '%s\n' "$version" > VERSION

export APP_ENV=prod APP_DEBUG=0
composer install --no-dev --no-interaction --no-progress --prefer-dist --classmap-authoritative
php bin/console asset-map:compile

# The cache holds the paths of this machine; the server builds its own.
rm -rf var
mkdir var

cd "$output"
zip -q -r "$archive" fotokoha

echo "Built $archive"
