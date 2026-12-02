#!/bin/sh
# Custom Notification - sends one notification with the saved settings (Telegram or a custom web service).
#
#   cn-send.sh [--conf FILE] [--test] -m MESSAGE
#
# Called by the send_sms wrapper for every NAS alert, and by the settings page (Send test).
# Exit code 0 = sent. One line per attempt goes to the log (never the bot token or other secrets).
# Runs with BusyBox: needs sh, awk, sed, date, hostname or /etc/hostname, and curl.

APP_DIR=$(cd "$(dirname "$0")/.." && pwd)
NAS_PROG=$(dirname "$APP_DIR")
DATA="${CN_DATA:-$NAS_PROG/custom/customnotify}"
CONF="$DATA/notify.conf"
LOG="$DATA/notify.log"
TELEGRAM_API="${CN_TELEGRAM_API:-https://api.telegram.org}"   # test hook
TIMEOUT=20

MSG=""
TEST=0
while [ $# -gt 0 ]; do
    case "$1" in
        --conf) CONF=$2; shift ;;
        --test) TEST=1 ;;
        -m) MSG=$2; shift ;;
    esac
    shift
done

log() {
    mkdir -p "$DATA" 2>/dev/null
    echo "$(date '+%Y-%m-%d %H:%M:%S') $*" >> "$LOG"
    # keep the log short: the last 300 lines
    if [ "$(wc -l < "$LOG" 2>/dev/null)" -gt 400 ] 2>/dev/null; then
        tail -n 300 "$LOG" > "$LOG.tmp" && mv "$LOG.tmp" "$LOG"
    fi
}

# defaults, then the settings file (written by the settings page, shell-quoted)
mode=sms
format='{host}: {message}'
tg_token=''
tg_chats=''
tg_silent=no
cu_method=POST
cu_url=''
cu_type=text
cu_body='{text}'
cu_headers=''
[ -f "$CONF" ] && . "$CONF"

host=$(hostname 2>/dev/null)
[ -n "$host" ] || host=$(cat /etc/hostname 2>/dev/null)
[ -n "$host" ] || host=NAS
[ -n "$MSG" ] || MSG="This is a test."
short=$(printf '%s' "$MSG" | tr '\n\r' '  ' | cut -c1-80)
what=$( [ "$TEST" = 1 ] && echo "test" || echo "alert" )

# render TEMPLATE ENCODING: replaces {text} {message} {host} {date} in the template, each value encoded as
# raw | url | json. Values travel through the environment, so no quoting problems.
render() {
    CN_T="$1" CN_E="$2" CN_TEXT="$TEXT" CN_MSG="$MSG" CN_HOST="$host" CN_DATE="$(date '+%Y-%m-%d %H:%M:%S')" \
    LC_ALL=C awk 'BEGIN {
        for (i = 0; i < 256; i++) ord[sprintf("%c", i)] = i
        t = ENVIRON["CN_T"]; e = ENVIRON["CN_E"]
        t = rep(t, "{text}", enc(ENVIRON["CN_TEXT"], e))
        t = rep(t, "{message}", enc(ENVIRON["CN_MSG"], e))
        t = rep(t, "{host}", enc(ENVIRON["CN_HOST"], e))
        t = rep(t, "{date}", enc(ENVIRON["CN_DATE"], e))
        printf "%s", t
    }
    function rep(s, from, to,    out, i) {
        out = ""
        while ((i = index(s, from)) > 0) { out = out substr(s, 1, i - 1) to; s = substr(s, i + length(from)) }
        return out s
    }
    function enc(s, how,    out, i, c, n) {
        if (how == "raw") return s
        out = ""
        for (i = 1; i <= length(s); i++) {
            c = substr(s, i, 1); n = ord[c]
            if (how == "url") {
                if (c ~ /[A-Za-z0-9._~-]/) out = out c; else out = out sprintf("%%%02X", n)
            } else {   # json string content
                if (c == "\\") out = out "\\\\"
                else if (c == "\"") out = out "\\\""
                else if (c == "\n") out = out "\\n"
                else if (c == "\r") out = out "\\r"
                else if (c == "\t") out = out "\\t"
                else if (n < 32) out = out sprintf("\\u%04x", n)
                else out = out c
            }
        }
        return out
    }'
}

