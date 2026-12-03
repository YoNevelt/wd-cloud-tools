#!/usr/bin/env bash
# Builds the File Browser app package (.bin) for a WD My Cloud OS 5 NAS.
#
# Usage:   ./build.sh [model]          (default model: MyCloudEX2Ultra)
# Result:  dist/<model>_filebrowser_<version>.bin
#
# Needs: 64-bit x86 Linux (WD's packaging tool only exists for that), bash, curl, tar,
#        libxml2 and openssl with the "legacy" provider (Blowfish) available.
#        On Debian/Ubuntu: sudo apt install curl libxml2 openssl
#
# WD's packaging tool (MyCloudOS5_mksapkg, from the My Cloud OS 5 App SDK) is not stored in
# this repository. It is downloaded once into tools/ from a fixed commit of
# github.com/goldstar611/WesternDigital-MyCloud-Apps and checked against a known SHA-256.
# To use your own copy instead: MKSAPKG=/path/to/MyCloudOS5_mksapkg ./build.sh
set -euo pipefail

HERE=$(cd "$(dirname "$0")" && pwd)
MODEL=${1:-MyCloudEX2Ultra}
PKG=filebrowser
SRC="$HERE/src/$PKG"
DIST="$HERE/dist"

MKSAPKG_URL="https://raw.githubusercontent.com/goldstar611/WesternDigital-MyCloud-Apps/a8cc42123f207dea8a3129082f71d774f231a168/MyCloudOS5_mksapkg"
MKSAPKG_SHA256="62340b1d0eb0433fffa7ceb1a5b6d4886e69b93e6e60297b2f984f5f3557e67a"
SIGN_KEY="Lidho.mdk3K3h"   # fixed key of the App SDK, used for apkg.sign (it is not a secret)

die() { echo "build.sh: $*" >&2; exit 1; }

case "$MODEL" in
    WDMyCloud|WDMyCloudEX4100|WDMyCloudDL4100|WDMyCloudEX2100|WDMyCloudDL2100|WDMyCloudMirror|MyCloudEX2Ultra|MyCloudPR4100|MyCloudPR2100|WDCloud) ;;
    *) die "unknown model '$MODEL' (see the list in README.md)" ;;
esac
[ "$(uname -s)-$(uname -m)" = "Linux-x86_64" ] || die "WD's packaging tool only runs on 64-bit x86 Linux"

# --- packaging tool -------------------------------------------------------------------
if [ -z "${MKSAPKG:-}" ]; then
    MKSAPKG="$HERE/tools/MyCloudOS5_mksapkg"
    if [ ! -x "$MKSAPKG" ]; then
        echo "Downloading MyCloudOS5_mksapkg ..."
        mkdir -p "$HERE/tools"
        curl -fsSL -o "$MKSAPKG.part" "$MKSAPKG_URL"
        echo "$MKSAPKG_SHA256  $MKSAPKG.part" | sha256sum -c --quiet - || { rm -f "$MKSAPKG.part"; die "checksum of the downloaded tool does not match"; }
        mv "$MKSAPKG.part" "$MKSAPKG"
        chmod 755 "$MKSAPKG"
    fi
fi
[ -x "$MKSAPKG" ] || die "packaging tool not found or not executable: $MKSAPKG"

# --- OpenSSL with Blowfish --------------------------------------------------------------
# mksapkg signs the package by running: echo "<name>" | openssl bf-cbc -md sha256 ...
# OpenSSL 3 only has Blowfish in its "legacy" provider, which is off by default. Without it the
# tool still "succeeds" but writes an empty apkg.sign, and the NAS then refuses the upload with
# "Unable to upload app package ... check your network connection".
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT
cat > "$WORK/openssl.cnf" <<'EOF'
openssl_conf = openssl_init
[openssl_init]
providers = provider_sect
[provider_sect]
default = default_sect
legacy = legacy_sect
[default_sect]
activate = 1
[legacy_sect]
activate = 1
EOF
export OPENSSL_CONF="$WORK/openssl.cnf"
echo test | openssl bf-cbc -md sha256 -k test -out "$WORK/bf.test" 2>/dev/null && [ -s "$WORK/bf.test" ] \
    || die "openssl cannot use Blowfish (bf-cbc). Install the OpenSSL legacy provider (Debian/Ubuntu: it is part of the 'openssl' / 'libssl3' packages)."

