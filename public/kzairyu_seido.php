<?php
/**
 * Kurage 在留管理台帳 — 制度の決まり（e-Gov 法令API v2 で条文を確かめた値と、出入国在留管理庁の公表ページで確かめた値だけを持つ）。
 * tests/verify_egov.py が条文と版を突き合わせる。日数・月数を変えるときは、条文と公表ページを読み直してから data/NOTICE.md も直す。
 * MIT License / (c) 株式会社エクスブリッジ
 */

/* ---------- 出どころ（e-Gov の法令ID と、確かめた版） ---------- */
function zr_laws(): array
{
    return array(
        'nyukan'   => array('name' => '出入国管理及び難民認定法', 'short' => '入管法', 'id' => '326CO0000000319', 'ver' => '326CO0000000319_20261218_508AC0000000098'),
        'nyukis'   => array('name' => '出入国管理及び難民認定法施行規則', 'short' => '入管法施行規則', 'id' => '356M50000010054', 'ver' => '356M50000010054_20261116_508M60000010052'),
        'tokki'    => array('name' => '特定技能雇用契約及び一号特定技能外国人支援計画の基準等を定める省令', 'short' => '特定技能基準省令', 'id' => '431M60000010005', 'ver' => '431M60000010005_20261001_508M60000010050'),
        'roshi'    => array('name' => '労働施策の総合的な推進並びに労働者の雇用の安定及び職業生活の充実等に関する法律', 'short' => '労働施策総合推進法', 'id' => '341AC0000000132', 'ver' => '341AC0000000132_20261001_507AC0000000063'),
        'roshikis' => array('name' => '労働施策の総合的な推進並びに労働者の雇用の安定及び職業生活の充実等に関する法律施行規則', 'short' => '労働施策総合推進法施行規則', 'id' => '341M50002000023', 'ver' => '341M50002000023_20261001_508M60000100018'),
        'minpo'    => array('name' => '民法', 'short' => '民法', 'id' => '129AC0000000089', 'ver' => '129AC0000000089_20260624_508AC0000000045'),
    );
}
function zr_law_url(string $k): string { return 'https://laws.e-gov.go.jp/law/' . zr_laws()[$k]['id']; }

/** 出入国在留管理庁の公表ページ（法令ではないもの）。2026-12-23 に開いて確かめた。 */
function zr_pages(): array
{
    return array(
        'renew'   => array('name' => '出入国在留管理庁「在留期間更新許可申請」', 'url' => 'https://www.moj.go.jp/isa/applications/procedures/16-3.html'),
        'tokurei' => array('name' => '出入国在留管理庁「特例期間とは？」', 'url' => 'https://www.moj.go.jp/isa/applications/procedures/tokureikikan_00001.html'),
        'todoke'  => array('name' => '出入国在留管理庁「特定技能所属機関・登録支援機関による届出」', 'url' => 'https://www.moj.go.jp/isa/applications/ssw/nyuukokukanri10_00002.html'),
        'yoryo'   => array('name' => '出入国在留管理庁「特定技能運用要領・各種様式等」（１号特定技能外国人支援に関する運用要領）', 'url' => 'https://www.moj.go.jp/isa/applications/ssw/nyuukokukanri07_00201.html'),
    );
}

