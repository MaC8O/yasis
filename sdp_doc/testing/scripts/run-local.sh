#!/usr/bin/env bash
# One local k6 run on a fresh copy of the scaled data:
#   run-local.sh <profile> <output name>
# Stops the load server, restores the snapshot, migrates, rebuilds the caches, starts the server,
# warms every page once (one user at a time), then runs the profile.
set -u
PROFILE=$1; NAME=$2
APP=D:/SDP/yasis-load; TOOLS=D:/SDP/tools; MYSQL=/c/xampp/mysql/bin/mysql.exe
HERE=$(cd "$(dirname "$0")" && pwd)
OUT=${OUT:-$HERE/../raw/k6}; FIXTURE=${FIXTURE:-$HERE/../raw/load-fixture.json}
powershell -NoProfile -Command "Get-Process httpd, php-cgi -ErrorAction SilentlyContinue | Where-Object { \$_.Path -like 'D:\laragon\*' } | Stop-Process -Force" >/dev/null 2>&1
$MYSQL -u root -e "DROP DATABASE IF EXISTS yasis_load; CREATE DATABASE yasis_load CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
gunzip -c $TOOLS/snapshots/yasis_load-scaled.sql.gz | $MYSQL -u root yasis_load
[ "$($MYSQL -u root -N -e 'SELECT @@global.in_predicate_conversion_threshold')" = 0 ] || { echo "set in_predicate_conversion_threshold = 0 first (environment-notes.md)"; exit 1; }
(cd $APP && php artisan migrate --force >/dev/null && php artisan optimize >/dev/null && rm -f storage/framework/views/*.php && : > storage/logs/laravel.log)
nohup /d/laragon/bin/apache/httpd-2.4.54-win64-VS16/bin/httpd.exe -f $TOOLS/apache-load/httpd.conf > /dev/null 2>&1 &
for i in $(seq 1 30); do curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:8081/up | grep -q 200 && break; sleep 1; done
K6=$TOOLS/k6/k6-v2.4.0-windows-amd64/k6.exe
$K6 run --quiet -e PROFILE=warmup -e BASE=http://127.0.0.1:8081 -e FIXTURE=$FIXTURE "$HERE/k6/mix.js" > /dev/null 2>&1
echo "warm-up done; laravel.log entries: $(grep -cE '^\[20' $APP/storage/logs/laravel.log)"
: > $APP/storage/logs/laravel.log
$K6 run --quiet --out csv=$OUT/$NAME.csv.gz -e PROFILE=$PROFILE -e BASE=http://127.0.0.1:8081 -e FIXTURE=$FIXTURE "$HERE/k6/mix.js" > $OUT/$NAME.txt 2>&1
echo "k6 exit $?"
grep -E '^\[20' $APP/storage/logs/laravel.log | cut -c1-200 | sed -E 's/^\[[^]]*\] //' | sort | uniq -c | sort -rn > $OUT/$NAME-laravel-errors.txt
echo "app errors: $(grep -cE '^\[20' $APP/storage/logs/laravel.log)"
