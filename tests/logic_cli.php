<?php
/**
 * 期限・届出・面談・定期届出・MCP の計算の試験（今日を 2026-12-23 に固定）。
 *   php tests/logic_cli.php          … 計算の試験（outputs/test_logic/ に試験用のデータベースを作り直す）
 *   php tests/logic_cli.php demo     … デモの見本が思ったとおりに出るか（本当の今日で）
 */
$demo = ($argv[1] ?? '') === 'demo';
$dir = __DIR__ . '/../outputs/test_logic' . ($demo ? '_demo' : '');
if (is_dir($dir)) { foreach (glob($dir . '/{,.}[!.,!..]*', GLOB_BRACE) as $f) is_dir($f) ? array_map('unlink', glob($f . '/*')) && rmdir($f) : unlink($f); }
@mkdir($dir, 0700, true);
if (!$demo) define('ZR_TODAY', '2026-12-23');
define('ZR_DATA_DIR', $dir); define('ZR_ORG_NAME', '試験人材サービス'); define('ZR_PASS', 'x');
require __DIR__ . '/../public/kzairyu.php';
$bad = array(); $n = 0;
function t(string $what, $got, $want): void { global $bad, $n; $n++; $ok = $got === $want; echo ($ok ? '  OK  ' : '  NG  ') . $what . ': ' . json_encode($got, JSON_UNESCAPED_UNICODE) . ($ok ? '' : '（答え ' . json_encode($want, JSON_UNESCAPED_UNICODE) . '）') . "\n"; if (!$ok) $bad[] = $what; }

if ($demo) {
    require __DIR__ . '/../demo/demo_seed/seed.php';
    zr_demo_seed_run(zr_db());
    $d = zr_dues(); $lv = fn(string $name, string $what) => array_values(array_map(fn($x) => $x['lv'], array_filter($d['workers'], fn($x) => $x['w']['name'] === $name && str_starts_with($x['what'], $what))));
    t('見本：取引先3社', (int)zr_one('SELECT COUNT(*) n FROM companies')['n'], 3);
    t('見本：在留期間を過ぎた人（SANGO ICHIRO）', $lv('SANGO ICHIRO（架空）', 'period'), array('over'));
    t('見本：申請中で特例期間の目安が出る（MIHON TARO）', $lv('MIHON TARO（架空）', 'period'), array('pending'));
    t('見本：受付の目安が始まって申請の記録が無いのは MIHON HANAKO', array_map(fn($w) => $w['name'], zr_not_applied()), array('MIHON HANAKO（架空）'));
    t('見本：面談が過ぎた（KURAGE JIRO 本人）', $lv('KURAGE JIRO（架空）', 'mendan_self'), array('over'));
    t('見本：オンラインばかりで対面が1年ない（KURAGE MIKA）', $lv('KURAGE MIKA（架空）', 'taimen'), array('over'));
    t('見本：退職した人の受入れ困難の届出がまだ（取引先から）', count(array_filter($d['events'], fn($x) => $x['e']['kind'] === 'konnan' && $x['e']['reported_by'] === 'company')), 1);
    t('見本：家族滞在の人に資格外活動の確かめ2つ', count(array_filter($d['issues'], fn($x) => $x['w']['name'] === 'HITODE YUI（架空）')), 2);
    t('見本：永住者の在留カードの有効期間が近い', $lv('HITODE KEN（架空）', 'card'), array('near'));
    t('見本：在留カードの番号は架空の形', (bool)preg_match('/^ZZ\d{8}ZZ$/', (string)zr_one('SELECT card_no FROM workers LIMIT 1')['card_no']), true);
    echo $bad ? "\nNG " . count($bad) . '/' . $n . "\n" : "\nすべて OK（{$n}件）\n"; exit($bad ? 1 : 0);
}

echo "■ 日付\n";
t('令和9年1月10日', zr_date('令和9年1月10日'), '2027-01-10');
t('R8.4.1', zr_date('R8.4.1'), '2026-04-01');
t('2026/2/30 は読めない', zr_date('2026/2/30'), '');
t('月末の足し算 1/31+1か月', zr_add_months('2027-01-31', 1), '2027-02-28');
t('在留カードの番号は末尾4けた', zr_mask('AB12345678CD'), '＊＊＊＊＊＊＊＊78CD');