/* ---------- 数字（条文・公表ページで確かめた値） ---------- */
const ZR_NOTIFY_DAYS = 14;          // 特定技能所属機関の随時届出：該当することとなった日から14日以内（入管法施行規則 第19条の17第2項）。本人の所属機関等の届出・住居地の届出も14日以内（入管法 第19条の16・第19条の9）
const ZR_RENEW_FROM_MONTHS = 3;     // 在留期間の更新の申請は、6か月以上の在留期間を持つ人は満了の3か月前から（出入国在留管理庁「在留期間更新許可申請」の申請期間）。申請は満了する日まで（入管法施行規則 第21条第1項）
const ZR_TOKUREI_MONTHS = 2;        // 特例期間：満了の日までに処分がされないときは、処分の時か、満了の日から2月を経過する日が終了する時の早い方まで在留できる（入管法 第20条第6項・第21条第4項で準用。30日以下の在留期間の人を除く）
const ZR_MENDAN_MONTHS = 3;         // 定期的な面談は3か月に1回以上（１号特定技能外国人支援に関する運用要領。面談そのものは特定技能基準省令 第3条第1項第1号ヌ）
const ZR_TAIMEN_MONTHS = 12;        // オンライン面談をする場合でも、1年に1回以上は対面での面談が望まれる（同 運用要領）
const ZR_TEIKI_DUE_MD = '05-31';    // 定期届出：毎年5月31日までに、前年の4月1日からその年の3月31日までの分（入管法施行規則 第19条の18第3項）
const ZR_HW_LEAVE_DAYS = 10;        // 外国人雇用状況届出（雇用保険の被保険者の離職）：翌日から起算して10日以内（労働施策総合推進法施行規則 第12条第1項）
const ZR_HW_HIRE_DAY = 10;          // 同（被保険者の雇入れ）：雇い入れた月の翌月10日まで（同 第12条第1項）。被保険者でない人は雇入れ・離職とも翌月の末日まで（同 第2項）
const ZR_SHIKAKUGAI_HOURS = 28;     // 資格外活動の包括的な許可：1週について28時間以内（留学は学則の長期休業期間は1日8時間以内）（入管法施行規則 第19条第5項第1号）
const ZR_KEEP_YEARS = 1;            // 支援の状況に係る文書：特定技能雇用契約の終了の日から1年以上備えて置く（特定技能基準省令 第2条第2項第3号）

/**
 * 在留資格（この台帳の区分）。
 * n16 = 入管法 第19条の16 の何号の届出に当たるか（1=活動する機関の変更など・2=契約の相手方の変更など・0=当たらない／このシステムでは扱わない）
 * work = full（在留資格の範囲で就労）・none（就労できない。資格外活動の許可が要る）・free（就労の制限なし）・spec（指定書のとおり）
 * ssw = 特定技能（1=1号・2=2号）
 */
function zr_statuses(): array
{
    return array(
        'ssw1'    => array('name' => '特定技能1号', 'n16' => 2, 'work' => 'full', 'ssw' => 1),
        'ssw2'    => array('name' => '特定技能2号', 'n16' => 2, 'work' => 'full', 'ssw' => 2),
        'gijinkoku' => array('name' => '技術・人文知識・国際業務', 'n16' => 2, 'work' => 'full', 'ssw' => 0),
        'ginou'   => array('name' => '技能', 'n16' => 2, 'work' => 'full', 'ssw' => 0),
        'kaigo'   => array('name' => '介護', 'n16' => 2, 'work' => 'full', 'ssw' => 0),
        'tit'     => array('name' => '技能実習', 'n16' => 1, 'work' => 'full', 'ssw' => 0),
        'tenkin'  => array('name' => '企業内転勤', 'n16' => 1, 'work' => 'full', 'ssw' => 0),
        'ryugaku' => array('name' => '留学', 'n16' => 1, 'work' => 'none', 'ssw' => 0),
        'kazoku'  => array('name' => '家族滞在', 'n16' => 0, 'work' => 'none', 'ssw' => 0),
        'tokkatsu' => array('name' => '特定活動', 'n16' => 0, 'work' => 'spec', 'ssw' => 0),
        'eijyu'   => array('name' => '永住者', 'n16' => 0, 'work' => 'free', 'ssw' => 0),
        'haigu'   => array('name' => '日本人の配偶者等', 'n16' => 0, 'work' => 'free', 'ssw' => 0),
        'eihaigu' => array('name' => '永住者の配偶者等', 'n16' => 0, 'work' => 'free', 'ssw' => 0),
        'teiju'   => array('name' => '定住者', 'n16' => 0, 'work' => 'free', 'ssw' => 0),
        'other'   => array('name' => 'その他', 'n16' => 0, 'work' => 'spec', 'ssw' => 0),
    );
}
function zr_status_name(string $k): string { return zr_statuses()[$k]['name'] ?? $k; }

/**
 * 届出が要る出来事の種類。who = 届け出る人、days = その日から何日以内（null は別の数え方・期限を入れる）、basis = 根拠。
 * 届け出る人は法令で決まっている（特定技能所属機関の随時届出は、登録支援機関が代わりに出すことはできない：出入国在留管理庁の公表）。
 */