# --- check the sources ------------------------------------------------------------------
[ -f "$SRC/apkg.rc" ] || die "missing $SRC/apkg.rc"
VERSION=$(sed -n 's/^Version:[[:space:]]*//p' "$SRC/apkg.rc" | tr -d '[:space:]')
[ -n "$VERSION" ] || die "no Version in apkg.rc"
grep -q "define('FB_VERSION', '$VERSION')" "$SRC/web/lib.php" || die "FB_VERSION in web/lib.php differs from apkg.rc ($VERSION)"
BUILD=$(sed -n "s/^define('FB_BUILD', \([0-9]*\));.*/\1/p" "$SRC/web/lib.php")
[ -n "$BUILD" ] || die "no FB_BUILD in web/lib.php"
for f in api.php dl.php index.php; do
    grep -q "FB_BUILD !== $BUILD)" "$SRC/web/$f" || die "web/$f expects another FB_BUILD than lib.php ($BUILD)"
done
# the minor version is the build number: build 9 is 1.09, build 12 is 1.12
WANT="${VERSION%%.*}.$(printf '%02d' "$BUILD")"
[ "$VERSION" = "$WANT" ] || die "the version ($VERSION) should be $WANT for FB_BUILD $BUILD - set it in apkg.rc and FB_VERSION in web/lib.php"

CRLF=$(grep -l $'\r' "$SRC"/*.sh "$SRC/apkg.rc" "$SRC"/web/*.php 2>/dev/null || true)
[ -z "$CRLF" ] || die "Windows line endings (CRLF) found in: $(echo "$CRLF" | tr '\n' ' ')- they would break on the NAS"
for f in "$SRC"/web/*.php; do
    if command -v php >/dev/null 2>&1; then php -l "$f" >/dev/null || die "PHP syntax error in $f"; fi
done
for s in "$SRC"/*.sh; do sh -n "$s" || die "syntax error in $s"; done

# --- build in a scratch copy, so the source folder stays clean --------------------------
cp -a "$SRC" "$WORK/$PKG"
rm -f "$WORK/$PKG/apkg.sign" "$WORK/$PKG/apkg.xml"
chmod 755 "$WORK/$PKG"/*.sh
chmod 644 "$WORK/$PKG/apkg.rc" "$WORK/$PKG"/*.png "$WORK/$PKG"/cacert.pem "$WORK/$PKG"/web/*
( cd "$WORK/$PKG" && "$MKSAPKG" -E -s -m "$MODEL" ) > "$WORK/mksapkg.log" 2>&1 || { cat "$WORK/mksapkg.log"; die "mksapkg failed"; }

BIN=$(find "$WORK" -maxdepth 1 -name "${MODEL}_${PKG}_${VERSION}.bin*" | head -n 1)
[ -n "$BIN" ] || { cat "$WORK/mksapkg.log"; die "mksapkg did not create a package"; }

# --- verify the result ------------------------------------------------------------------
mkdir "$WORK/check"
tail -c +205 "$BIN" > "$WORK/check/app.tar.gz"          # 204-byte header, then a tar.gz
tar -xzf "$WORK/check/app.tar.gz" -C "$WORK/check"
SIGNED=$(openssl bf-cbc -d -md sha256 -k "$SIGN_KEY" -in "$WORK/check/$PKG/apkg.sign" 2>/dev/null || true)
[ "$SIGNED" = "$PKG" ] || die "apkg.sign is not valid (decrypts to '$SIGNED') - the NAS would refuse this package"

mkdir -p "$DIST"
OUT="$DIST/${MODEL}_${PKG}_${VERSION}.bin"
cp "$BIN" "$OUT"
echo "Built $OUT"
echo "  model:   $MODEL"
echo "  version: $VERSION"
echo "  sha256:  $(sha256sum "$OUT" | cut -d' ' -f1)"