echo "■ 在留期間の更新と特例期間（入管法 第20条第6項・第21条、出入国在留管理庁の公表）\n";
t('受付の目安：満了 2027-03-31 の3か月前', zr_renew_from('2027-03-31'), '2026-12-31');
t('受付の目安：満了 2027-05-31 → 2027-02-28（月末）', zr_renew_from('2027-05-31'), '2027-02-28');
t('特例期間：満了 4/30 → 6/30（民法 第143条：5/1 から2か月、7/1 の前日）', zr_tokurei_end('2027-04-30', '2027-04-01'), '2027-06-30');
t('特例期間：満了 1/30 → 3/30', zr_tokurei_end('2027-01-30', '2027-01-10'), '2027-03-30');
t('特例期間：満了 1/31 → 3/31', zr_tokurei_end('2027-01-31', '2027-01-10'), '2027-03-31');
t('特例期間：満了の日を過ぎてからの申請には当たらない', zr_tokurei_end('2027-01-31', '2027-02-01'), '');
$c = zr_insert('companies', array('name' => '試験製作所', 'kind' => 'ukeire', 'tel' => '', 'contact' => '試験', 'address' => '', 'email' => '', 'itaku_from' => '', 'itaku_until' => '', 'contract' => '', 'note' => '', 'rec_hash' => ''));
$W = function (array $x) use ($c) { static $i = 0; $i++; return zr_insert('workers', $x + array('company_id' => $c, 'name' => '試験 ' . $i, 'name_kana' => '', 'nationality' => '', 'birth' => '', 'sex' => '', 'status' => 'ssw1', 'status_note' => '', 'period_until' => '', 'card_no' => '', 'card_until' => '', 'card_checked_on' => '2026-12-01', 'work_limit' => '', 'shikakugai' => 0, 'weekly_hours' => '', 'employer' => 'client', 'insured' => 1, 'support' => 0, 'support_from' => '', 'hire_on' => '2026-01-10', 'left_on' => '', 'job' => '', 'address' => '', 'tel' => '', 'lang' => '', 'note' => '')); };
$w1 = $W(array('period_until' => '2027-03-01'));
$pd = fn(int $id) => zr_worker_dues(zr_get('workers', $id))[0];
t('満了 2027-03-01 は90日以内で近い・受付の目安が始まっている', array($pd($w1)['lv'], $pd($w1)['note']), array('near', '更新の受付の目安が始まっている（2026-12-01から）'));
t('申請の記録が無い人に出る', array_map(fn($w) => $w['name'], zr_not_applied($c)), array('試験 1'));
$r = zr_insert('renewals', array('worker_id' => $w1, 'kind' => 'renew', 'applied_on' => '2026-12-10', 'office' => '', 'result' => 'pending', 'decided_on' => '', 'new_status' => '', 'new_until' => '', 'note' => ''));
t('申請中は pending と特例期間の目安', array($pd($w1)['lv'], $pd($w1)['note']), array('pending', '特例期間の目安 2027-05-01 まで（2026-12-10 申請）'));
t('申請したら「申請の記録が無い」から外れる', zr_not_applied($c), array());
$w2 = $W(array('period_until' => '2026-11-30'));
zr_insert('renewals', array('worker_id' => $w2, 'kind' => 'renew', 'applied_on' => '2026-11-20', 'office' => '', 'result' => 'pending', 'decided_on' => '', 'new_status' => '', 'new_until' => '', 'note' => ''));
t('満了 11/30 の特例期間（1/30まで）の中は pending', $pd($w2)['lv'], 'pending');
zr_update('workers', $w2, array('period_until' => '2026-10-20')); zr_exec('UPDATE renewals SET applied_on = ? WHERE worker_id = ?', array('2026-10-15', $w2));
t('特例期間（12/20まで）を過ぎたら over', $pd($w2)['lv'], 'over');
$w3 = $W(array('status' => 'eijyu', 'period_until' => '', 'card_until' => '2027-02-10'));
t('永住者：在留期間は空でよい・在留カードの有効期間が60日以内で近い', array_map(fn($x) => array($x['what'], $x['lv']), zr_worker_dues(zr_get('workers', $w3))), array(array('period', ''), array('card', 'near')));

