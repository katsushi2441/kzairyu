<?php
/**
 * Kurage 在留管理台帳 — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし）。
 *
 * サーバーに置いた kzairyu.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI は読むだけ＋下書き：概要、期限、外国人材（在留カードの番号は末尾4けた）、定期的な面談（中身は渡さない）、月次の報告、期限のお知らせのメールの下書き（送らない）、制度の決まり。
 * 登録・変更・削除はできない（決めるのは人）。
 *
 * サーバー側の準備: kzairyu_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('ZR_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add kzairyu \
 *     -e KZAIRYU_URL=https://example.co.jp/zairyu/kzairyu.php \
 *     -e KZAIRYU_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/kzairyu_mcp.php
 *
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = getenv('KZAIRYU_URL') ?: '';
$TOKEN = getenv('KZAIRYU_TOKEN') ?: '';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KZAIRYU_URL と KZAIRYU_TOKEN を環境変数で渡してください。\n例: claude mcp add kzairyu -e KZAIRYU_URL=https://example.co.jp/zairyu/kzairyu.php -e KZAIRYU_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KZAIRYU_URL は https:// で指定してください（合言葉と台帳の情報が平文で流れるため）。\n");
    exit(1);
}

function zr_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KZAIRYU-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KZAIRYU_URL が kzairyu.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$co = ['type' => 'integer', 'description' => '取引先の番号（zr_summary の companies の id）'];
$mo = ['type' => 'string', 'description' => '年月（例 2026-12）。省くと今月'];
$TOOLS = [
    ['name' => 'zr_summary', 'description' => '概要：取引先の一覧（id・名前・取引の形）、在籍中の外国人材の数、期限が過ぎた・近い件数、申請中の数、更新の受付の目安が始まったのに申請の記録が無い数、届出がまだの数、確かめたいことの数。', 'inputSchema' => $S([])],
    ['name' => 'zr_due', 'description' => '期限の一覧：在留期間の満了（受付の目安・申請中なら特例期間の目安）、在留カードの有効期間、定期的な面談（3か月に1回以上）、届出がまだの出来事（14日以内・外国人雇用状況届出）、定期届出（5月31日）、資格外活動などの確かめたいこと。取引先で絞れる。', 'inputSchema' => $S(['company_id' => $co])],
    ['name' => 'zr_workers', 'description' => '外国人材：氏名・在留資格・国籍・在留カードの番号の末尾4けた・雇っている会社・支援の有無と、期限と確かめたいこと（生年月日と住居地は渡さない）。', 'inputSchema' => $S(['company_id' => $co])],
    ['name' => 'zr_interviews', 'description' => '定期的な面談の記録（月ごと）：日・相手・方法・面談した人・問題の有無（聞いた中身は渡さない）。', 'inputSchema' => $S(['company_id' => $co, 'month' => $mo])],
    ['name' => 'zr_report', 'description' => '月次の報告（取引先・月ごと）：翌月末までの期限、更新・変更の申請、届出、この月の面談の数、確かめたいこと。', 'inputSchema' => $S(['company_id' => $co, 'month' => $mo], ['company_id'])],
    ['name' => 'zr_draft_notice', 'description' => '取引先に送る「在留期限・届出のお知らせ」のメールの下書き（件名と本文）を作る。送らない・台帳は変えない。人が確かめてから送る。', 'inputSchema' => $S(['company_id' => $co], ['company_id'])],
    ['name' => 'zr_rules', 'description' => '制度の決まり：更新の受付（満了の3か月前）・特例期間（2か月）・届出の14日・外国人雇用状況届出の期限・定期的な面談（3か月）・定期届出（5月31日）・資格外活動（週28時間）と、確かめた法令の版・公表ページ。', 'inputSchema' => $S([])],
];
$MAP = ['zr_summary' => 'summary', 'zr_due' => 'due', 'zr_workers' => 'workers', 'zr_interviews' => 'interviews', 'zr_report' => 'report', 'zr_draft_notice' => 'draft_notice', 'zr_rules' => 'rules'];

function reply($id, array $result): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }
function reply_err($id, int $code, string $msg): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $msg]], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') { continue; }
    $m = json_decode($line, true);
    if (!is_array($m)) { reply_err(null, -32700, 'Parse error'); continue; }
    $id = $m['id'] ?? null;
    $method = (string)($m['method'] ?? '');
    if ($id === null) { continue; }   // 通知（notifications/initialized など）には返事をしない
    switch ($method) {
        case 'initialize':
            reply($id, ['protocolVersion' => (string)($m['params']['protocolVersion'] ?? '2025-06-18'), 'capabilities' => ['tools' => new stdClass()],
                'serverInfo' => ['name' => 'kzairyu', 'version' => '0.1.0'],
                'instructions' => 'Kurage 在留管理台帳（人材派遣会社・登録支援機関が、取引先ごとに外国人材の在留期限・届出・定期面談を管理する台帳）を読む窓口です。期限の近いもの・届出の漏れを洗い出す、取引先ごとの月次の報告を読む、期限のお知らせのメールの下書きを作る、に使ってください。読むだけで、登録・変更・削除と送信はできません。期限は目安で、申請と届出をするのは法令で決まった人です。在留カードの番号は末尾4けただけ、面談の中身と生年月日・住居地は渡しません。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name])) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この機能は使えません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = zr_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
