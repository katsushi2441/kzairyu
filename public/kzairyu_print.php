<?php
/**
 * Kurage 在留管理台帳 — 印刷（独自の書式。出入国在留管理庁の参考様式ではない。届出・定期面談報告書は所定の様式で作る）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
function zr_print_head(string $title, string $size): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
    if (!ZR_DEMO) header('X-Robots-Tag: noindex');
    $land = str_contains($size, 'landscape');
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . (!ZR_DEMO ? '<meta name="robots" content="noindex">' : '') . '<title>' . h($title) . '</title><style>'
       . '@page{size:' . $size . ';margin:10mm}*{box-sizing:border-box}body{margin:0;font-family:"Hiragino Mincho ProN","Yu Mincho","Noto Serif JP","Noto Sans JP",serif;color:#000;font-size:9.5pt;line-height:1.45;background:#e9edf2}'
       . '.sheet{background:#fff;max-width:' . ($land ? '277mm' : '190mm') . ';margin:12px auto;padding:9mm;box-shadow:0 1px 4px rgba(0,0,0,.15)}h1{font-size:14pt;text-align:center;margin:0 0 3mm;letter-spacing:.08em}h2{font-size:11pt;margin:4mm 0 2mm}'
       . 'table{border-collapse:collapse;width:100%;margin:0 0 3mm}th,td{border:1px solid #000;padding:1.2mm 1.6mm;vertical-align:top;text-align:left;word-break:break-word}th{background:#f0f0f0;font-weight:700;font-size:8.5pt}td.n{text-align:right;white-space:nowrap}td.d{white-space:nowrap}p{margin:0 0 1.5mm}ul{margin:0 0 2mm;padding-left:5mm}'
       . '.meta{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;font-size:9pt;margin:0 0 2mm}.foot{font-size:8pt;color:#333;margin-top:3mm}.bar{max-width:' . ($land ? '277mm' : '190mm') . ';margin:10px auto 0;display:flex;gap:8px;font-family:sans-serif}.bar button,.bar a{font-size:14px;padding:7px 14px;border-radius:8px;border:1px solid #1f6f78;background:#fff;color:#16535a;text-decoration:none;cursor:pointer}'
       . '.sign{display:flex;gap:4mm;justify-content:flex-end;margin-top:3mm}.sign div{border:1px solid #000;width:24mm;height:18mm;font-size:8pt;text-align:center;padding-top:1mm}'
       . '@media print{body{background:#fff}.sheet{box-shadow:none;margin:0;padding:0;max-width:none}.bar{display:none}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}}'
       . '@media(max-width:760px){.sheet{padding:4mm;margin:6px;overflow-x:auto}.sheet table{min-width:640px}}'
       . '</style></head><body><div class="bar"><button onclick="print()">印刷する</button><a href="' . h(zr_u()) . '">台帳に戻る</a></div>';
}
function zr_print_foot(): void { echo '</body></html>'; }
function zr_page_print(): void
{
    $f = (string)($_GET['f'] ?? ''); $co = (int)($_GET['co'] ?? 0); $c = zr_get('companies', $co); $ym = zr_month((string)($_GET['m'] ?? ''));
    if ($f === 'due') { zr_print_due($c); return; }
    if ($f === 'workers') { zr_print_workers($c); return; }
    if ($f === 'interviews') { zr_print_interviews($c, $ym); return; }
    if (!$c) { zr_404('取引先を選んでください'); return; }
    if ($f === 'report') { zr_print_report($c, $ym); return; }
    zr_404();
}
/** 月次の報告（A4 縦）。取引先に渡す。在留カードの番号は載せない。 */
function zr_print_report(array $c, string $ym): void
{
    zr_print_head('月次の報告｜' . $c['name'] . '｜' . ZR_NAME, 'A4');
    echo '<div class="sheet"><h1>外国人材の在留管理　月次の報告</h1><div class="meta"><span>' . h($c['name']) . ' 御中</span><span>' . h(zr_month_label($ym)) . '分</span><span>' . h(ZR_ORG_NAME) . '・作った日 ' . h(zr_wareki(zr_today())) . '</span></div>'
       . zr_report_html($c, zr_report((int)$c['id'], $ym))
       . '<p class="foot">期限は、台帳の記録と、条文・出入国在留管理庁の公表ページで確かめた日数・月数から出した目安です。特定技能の随時届出・定期届出は特定技能所属機関（特定技能の人を雇う会社）が、外国人雇用状況届出は外国人材を雇う事業主が、所属機関・住居地の届出はご本人が行います。日付は在留カードでもご確認ください。</p><div class="sign"><div>作成</div><div>確認</div><div>受領</div></div></div>';
    zr_print_foot();
}
function zr_print_due(?array $c): void
{
    zr_print_head('期限の一覧｜' . ZR_NAME, 'A4');
    echo '<div class="sheet"><h1>外国人材の期限の一覧</h1><div class="meta"><span>' . h($c ? $c['name'] : 'すべての取引先') . '</span><span>' . h(ZR_ORG_NAME) . '</span><span>印刷した日 ' . h(zr_wareki(zr_today())) . '</span></div>' . zr_due_tables(zr_dues($c ? (int)$c['id'] : null), !$c, zr_not_applied($c ? (int)$c['id'] : null)) . '</div>';
    zr_print_foot();
}
/** 外国人材の一覧（A4 横）。在留カードの番号は末尾4けた。 */
function zr_print_workers(?array $c): void
{
    $ws = zr_all('SELECT * FROM workers WHERE ' . zr_active('left_on') . ($c ? ' AND company_id = ' . (int)$c['id'] : '') . ' ORDER BY company_id, name');
    zr_print_head('外国人材の一覧｜' . ZR_NAME, 'A4 landscape');
    echo '<div class="sheet"><h1>外国人材の一覧</h1><div class="meta"><span>' . h($c ? $c['name'] : 'すべての取引先') . '・' . count($ws) . '人</span><span>' . h(ZR_ORG_NAME) . '</span><span>印刷した日 ' . h(zr_wareki(zr_today())) . '</span></div><table><tr>' . ($c ? '' : '<th>取引先</th>') . '<th>氏名</th><th>国籍・地域</th><th>在留資格</th><th>在留期間の満了</th><th>在留カード</th><th>雇入れ・受入れ</th><th>業務の内容</th><th>支援</th></tr>';
    foreach ($ws as $w) echo '<tr>' . ($c ? '' : '<td>' . h(zr_name('companies', (int)$w['company_id'])) . '</td>') . '<td>' . h($w['name']) . '</td><td>' . h($w['nationality']) . '</td><td>' . h(zr_status_name((string)$w['status'])) . '<br>' . h($w['status_note']) . '</td><td class="d">' . h($w['period_until']) . (zr_pending((int)$w['id']) ? '<br>申請中' : '') . '</td><td class="d">' . h(zr_mask((string)$w['card_no'])) . ($w['card_until'] !== '' ? '<br>' . h($w['card_until']) : '') . '</td><td class="d">' . h($w['hire_on']) . '</td><td>' . h($w['job']) . '</td><td>' . ((int)$w['support'] ? '当社' : '') . '</td></tr>';
    echo '</table></div>';
    zr_print_foot();
}
/** その月の定期的な面談の記録（A4 横）。社内の控え（出入国在留管理庁の定期面談報告書は参考様式で作る）。 */
function zr_print_interviews(?array $c, string $ym): void
{
    $is = zr_all('SELECT * FROM interviews WHERE held_on >= ? AND held_on <= ?' . ($c ? ' AND company_id = ' . (int)$c['id'] : '') . ' ORDER BY company_id, held_on', array($ym . '-01', zr_month_end($ym)));
    zr_print_head('定期的な面談の記録｜' . ZR_NAME, 'A4 landscape');
    echo '<div class="sheet"><h1>定期的な面談の記録（社内の控え）</h1><div class="meta"><span>' . h($c ? $c['name'] : 'すべての取引先') . '・' . h(zr_month_label($ym)) . '・' . count($is) . '件</span><span>' . h(ZR_ORG_NAME) . '</span><span>印刷した日 ' . h(zr_wareki(zr_today())) . '</span></div><table><tr><th>面談した日</th>' . ($c ? '' : '<th>取引先</th>') . '<th>外国人材</th><th>相手</th><th>方法</th><th>面談した人</th><th>言語</th><th>問題</th><th>聞いたこと・相談</th><th>対応・通報</th></tr>';
    foreach ($is as $i) echo '<tr><td class="d">' . h($i['held_on']) . '</td>' . ($c ? '' : '<td>' . h(zr_name('companies', (int)$i['company_id'])) . '</td>') . '<td>' . h(zr_name('workers', (int)$i['worker_id'])) . '</td><td>' . h(zr_targets()[$i['target']] ?? '') . ($i['boss_name'] !== '' ? '<br>' . h($i['boss_name']) : '') . '</td><td>' . h(zr_methods()[$i['method']] ?? '') . '</td><td>' . h($i['interviewer']) . '</td><td>' . h($i['lang']) . '</td><td>' . ($i['problem'] === 'yes' ? 'あり' : 'なし') . '</td><td>' . nl2br(h($i['content'])) . '</td><td>' . nl2br(h($i['action'])) . '</td></tr>';
    if (!$is) echo '<tr><td colspan="10">この月の記録はありません。</td></tr>';
    echo '</table><p class="foot">定期的な面談は、本人と監督する立場の人のそれぞれと3か月に1回以上（１号特定技能外国人支援に関する運用要領）。出入国在留管理庁に出す定期面談報告書は、所定の参考様式で作ってください。支援の状況に係る文書は、特定技能雇用契約の終了の日から1年以上備えて置きます（特定技能基準省令 第2条第2項第3号）。</p><div class="sign"><div>支援責任者</div><div>確認</div></div></div>';
    zr_print_foot();
}
