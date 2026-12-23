<?php
/**
 * デモの見本（訪問者ごとの置き場を作るときに1回だけ入れる）。
 * 人材会社・取引先・人・在留カードの番号・住所はすべて架空。在留カードの番号は実在しない形（ZZ で始まり ZZ で終わる）にしてある。
 * 日付は見本を開いた日から数える（期限が近い・過ぎたものが、いつ開いても出るように）。
 */
function zr_demo_seed_run(PDO $db): void
{
    $D = fn(int $n) => zr_add_days(zr_today(), $n);
    $M = fn(int $n) => zr_add_months(zr_today(), $n);
    $db->beginTransaction();
    $co = fn(array $x) => zr_insert('companies', $x + array('email' => '', 'itaku_from' => '', 'itaku_until' => '', 'note' => '見本の取引先', 'rec_hash' => ''));
    $no = 0;
    $wk = function (int $c, array $x) use (&$no, $M) { $no++; return zr_insert('workers', $x + array('company_id' => $c, 'name_kana' => '', 'nationality' => '見本国（架空）', 'birth' => '', 'sex' => '', 'status_note' => '', 'card_no' => sprintf('ZZ%08dZZ', 90000000 + $no), 'card_until' => '', 'card_checked_on' => $M(-1),
        'work_limit' => '在留資格に基づく就労活動のみ可', 'shikakugai' => 0, 'weekly_hours' => '', 'employer' => 'client', 'insured' => 1, 'support' => 0, 'support_from' => '', 'hire_on' => $M(-14), 'left_on' => '', 'job' => '', 'address' => '見本市くらげ町（架空）', 'tel' => '', 'lang' => '', 'note' => '見本')); };
    $iv = fn(int $c, int $w, string $d, string $t, string $m, array $x = array()) => zr_insert('interviews', $x + array('company_id' => $c, 'worker_id' => $w, 'held_on' => $d, 'target' => $t, 'boss_name' => $t === 'boss' ? '見本 班長（架空）' : '', 'method' => $m, 'interviewer' => '支援担当 見本 花子', 'lang' => '見本語', 'problem' => 'none', 'content' => $t === 'self' ? '仕事と生活の様子を聞いた。困りごとは無し（見本）' : '勤務の様子と労働時間を確かめた（見本）', 'action' => ''));
    $ev = fn(int $c, int $w, string $kind, string $occ, array $x = array()) => zr_insert('events', $x + array('company_id' => $c, 'worker_id' => $w, 'kind' => $kind, 'occurred_on' => $occ, 'due_on' => '', 'notified_on' => '', 'notifier' => '', 'note' => '見本', 'reported_by' => 'admin', 'report_kind' => ''));

    // 1. 見本製作所：特定技能1号を4人受け入れ、支援の全部を受託
    $c1 = $co(array('name' => '見本製作所株式会社（架空）', 'kind' => 'ukeire', 'tel' => '000-000-0001', 'contact' => '総務部 見本 一郎', 'address' => '見本市くらげ町1-2-3（架空）', 'itaku_from' => $M(-26), 'itaku_until' => $M(10), 'contract' => '1号特定技能外国人支援の全部、在留期限と届出の管理、月次の報告'));
    $s = array('status' => 'ssw1', 'status_note' => '工業製品製造業分野', 'job' => '機械加工', 'support' => 1, 'lang' => '見本語');
    $w1 = $wk($c1, $s + array('name' => 'MIHON TARO（架空）', 'name_kana' => 'タロウ', 'sex' => 'm', 'period_until' => $D(20), 'support_from' => $M(-26), 'hire_on' => $M(-26)));
    zr_insert('renewals', array('worker_id' => $w1, 'kind' => 'renew', 'applied_on' => $D(-30), 'office' => '見本出入国在留管理局（架空）', 'result' => 'pending', 'decided_on' => '', 'new_status' => '', 'new_until' => '', 'note' => '見本：取次は支援担当'));
    $w2 = $wk($c1, $s + array('name' => 'MIHON HANAKO（架空）', 'name_kana' => 'ハナコ', 'sex' => 'f', 'period_until' => $D(45), 'support_from' => $M(-20), 'hire_on' => $M(-20)));
    $w3 = $wk($c1, $s + array('name' => 'KURAGE JIRO（架空）', 'name_kana' => 'ジロウ', 'sex' => 'm', 'period_until' => $M(10), 'support_from' => $M(-15), 'hire_on' => $M(-15)));
    zr_insert('renewals', array('worker_id' => $w3, 'kind' => 'renew', 'applied_on' => $M(-3), 'office' => '見本出入国在留管理局（架空）', 'result' => 'permit', 'decided_on' => $D(-60), 'new_status' => '', 'new_until' => $M(10), 'note' => '見本'));
    $w4 = $wk($c1, $s + array('name' => 'KURAGE MIKA（架空）', 'name_kana' => 'ミカ', 'sex' => 'f', 'period_until' => $M(14), 'support_from' => $M(-28), 'hire_on' => $M(-28)));
    $w5 = $wk($c1, $s + array('name' => 'UMI SABURO（架空）', 'name_kana' => 'サブロウ', 'sex' => 'm', 'period_until' => $M(8), 'support_from' => $M(-9), 'hire_on' => $M(-9), 'left_on' => $D(-5), 'note' => '見本：自己都合で退職'));
    foreach (array($w1, $w2) as $w) { $iv($c1, $w, $D(-40), 'self', 'face'); $iv($c1, $w, $D(-41), 'boss', 'face'); $iv($c1, $w, zr_add_days($M(-3), -40), 'self', 'face'); }
    $iv($c1, $w3, zr_add_days($M(-3), -6), 'self', 'face'); $iv($c1, $w3, $M(-2), 'boss', 'face');
    $iv($c1, $w4, $M(-13), 'self', 'face'); $iv($c1, $w4, $D(-30), 'self', 'online'); $iv($c1, $w4, zr_add_days($M(-3), 20), 'self', 'online'); $iv($c1, $w4, $D(-29), 'boss', 'face');
    $iv($c1, $w2, $D(-12), 'self', 'online', array('problem' => 'yes', 'content' => '残業が増えて休みが取れていないと相談があった（見本）', 'action' => '受入れ先の総務と労働時間を確かめ、翌月の勤務表を直してもらった（見本）'));
    $ev($c1, $w5, 'konnan', $D(-8), array('reported_by' => 'company', 'report_kind' => 'leave', 'note' => "取引先からの知らせ：退職した・退職することになった\n本人の都合で退職（見本）"));
    $ev($c1, $w5, 'contract', $D(-5), array('note' => '雇用契約の終了（見本）'));
    $ev($c1, $w3, 'contract', $M(-2), array('notified_on' => zr_add_days($M(-2), 6), 'notifier' => '見本製作所 総務', 'note' => '報酬の額の変更（見本）'));

    // 2. 見本ロジ：当社が雇って派遣している（技術・人文知識・国際業務・定住者・永住者・家族滞在）
    $c2 = $co(array('name' => '見本ロジスティクス株式会社（架空）', 'kind' => 'haken', 'tel' => '000-000-0002', 'contact' => '人事課 見本 二郎', 'address' => '見本市うみ町4-5（架空）', 'contract' => '労働者派遣（当社が雇用）、在留期限の管理'));
    $p = array('employer' => 'self');
    $w6 = $wk($c2, $p + array('name' => 'SANGO ICHIRO（架空）', 'status' => 'gijinkoku', 'job' => '通訳・物流の管理', 'period_until' => $D(-3), 'hire_on' => $M(-30)));
    $wk($c2, $p + array('name' => 'SANGO NANA（架空）', 'status' => 'teiju', 'work_limit' => '就労制限なし', 'job' => '倉庫の仕分け', 'period_until' => $M(20), 'hire_on' => $M(-8)));
    $wk($c2, $p + array('name' => 'HITODE KEN（架空）', 'status' => 'eijyu', 'work_limit' => '就労制限なし', 'job' => '倉庫の仕分け', 'period_until' => '', 'card_until' => $D(50), 'hire_on' => $M(-40)));
    $wk($c2, $p + array('name' => 'HITODE YUI（架空）', 'status' => 'kazoku', 'work_limit' => '就労不可', 'shikakugai' => 0, 'weekly_hours' => '30', 'insured' => 0, 'job' => '倉庫の検品（短時間）', 'period_until' => $M(11), 'hire_on' => $D(-20)));
    $w10 = $wk($c2, $p + array('name' => 'SANGO RIKU（架空）', 'status' => 'gijinkoku', 'job' => '物流の管理', 'period_until' => $M(30), 'hire_on' => $D(-12), 'card_checked_on' => $D(-14)));
    $ev($c2, $w10, 'hw_hire', $D(-12));
    $ev($c2, $w6, 'hw_hire', $M(-30), array('notified_on' => zr_add_days($M(-30), 20)));

    // 3. 見本ケア：介護の受入れ（特定技能1号の支援を受託したばかり）
    $c3 = $co(array('name' => '社会福祉法人 見本ケア会（架空）', 'kind' => 'ukeire', 'tel' => '000-000-0003', 'contact' => '施設長 見本 三子', 'address' => '見本市そら町6-7（架空）', 'itaku_from' => $M(-2), 'itaku_until' => $M(22), 'contract' => '1号特定技能外国人支援の全部、在留期限と届出の管理'));
    $w11 = $wk($c3, array('name' => 'SORA AOI（架空）', 'status' => 'ssw1', 'status_note' => '介護分野', 'job' => '介護', 'support' => 1, 'support_from' => zr_add_days($M(-3), 10), 'hire_on' => zr_add_days($M(-3), 10), 'period_until' => $M(9), 'lang' => '見本語'));
    $wk($c3, array('name' => 'SORA KAI（架空）', 'status' => 'kaigo', 'job' => '介護', 'period_until' => $M(30), 'hire_on' => $M(-30)));
    $ev($c3, $w11, 'jukyo', $D(-3), array('reported_by' => 'company', 'report_kind' => 'move', 'note' => "取引先からの知らせ：住所（住居地）が変わった\n寮の部屋を移った（見本）"));

    // 定期届出：見本製作所は去年の分を出した。見本ケアは今年から
    $y = (int)substr(zr_today(), 0, 4);
    foreach (array($y - 1, $y) as $yy) if (zr_annual_span($yy)['due'] < zr_today()) zr_exec('INSERT OR IGNORE INTO annuals (company_id, year, submitted_on, note, updated_at) VALUES (?, ?, ?, ?, ?)', array($c1, $yy, $yy . '-05-20', '見本', zr_now()));
    // デモの取引先の担当者の画面（見本製作所）を試せるように、合言葉は付けずに「担当者として試す」から入る
    $db->commit();
}
