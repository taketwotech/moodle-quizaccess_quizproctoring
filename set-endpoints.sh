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
# The API host is one string. Rewriting it moves /getuserinfo, /create,
# /uninstall, /plan-details, /create-session and /end-session together.
# The dashboard host is separate: in prod the UI is app.proctorlink.com while
# the API is api.proctorlink.com. set-endpoints rewrites the dashboard constant
# before the API host swap so a shared app-dev host does not clobber it.
# The plan-details signing key is separate: it is not a host, so presets
# swap it on their own. Dev and local use the dev key; prod uses the prod key.
#
# Pass --dry-run to see what would change without writing.

set -euo pipefail

cd "$(dirname "$0")"

STREAM=""
API=""
DASHBOARD=""
VALIDATE=""
KEY=""
DRYRUN=0

# quizaccess_quizproctoring_get_signing_key() in lib.php. Shared by every
# install of that environment; it is not the site access or secret key.
DEV_SIGNING_KEY="6d82ba7b889b15cb76f1791b22d80235d539226a343d03e14fcf20d185dcc5f1"
PROD_SIGNING_KEY="4f1f573499732ee97f1c8b850cce55745d9c999dca8914f7a68407bdd3f804b8"

usage() {
    cat <<'EOF'
Usage: ./set-endpoints.sh [options]

  --stream HOST     LiveKit stream app  (student pip, teacher room)
  --api HOST        Dashboard API       (create, uninstall, getuserinfo, plan-details, create-session, end-session)
  --dashboard HOST  ProctorLink dashboard link next to Refresh now
  --validate HOST   Image validation    (/validate)

  --preset dev      dev-stream.proctorlink.com / app-dev.proctorlink.com /
                    dashboard app-dev.proctorlink.com /
                    proctor-automation-dev.taketwotechnologies.com
                    and the dev signing key
  --preset prod     stream.proctorlink.com / api.proctorlink.com /
                    dashboard app.proctorlink.com /
                    proctoring.taketwotechnologies.com
                    and the prod signing key
  --preset local    localhost:3000 for the stream, dev API, dashboard, validate and signing key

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
            DASHBOARD="app-dev.proctorlink.com"
            VALIDATE="proctor-automation-dev.taketwotechnologies.com"
            KEY="$DEV_SIGNING_KEY"
            ;;
        prod)
            STREAM="stream.proctorlink.com"
            API="api.proctorlink.com"
            DASHBOARD="app.proctorlink.com"
            VALIDATE="proctoring.taketwotechnologies.com"
            KEY="$PROD_SIGNING_KEY"
            ;;
        local)
            STREAM="localhost:3000"
            API="app-dev.proctorlink.com"
            DASHBOARD="app-dev.proctorlink.com"
            VALIDATE="proctor-automation-dev.taketwotechnologies.com"
            KEY="$DEV_SIGNING_KEY"
            ;;
        *)
            echo "Unknown preset '$1'. Use dev, prod or local." >&2
            exit 1
            ;;
    esac
}

while [ $# -gt 0 ]; do
    case "$1" in
        --stream)    STREAM="$2"; shift 2 ;;
        --api)       API="$2"; shift 2 ;;
        --dashboard) DASHBOARD="$2"; shift 2 ;;
        --validate)  VALIDATE="$2"; shift 2 ;;
        --preset)    apply_preset "$2"; shift 2 ;;
        --dry-run)   DRYRUN=1; shift ;;
        -h|--help)   usage; exit 0 ;;
        *) echo "Unknown option '$1'" >&2; usage; exit 1 ;;
    esac
done

# A bare --api for a known environment picks up that environment's signing key
# and matching dashboard host when --dashboard was not given.
# An explicit preset already set KEY / DASHBOARD.
if [ -z "$KEY" ]; then
    case "$API" in
        app-dev.proctorlink.com) KEY="$DEV_SIGNING_KEY" ;;
        api.proctorlink.com)     KEY="$PROD_SIGNING_KEY" ;;
    esac
fi
if [ -z "$DASHBOARD" ]; then
    case "$API" in
        app-dev.proctorlink.com) DASHBOARD="app-dev.proctorlink.com" ;;
        api.proctorlink.com)     DASHBOARD="app.proctorlink.com" ;;
    esac
fi

