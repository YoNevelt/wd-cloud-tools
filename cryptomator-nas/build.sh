#!/usr/bin/env bash
# Builds the Cryptomator Vaults app package (.bin) for a WD My Cloud OS 5 NAS with a 32-bit ARM CPU
# (EX2 Ultra; other ARMv7 models untested).
#
# Usage:   CLI_TARBALL=/path/to/cryptomator-cli-armv7.tar.gz ./build.sh [model]   (default model: MyCloudEX2Ultra)
# Result:  dist/<model>_cryptomator_<version>.bin
#
# CLI_TARBALL is the ARM build of the Cryptomator CLI fork (github.com/YoNevelt/cryptomator-cli, made with its
# build_linux_armv7.sh). It has to contain the "nas-mount" command.
#
# Needs: 64-bit x86 Linux (WD's packaging tool only exists for that), bash, curl, tar, libxml2,
#        openssl with the "legacy" provider (Blowfish), and the ARM cross compiler for the cm-run helper.
#        On Debian/Ubuntu: sudo apt install curl libxml2 openssl gcc-arm-linux-gnueabihf
#
# WD's packaging tool (MyCloudOS5_mksapkg, from the My Cloud OS 5 App SDK) is not stored in this repository. It is
# downloaded once into tools/ from a fixed commit of github.com/goldstar611/WesternDigital-MyCloud-Apps and checked
# against a known SHA-256. To use your own copy instead: MKSAPKG=/path/to/MyCloudOS5_mksapkg ./build.sh
set -euo pipefail

HERE=$(cd "$(dirname "$0")" && pwd)
MODEL=${1:-MyCloudEX2Ultra}
PKG=cryptomator
SRC="$HERE/src/$PKG"
DIST="$HERE/dist"
CC=${CC:-arm-linux-gnueabihf-gcc}

MKSAPKG_URL="https://raw.githubusercontent.com/goldstar611/WesternDigital-MyCloud-Apps/a8cc42123f207dea8a3129082f71d774f231a168/MyCloudOS5_mksapkg"
MKSAPKG_SHA256="62340b1d0eb0433fffa7ceb1a5b6d4886e69b93e6e60297b2f984f5f3557e67a"
SIGN_KEY="Lidho.mdk3K3h"   # fixed key of the App SDK, used for apkg.sign (it is not a secret)

die() { echo "build.sh: $*" >&2; exit 1; }

case "$MODEL" in
    MyCloudEX2Ultra|WDMyCloudMirror|WDMyCloudEX2100|WDMyCloudEX4100|WDMyCloud|WDCloud) ;;
    MyCloudPR4100|MyCloudPR2100|WDMyCloudDL2100|WDMyCloudDL4100)
        die "$MODEL has an x86 CPU - this package contains ARM programs (see README.md)" ;;
    *) die "unknown model '$MODEL' (see the list in README.md)" ;;
esac
[ "$(uname -s)-$(uname -m)" = "Linux-x86_64" ] || die "WD's packaging tool only runs on 64-bit x86 Linux"
[ -n "${CLI_TARBALL:-}" ] || die "set CLI_TARBALL to the cryptomator-cli-armv7.tar.gz to include (see the top of this file)"
[ -f "$CLI_TARBALL" ] || die "not found: $CLI_TARBALL"
command -v "$CC" >/dev/null || die "ARM cross compiler '$CC' not found (Debian/Ubuntu: sudo apt install gcc-arm-linux-gnueabihf)"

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

# --- OpenSSL with Blowfish (see the pitfall in ../my-cloud-upgrade/README.md) -----------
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
    || die "openssl cannot use Blowfish (bf-cbc). Install the OpenSSL legacy provider."

