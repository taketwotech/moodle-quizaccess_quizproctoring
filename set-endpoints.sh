#!/usr/bin/env bash
#
# Point the plugin at a set of ProctorLink hosts.
#
# The plugin hardcodes three hosts, in PHP, in the AMD source, and again in the
# built AMD (which Moodle actually loads) and its sourcemap. Editing them by hand
# means five or more files and a stale build is easy to miss, so this does the
# whole set at once.
#
# It reads the current hosts out of the source rather than assuming what they
# are, then rewrites those exact strings everywhere. That makes it repeatable
# from any starting state: dev to prod, prod to local, local to dev.
#
#   ./set-endpoints.sh --stream dev-stream.proctorlink.com \
#                      --api app-dev.proctorlink.com \
#                      --validate proctor-automation-dev.taketwotechnologies.com
#
#   ./set-endpoints.sh --preset dev
#   ./set-endpoints.sh --preset prod
#   ./set-endpoints.sh --stream localhost:3000        # only the one you pass
#
# Pass --dry-run to see what would change without writing.

set -euo pipefail

cd "$(dirname "$0")"

STREAM=""
API=""
VALIDATE=""
DRYRUN=0

usage() {
    cat <<'EOF'
Usage: ./set-endpoints.sh [options]

  --stream HOST     LiveKit stream app  (student pip, teacher room)
  --api HOST        Dashboard API       (create, uninstall, getuserinfo, plan-details)
  --validate HOST   Image validation    (/validate)

  --preset dev      dev-stream.proctorlink.com / app-dev.proctorlink.com /
                    proctor-automation-dev.taketwotechnologies.com
  --preset prod     stream.proctorlink.com / api.proctorlink.com /
                    proctoring.taketwotechnologies.com
  --preset local    localhost:3000 for the stream, dev for the rest

  --dry-run         Show the changes without writing
  -h, --help        This message

Only the hosts you pass are changed. Give a bare host, with no scheme and no
trailing slash (localhost:3000 is fine).
EOF
}

apply_preset() {
    case "$1" in
        dev)
            STREAM="dev-stream.proctorlink.com"
            API="app-dev.proctorlink.com"
            VALIDATE="proctor-automation-dev.taketwotechnologies.com"
            ;;
        prod)
            STREAM="stream.proctorlink.com"
            API="api.proctorlink.com"
            VALIDATE="proctoring.taketwotechnologies.com"
            ;;
        local)
            STREAM="localhost:3000"
            API="app-dev.proctorlink.com"
            VALIDATE="proctor-automation-dev.taketwotechnologies.com"
            ;;
        *)
            echo "Unknown preset '$1'. Use dev, prod or local." >&2
            exit 1
            ;;
    esac
}

while [ $# -gt 0 ]; do
    case "$1" in
        --stream)   STREAM="$2"; shift 2 ;;
        --api)      API="$2"; shift 2 ;;
        --validate) VALIDATE="$2"; shift 2 ;;
        --preset)   apply_preset "$2"; shift 2 ;;
        --dry-run)  DRYRUN=1; shift ;;
        -h|--help)  usage; exit 0 ;;
        *) echo "Unknown option '$1'" >&2; usage; exit 1 ;;
    esac
done

if [ -z "$STREAM" ] && [ -z "$API" ] && [ -z "$VALIDATE" ]; then
    usage
    exit 1
fi

# A trailing slash or a scheme would be silently baked into the URLs.
for host in "$STREAM" "$API" "$VALIDATE"; do
    case "$host" in
        "") ;;
        http://*|https://*) echo "Give a bare host, without the scheme: $host" >&2; exit 1 ;;
        */*) echo "Give a bare host, without a path: $host" >&2; exit 1 ;;
    esac
done

SRC="amd/src/add_camera.js"
[ -f "$SRC" ] || { echo "Run this from the plugin directory ($SRC not found)." >&2; exit 1; }

# Read what is there now, so the script works from any starting state.
current_stream=$(grep -oE "var externalserver = 'https://[^']+'" "$SRC" \
                 | head -1 | sed -E "s@.*https://([^']+)'@\1@")
current_api=$(grep -rhoE "https://[^'\"]+/getuserinfo" classes/ \
              | head -1 | sed -E 's@https://([^/]+)/getuserinfo@\1@')
current_validate=$(grep -rhoE "https://[^'\"]+/validate" classes/ \
                   | head -1 | sed -E 's@https://([^/]+)/validate@\1@')

echo "Current:  stream=${current_stream:-?}  api=${current_api:-?}  validate=${current_validate:-?}"
echo "Target :  stream=${STREAM:-(unchanged)}  api=${API:-(unchanged)}  validate=${VALIDATE:-(unchanged)}"
echo

# PHP, the AMD source, and the built AMD plus its map. The built file is what
# Moodle loads, so leaving it out would make the change look like it did nothing.
# Built with a read loop rather than mapfile: macOS still ships bash 3.2.
FILES=()
while IFS= read -r f; do
    FILES+=("$f")
done < <(find . -type f \
    \( -name '*.php' -o -path './amd/src/*.js' -o -path './amd/build/*.js' -o -path './amd/build/*.map' \) \
    -not -path './.git/*' | sort)

changed=0
swap() {
    local from="$1" to="$2" label="$3"
    [ -n "$from" ] && [ -n "$to" ] && [ "$from" != "$to" ] || return 0
    local hits=0
    for f in "${FILES[@]}"; do
        if grep -qF "https://$from" "$f"; then
            hits=$((hits + 1))
            if [ "$DRYRUN" -eq 0 ]; then
                # Host only: paths after it are left alone.
                perl -pi -e "s{\Qhttps://$from\E}{https://$to}g" "$f"
            fi
            echo "  $label  $f"
        fi
    done
    [ "$hits" -gt 0 ] && changed=$((changed + hits))
    return 0
}

swap "$current_stream"   "$STREAM"   "stream  "
swap "$current_api"      "$API"      "api     "
swap "$current_validate" "$VALIDATE" "validate"

echo
if [ "$DRYRUN" -eq 1 ]; then
    echo "Dry run: $changed file(s) would change. Nothing written."
    exit 0
fi

if [ "$changed" -eq 0 ]; then
    echo "Nothing to do; already pointed there."
    exit 0
fi

echo "Rewrote $changed file(s)."
echo
echo "Verify:"
grep -rhoE "https://[a-z0-9.:-]+/(student|teacher|validate|create|uninstall|getuserinfo|plan-details)" \
    --include='*.php' --include='*.js' . 2>/dev/null | sort -u | sed 's/^/  /'
echo
echo "Purge Moodle caches so the rebuilt AMD is served."
