#!/usr/bin/env bash
# 配布用の zip を作る。中の並びは repo と同じ（public/・data/・docs/・tests/・scripts/）なので、README の書き方のまま読め、試験も zip の中で動く。
# 合言葉・データ・デモの設定と見本・取ってきた条文（outputs/）は入れない。
set -euo pipefail
cd "$(dirname "$0")/.."
out=outputs/kurage-zairyu.zip; tmp=$(mktemp -d); d="$tmp/kurage-zairyu"
mkdir -p "$d/public" "$d/data" "$d/docs" "$d/tests" "$d/scripts"
cp public/kzairyu.php public/kzairyu_seido.php public/kzairyu_print.php public/kzairyu_mcp.php public/kzairyu_config.php.example public/kzairyu-mascot.png public/.htaccess "$d/public/"
cp README.md LICENSE "$d/"
cp data/NOTICE.md "$d/data/"
cp docs/01_setup.md docs/02_ai_mcp.md "$d/docs/"
cp tests/logic_cli.php tests/verify_egov.py tests/serve_local.sh tests/e2e.py "$d/tests/"
cp scripts/egov_fetch.py scripts/egov_text.py scripts/egov_show.py scripts/egov_find.py "$d/scripts/"
mkdir -p "$d/demo/demo_seed"; cp demo/demo_seed/seed.php demo/demo_seed/.htaccess "$d/demo/demo_seed/"; cp demo/index.php "$d/demo/"   # 試験（logic_cli.php demo・serve_local.sh）が見本を使う。架空のデータだけ
for f in public/kzairyu.php public/kzairyu_seido.php public/kzairyu_print.php public/kzairyu_mcp.php demo/demo_seed/seed.php demo/index.php; do php -l "$d/$f" >/dev/null; done
[ ! -e "$d/public/kzairyu_config.php" ] && [ ! -e "$d/public/kzairyu_data" ] && [ ! -e "$d/demo/kzairyu_config.php" ] || { echo "設定かデータが混ざった。止める" >&2; exit 1; }
if find "$d" -name '*.sqlite*' -o -name '.env' | grep -q .; then echo "データベースか .env が混ざった。止める" >&2; exit 1; fi
if grep -rqE 'sk-[A-Za-z0-9]{20}|ZR_API_TOKEN'"'"', *'"'"'[0-9a-f]{16}' "$d"; then echo "鍵らしい文字がある。止める" >&2; exit 1; fi
( cd "$d" && php tests/logic_cli.php >/dev/null && php tests/logic_cli.php demo >/dev/null && rm -rf outputs ) || { echo "zip の中で試験が通らない。止める" >&2; exit 1; }
rm -f "$out"; (cd "$tmp" && zip -qr - kurage-zairyu) > "$out"; rm -rf "$tmp"
unzip -l "$out" | tail -3