echo "■ 届出の期限（規則 第19条の17第2項・入管法 第19条の16・労働施策総合推進法施行規則 第12条）\n";
$E = fn(string $kind, string $occ, array $x = array()) => $x + array('kind' => $kind, 'occurred_on' => $occ, 'due_on' => '');
t('随時届出：12/10 に契約が終了 → 12/24 まで（初日は数えない）', zr_event_due($E('contract', '2026-12-10')), '2026-12-24');
t('受入れ困難も14日', zr_event_due($E('konnan', '2026-12-20')), '2027-01-03');
t('住居地の変更（本人）も14日', zr_event_due($E('jukyo', '2026-12-31')), '2027-01-14');
$ins = array('insured' => 1); $noins = array('insured' => 0);
t('外国人雇用状況届出・被保険者の雇入れ 12/15 → 翌月10日', zr_event_due($E('hw_hire', '2026-12-15'), $ins), '2027-01-10');
t('被保険者の離職 12/15 → 翌日から10日（12/25）', zr_event_due($E('hw_leave', '2026-12-15'), $ins), '2026-12-25');
t('被保険者でない人の雇入れ 1/31 → 翌月の末日（2/28）', zr_event_due($E('hw_hire', '2027-01-31'), $noins), '2027-02-28');
t('被保険者でない人の離職 12/15 → 翌月の末日', zr_event_due($E('hw_leave', '2026-12-15'), $noins), '2027-01-31');
t('人が分からなければ早い方（被保険者）で数える', zr_event_due($E('hw_leave', '2026-12-15')), '2026-12-25');
t('自分で入れた期限が先', zr_event_due($E('other', '2026-12-15', array('due_on' => '2027-01-05'))), '2027-01-05');
$e = zr_insert('events', array('company_id' => $c, 'worker_id' => $w1, 'kind' => 'konnan', 'occurred_on' => '2026-12-05', 'due_on' => '', 'notified_on' => '', 'notifier' => '', 'note' => '', 'reported_by' => 'company', 'report_kind' => 'leave'));
t('12/5 の受入れ困難は 12/19 を過ぎた', zr_dues($c)['events'][0]['lv'], 'over');
zr_update('events', $e, array('notified_on' => '2026-12-15'));
t('届け出たら一覧から外れる', zr_dues($c)['events'], array());

echo "■ 定期的な面談（運用要領：3か月に1回以上・オンラインでも1年に1回は対面）\n";
$w4 = $W(array('support' => 1, 'support_from' => '2026-09-01', 'period_until' => '2028-01-01'));
$m = zr_mendan(zr_get('workers', $w4));
t('面談がまだなら支援を始めた日＋3か月（12/1）で過ぎた', array($m['self']['due'], $m['self']['lv']), array('2026-12-01', 'over'));
$I = fn(int $w, string $d, string $t, string $m) => zr_insert('interviews', array('company_id' => $c, 'worker_id' => $w, 'held_on' => $d, 'target' => $t, 'boss_name' => $t === 'boss' ? '上司' : '', 'method' => $m, 'interviewer' => '担当', 'lang' => '', 'problem' => 'none', 'content' => '', 'action' => ''));
$I($w4, '2026-10-05', 'self', 'face'); $I($w4, '2026-12-01', 'boss', 'face');
$m = zr_mendan(zr_get('workers', $w4));
t('本人：10/5 → 1/5（21日以内で近い）・上司：12/1 → 3/1', array($m['self']['due'], $m['self']['lv'], $m['boss']['due'], $m['boss']['lv']), array('2027-01-05', 'near', '2027-03-01', 'ok'));
t('支援の印が無い人は面談の期限を出さない', count(array_filter(zr_worker_dues(zr_get('workers', $w1)), fn($x) => str_starts_with($x['what'], 'mendan'))), 0);
$w5 = $W(array('support' => 1, 'support_from' => '2025-06-01', 'period_until' => '2028-01-01'));
$I($w5, '2025-11-01', 'self', 'face'); $I($w5, '2026-10-01', 'self', 'online');
t('オンラインを使っていて対面が 2025-11-01 → 1年後の 2026-11-01 を過ぎた', zr_taimen_due(zr_get('workers', $w5)), '2026-11-01');
$I($w5, '2026-12-20', 'self', 'face');
t('対面をしたら 2027-12-20', zr_taimen_due(zr_get('workers', $w5)), '2027-12-20');
t('オンラインを使っていない人には出さない', zr_taimen_due(zr_get('workers', $w4)), '');