# --- check the sources ------------------------------------------------------------------
[ -f "$SRC/apkg.rc" ] || die "missing $SRC/apkg.rc"
VERSION=$(sed -n 's/^Version:[[:space:]]*//p' "$SRC/apkg.rc" | tr -d '[:space:]')
[ -n "$VERSION" ] || die "no Version in apkg.rc"
grep -q "define('CV_VERSION', '$VERSION')" "$SRC/web/lib.php" || die "CV_VERSION in web/lib.php differs from apkg.rc ($VERSION)"
CRLF=$(grep -l $'\r' "$SRC"/*.sh "$SRC/apkg.rc" "$SRC"/web/*.php "$HERE"/helper/*.c 2>/dev/null || true)
[ -z "$CRLF" ] || die "Windows line endings (CRLF) found in: $(echo "$CRLF" | tr '\n' ' ')- they would break on the NAS"
for f in "$SRC"/web/*.php; do
    if command -v php >/dev/null 2>&1; then php -l "$f" >/dev/null || die "PHP syntax error in $f"; fi
done
for s in "$SRC"/*.sh; do sh -n "$s" || die "syntax error in $s"; done

# --- assemble the app in a scratch copy, so the source folder stays clean ----------------
cp -a "$SRC" "$WORK/$PKG"
rm -f "$WORK/$PKG/apkg.sign" "$WORK/$PKG/apkg.xml"
rm -rf "$WORK/$PKG/bin" "$WORK/$PKG/cryptomator-cli"
mkdir -p "$WORK/$PKG/bin"
# cm-run: static, so it does not depend on the firmware's C library; 64 KB segment alignment for the NAS's
# 32 KB memory pages
"$CC" -Os -Wall -Wextra -Werror -static -Wl,-z,max-page-size=65536 -o "$WORK/$PKG/bin/cm-run" "$HERE/helper/cm-run.c"
"${CC%gcc}strip" "$WORK/$PKG/bin/cm-run" 2>/dev/null || true
file "$WORK/$PKG/bin/cm-run" 2>/dev/null | grep -q "ARM" || die "cm-run was not built for ARM"
# cm-yk: the YubiKey helper (HMAC-SHA1 challenge-response), built the same way
"$CC" -Os -Wall -Wextra -Werror -static -Wl,-z,max-page-size=65536 -o "$WORK/$PKG/bin/cm-yk" "$HERE/helper/cm-yk.c"
"${CC%gcc}strip" "$WORK/$PKG/bin/cm-yk" 2>/dev/null || true
file "$WORK/$PKG/bin/cm-yk" 2>/dev/null | grep -q "ARM" || die "cm-yk was not built for ARM"
tar -xzf "$CLI_TARBALL" -C "$WORK/$PKG"
[ -x "$WORK/$PKG/cryptomator-cli/cryptomator-cli" ] || die "$CLI_TARBALL does not contain cryptomator-cli/cryptomator-cli"
unzip -l "$WORK/$PKG/cryptomator-cli/mods/"cryptomator-cli-*.jar 2>/dev/null | grep -q "org/cryptomator/cli/NasMount.class" \
    || die "$CLI_TARBALL has no nas-mount command - build it from YoNevelt/cryptomator-cli with build_linux_armv7.sh"
CLI_VERSION=$(sed -n 's/.*-Dorg.cryptomator.cli.version=\([^ ]*\).*/\1/p' "$WORK/$PKG/cryptomator-cli/cryptomator-cli")
rm -f "$WORK/$PKG/cryptomator-cli/app-cds.jsa"
chmod 755 "$WORK/$PKG"/*.sh "$WORK/$PKG/bin/cm-run" "$WORK/$PKG/bin/cm-yk"
chmod 644 "$WORK/$PKG/apkg.rc" "$WORK/$PKG"/*.png "$WORK/$PKG"/web/*
( cd "$WORK/$PKG" && "$MKSAPKG" -E -s -m "$MODEL" ) > "$WORK/mksapkg.log" 2>&1 || { cat "$WORK/mksapkg.log"; die "mksapkg failed"; }

BIN=$(find "$WORK" -maxdepth 1 -name "${MODEL}_${PKG}_${VERSION}.bin*" | head -n 1)
[ -n "$BIN" ] || { cat "$WORK/mksapkg.log"; die "mksapkg did not create a package"; }

# --- verify the result ------------------------------------------------------------------
mkdir "$WORK/check"
tail -c +205 "$BIN" > "$WORK/check/app.tar.gz"          # 204-byte header, then a tar.gz
tar -xzf "$WORK/check/app.tar.gz" -C "$WORK/check"
SIGNED=$(openssl bf-cbc -d -md sha256 -k "$SIGN_KEY" -in "$WORK/check/$PKG/apkg.sign" 2>/dev/null || true)
[ "$SIGNED" = "$PKG" ] || die "apkg.sign is not valid (decrypts to '$SIGNED') - the NAS would refuse this package"
[ -x "$WORK/check/$PKG/cryptomator-cli/runtime/bin/java" ] || die "the package lost the execute permissions of the Java runtime"

mkdir -p "$DIST"
OUT="$DIST/${MODEL}_${PKG}_${VERSION}.bin"
cp "$BIN" "$OUT"
echo "Built $OUT"
echo "  model:   $MODEL"
echo "  version: $VERSION (CLI $CLI_VERSION)"
echo "  size:    $(du -h "$OUT" | cut -f1)"
echo "  sha256:  $(sha256sum "$OUT" | cut -d' ' -f1)"