if [ -z "$STREAM" ] && [ -z "$API" ] && [ -z "$DASHBOARD" ] && [ -z "$VALIDATE" ] && [ -z "$KEY" ]; then
    usage
    exit 1
fi

# A trailing slash or a scheme would be silently baked into the URLs.
for host in "$STREAM" "$API" "$DASHBOARD" "$VALIDATE"; do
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
# One host covers plan-details, create-session and end-session as well as
# getuserinfo. Any of those lines is enough to find what is there now.
current_api=$(grep -rhoE "https://[^'\"]+/(getuserinfo|plan-details|create-session|end-session)" classes/ \
              | head -1 | sed -E 's@https://([^/]+)/.*@\1@')
current_dashboard=$(grep -oE "QUIZACCESS_QUIZPROCTORING_DASHBOARD_URL', 'https://[^']+'" lib.php \
                    | head -1 | sed -E "s@.*https://([^/]+)/?'@\1@")
current_validate=$(grep -rhoE "https://[^'\"]+/validate" classes/ \
                   | head -1 | sed -E 's@https://([^/]+)/validate@\1@')
current_key=$(awk '
    /function quizaccess_quizproctoring_get_signing_key/ { found = 1 }
    found && match($0, /[0-9a-fA-F]{64}/) { print substr($0, RSTART, RLENGTH); exit }
' lib.php)

echo "Current:  stream=${current_stream:-?}  api=${current_api:-?}  dashboard=${current_dashboard:-?}  validate=${current_validate:-?}  key=${current_key:-?}"
echo "Target :  stream=${STREAM:-(unchanged)}  api=${API:-(unchanged)}  dashboard=${DASHBOARD:-(unchanged)}  validate=${VALIDATE:-(unchanged)}  key=${KEY:-(unchanged)}"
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

# Same replacement as the hosts, for the signing key literal in lib.php.
swap_key() {
    local from="$1" to="$2"
    [ -n "$from" ] && [ -n "$to" ] && [ "$from" != "$to" ] || return 0
    local hits=0
    for f in "${FILES[@]}"; do
        if grep -qF "$from" "$f"; then
            hits=$((hits + 1))
            if [ "$DRYRUN" -eq 0 ]; then
                perl -pi -e "s{\Q$from\E}{$to}g" "$f"
            fi
            echo "  key      $f"
        fi
    done
    [ "$hits" -gt 0 ] && changed=$((changed + hits))
    return 0
}

# Dashboard URL lives only in QUIZACCESS_QUIZPROCTORING_DASHBOARD_URL. Rewrite
# that constant first so a later API host swap (app-dev -> api) cannot move it.
swap_dashboard() {
    local from="$1" to="$2"
    [ -n "$from" ] && [ -n "$to" ] && [ "$from" != "$to" ] || return 0
    if ! grep -qF "QUIZACCESS_QUIZPROCTORING_DASHBOARD_URL', 'https://$from" lib.php; then
        return 0
    fi
    changed=$((changed + 1))
    if [ "$DRYRUN" -eq 0 ]; then
        perl -pi -e "s{(QUIZACCESS_QUIZPROCTORING_DASHBOARD_URL',\s*')https://\Q$from\E/}{\${1}https://$to/}g" lib.php
    fi
    echo "  dashboard  lib.php"
    return 0
}

# Dashboard first: keeps app.proctorlink.com distinct from api.proctorlink.com.
swap_dashboard "$current_dashboard" "$DASHBOARD"
swap "$current_stream"   "$STREAM"   "stream  "
swap "$current_api"      "$API"      "api     "
swap "$current_validate" "$VALIDATE" "validate"
swap_key "$current_key"  "$KEY"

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
grep -rhoE "https://[a-z0-9.:-]+/(student|teacher|validate|create|uninstall|getuserinfo|plan-details|create-session|end-session)" \
    --include='*.php' --include='*.js' . 2>/dev/null | sort -u | sed 's/^/  /'
grep -oE "QUIZACCESS_QUIZPROCTORING_DASHBOARD_URL', 'https://[^']+'" lib.php \
    | sed -E "s@.*'(https://[^']+)'@  dashboard \1@"
awk '
    /function quizaccess_quizproctoring_get_signing_key/ { found = 1 }
    found && match($0, /[0-9a-fA-F]{64}/) { print "  signing key " substr($0, RSTART, RLENGTH); exit }
' lib.php
echo
echo "Purge Moodle caches so the rebuilt AMD is served."