echo "■ 定期届出（入管法施行規則 第19条の18第3項）\n";
t('2027年の届出：2026-04-01〜2027-03-31・5/31まで', zr_annual_span(2027), array('from' => '2026-04-01', 'to' => '2027-03-31', 'due' => '2027-05-31'));
t('2027年の届出に載る特定技能の人', count(zr_annual_workers($c, 2027)), 4);
zr_update('workers', $w2, array('left_on' => '2026-03-31'));
t('期間の前に辞めた人は載らない', count(zr_annual_workers($c, 2027)), 3);
$ad = zr_annual_dues($c, true);
t('2026年の分（期限 2026-05-31）は出していないので過ぎた・2027年は先', array_map(fn($x) => array($x['year'], $x['lv']), $ad), array(array(2026, 'over'), array(2027, 'ok')));
zr_exec('INSERT INTO annuals (company_id, year, submitted_on, note, updated_at) VALUES (?, 2026, ?, ?, ?)', array($c, '2026-05-20', '', zr_now()));
t('出したら一覧から外れる', zr_annual_dues($c), array());

echo "■ 資格外活動と確かめたいこと\n";
$w6 = $W(array('status' => 'ryugaku', 'shikakugai' => 0, 'weekly_hours' => '29'));
t('留学で許可が無い・28時間を超える', count(zr_worker_issues(zr_get('workers', $w6))), 3);
zr_update('workers', $w6, array('shikakugai' => 1, 'weekly_hours' => '28', 'period_until' => '2027-09-30'));
t('許可あり・28時間なら何も出ない', zr_worker_issues(zr_get('workers', $w6)), array());
zr_update('workers', $w6, array('left_on' => '2026-12-01'));
t('辞めた人は確かめない', zr_worker_issues(zr_get('workers', $w6)), array());

echo "■ 先の日付は入れられない\n";
t('面談した日が先', zr_no_future(array('held_on' => '2026-12-24'), array('held_on' => '面談した日')), '面談した日に先の日付は入れられません。');
t('今日はよい', zr_no_future(array('held_on' => '2026-12-23'), array('held_on' => '面談した日')), '');

echo "■ MCP（読むだけ＋下書き）\n";
$s = zr_mcp_cmd('summary', array());
t('summary の取引先', array_column($s['companies'], 'name'), array('試験製作所'));
$ws = zr_mcp_cmd('workers', array('company_id' => $c));
t('workers は在留カードの番号を末尾4けたにし、生年月日と住居地を渡さない', array_keys(array_intersect_key($ws['workers'][0], array('card_no' => 1, 'birth' => 1, 'address' => 1, 'card_no_last4' => 1))), array('card_no_last4'));
t('report に company_id が要る', zr_mcp_cmd('report', array())['_code'] ?? 0, 400);
t('知らない取引先は 404', zr_mcp_cmd('workers', array('company_id' => 999))['_code'] ?? 0, 404);
$dn = zr_mcp_cmd('draft_notice', array('company_id' => $c));
t('下書きは送らない印つき', array($dn['draft'], str_contains($dn['note'], '送っていません')), array(true, true));
t('下書きに在留期間の満了が入る', str_contains($dn['body'], '在留期間の満了'), true);
$iv = zr_mcp_cmd('interviews', array('month' => '2026-12'));
t('interviews は面談の中身を渡さない', array_key_exists('content', $iv['records'][0]), false);
$before = (int)zr_one('SELECT COUNT(*) n FROM events')['n'] + (int)zr_one('SELECT COUNT(*) n FROM interviews')['n'];
zr_mcp_cmd('draft_notice', array('company_id' => $c)); zr_mcp_cmd('report', array('company_id' => $c, 'month' => '2026-12')); zr_mcp_cmd('due', array());
t('MCP を呼んでも台帳は変わらない', (int)zr_one('SELECT COUNT(*) n FROM events')['n'] + (int)zr_one('SELECT COUNT(*) n FROM interviews')['n'], $before);
t('rules の面談の月数', zr_mcp_cmd('rules', array())['interview']['every_months'], 3);
t('知らない cmd', zr_mcp_cmd('delete', array())['_code'] ?? 0, 400);

echo "■ 月次の報告\n";
$rp = zr_report($c, '2026-12');
t('報告：申請中の人と面談の期限が入る', array(in_array('pending', array_column($rp['upcoming'], 'lv'), true), count($rp['interviews'])), array(true, 2));

echo $bad ? "\nNG " . count($bad) . '/' . $n . "\n" : "\nすべて OK（{$n}件）\n";
exit($bad ? 1 : 0);