function zr_event_kinds(): array
{
    return array(
        'contract' => array('label' => '特定技能雇用契約の変更・終了・新たな締結', 'who' => '特定技能所属機関（受入れ先）', 'to' => '地方出入国在留管理局', 'days' => ZR_NOTIFY_DAYS, 'basis' => '入管法 第19条の18第1項第1号・規則 第19条の17第2項'),
        'plan'     => array('label' => '1号特定技能外国人支援計画の変更', 'who' => '特定技能所属機関（受入れ先）', 'to' => '地方出入国在留管理局', 'days' => ZR_NOTIFY_DAYS, 'basis' => '入管法 第19条の18第1項第2号・規則 第19条の17第2項'),
        'itaku'    => array('label' => '支援委託契約の締結・変更・終了', 'who' => '特定技能所属機関（受入れ先）', 'to' => '地方出入国在留管理局', 'days' => ZR_NOTIFY_DAYS, 'basis' => '入管法 第19条の18第1項第3号・規則 第19条の17第2項'),
        'konnan'   => array('label' => '受入れの継続が困難（退職・1か月以上活動できないなど）', 'who' => '特定技能所属機関（受入れ先）', 'to' => '地方出入国在留管理局', 'days' => ZR_NOTIFY_DAYS, 'basis' => '入管法 第19条の18第1項第4号・規則 第19条の17第2項・第6項第1号'),
        'kijun'    => array('label' => '特定技能基準省令の基準に合わなくなった', 'who' => '特定技能所属機関（受入れ先）', 'to' => '地方出入国在留管理局', 'days' => ZR_NOTIFY_DAYS, 'basis' => '入管法 第19条の18第1項第4号・規則 第19条の17第2項・第6項第2号'),
        'kikan'    => array('label' => '所属機関・契約の相手方の変更など（本人の届出）', 'who' => '本人（外国人材）', 'to' => '出入国在留管理庁', 'days' => ZR_NOTIFY_DAYS, 'basis' => '入管法 第19条の16'),
        'jukyo'    => array('label' => '住居地の変更（本人の届出）', 'who' => '本人（外国人材）', 'to' => '新しい住居地の市区町村', 'days' => ZR_NOTIFY_DAYS, 'basis' => '入管法 第19条の9第1項'),
        'hw_hire'  => array('label' => '外国人雇用状況届出（雇入れ）', 'who' => '雇う事業主', 'to' => '事業所の所在地のハローワーク', 'days' => null, 'basis' => '労働施策総合推進法 第28条第1項・規則 第12条'),
        'hw_leave' => array('label' => '外国人雇用状況届出（離職）', 'who' => '雇う事業主', 'to' => '事業所の所在地のハローワーク', 'days' => null, 'basis' => '労働施策総合推進法 第28条第1項・規則 第12条'),
        'other'    => array('label' => 'その他（期限は自分で入れる）', 'who' => '', 'to' => '', 'days' => null, 'basis' => ''),
    );
}
function zr_event_label(string $k): string { return zr_event_kinds()[$k]['label'] ?? $k; }

/** 受入れ先の担当者が知らせるときの選び方（台帳では出来事の種類に置き換える）。 */
function zr_partner_kinds(): array
{
    return array(
        'leave'   => array('label' => '退職した・退職することになった', 'kind' => 'konnan'),
        'rest'    => array('label' => '1か月以上、仕事を休む（けが・病気・出産・仕事が無いなど）', 'kind' => 'konnan'),
        'change'  => array('label' => '仕事の中身・給料など契約の中身を変える', 'kind' => 'contract'),
        'move'    => array('label' => '住所（住居地）が変わった', 'kind' => 'jukyo'),
        'other'   => array('label' => 'その他の相談', 'kind' => 'other'),
    );
}

/** 面談の方法（オンライン面談は本人と監督する立場の人が同意しているときに限る：運用要領）。 */
function zr_methods(): array { return array('face' => '対面', 'online' => 'オンライン（同意あり）'); }
function zr_targets(): array { return array('self' => '本人（外国人材）', 'boss' => '監督する立場の人（上司など）'); }