TEXT=""
TEXT=$(render "$format" raw)
[ -n "$TEXT" ] || TEXT="$MSG"

TMP=$(mktemp -d /tmp/cn-send.XXXXXX 2>/dev/null) || TMP=/tmp/cn-send.$$
mkdir -p "$TMP"
trap 'rm -rf "$TMP"' EXIT

# runs curl with the arguments given; sets CODE (HTTP status) and RESP (start of the answer)
http() {
    CODE=$(curl -sS -m "$TIMEOUT" -o "$TMP/resp" -w '%{http_code}' "$@" 2>"$TMP/err")
    RC=$?
    RESP=$(head -c 300 "$TMP/resp" 2>/dev/null | tr '\n\r' '  ')
    [ $RC -eq 0 ] || RESP="curl error $RC: $(head -c 200 "$TMP/err" | tr '\n' ' ')"
    [ $RC -eq 0 ] && [ "$CODE" -ge 200 ] 2>/dev/null && [ "$CODE" -lt 300 ] 2>/dev/null
}

case "$mode" in
telegram)
    if [ -z "$tg_token" ] || [ -z "$tg_chats" ]; then
        log "FAIL telegram $what: bot token or chat ID missing"
        exit 2
    fi
    fails=0
    sent=0
    for chat in $(printf '%s' "$tg_chats" | tr ',;' '  '); do
        set -- --data-urlencode "chat_id=$chat" --data-urlencode "text=$TEXT"
        [ "$tg_silent" = yes ] && set -- "$@" --data-urlencode "disable_notification=true"
        if http "$@" "$TELEGRAM_API/bot$tg_token/sendMessage" && printf '%s' "$RESP" | grep -q '"ok":true'; then
            sent=$((sent + 1))
        else
            fails=$((fails + 1))
            log "FAIL telegram $what to $chat: HTTP $CODE $RESP"
        fi
    done
    [ $sent -gt 0 ] && log "OK   telegram $what to $sent chat(s): $short"
    [ $fails -eq 0 ] && [ $sent -gt 0 ]
    exit $?
    ;;
custom)
    if [ -z "$cu_url" ]; then
        log "FAIL custom $what: no URL"
        exit 2
    fi
    url=$(render "$cu_url" url)
    set -- -X "$cu_method"
    # headers: one per line, placeholders as plain text (line breaks removed)
    TEXT_SAVE=$TEXT
    TEXT=$(printf '%s' "$TEXT" | tr '\n\r' '  ')
    MSG_SAVE=$MSG
    MSG=$(printf '%s' "$MSG" | tr '\n\r' '  ')
    render "$cu_headers" raw > "$TMP/headers"
    TEXT=$TEXT_SAVE
    MSG=$MSG_SAVE
    while IFS= read -r h || [ -n "$h" ]; do
        h=$(printf '%s' "$h" | tr -d '\r')
        [ -n "$h" ] && set -- "$@" -H "$h"
    done < "$TMP/headers"
    if [ "$cu_method" != GET ]; then
        case "$cu_type" in
            json) render "$cu_body" json > "$TMP/body"; set -- "$@" -H "Content-Type: application/json" ;;
            form) render "$cu_body" url > "$TMP/body"
                  # in form bodies "=" and "&" written in the template separate the fields; only values are encoded
                  set -- "$@" -H "Content-Type: application/x-www-form-urlencoded" ;;
            *)    render "$cu_body" raw > "$TMP/body"; set -- "$@" -H "Content-Type: text/plain; charset=utf-8" ;;
        esac
        set -- "$@" --data-binary "@$TMP/body"
    fi
    if http "$@" "$url"; then
        log "OK   custom $what (HTTP $CODE): $short"
        exit 0
    fi
    log "FAIL custom $what: HTTP $CODE $RESP"
    exit 1
    ;;
*)
    log "FAIL $what: mode is \"$mode\" - nothing to send here (SMS goes through the NAS's own send_sms)"
    exit 2
    ;;
esac
