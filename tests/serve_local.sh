#!/usr/bin/env bash
# 手元で画面を試す: tests/serve_local.sh ポート [demo]
# ポートは決める前に ss -ltn で空きを確かめる（18300番台→18400番台の空きの最若番号）。常駐させない。試験が終わったら止める。
# outputs/local/ に public の写し（シンボリックリンク）と試験用の設定を置いて php -S で開く。データは outputs/local/kzairyu_data（demo のときは outputs/local_demo/）
set -euo pipefail
cd "$(dirname "$0")/.."
port=${1:?ポート}; d=outputs/local${2:+_$2}; mkdir -p "$d"
for f in kzairyu.php kzairyu_seido.php kzairyu_print.php kzairyu-mascot.png; do ln -sf "$PWD/public/$f" "$d/$f"; done
ln -sfn "$PWD/demo/demo_seed" "$d/demo_seed"
ln -sf "$PWD/demo/index.php" "$d/index.php"
[ -f outputs/kzairyu-ogp.png ] && ln -sf "$PWD/outputs/kzairyu-ogp.png" "$d/kzairyu-ogp.png"
if [ "${2:-}" = demo ]; then
  printf "<?php\ndefine('ZR_DEMO', true);\ndefine('ZR_ORG_NAME', 'くらげ人材サービス（デモ・架空）');\n" > "$d/kzairyu_config.php"
else
  printf "<?php\ndefine('ZR_API_TOKEN', 'testtoken123');\ndefine('ZR_PASS', 'localtest');\ndefine('ZR_ORG_NAME', '試験人材サービス株式会社');\n" > "$d/kzairyu_config.php"
fi
exec php -S 127.0.0.1:$port -t "$d"
