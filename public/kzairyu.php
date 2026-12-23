<?php
/**
 * Kurage 在留管理台帳（kzairyu）
 *
 * 人材派遣会社・登録支援機関が、預かっている外国人材の在留期限・届出・定期面談をまとめて管理するための台帳システム。
 * 取引先（派遣先・特定技能の受入れ先）ごとに、外国人材（在留資格・在留期間の満了日・在留カード・資格外活動・雇用保険）、
 * 在留期間の更新と在留資格の変更の申請、届出が要る出来事（随時届出・本人の届出・外国人雇用状況届出）、定期的な面談、定期届出を持ち、
 * 期限の近いものの一覧、取引先ごとの月次の報告、CSV、印刷を出す。取引先の担当者は、自分の会社の合言葉でスマホから「退職・休業・住所の変更」などを知らせる。
 * 期限の表示は条文と出入国在留管理庁の公表ページで確かめた日数・月数から出した目安で、申請・届出の判断は届け出る人（本人・受入れ先・事業主）が行う。
 *
 *   ?p=            ホーム          ?p=companies 取引先     ?p=company&id= 取引先（外国人材・出来事・面談）
 *   ?p=workers     外国人材        ?p=worker&id= 外国人材（申請・出来事・面談）
 *   ?p=events      届出            ?p=interviews 定期面談   ?p=annual 定期届出の下準備
 *   ?p=due         期限の一覧      ?p=report 月次の報告     ?p=rules 決まりと出どころ
 *   ?p=tell        取引先の担当者が知らせる（取引先の合言葉で入ったとき）
 *
 * 置くもの: kzairyu.php / kzairyu_seido.php / kzairyu_print.php / kzairyu-mascot.png / kzairyu_config.php
 * データ : kzairyu_data/（SQLite。初回に .htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・PDO SQLite・mbstring
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
require __DIR__ . '/kzairyu_seido.php';
require __DIR__ . '/kzairyu_print.php';
define('ZR_HOME', PHP_SAPI === 'cli' && !getenv('ZR_WEB_TEST') ? __DIR__ : dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
if (is_file(ZR_HOME . '/kzairyu_config.php')) require ZR_HOME . '/kzairyu_config.php';
function zr_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
zr_def('ZR_ORG_NAME', 'サンプル人材サービス');   // 画面と印刷に出す会社（派遣会社・登録支援機関）の名前
zr_def('ZR_PASS', '');                          // 会社の人が入る合言葉（空のままでは入れない。デモを除く）
zr_def('ZR_DATA_DIR', ZR_HOME . '/kzairyu_data');
zr_def('ZR_DEMO', false);                       // デモ（訪問者ごとに別のデータを作り、2日で消す）
zr_def('ZR_API_TOKEN', '');                     // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
zr_def('ZR_BRAND_COLOR', '#1f6f78');
const ZR_NAME = 'Kurage 在留管理台帳';

/* ================= 共通 ================= */
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function zr_self(): string { return strtok((string)($_SERVER['REQUEST_URI'] ?? '/kzairyu.php'), '?'); }
function zr_u(string $p = '', array $q = array()): string { $q = ($p !== '' ? array('p' => $p) : array()) + $q; return zr_self() . ($q ? '?' . http_build_query($q) : ''); }
function zr_https(): bool { return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'; }
function zr_now(): string { return date('Y-m-d H:i:s'); }
function zr_today(): string { return defined('ZR_TODAY') ? ZR_TODAY : date('Y-m-d'); }
/** 日付の入力を Y-m-d にする（2026-04-01・2026/4/1・2026年4月1日・令和8年4月1日・R8.4.1・20260401）。読めなければ ''。 */
function zr_date(string $s): string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8'));
    if ($s === '') return '';
    $era = array('令和' => 2018, 'R' => 2018, '平成' => 1988, 'H' => 1988, '昭和' => 1925, 'S' => 1925);
    if (preg_match('/^(令和|平成|昭和|R|H|S)\s*(\d{1,2}|元)\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = ($m[2] === '元' ? 1 : (int)$m[2]) + $era[$m[1]]; $mo = (int)$m[3]; $d = (int)$m[4]; }
    elseif (preg_match('/^(\d{4})\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    elseif (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    else return '';
    return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : '';
}
function zr_wareki(string $ymd): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return $ymd;
    $y = (int)$m[1]; $md = (int)$m[2] . '月' . (int)$m[3] . '日';
    if ($ymd >= '2019-05-01') return '令和' . ($y - 2018 === 1 ? '元' : $y - 2018) . '年' . $md;
    return '平成' . ($y - 1988 === 1 ? '元' : $y - 1988) . '年' . $md;
}
function zr_days(string $from, string $to): int { return (int)round((strtotime($to . ' 12:00') - strtotime($from . ' 12:00')) / 86400); }
function zr_add_days(string $ymd, int $n): string { return $ymd === '' ? '' : date('Y-m-d', strtotime($ymd . ' 12:00 ' . ($n >= 0 ? '+' : '') . $n . ' days')); }
/** 月を足す。足した先の月に同じ日が無ければ、その月の最後の日にする（民法 第143条第2項ただし書と同じ扱い）。 */
function zr_add_months(string $ymd, int $months): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return '';
    $t = (int)$m[2] - 1 + $months; $y = (int)$m[1] + intdiv($t, 12); $t %= 12; if ($t < 0) { $t += 12; $y--; }
    $mo = $t + 1; $d = min((int)$m[3], (int)date('t', mktime(0, 0, 0, $mo, 1, $y)));
    return sprintf('%04d-%02d-%02d', $y, $mo, $d);
}
function zr_month(string $s): string { return preg_match('/^(\d{4})-(\d{2})$/', $s, $m) && (int)$m[2] >= 1 && (int)$m[2] <= 12 ? $s : substr(zr_today(), 0, 7); }
function zr_month_label(string $ym): string { return (int)substr($ym, 0, 4) . '年' . (int)substr($ym, 5, 2) . '月'; }
function zr_month_end(string $ym): string { return $ym . '-' . date('t', strtotime($ym . '-01 12:00')); }
/** 在留カードの番号は一覧では末尾4けただけ見せる。 */
function zr_mask(string $no): string { $no = trim($no); return $no === '' ? '' : str_repeat('＊', max(0, mb_strlen($no) - 4)) . mb_substr($no, -4); }

/* ================= 入力欄の決まり ================= */
/** k=列 l=見出し t=text|date|select|textarea|check|company|worker o=選ぶ欄 ph=例 w=幅（1=全幅・2=半分・3=3分の1） req=必須 help=説明 */
function zr_spec(string $t): array
{
    $st = array('' => '（選ぶ）'); foreach (zr_statuses() as $k => $v) $st[$k] = $v['name'];
    $ek = array('' => '（選ぶ）'); foreach (zr_event_kinds() as $k => $v) $ek[$k] = $v['label'];
    $S = array(
        'company' => array(
            array('k' => 'name', 'l' => '会社の名前', 'req' => 1, 'ph' => '例：株式会社〇〇製作所', 'w' => 2),
            array('k' => 'kind', 'l' => '取引の形', 't' => 'select', 'req' => 1, 'w' => 2, 'o' => array('' => '（選ぶ）', 'haken' => '派遣先（当社が雇って派遣している）', 'ukeire' => '特定技能の受入れ先（当社が支援を受託）', 'koyou' => '外国人を雇う取引先（期限と届出の管理を受託）'),
                  'help' => '誰が届け出るかは法令で決まっています。特定技能の随時届出・定期届出は受入れ先（特定技能所属機関）が出し、登録支援機関が代わりに出すことはできません'),
            array('k' => 'tel', 'l' => '電話番号', 'w' => 3), array('k' => 'contact', 'l' => '担当者', 'w' => 3), array('k' => 'email', 'l' => 'メール', 'w' => 3),
            array('k' => 'address', 'l' => '所在地', 'w' => 1),
            array('k' => 'itaku_from', 'l' => '支援委託契約を結んだ日', 't' => 'date', 'w' => 3), array('k' => 'itaku_until', 'l' => '支援委託契約の終わる日', 't' => 'date', 'w' => 3),
            array('k' => 'contract', 'l' => '預かっている業務（契約の中身）', 'ph' => '例：1号特定技能外国人支援の全部、在留期限と届出の管理、月次の報告', 'w' => 1), array('k' => 'note', 'l' => 'メモ', 'w' => 1),
        ),
        'worker' => array(
            array('k' => 'company_id', 'l' => '取引先（派遣先・受入れ先）', 't' => 'company', 'req' => 1, 'w' => 3), array('k' => 'name', 'l' => '氏名（在留カードのとおり）', 'req' => 1, 'ph' => '例：NGUYEN VAN A', 'w' => 3), array('k' => 'name_kana', 'l' => '呼び名・カナ', 'w' => 3),
            array('k' => 'nationality', 'l' => '国籍・地域', 'w' => 3), array('k' => 'birth', 'l' => '生年月日', 't' => 'date', 'w' => 3), array('k' => 'sex', 'l' => '性別', 't' => 'select', 'o' => array('' => '（選ぶ）', 'm' => '男', 'f' => '女'), 'w' => 3),
            array('k' => 'status', 'l' => '在留資格', 't' => 'select', 'o' => $st, 'req' => 1, 'w' => 3), array('k' => 'status_note', 'l' => '分野・指定書の内容など', 'ph' => '例：工業製品製造業分野', 'w' => 3),
            array('k' => 'period_until', 'l' => '在留期間の満了日', 't' => 'date', 'w' => 3, 'help' => '在留カードの「在留期間（満了日）」の日'),
            array('k' => 'card_no', 'l' => '在留カードの番号', 'w' => 3, 'help' => '一覧では末尾4けただけを出します'), array('k' => 'card_until', 'l' => '在留カードの有効期間の満了日', 't' => 'date', 'w' => 3, 'help' => '在留期間の満了日と違うとき（永住者など）に入れます'),
            array('k' => 'card_checked_on', 'l' => '在留カードの原本を確かめた日', 't' => 'date', 'w' => 3),
            array('k' => 'work_limit', 'l' => '就労制限の有無（在留カードの記載）', 'ph' => '例：在留資格に基づく就労活動のみ可', 'w' => 2),
            array('k' => 'shikakugai', 'l' => '資格外活動の許可がある', 't' => 'check', 'w' => 3, 'help' => '留学・家族滞在などで働くときに要ります'), array('k' => 'weekly_hours', 'l' => '予定の1週の労働時間（資格外活動のとき）', 'ph' => '例：20', 'w' => 3),
            array('k' => 'employer', 'l' => '雇っている会社', 't' => 'select', 'req' => 1, 'o' => array('' => '（選ぶ）', 'self' => '当社（派遣元として雇用）', 'client' => '取引先（当社は支援・管理を受託）'), 'w' => 3, 'help' => '外国人雇用状況届出を出すのは雇う事業主です'),
            array('k' => 'insured', 'l' => '雇用保険の被保険者', 't' => 'check', 'w' => 3, 'help' => '外国人雇用状況届出の期限の数え方が変わります'),
            array('k' => 'support', 'l' => '当社が1号特定技能外国人支援をしている', 't' => 'check', 'w' => 3, 'help' => '定期的な面談（3か月に1回以上）の期限を出します'), array('k' => 'support_from', 'l' => '支援を始めた日', 't' => 'date', 'w' => 3),
            array('k' => 'hire_on', 'l' => '雇入れ・受入れの日', 't' => 'date', 'w' => 3), array('k' => 'left_on', 'l' => '離職・受入れが終わった日', 't' => 'date', 'w' => 3),
            array('k' => 'job', 'l' => '業務の内容', 'w' => 2), array('k' => 'address', 'l' => '住居地', 'w' => 2),
            array('k' => 'tel', 'l' => '電話番号', 'w' => 3), array('k' => 'lang', 'l' => 'よく分かる言語', 'ph' => '例：ベトナム語', 'w' => 3), array('k' => 'note', 'l' => 'メモ', 'w' => 3),
        ),
        'renewal' => array(
            array('k' => 'kind', 'l' => '申請の種類', 't' => 'select', 'req' => 1, 'o' => array('' => '（選ぶ）', 'renew' => '在留期間の更新', 'change' => '在留資格の変更'), 'w' => 3),
            array('k' => 'applied_on', 'l' => '申請した日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'office', 'l' => '申請先', 'ph' => '例：〇〇出入国在留管理局', 'w' => 3),
            array('k' => 'result', 'l' => '結果', 't' => 'select', 'req' => 1, 'o' => array('' => '（選ぶ）', 'pending' => '審査中', 'permit' => '許可', 'deny' => '不許可', 'withdraw' => '取り下げ'), 'w' => 3),
            array('k' => 'decided_on', 'l' => '結果が出た日', 't' => 'date', 'w' => 3),
            array('k' => 'new_status', 'l' => '新しい在留資格（変更のとき）', 't' => 'select', 'o' => $st, 'w' => 3),
            array('k' => 'new_until', 'l' => '新しい在留期間の満了日（許可のとき）', 't' => 'date', 'w' => 2, 'help' => '入れると外国人材の「在留期間の満了日」も直します'),
            array('k' => 'note', 'l' => 'メモ（取次をした人・追加の資料など）', 't' => 'textarea', 'w' => 1),
        ),
        'event' => array(
            array('k' => 'kind', 'l' => '出来事', 't' => 'select', 'req' => 1, 'o' => $ek, 'w' => 2), array('k' => 'worker_id', 'l' => '外国人材', 't' => 'worker', 'w' => 2),
            array('k' => 'occurred_on', 'l' => 'その出来事があった日', 't' => 'date', 'req' => 1, 'w' => 3, 'help' => '届出の期限はこの日から数えます（受入れ困難は、退職や1か月以上休む原因が生じた日）'),
            array('k' => 'due_on', 'l' => '期限（「その他」のときなど、自分で決めるとき）', 't' => 'date', 'w' => 3), array('k' => 'notified_on', 'l' => '届け出た日', 't' => 'date', 'w' => 3),
            array('k' => 'notifier', 'l' => '届け出た人', 'ph' => '例：受入れ先の総務 〇〇', 'w' => 2), array('k' => 'note', 'l' => '中身', 't' => 'textarea', 'w' => 1),
        ),
        'interview' => array(
            array('k' => 'held_on', 'l' => '面談した日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'target', 'l' => '面談した相手', 't' => 'select', 'req' => 1, 'o' => array('' => '（選ぶ）') + zr_targets(), 'w' => 3), array('k' => 'boss_name', 'l' => '監督する立場の人の名前（相手が上司のとき）', 'w' => 3),
            array('k' => 'method', 'l' => '方法', 't' => 'select', 'req' => 1, 'o' => array('' => '（選ぶ）') + zr_methods(), 'w' => 3, 'help' => 'オンライン面談は、相手が同意しているときに限ります。録画は契約の終了の日から1年以上保管します（運用要領）'),
            array('k' => 'interviewer', 'l' => '面談した人（支援責任者・支援担当者）', 'req' => 1, 'w' => 3), array('k' => 'lang', 'l' => '使った言語', 'w' => 3),
            array('k' => 'problem', 'l' => '問題の有無', 't' => 'select', 'req' => 1, 'o' => array('' => '（選ぶ）', 'none' => 'なし', 'yes' => 'あり'), 'w' => 3, 'help' => '労働に関する法令に違反していることなどを知ったときは、労働基準監督署などに通報します（特定技能基準省令 第3条第1項第1号ヌ）'),
            array('k' => 'content', 'l' => '聞いたこと・相談の中身', 't' => 'textarea', 'w' => 1), array('k' => 'action', 'l' => '対応したこと・通報したこと', 't' => 'textarea', 'w' => 1),
        ),
    );
    return $S[$t];
}

/* ================= データの置き場 ================= */
function zr_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!ZR_DEMO) return $id;
    $c = (string)($_COOKIE['zr_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(ZR_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c && PHP_SAPI !== 'cli') setcookie('zr_d', $id, array('expires' => time() + 86400 * 2, 'path' => rtrim(str_replace('\\', '/', dirname(zr_self())), '/') . '/', 'secure' => zr_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function zr_dir(): string
{
    $d = ZR_DATA_DIR . (ZR_DEMO ? '/demo/' . zr_sandbox() : '');
    if (!is_dir($d)) {
        mkdir($d, 0700, true);
        if (ZR_DEMO) zr_demo_sweep();
    }
    if (!is_file(ZR_DATA_DIR . '/.htaccess')) @file_put_contents(ZR_DATA_DIR . '/.htaccess', "Require all denied\n");
    return $d;
}
function zr_rmtree(string $d): void
{
    foreach (glob($d . '/{,.}[!.,!..]*', GLOB_BRACE) ?: array() as $f) is_dir($f) ? zr_rmtree($f) : @unlink($f);
    @rmdir($d);
}
function zr_demo_sweep(): void { foreach (glob(ZR_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) if (filemtime($d) < time() - 86400 * 2) zr_rmtree($d); }
/** 欄の決まりから列を作る（足りない列は足す）。 */
function zr_ensure_table(PDO $db, string $table, array $spec, string $extra): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS ' . $table . ' (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT, updated_at TEXT' . ($extra !== '' ? ', ' . $extra : '') . ')');
    $have = array_column($db->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
    foreach ($spec as $f) {
        if (in_array($f['k'], $have, true)) continue;
        $t = $f['t'] ?? 'text';
        $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $f['k'] . ' ' . (in_array($t, array('check', 'company', 'worker'), true) ? 'INTEGER' : "TEXT NOT NULL DEFAULT ''"));
    }
}
function zr_db(): PDO
{
    static $db = null;
    if ($db) return $db;
    $path = zr_dir() . '/kzairyu.sqlite'; $new = !is_file($path);
    $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA journal_mode=' . (ZR_DEMO ? 'DELETE' : 'WAL') . '; PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
    $db->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    zr_ensure_table($db, 'companies', zr_spec('company'), "rec_hash TEXT NOT NULL DEFAULT ''");
    zr_ensure_table($db, 'workers', zr_spec('worker'), '');
    zr_ensure_table($db, 'renewals', zr_spec('renewal'), 'worker_id INTEGER NOT NULL REFERENCES workers(id) ON DELETE CASCADE');
    zr_ensure_table($db, 'events', zr_spec('event'), "company_id INTEGER NOT NULL REFERENCES companies(id) ON DELETE CASCADE, reported_by TEXT NOT NULL DEFAULT '', report_kind TEXT NOT NULL DEFAULT ''");
    zr_ensure_table($db, 'interviews', zr_spec('interview'), 'company_id INTEGER NOT NULL REFERENCES companies(id) ON DELETE CASCADE, worker_id INTEGER NOT NULL REFERENCES workers(id) ON DELETE CASCADE');
    $db->exec("CREATE TABLE IF NOT EXISTS annuals (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER NOT NULL REFERENCES companies(id) ON DELETE CASCADE, year INTEGER NOT NULL, submitted_on TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '', updated_at TEXT, UNIQUE(company_id, year))");
    $db->exec('CREATE INDEX IF NOT EXISTS w_c ON workers(company_id); CREATE INDEX IF NOT EXISTS r_w ON renewals(worker_id, applied_on); CREATE INDEX IF NOT EXISTS e_c ON events(company_id, occurred_on); CREATE INDEX IF NOT EXISTS i_w ON interviews(worker_id, held_on)');
    if ($new && ZR_DEMO) zr_demo_seed($db);
    if (ZR_DEMO) @touch(zr_dir());
    return $db;
}
function zr_one(string $sql, array $a = array()): ?array { $s = zr_db()->prepare($sql); $s->execute($a); return $s->fetch() ?: null; }
function zr_all(string $sql, array $a = array()): array { $s = zr_db()->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function zr_exec(string $sql, array $a = array()): void { zr_db()->prepare($sql)->execute($a); }
function zr_set(string $k, ?string $v = null): string
{
    if ($v !== null) { zr_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', array($k, $v)); return $v; }
    return (string)(zr_one('SELECT v FROM settings WHERE k = ?', array($k))['v'] ?? '');
}
/** 何日以内なら「近い」とみるか（設定で変えられる。法令の日数ではない）。 */
function zr_soon_defaults(): array { return array('period' => array(90, '在留期間の満了'), 'card' => array(60, '在留カードの有効期間'), 'mendan' => array(21, '定期的な面談'), 'event' => array(7, '届出の期限'), 'annual' => array(60, '定期届出の期限'), 'taimen' => array(30, '対面での面談（1年に1回）')); }
function zr_soon(string $what): int { $v = (int)zr_set('soon_' . $what); return $v > 0 ? $v : zr_soon_defaults()[$what][0]; }
function zr_insert(string $table, array $v): int
{
    $v += array('created_at' => zr_now(), 'updated_at' => zr_now());
    zr_exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ')', array_values($v));
    return (int)zr_db()->lastInsertId();
}
function zr_update(string $table, int $id, array $v): void
{
    $v['updated_at'] = zr_now();
    zr_exec('UPDATE ' . $table . ' SET ' . implode(', ', array_map(fn($k) => $k . ' = ?', array_keys($v))) . ' WHERE id = ?', array_merge(array_values($v), array($id)));
}
function zr_get(string $table, int $id): ?array { return $id ? zr_one('SELECT * FROM ' . $table . ' WHERE id = ?', array($id)) : null; }
function zr_name(string $table, ?int $id, string $col = 'name'): string { static $c = array(); if (!$id) return ''; $k = $table . $id . $col; if (!isset($c[$k])) $c[$k] = (string)(zr_get($table, $id)[$col] ?? ''); return $c[$k]; }
function zr_active(string $col): string { return "($col = '' OR $col > '" . zr_today() . "')"; }

/* ================= 期限の目安 ================= */
function zr_level(string $date, int $soon): string { if ($date === '') return ''; $n = zr_days(zr_today(), $date); return $n < 0 ? 'over' : ($n <= $soon ? 'near' : 'ok'); }
function zr_lv_label(string $lv): string { return array('over' => '過ぎた', 'near' => '近い', 'ok' => '先', 'missing' => '未記入', 'pending' => '申請中')[$lv] ?? ''; }
/** 審査中の申請（いちばん新しいもの）。 */
function zr_pending(int $worker): ?array { return zr_one("SELECT * FROM renewals WHERE worker_id = ? AND result = 'pending' ORDER BY applied_on DESC, id DESC LIMIT 1", array($worker)); }
/** 更新の申請を受け付けはじめる日の目安（満了の3か月前から：出入国在留管理庁の公表。6か月以上の在留期間の人）。 */
function zr_renew_from(string $until): string { return $until === '' ? '' : zr_add_months($until, -ZR_RENEW_FROM_MONTHS); }
/** 特例期間の終わりの目安：満了の日までに申請して処分がまだなら、満了の日から2月を経過する日まで（入管法 第20条第6項・第21条第4項）。満了の日を過ぎてからの申請には当たらない。 */
function zr_tokurei_end(string $until, string $applied_on): string { return ($until !== '' && $applied_on !== '' && $applied_on <= $until) ? zr_add_months($until, ZR_TOKUREI_MONTHS) : ''; }
/** 定期的な面談の相手ごとの、最後の面談の日と次の目安（3か月に1回以上：運用要領）。 */
function zr_mendan(array $w): array
{
    $o = array();
    foreach (array_keys(zr_targets()) as $t) {
        $last = (string)(zr_one('SELECT MAX(held_on) d FROM interviews WHERE worker_id = ? AND target = ?', array((int)$w['id'], $t))['d'] ?? '');
        $start = (string)($w['support_from'] !== '' ? $w['support_from'] : $w['hire_on']);
        $due = $last !== '' ? zr_add_months($last, ZR_MENDAN_MONTHS) : ($start !== '' ? zr_add_months($start, ZR_MENDAN_MONTHS) : '');
        $o[$t] = array('last' => $last, 'due' => $due, 'lv' => $due === '' ? 'missing' : zr_level($due, zr_soon('mendan')));
    }
    return $o;
}
/** 支援をしている人か（1号特定技能・当社が支援・在籍中）。 */
function zr_supported(array $w): bool { return (int)$w['support'] === 1 && $w['status'] === 'ssw1' && ($w['left_on'] === '' || $w['left_on'] > zr_today()); }
/** オンライン面談をしているとき、1年に1回以上は対面が望まれる（運用要領）。直近1年にオンラインの面談が無ければ ''。 */
function zr_taimen_due(array $w): string
{
    $since = zr_add_months(zr_today(), -ZR_TAIMEN_MONTHS);
    if (!zr_one("SELECT id FROM interviews WHERE worker_id = ? AND target = 'self' AND method = 'online' AND held_on >= ? LIMIT 1", array((int)$w['id'], $since))) return '';
    $face = (string)(zr_one("SELECT MAX(held_on) d FROM interviews WHERE worker_id = ? AND target = 'self' AND method = 'face'", array((int)$w['id']))['d'] ?? '');
    $base = $face !== '' ? $face : (string)($w['support_from'] !== '' ? $w['support_from'] : $w['hire_on']);
    return $base !== '' ? zr_add_months($base, ZR_TAIMEN_MONTHS) : zr_today();
}
/** 外国人材の期限。戻り値: [['what' => 'period', 'label' => '在留期間の満了', 'date' => Y-m-d, 'lv' => over|near|ok|missing|pending, 'note' => ''], ...] */
function zr_worker_dues(array $w): array
{
    $o = array(); $until = (string)$w['period_until'];
    $p = zr_pending((int)$w['id']);
    if ($until === '') $o[] = array('what' => 'period', 'label' => '在留期間の満了', 'date' => '', 'lv' => in_array($w['status'], array('eijyu'), true) ? '' : 'missing', 'note' => '');
    elseif ($p) {
        $end = zr_tokurei_end($until, (string)$p['applied_on']);
        $o[] = array('what' => 'period', 'label' => '在留期間の満了（' . ($p['kind'] === 'change' ? '変更' : '更新') . 'を申請中）', 'date' => $until, 'lv' => $end !== '' && zr_today() > $end ? 'over' : 'pending',
            'note' => $end !== '' ? '特例期間の目安 ' . $end . ' まで（' . $p['applied_on'] . ' 申請）' : '満了の日を過ぎてからの申請（特例期間には当たらない）');
    } else {
        $lv = zr_level($until, zr_soon('period')); $from = zr_renew_from($until);
        $o[] = array('what' => 'period', 'label' => '在留期間の満了', 'date' => $until, 'lv' => $lv, 'note' => $lv === 'over' ? '' : (zr_today() >= $from ? '更新の受付の目安が始まっている（' . $from . 'から）' : '更新の受付の目安 ' . $from . 'から'));
    }
    if ($w['card_until'] !== '' && $w['card_until'] !== $until) $o[] = array('what' => 'card', 'label' => '在留カードの有効期間', 'date' => (string)$w['card_until'], 'lv' => zr_level((string)$w['card_until'], zr_soon('card')), 'note' => '');
    if (zr_supported($w)) {
        foreach (zr_mendan($w) as $t => $m) $o[] = array('what' => 'mendan_' . $t, 'label' => '定期的な面談（' . ($t === 'self' ? '本人' : '監督する立場の人') . '）', 'date' => $m['due'], 'lv' => $m['lv'], 'note' => $m['last'] !== '' ? '前回 ' . $m['last'] : 'まだ面談の記録が無い');
        $td = zr_taimen_due($w);
        if ($td !== '') $o[] = array('what' => 'taimen', 'label' => '対面での面談（オンラインのときも1年に1回）', 'date' => $td, 'lv' => zr_level($td, zr_soon('taimen')), 'note' => '');
    }
    return $o;
}
/** 資格外活動などで確かめたいこと（期限ではないもの）。 */
function zr_worker_issues(array $w): array
{
    $o = array(); $st = zr_statuses()[$w['status']] ?? null;
    if (!$st || ($w['left_on'] !== '' && $w['left_on'] <= zr_today())) return $o;
    if ($st['work'] === 'none') {
        if (!(int)$w['shikakugai']) $o[] = 'この在留資格（' . $st['name'] . '）は資格外活動の許可がないと働けません。許可の印が入っていません';
        if ((float)$w['weekly_hours'] > ZR_SHIKAKUGAI_HOURS) $o[] = '予定の1週の労働時間（' . (float)$w['weekly_hours'] . '時間）が、資格外活動の包括的な許可の' . ZR_SHIKAKUGAI_HOURS . '時間を超えています';
    }
    if ($w['period_until'] === '' && $w['status'] !== 'eijyu') $o[] = '在留期間の満了日が入っていません';
    if ($w['card_checked_on'] === '') $o[] = '在留カードの原本を確かめた日が入っていません';
    if ((int)$w['support'] === 1 && $w['status'] !== 'ssw1') $o[] = '支援の印がありますが、在留資格が特定技能1号ではありません';
    return $o;
}
/** 届出の期限：その日から14日以内（初日は数えない：民法 第140条）、外国人雇用状況届出は規則 第12条の数え方。自分で入れた期限があればそれ。 */
function zr_event_due(array $e, ?array $w = null): string
{
    if ($e['due_on'] !== '') return (string)$e['due_on'];
    $k = zr_event_kinds()[$e['kind']] ?? null; $d = (string)$e['occurred_on'];
    if (!$k || $d === '') return '';
    if ($k['days']) return zr_add_days($d, $k['days']);
    $insured = $w ? (int)$w['insured'] === 1 : true;   // 分からなければ早い方（被保険者）で数える
    $next_end = zr_month_end(substr(zr_add_months(substr($d, 0, 7) . '-01', 1), 0, 7));
    if ($e['kind'] === 'hw_hire') return $insured ? substr($next_end, 0, 8) . sprintf('%02d', ZR_HW_HIRE_DAY) : $next_end;
    if ($e['kind'] === 'hw_leave') return $insured ? zr_add_days($d, ZR_HW_LEAVE_DAYS) : $next_end;
    return '';
}
/** 定期届出の対象の期間（前年4月1日〜その年の3月31日）と期限（5月31日）。 */
function zr_annual_span(int $year): array { return array('from' => ($year - 1) . '-04-01', 'to' => $year . '-03-31', 'due' => $year . '-' . ZR_TEIKI_DUE_MD); }
/** その年の定期届出に載る特定技能の人（期間中に在籍していた人）。 */
function zr_annual_workers(int $co, int $year): array
{
    $s = zr_annual_span($year);
    return zr_all("SELECT * FROM workers WHERE company_id = ? AND status IN ('ssw1','ssw2') AND (hire_on = '' OR hire_on <= ?) AND (left_on = '' OR left_on >= ?) ORDER BY name", array($co, $s['to'], $s['from']));
}
/** 定期届出の期限の一覧。対象期間が始まっていて、期限から1年たっていない年。 */
function zr_annual_dues(?int $co = null, bool $all = false): array
{
    $o = array(); $y = (int)substr(zr_today(), 0, 4);
    foreach (zr_all('SELECT * FROM companies' . ($co ? ' WHERE id = ' . (int)$co : '') . ' ORDER BY name') as $c) {
        foreach (array($y - 1, $y, $y + 1) as $year) {
            $s = zr_annual_span($year);
            if ($s['from'] > zr_today() || zr_days($s['due'], zr_today()) > 365) continue;
            $ws = zr_annual_workers((int)$c['id'], $year); if (!$ws) continue;
            $a = zr_one('SELECT * FROM annuals WHERE company_id = ? AND year = ?', array((int)$c['id'], $year));
            $done = $a && $a['submitted_on'] !== '';
            $lv = $done ? 'ok' : zr_level($s['due'], zr_soon('annual'));
            if ($all || (!$done && $lv !== 'ok')) $o[] = array('c' => $c, 'year' => $year, 'span' => $s, 'workers' => count($ws), 'submitted_on' => $done ? $a['submitted_on'] : '', 'lv' => $lv, 'date' => $s['due']);
        }
    }
    return $o;
}
/** 期限の一覧（外国人材・届出・定期届出）と確かめたいこと。$all=false なら過ぎた・近い・未記入・申請中だけ。 */
function zr_dues(?int $company = null, bool $all = false): array
{
    $cw = $company ? ' AND company_id = ' . (int)$company : '';
    $out = array('workers' => array(), 'events' => array(), 'annual' => zr_annual_dues($company, $all), 'issues' => array());
    foreach (zr_all('SELECT * FROM workers WHERE ' . zr_active('left_on') . $cw . ' ORDER BY company_id, name') as $w) {
        foreach (zr_worker_dues($w) as $d) if ($d['lv'] !== '' && ($all || $d['lv'] !== 'ok')) $out['workers'][] = $d + array('w' => $w);
        foreach (zr_worker_issues($w) as $i) $out['issues'][] = array('w' => $w, 'text' => $i);
    }
    foreach (zr_all("SELECT * FROM events WHERE notified_on = ''" . $cw . ' ORDER BY occurred_on') as $e) {
        $w = zr_get('workers', (int)$e['worker_id']); $due = zr_event_due($e, $w);
        $out['events'][] = array('e' => $e, 'w' => $w, 'date' => $due, 'lv' => $due === '' ? 'missing' : zr_level($due, zr_soon('event')));
    }
    usort($out['workers'], fn($a, $b) => strcmp($a['date'] ?: '9999', $b['date'] ?: '9999'));
    usort($out['events'], fn($a, $b) => strcmp($a['date'] ?: '9999', $b['date'] ?: '9999'));
    return $out;
}
function zr_due_count(array $d, string $lv): int { $n = 0; foreach (array('workers', 'events', 'annual') as $k) foreach ($d[$k] as $x) if ($x['lv'] === $lv) $n++; return $n; }
/** 更新の受付の目安が始まっているのに、申請の記録が無い人。 */
function zr_not_applied(?int $company = null): array
{
    $o = array();
    foreach (zr_all("SELECT * FROM workers WHERE period_until <> '' AND " . zr_active('left_on') . ($company ? ' AND company_id = ' . (int)$company : '') . ' ORDER BY period_until') as $w)
        if (zr_today() >= zr_renew_from((string)$w['period_until']) && zr_today() <= $w['period_until'] && !zr_pending((int)$w['id'])) $o[] = $w;
    return $o;
}

/* ================= 画面の共通部品 ================= */
function zr_head(string $title): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
    $robots = !ZR_DEMO;   // 社内に置く前提なので、デモ以外は検索に出さない
    if ($robots) header('X-Robots-Tag: noindex');
    $c = h(ZR_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . ($robots ? '<meta name="robots" content="noindex">' : '') . '<meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#16535a;--ink:#16202b;--mut:#5a6676;--line:#d9e4e5;--paper:#f3f8f8;--soft:#e2f0f1}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:1140px;margin:0 auto;padding:14px}a{color:var(--bd)}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:16.5px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto;align-items:center}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:21px;margin:2px 0 8px;line-height:1.4;word-break:break-word}h2{font-size:16.5px;margin:0 0 8px}h3{font-size:15px;margin:12px 0 6px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:12px;padding:11px 18px;font-size:15px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #c9d3de}.btn.sm{font-size:13px;padding:6px 12px;border-radius:9px}.btn.big{font-size:18px;padding:15px 22px;width:100%}'
       . '.lv{display:inline-block;border-radius:7px;padding:1px 9px;font-size:12.5px;font-weight:900;white-space:nowrap}.lv.over,.lv.ng,.lv.yes{background:#fdeaea;color:#a11d1d;border:1px solid #eab6b6}.lv.near,.lv.missing,.lv.q{background:#fff4d6;color:#7a5200;border:1px solid #ecd08a}.lv.ok,.lv.none{background:#e2f0f1;color:#16535a;border:1px solid #a6cfd2}.lv.pending{background:#eee8fb;color:#4b2a91;border:1px solid #cbbcef}.lv.gray{background:#eef0f2;color:#4b5563;border:1px solid #d1d5db}'
       . 'input[type=text],input[type=password],input[type=search],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:9px 12px;background:#fff;color:var(--ink)}textarea{min-height:80px;line-height:1.7}'
       . 'label.f{display:block;font-size:13px;font-weight:800;margin:10px 0 4px}label.c{display:inline-flex;gap:6px;align-items:flex-start;margin:10px 12px 2px 0;font-size:14.5px;font-weight:700}label.c input{margin-top:6px}.req{color:#b42318}'
       . '.fg{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:0 12px}.fg>*{min-width:0}.w1{grid-column:span 6}.w2{grid-column:span 3}.w3{grid-column:span 2}'
       . '.grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.grid2>*{min-width:0}.grid4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.grid4>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:13.5px}th,td{border-bottom:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#e7f1f2;white-space:nowrap;font-size:12.5px}td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}td.d{white-space:nowrap}'
       . 'dl.meta{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:3px 14px;margin:0;font-size:13.5px}dl.meta dt{color:var(--mut)}dl.meta dd{margin:0;word-break:break-word}'
       . '.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;min-width:0;display:block}.stat b{display:block;font-size:24px;line-height:1.2}.stat span{font-size:12.5px;color:var(--mut)}a.stat{text-decoration:none;color:var(--ink)}.stat b.ng{color:#a11d1d}'
       . '.note{background:#fff8e6;border:1px solid #e9c46a;color:#5e4500;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.info{background:#edf6f7;border:1px solid #b5d6d9;color:#123f44;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e2f0f1;border:1px solid #9cc9cd;color:#16535a;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . '.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.bar select{width:auto;max-width:100%}.bar input[type=search]{max-width:280px}li{overflow-wrap:anywhere}ul.chk{margin:4px 0;padding-left:18px}'
       . '.choice{display:flex;gap:8px;flex-wrap:wrap}.choice label{flex:1 1 220px;border:2px solid var(--line);border-radius:12px;padding:12px;font-size:15px;font-weight:800;cursor:pointer;background:#fff}.choice input{margin-right:6px}.choice label:has(input:checked){border-color:var(--b);background:var(--soft)}'
       . '[hidden]{display:none!important}footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:760px){.grid2{grid-template-columns:minmax(0,1fr)}.grid4{grid-template-columns:repeat(2,minmax(0,1fr))}.w2,.w3{grid-column:span 6}nav.tabs{margin-left:0;width:100%}.scroll-x>table{min-width:680px}}'
       . '@media print{header.top,.noprint,footer,.demo{display:none!important}body{background:#fff;font-size:10.5pt}.card{border:0;padding:0;margin:0 0 10px}.wrap{max-width:none;padding:0}th{background:#eee!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.scroll-x{overflow:visible}}'
       . '</style></head><body>';
}
function zr_top(string $on = ''): void
{
    $tabs = zr_is_admin()
        ? array('' => 'ホーム', 'companies' => '取引先', 'workers' => '外国人材', 'events' => '届出', 'interviews' => '定期面談', 'annual' => '定期届出', 'due' => '期限の一覧', 'report' => '月次の報告')
        : array('tell' => '知らせる', 'tell_list' => '知らせたこと');
    $co = zr_co_user();
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(zr_u(zr_is_admin() ? '' : 'tell')) . '"><img src="kzairyu-mascot.png" width="32" height="36" alt="Kurage"><span>' . ZR_NAME . '<small>' . h($co ? $co['name'] . '（' . ZR_ORG_NAME . ' が管理）' : ZR_ORG_NAME) . '</small></span></a>';
    if ($on !== 'login') { echo '<nav class="tabs">'; foreach ($tabs as $p => $t) echo '<a class="' . ($p === $on ? 'on' : '') . '" href="' . h(zr_u($p)) . '">' . h($t) . '</a>'; echo '</nav>'; }
    echo '</div></header><div class="wrap">';
    if (ZR_DEMO) echo '<div class="demo">これはデモです。入っているのは架空の人材会社と取引先3社・外国人材の見本のデータで、あなた専用です（ほかの人には見えません）。2日たつと消えます。更新の申請を記録したり、面談を足したり、取引先の担当者の画面で「退職した」を知らせたり、月次の報告を印刷したりして試せます。</div>';
}
function zr_foot(): void
{
    echo '<p class="mut noprint" style="margin-top:16px">期限の表示は、入れた記録と、条文・出入国在留管理庁の公表ページで確かめた日数・月数から出した<b>目安</b>です。申請と届出をするのは、法令で決まった人（本人・受入れ先・雇う事業主）で、最終判断もその人が行います。出どころは <a href="' . h(zr_u('rules')) . '">決まりと出どころ</a> に載せています。</p>';
    echo '</div><footer>' . ZR_NAME . '　<a href="' . h(zr_u('rules')) . '">決まりと出どころ</a>';
    if (zr_is_admin()) echo '　<a href="' . h(zr_u('settings')) . '">設定</a>';
    if (!ZR_DEMO && zr_in()) echo '　<a href="' . h(zr_u('logout')) . '">ログアウト</a>';
    if (ZR_DEMO) echo '<p style="margin:6px 0">これはデモです。<a href="./#ref=kzairyu-demo-foot">製品の説明を見る</a></p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script>';
    echo '</footer></body></html>';
}
function zr_csrf(): string { if (empty($_SESSION['zr_csrf'])) $_SESSION['zr_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['zr_csrf']) . '">'; }
function zr_csrf_ok(): bool { return isset($_SESSION['zr_csrf'], $_POST['csrf']) && hash_equals((string)$_SESSION['zr_csrf'], (string)$_POST['csrf']); }
// ログインの印は、置いたフォルダと合言葉から作る（同じホストに複数置いても混ざらない・合言葉を変えると入り直し）
function zr_fp(): string { return hash('sha256', __DIR__ . "\0" . (string)ZR_PASS); }
// 取引先の担当者の印は、置いたフォルダ・会社の番号・その会社の合言葉のハッシュから作る（合言葉を変えるか消すと入り直し）
function zr_co_fp(array $c): string { return hash('sha256', __DIR__ . "\0co\0" . (int)$c['id'] . "\0" . (string)$c['rec_hash']); }
function zr_is_admin(): bool { return ZR_DEMO ? empty($_SESSION['zr_partner_demo']) : (ZR_PASS !== '' && isset($_SESSION['zr_in']) && hash_equals(zr_fp(), (string)$_SESSION['zr_in'])); }
/** 取引先の担当者として入っているなら、その会社。毎回、台帳の合言葉と突き合わせる（デモは見本の会社に切り替えて試せる）。 */
function zr_co_user(): ?array
{
    static $c = false;
    if ($c !== false) return $c;
    $c = null;
    if (ZR_DEMO && !empty($_SESSION['zr_partner_demo'])) return $c = zr_get('companies', (int)$_SESSION['zr_partner_demo']);
    if (zr_is_admin() || empty($_SESSION['zr_co']) || !is_array($_SESSION['zr_co'])) return $c;
    $x = zr_get('companies', (int)($_SESSION['zr_co'][0] ?? 0));
    if ($x && $x['rec_hash'] !== '' && hash_equals(zr_co_fp($x), (string)($_SESSION['zr_co'][1] ?? ''))) $c = $x;
    return $c;
}
function zr_in(): bool { return zr_is_admin() || zr_co_user() !== null; }
function zr_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function zr_go(string $url): void { header('Location: ' . $url); }
function zr_404(string $why = '見つかりません'): void { http_response_code(404); zr_head($why . '｜' . ZR_NAME); zr_top(''); echo '<div class="card"><h1>' . h($why) . '</h1><a class="btn" href="' . h(zr_u()) . '">はじめの画面へ</a></div>'; zr_foot(); }
function zr_msgs(string $msg, string $err): string { return ($msg !== '' ? '<div class="ok-msg">' . h($msg) . '</div>' : '') . ($err !== '' ? '<div class="err">' . h($err) . '</div>' : ''); }
function zr_tag(string $cls, string $text): string { return '<span class="lv ' . h($cls) . '">' . h($text) . '</span>'; }
/** 期限の日付と残りの日数。 */
function zr_lv(string $lv, string $date): string
{
    if ($lv === 'missing') return zr_tag('missing', '未記入');
    if ($date === '') return '<span class="mut">—</span>';
    $n = zr_days(zr_today(), $date);
    if ($lv === 'pending') return '<b>' . h($date) . '</b> ' . zr_tag('pending', '申請中');
    return '<b>' . h($date) . '</b> ' . ($n < 0 ? zr_tag('over', (-$n) . '日過ぎた') : zr_tag($lv === 'near' ? 'near' : 'ok', 'あと' . $n . '日'));
}
function zr_company_opts(int $sel, bool $all = true): string
{
    $o = $all ? '<option value="0">取引先（すべて）</option>' : '';
    foreach (zr_all('SELECT id, name FROM companies ORDER BY name') as $c) $o .= '<option value="' . (int)$c['id'] . '"' . ($sel === (int)$c['id'] ? ' selected' : '') . '>' . h($c['name']) . '</option>';
    return $o;
}
function zr_kind_label(string $k): string { return array('haken' => '派遣先', 'ukeire' => '特定技能の受入れ先', 'koyou' => '雇う取引先')[$k] ?? ''; }

/* ----- 欄を描く・読む ----- */
/** $co は取引先の番号（外国人材の選ぶ欄を、その会社の分に絞る）。 */
function zr_fields(array $spec, array $v, int $co = 0): string
{
    $o = '<div class="fg">';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $val = (string)($v[$k] ?? ''); $w = 'w' . ($f['w'] ?? 2);
        $lab = h($f['l']) . (!empty($f['req']) ? ' <span class="req">*</span>' : '');
        if ($t === 'check') { $o .= '<div class="' . $w . '"><label class="c"><input type="checkbox" id="f_' . h($k) . '" name="' . h($k) . '" value="1"' . ((int)$val ? ' checked' : '') . '> <span>' . $lab . '</span></label>' . (!empty($f['help']) ? '<p class="mut" style="margin:0 0 0 24px">' . h($f['help']) . '</p>' : '') . '</div>'; continue; }
        $o .= '<div class="' . $w . '"><label class="f" for="f_' . h($k) . '">' . $lab . '</label>';
        if ($t === 'select' || isset(zr_ref_tables()[$t])) {
            $opts = $f['o'] ?? array();
            if (isset(zr_ref_tables()[$t])) $opts = array('' => '（選ぶ）') + zr_ref_opts($t, $co, (int)$val);
            $o .= '<select id="f_' . h($k) . '" name="' . h($k) . '">'; foreach ($opts as $ok => $ot) $o .= '<option value="' . h($ok) . '"' . ((string)$ok === $val ? ' selected' : '') . '>' . h($ot) . '</option>'; $o .= '</select>';
        } elseif ($t === 'textarea') $o .= '<textarea id="f_' . h($k) . '" name="' . h($k) . '">' . h($val) . '</textarea>';
        else $o .= '<input type="text" id="f_' . h($k) . '" name="' . h($k) . '" value="' . h($val) . '"' . (!empty($f['ph']) ? ' placeholder="' . h($f['ph']) . '"' : ($t === 'date' ? ' placeholder="2026-04-01"' : '')) . ($t === 'date' ? ' autocomplete="off"' : '') . '>';
        if (!empty($f['help'])) $o .= '<p class="mut" style="margin:2px 0 0">' . h($f['help']) . '</p>';
        $o .= '</div>';
    }
    return $o . '</div>';
}
function zr_ref_tables(): array { return array('company' => 'companies', 'worker' => 'workers'); }
/** 選ぶ欄の中身。辞めた人は、いま選ばれている人以外は出さない。 */
function zr_ref_opts(string $t, int $co, int $cur): array
{
    $o = array();
    if ($t === 'company') { foreach (zr_all('SELECT id, name FROM companies ORDER BY name') as $x) $o[(string)$x['id']] = $x['name']; return $o; }
    foreach (zr_all('SELECT id, name, company_id FROM workers WHERE ' . ($co ? 'company_id = ' . $co : '1') . ' AND (' . zr_active('left_on') . ' OR id = ' . $cur . ') ORDER BY name') as $x) $o[(string)$x['id']] = ($co ? '' : zr_name('companies', (int)$x['company_id']) . '：') . $x['name'];
    return $o;
}
/** 送られた値を欄の決まりで読む。日付は Y-m-d に揃える。戻り値は [値, エラー]。 */
function zr_read(array $spec, array $src): array
{
    $v = array(); $err = '';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text';
        if ($t === 'check') { $v[$k] = !empty($src[$k]) ? 1 : 0; continue; }
        $raw = trim((string)($src[$k] ?? ''));
        if (isset(zr_ref_tables()[$t])) { $v[$k] = (int)$raw ?: null; if (!empty($f['req']) && !$v[$k] && !$err) $err = $f['l'] . 'を選んでください。'; continue; }
        if ($t === 'date' && $raw !== '') { $d = zr_date($raw); if ($d === '' && !$err) $err = $f['l'] . 'は 2026-04-01 のように入れてください。'; $raw = $d ?: $raw; }
        if ($t === 'select' && !array_key_exists($raw, $f['o'])) $raw = '';
        if (!empty($f['req']) && $raw === '' && !$err) $err = $f['l'] . ($t === 'select' ? 'を選んでください。' : 'を入れてください。');
        $v[$k] = mb_substr($raw, 0, $t === 'textarea' ? 4000 : 300);
    }
    return array($v, $err);
}
/** 先の日付を入れてはいけない欄（起きたこと・したことの日）。 */
function zr_no_future(array $v, array $keys): string
{
    foreach ($keys as $k => $label) if (($v[$k] ?? '') !== '' && $v[$k] > zr_today()) return $label . 'に先の日付は入れられません。';
    return '';
}

/* ================= 入口 ================= */
if (PHP_SAPI !== 'cli' || getenv('ZR_WEB_TEST')) {
    session_name('kzairyu_' . substr(hash('sha256', __DIR__), 0, 12)); session_start();
    $p = (string)($_GET['p'] ?? '');
    if (($_GET['api'] ?? '') === 'mcp') { zr_api_mcp(); exit; }
    if ($p === 'logout') { $_SESSION = array(); session_regenerate_id(true); zr_go(zr_u()); exit; }
    if (ZR_DEMO && $p === 'demo_partner') { $cid = (int)($_GET['co'] ?? 0); if (zr_get('companies', $cid)) $_SESSION['zr_partner_demo'] = $cid; zr_go(zr_u('tell')); exit; }
    if (ZR_DEMO && $p === 'demo_admin') { unset($_SESSION['zr_partner_demo']); zr_go(zr_u()); exit; }
    if ($p === 'login' || !zr_in()) { zr_page_login(); exit; }
    $id = (int)($_GET['id'] ?? 0);
    if (!zr_is_admin()) {   // 取引先の担当者は、自分の会社の「知らせる」画面だけ
        if ($p === 'tell_list') zr_page_tell_list(); elseif ($p === 'rules') zr_page_rules(); else zr_page_tell();
        exit;
    }
    switch ($p) {
        case 'settings': zr_page_settings(); break;
        case 'rules': zr_page_rules(); break;
        case 'companies': zr_page_companies(); break;
        case 'company': zr_page_company($id); break;
        case 'company_edit': zr_page_company_edit($id); break;
        case 'workers': zr_page_workers(); break;
        case 'worker': zr_page_worker($id); break;
        case 'worker_edit': zr_page_worker_edit($id); break;
        case 'renewal_edit': zr_page_renewal_edit($id); break;
        case 'events': zr_page_events(); break;
        case 'event_edit': zr_page_event_edit($id); break;
        case 'interviews': zr_page_interviews(); break;
        case 'interview_edit': zr_page_interview_edit($id); break;
        case 'annual': zr_page_annual(); break;
        case 'due': zr_page_due(); break;
        case 'report': zr_page_report(); break;
        case 'print': zr_page_print(); break;
        case 'csv': zr_page_csv(); break;
        case 'tell': case 'tell_list': zr_page_events(); break;
        default: zr_page_home();
    }
}

/* ================= 画面 ================= */
function zr_page_login(): void
{
    $err = '';
    if (zr_post()) {
        $pass = (string)($_POST['pass'] ?? '');
        $ff = zr_dir() . '/login_fail.json'; $now = time(); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $fails = is_file($ff) ? (json_decode((string)file_get_contents($ff), true) ?: array()) : array();
        $mine = array_values(array_filter($fails[$ip] ?? array(), fn($t) => $t > $now - 600));
        if (count($mine) >= 10) $err = '合言葉の間違いが続いたため、しばらく止めています。10分ほどたってから入れてください。';
        else {
            if (ZR_PASS !== '' && hash_equals((string)ZR_PASS, $pass)) { session_regenerate_id(true); $_SESSION = array('zr_in' => zr_fp()); zr_go(zr_u()); return; }
            if ($pass !== '') foreach (zr_all("SELECT * FROM companies WHERE rec_hash <> ''") as $c) if (password_verify($pass, (string)$c['rec_hash'])) { session_regenerate_id(true); $_SESSION = array('zr_co' => array((int)$c['id'], zr_co_fp($c))); zr_go(zr_u('tell')); return; }
            $err = ZR_PASS === '' && !zr_one("SELECT id FROM companies WHERE rec_hash <> '' LIMIT 1") ? '合言葉（ZR_PASS）が設定されていません。kzairyu_config.php に書いてください。' : '合言葉が違います。';
            if ($pass !== '') { $mine[] = $now; $fails = array_filter($fails, fn($ts) => max($ts) > $now - 600); $fails[$ip] = $mine; @file_put_contents($ff, json_encode($fails), LOCK_EX); }
            usleep(600000);
        }
    }
    zr_head('ログイン｜' . ZR_NAME); zr_top('login');
    echo '<div class="card" style="max-width:440px;margin:30px auto"><h1>ログイン</h1>' . ($err ? '<div class="err">' . h($err) . '</div>' : '')
       . '<form method="post"><label class="f">合言葉</label><input type="password" name="pass" autocomplete="current-password" autofocus><p style="margin-top:12px"><button class="btn">入る</button></p></form>'
       . '<p class="mut">会社（派遣会社・登録支援機関）の人は会社の合言葉で、取引先の担当者は取引先ごとの合言葉で入ります。取引先の合言葉では、その会社の外国人材の「退職・休業・住所の変更」などを知らせる画面だけが開きます。</p></div>';
    zr_foot();
}

function zr_page_home(): void
{
    $d = zr_dues(); $na = zr_not_applied();
    $cs = zr_all('SELECT * FROM companies ORDER BY name');
    zr_head('ホーム｜' . ZR_NAME); zr_top('');
    echo '<div class="card"><h1>外国人材の在留期限・届出・面談の台帳</h1><p class="mut">取引先ごとに、外国人材の在留期間の満了日と在留カード、更新・変更の申請、届出が要る出来事（随時届出・本人の届出・外国人雇用状況届出）、定期的な面談、定期届出をまとめ、期限の近いものを一覧にします。</p>';
    if (!$cs) echo '<div class="note">はじめに「取引先」で会社を足し、外国人材を入れてください。取引先に合言葉を決めると、その会社の担当者がスマホで「退職した」「1か月以上休む」「住所が変わった」を知らせられます。</div>';
    $st = fn(string $href, int $n, string $label, bool $bad = true) => '<a class="stat" href="' . h($href) . '"><b' . ($n && $bad ? ' class="ng"' : '') . '>' . $n . '</b><span>' . $label . '</span></a>';
    $cnt = fn(array $whats, array $lvs) => count(array_filter($d['workers'], fn($x) => in_array(preg_replace('/_.*$/', '', $x['what']), $whats, true) && in_array($x['lv'], $lvs, true)));
    echo '<div class="grid4" style="margin-top:8px">'
       . $st(zr_u('due') . '#workers', $cnt(array('period'), array('over', 'near')), '在留期間の満了が過ぎた・' . zr_soon('period') . '日以内（申請中を除く）')
       . $st(zr_u('due') . '#notapplied', count($na), '更新の受付の目安（満了の' . ZR_RENEW_FROM_MONTHS . 'か月前）が始まったのに申請の記録が無い')
       . $st(zr_u('due') . '#workers', $cnt(array('period'), array('pending')), '更新・変更を申請中（特例期間の目安つき）', false)
       . $st(zr_u('due') . '#workers', $cnt(array('card'), array('over', 'near')), '在留カードの有効期間が過ぎた・近い')
       . $st(zr_u('due') . '#workers', $cnt(array('mendan', 'taimen'), array('over', 'near', 'missing')), '定期的な面談（3か月に1回以上）が過ぎた・近い')
       . $st(zr_u('due') . '#events', count(array_filter($d['events'], fn($x) => $x['lv'] !== 'ok')), '届出がまだ（期限が過ぎた・近い）')
       . $st(zr_u('annual'), count($d['annual']), '定期届出（毎年5月31日まで）がまだ・近い')
       . $st(zr_u('due') . '#issues', count($d['issues']), '資格外活動・在留カードなどで確かめたいこと')
       . '</div></div>';
    $tells = zr_all("SELECT * FROM events WHERE reported_by = 'company' AND notified_on = '' ORDER BY id DESC LIMIT 8");
    if ($tells) {
        echo '<div class="card"><h2>取引先から届いた知らせ（届出がまだのもの）</h2><div class="scroll-x"><table><tr><th>取引先</th><th>外国人材</th><th>知らせ</th><th>あった日</th><th>届出の期限</th></tr>';
        foreach ($tells as $e) { $w = zr_get('workers', (int)$e['worker_id']); $due = zr_event_due($e, $w); echo '<tr><td>' . h(zr_name('companies', (int)$e['company_id'])) . '</td><td>' . h($w['name'] ?? '') . '</td><td><a href="' . h(zr_u('event_edit', array('id' => $e['id']))) . '">' . h(zr_partner_kinds()[$e['report_kind']]['label'] ?? zr_event_label((string)$e['kind'])) . '</a></td><td class="d">' . h($e['occurred_on']) . '</td><td class="d">' . zr_lv($due === '' ? 'missing' : zr_level($due, zr_soon('event')), $due) . '</td></tr>'; }
        echo '</table></div></div>';
    }
    if ($cs) {
        echo '<div class="card"><h2>取引先</h2><div class="scroll-x"><table><tr><th>取引先</th><th>形</th><th class="n">外国人材</th><th>期限（過ぎた・近い）</th><th class="n">届出がまだ</th></tr>';
        foreach ($cs as $c) {
            $cd = zr_dues((int)$c['id']); $over = zr_due_count($cd, 'over'); $near = zr_due_count($cd, 'near');
            echo '<tr><td><a href="' . h(zr_u('company', array('id' => $c['id']))) . '"><b>' . h($c['name']) . '</b></a></td><td>' . h(zr_kind_label((string)$c['kind'])) . '</td><td class="n">' . (int)zr_one('SELECT COUNT(*) n FROM workers WHERE company_id = ? AND ' . zr_active('left_on'), array((int)$c['id']))['n'] . '</td><td>' . ($over ? zr_tag('over', '過ぎた ' . $over) . ' ' : '') . ($near ? zr_tag('near', '近い ' . $near) : '') . (!$over && !$near ? zr_tag('ok', 'なし') : '') . '</td><td class="n">' . count($cd['events']) . '</td></tr>';
        }
        echo '</table></div></div>';
    }
    $soon = array_slice(array_values(array_filter($d['workers'], fn($x) => $x['lv'] !== 'missing')), 0, 12);
    if ($soon) {
        echo '<div class="card"><div class="bar"><h2 style="margin:0">近い期限</h2><span style="flex:1"></span><a class="btn gray sm" href="' . h(zr_u('due')) . '">期限の一覧</a></div><div class="scroll-x" style="margin-top:8px"><table><tr><th>取引先</th><th>外国人材</th><th>期限</th><th>日付</th><th>メモ</th></tr>';
        foreach ($soon as $x) echo '<tr><td>' . h(zr_name('companies', (int)$x['w']['company_id'])) . '</td><td><a href="' . h(zr_u('worker', array('id' => $x['w']['id']))) . '">' . h($x['w']['name']) . '</a></td><td>' . h($x['label']) . '</td><td class="d">' . zr_lv($x['lv'], $x['date']) . '</td><td class="mut">' . h($x['note']) . '</td></tr>';
        echo '</table></div></div>';
    }
    zr_foot();
}

function zr_page_settings(): void
{
    $msg = '';
    if (zr_post() && zr_csrf_ok()) { foreach (array_keys(zr_soon_defaults()) as $k) { $n = (int)($_POST['soon_' . $k] ?? 0); if ($n > 0 && $n < 400) zr_set('soon_' . $k, (string)$n); } $msg = '保存しました。'; }
    zr_head('設定｜' . ZR_NAME); zr_top('');
    echo '<div class="card" style="max-width:720px"><h1>設定</h1>' . zr_msgs($msg, '') . '<form method="post">' . zr_csrf() . '<p class="mut">何日前から「近い」とみるかを決めます。法令の日数ではなく、案内や書類の準備にかかる時間から決める値です。</p>';
    foreach (zr_soon_defaults() as $k => [$def, $label]) echo '<label class="f">' . h($label) . 'が「近い」とみる日数（初めは ' . $def . '日）</label><input type="text" name="soon_' . h($k) . '" value="' . zr_soon($k) . '" inputmode="numeric">';
    echo '<p style="margin-top:12px"><button class="btn">保存</button></p></form>'
       . '<h2 style="margin-top:18px">会社の名前・合言葉・AI の窓口</h2><p class="mut">kzairyu_config.php に書きます（ZR_ORG_NAME・ZR_PASS・ZR_API_TOKEN）。取引先の合言葉は、取引先の画面の「直す・合言葉」で決めます。</p></div>';
    zr_foot();
}

function zr_page_rules(): void
{
    zr_head('決まりと出どころ｜' . ZR_NAME); zr_top('');
    $P = zr_pages();
    $pl = fn(string $k) => '<a href="' . h($P[$k]['url']) . '" target="_blank" rel="noopener">' . h($P[$k]['name']) . '</a>';
    echo '<div class="card"><h1>決まりと出どころ</h1><p class="mut">e-Gov 法令API で条文を、出入国在留管理庁の公表ページで運用を確かめ、短くしたものです。目安で、申請と届出の判断は届け出る人が行います。手続きの中身は、地方出入国在留管理官署・ハローワークの案内で確かめてください。</p>';
    echo '<h2>在留期間の更新</h2><div class="scroll-x"><table><tr><th>こと</th><th>決まり（短くしたもの）</th><th>根拠</th></tr>'
       . '<tr><td>申請できる時期</td><td>在留期間の満了する日まで。6か月以上の在留期間を持つ人は、満了する' . ZR_RENEW_FROM_MONTHS . 'か月前から（真にやむを得ない事情があれば、それより前に受け付けることもある）</td><td>入管法 第21条・規則 第21条第1項、' . $pl('renew') . '</td></tr>'
       . '<tr><td>特例期間</td><td>満了の日までに申請して、満了の日までに処分がされないときは、処分がされる時か、満了の日から' . ZR_TOKUREI_MONTHS . '月を経過する日が終了する時の、早い方まで引き続き在留できる（30日以下の在留期間の人を除く）</td><td>入管法 第20条第6項（第21条第4項で準用）、' . $pl('tokurei') . '</td></tr>'
       . '</table></div>';
    echo '<h2 style="margin-top:14px">届出（14日以内）</h2><div class="scroll-x"><table><tr><th>出来事</th><th>届け出る人・先</th><th>根拠</th></tr>';
    foreach (zr_event_kinds() as $k => $e) if ($e['days']) echo '<tr><td>' . h($e['label']) . '</td><td>' . h($e['who']) . '→' . h($e['to']) . '（' . (int)$e['days'] . '日以内）</td><td>' . h($e['basis']) . '</td></tr>';
    echo '</table></div><p class="mut">特定技能所属機関の随時届出は、該当することとなった日から' . ZR_NOTIFY_DAYS . '日以内です（規則 第19条の17第2項）。受入れの継続が困難になったときは、退職や1か月以上活動できない原因となる事由が生じた日から数えます（' . $pl('todoke') . '）。随時届出は受入れ先が出し、支援を委託された登録支援機関が代わりに出すことはできません（同）。期間の初日は数えません（民法 第140条）。</p>';
    echo '<h2 style="margin-top:14px">外国人雇用状況届出（ハローワーク）</h2><div class="scroll-x"><table><tr><th>場合</th><th>期限</th><th>根拠</th></tr>'
       . '<tr><td>雇用保険の被保険者を雇い入れた</td><td>雇い入れた月の翌月' . ZR_HW_HIRE_DAY . '日まで</td><td>労働施策総合推進法 第28条第1項・規則 第12条第1項</td></tr>'
       . '<tr><td>雇用保険の被保険者が離職した</td><td>離職した日の翌日から起算して' . ZR_HW_LEAVE_DAYS . '日以内</td><td>規則 第12条第1項</td></tr>'
       . '<tr><td>被保険者でない人の雇入れ・離職</td><td>その月の翌月の末日まで</td><td>規則 第12条第2項</td></tr>'
       . '<tr><td>対象から除かれる人</td><td>外交・公用の在留資格の人と特別永住者</td><td>労働施策総合推進法 第7条・規則 第1条の2</td></tr>'
       . '</table></div>';
    echo '<h2 style="margin-top:14px">1号特定技能外国人の支援と定期届出</h2><div class="scroll-x"><table><tr><th>こと</th><th>決まり（短くしたもの）</th><th>根拠</th></tr>'
       . '<tr><td>定期的な面談</td><td>支援責任者か支援担当者が、本人と、監督する立場の人（直接の上司や雇用先の代表者など）のそれぞれと、' . ZR_MENDAN_MONTHS . 'か月に1回以上面談する。派遣のときは派遣先の監督する立場の人と面談する。問題を知ったら労働基準監督署などに通報する</td><td>特定技能基準省令 第3条第1項第1号ヌ、' . $pl('yoryo') . '</td></tr>'
       . '<tr><td>オンライン面談</td><td>相手が同意しているときはできる。録画を契約の終了の日から1年以上保管する。対面を希望されたら対面で。オンラインを使うときも1年に1回以上は対面が望まれる</td><td>' . $pl('yoryo') . '</td></tr>'
       . '<tr><td>支援の記録</td><td>支援の状況に係る文書を作り、特定技能雇用契約の終了の日から' . ZR_KEEP_YEARS . '年以上備えて置く</td><td>特定技能基準省令 第2条第2項第3号</td></tr>'
       . '<tr><td>定期届出</td><td>特定技能所属機関が、毎年5月31日までに、前年の4月1日からその年の3月31日までの分を届け出る。支援の全部を委託しているときは、登録支援機関の支援の実施状況も取りまとめて出す</td><td>入管法 第19条の18第2項・規則 第19条の18第3項、' . $pl('todoke') . '</td></tr>'
       . '</table></div>';
    echo '<h2 style="margin-top:14px">本人の届出・在留カード・資格外活動</h2><div class="scroll-x"><table><tr><th>こと</th><th>決まり（短くしたもの）</th><th>根拠</th></tr>'
       . '<tr><td>所属機関などの届出</td><td>在留資格ごとに、活動する機関・契約の相手方の名称や所在地の変更・消滅、離脱・移籍、契約の終了・新たな締結などがあったら14日以内に本人が届け出る</td><td>入管法 第19条の16</td></tr>'
       . '<tr><td>住居地の変更</td><td>新しい住居地に移った日から14日以内に、その市区町村に在留カードを出して届け出る</td><td>入管法 第19条の9第1項</td></tr>'
       . '<tr><td>在留カード</td><td>在留資格・在留期間の満了の日・在留カードの番号と有効期間の満了の日・就労制限の有無などが書かれる。中長期在留者は常に持ち歩く</td><td>入管法 第19条の4第1項・第23条第2項</td></tr>'
       . '<tr><td>資格外活動の包括的な許可</td><td>1週について' . ZR_SHIKAKUGAI_HOURS . '時間以内（留学の人は、学則で決まった長期休業期間は1日8時間以内）</td><td>入管法施行規則 第19条第5項第1号</td></tr>'
       . '</table></div>';
    echo '<h2 style="margin-top:14px">確かめていないこと（未確認）</h2><ul class="mut">'
       . '<li>在留資格ごとの在留期間の長さ（何年が付くか）。在留カードに書かれた満了日を入れてください。</li>'
       . '<li>特定技能1号の通算の在留期間の上限の数え方。このシステムでは数えません。</li>'
       . '<li>在留カードの番号が失効していないかの照会。出入国在留管理庁の照会の仕組みで確かめてください（このシステムはつながりません）。</li>'
       . '<li>分野ごとの上乗せの決まり（協議会への加入など）と、育成就労制度（令和9年4月から）の届出。</li>'
       . '<li>オンラインでの届出（電子届出）の手順。届出の書式は出入国在留管理庁の様式一覧で確かめてください。</li>'
       . '</ul>';
    echo '<h2 style="margin-top:14px">確かめた法令と版</h2><ul class="mut">';
    foreach (zr_laws() as $k => $l) echo '<li><a href="' . h(zr_law_url($k)) . '" target="_blank" rel="noopener">' . h($l['name']) . '</a>（' . h($l['ver']) . '）</li>';
    echo '</ul></div>';
    zr_foot();
}

/* ----- 取引先 ----- */
function zr_page_companies(): void
{
    $cs = zr_all('SELECT * FROM companies ORDER BY name');
    zr_head('取引先｜' . ZR_NAME); zr_top('companies');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">取引先</h1><span style="flex:1"></span><a class="btn sm" href="' . h(zr_u('company_edit')) . '">＋ 取引先を足す</a></div><p class="mut" style="margin-top:6px">外国人材を派遣している会社、特定技能の受入れ先（支援を受託している会社）、期限と届出の管理を頼まれている会社です。</p>';
    echo '<div class="scroll-x"><table><tr><th>取引先</th><th>形</th><th>担当者</th><th class="n">外国人材</th><th>支援委託契約</th><th>知らせの合言葉</th></tr>';
    foreach ($cs as $c) echo '<tr><td><a href="' . h(zr_u('company', array('id' => $c['id']))) . '"><b>' . h($c['name']) . '</b></a><br><span class="mut">' . h($c['address']) . '</span></td><td>' . h(zr_kind_label((string)$c['kind'])) . '</td><td>' . h($c['contact']) . '<br><span class="mut">' . h($c['tel']) . '</span></td><td class="n">' . (int)zr_one('SELECT COUNT(*) n FROM workers WHERE company_id = ? AND ' . zr_active('left_on'), array((int)$c['id']))['n'] . '</td><td class="d">' . h($c['itaku_from'] !== '' ? $c['itaku_from'] . '〜' . $c['itaku_until'] : '') . '</td><td>' . ($c['rec_hash'] !== '' ? zr_tag('ok', '決めてある') : zr_tag('gray', 'まだ')) . '</td></tr>';
    echo '</table></div>' . (!$cs ? '<p class="mut">取引先がまだありません。</p>' : '') . '</div>';
    zr_foot();
}
function zr_page_company_edit(int $id): void
{
    $c = zr_get('companies', $id); if ($id && !$c) { zr_404(); return; }
    $err = ''; $v = $c ?: array();
    if (zr_post()) {
        [$v, $err] = zr_read(zr_spec('company'), $_POST);
        $rp = (string)($_POST['rec_pass'] ?? '');
        if (!zr_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $c) {
            if (zr_one('SELECT id FROM interviews WHERE company_id = ? LIMIT 1', array($id))) $err = '面談の記録があるので消せません（支援の記録は契約の終了の日から1年以上備えて置きます）。';
            else { zr_exec('DELETE FROM workers WHERE company_id = ?', array($id)); zr_exec('DELETE FROM companies WHERE id = ?', array($id)); zr_go(zr_u('companies')); return; }
        }
        if (!$err && $v['itaku_from'] !== '' && $v['itaku_until'] !== '' && $v['itaku_until'] < $v['itaku_from']) $err = '支援委託契約の終わる日が、結んだ日より前です。';
        if (!$err && $rp !== '' && mb_strlen($rp) < 8) $err = '知らせの合言葉は8文字以上にしてください。';
        if (!$err && $rp !== '' && ZR_PASS !== '' && hash_equals((string)ZR_PASS, $rp)) $err = '知らせの合言葉は、会社の合言葉と違うものにしてください。';
        if (!$err && $rp !== '') foreach (zr_all("SELECT id, rec_hash FROM companies WHERE rec_hash <> '' AND id <> ?", array($id)) as $o) if (password_verify($rp, (string)$o['rec_hash'])) { $err = 'ほかの取引先と同じ合言葉は使えません。'; break; }
        if (!$err) {
            if ($rp !== '') $v['rec_hash'] = password_hash($rp, PASSWORD_DEFAULT);
            if (!empty($_POST['rec_clear'])) $v['rec_hash'] = '';
            if ($c) zr_update('companies', $id, $v); else $id = zr_insert('companies', $v);
            zr_go(zr_u('company', array('id' => $id))); return;
        }
    }
    zr_head(($c ? '取引先を直す' : '取引先を足す') . '｜' . ZR_NAME); zr_top('companies');
    echo '<div class="card"><h1>' . ($c ? '取引先を直す' : '取引先を足す') . '</h1>' . zr_msgs('', $err) . '<form method="post">' . zr_csrf() . zr_fields(zr_spec('company'), $v)
       . '<h2 style="margin-top:16px">知らせの合言葉（取引先の担当者がスマホで入るとき）</h2><p class="mut">この合言葉で入ると、この会社の外国人材について「退職した」「1か月以上休む」「住所が変わった」などを知らせる画面と、知らせたことの一覧だけが開きます。在留カードの番号や他社の情報は見えません。' . ($c && $c['rec_hash'] !== '' ? '<b>いまは決めてあります。</b>変えるときだけ入れてください（変えると、入っている人は入り直しになります）。' : 'いまは決めてありません。') . '</p>'
       . '<input type="password" name="rec_pass" autocomplete="new-password" placeholder="8文字以上">' . ($c && $c['rec_hash'] !== '' ? '<label class="c"><input type="checkbox" name="rec_clear" value="1"> <span>知らせの合言葉をなくす（取引先は入れなくなる）</span></label>' : '')
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h($c ? zr_u('company', array('id' => $id)) : zr_u('companies')) . '">戻る</a>'
       . ($c ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この取引先と、外国人材・申請・出来事の記録を消します。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    zr_foot();
}
function zr_page_company(int $id): void
{
    $c = zr_get('companies', $id); if (!$c) { zr_404(); return; }
    $ym = substr(zr_today(), 0, 7);
    zr_head($c['name'] . '｜' . ZR_NAME); zr_top('companies');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(zr_u('companies')) . '">← 取引先</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . h($c['name']) . '</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(zr_u('company_edit', array('id' => $id))) . '">直す・合言葉</a><a class="btn sm" href="' . h(zr_u('report', array('co' => $id, 'm' => $ym))) . '">月次の報告</a></div>'
       . '<dl class="meta" style="margin-top:8px"><dt>取引の形</dt><dd>' . h(zr_kind_label((string)$c['kind'])) . '</dd><dt>所在地</dt><dd>' . h($c['address']) . '</dd><dt>担当者</dt><dd>' . h($c['contact'] . ' ' . $c['tel'] . ' ' . $c['email']) . '</dd><dt>預かっている業務</dt><dd>' . h($c['contract']) . '</dd>'
       . ($c['itaku_from'] !== '' ? '<dt>支援委託契約</dt><dd>' . h($c['itaku_from'] . '〜' . $c['itaku_until']) . '</dd>' : '') . '<dt>知らせの合言葉</dt><dd>' . ($c['rec_hash'] !== '' ? '決めてある（取引先がスマホで知らせられる）' : 'まだ') . '</dd>' . ($c['note'] ? '<dt>メモ</dt><dd>' . h($c['note']) . '</dd>' : '') . '</dl></div>';
    $ws = zr_all('SELECT * FROM workers WHERE company_id = ? ORDER BY left_on <> \'\', name', array($id));
    echo '<div class="card"><div class="bar"><h2 style="margin:0">外国人材</h2><span style="flex:1"></span><a class="btn sm" href="' . h(zr_u('worker_edit', array('co' => $id))) . '">＋ 外国人材を足す</a><a class="btn gray sm" target="_blank" href="' . h(zr_u('print', array('f' => 'workers', 'co' => $id))) . '">一覧を印刷</a><a class="btn gray sm" href="' . h(zr_u('csv', array('t' => 'workers', 'co' => $id))) . '">CSV</a></div>' . zr_worker_table($ws, false) . '</div>';
    $es = zr_all('SELECT * FROM events WHERE company_id = ? ORDER BY notified_on <> \'\', occurred_on DESC LIMIT 30', array($id));
    echo '<div class="card"><div class="bar"><h2 style="margin:0">届出が要る出来事</h2><span style="flex:1"></span><a class="btn sm" href="' . h(zr_u('event_edit', array('co' => $id))) . '">＋ 出来事を足す</a></div>' . zr_event_table($es, false) . '</div>';
    $n = (int)zr_one('SELECT COUNT(*) n FROM interviews WHERE company_id = ? AND held_on >= ?', array($id, $ym . '-01'))['n'];
    echo '<div class="card"><h2>定期的な面談</h2><p>今月 ' . $n . '件　<a href="' . h(zr_u('interviews', array('co' => $id, 'm' => $ym))) . '">一覧で見る</a></p></div>';
    zr_foot();
}

/* ----- 外国人材 ----- */
function zr_worker_table(array $ws, bool $showCo): string
{
    if (!$ws) return '<p class="mut" style="margin-top:8px">外国人材がまだいません。</p>';
    $o = '<div class="scroll-x" style="margin-top:8px"><table><tr>' . ($showCo ? '<th>取引先</th>' : '') . '<th>氏名</th><th>在留資格</th><th>在留期間の満了</th><th>在留カード</th><th>面談（次の目安）</th></tr>';
    foreach ($ws as $w) {
        $ds = zr_worker_dues($w); $per = $ds[0];
        $men = array_values(array_filter($ds, fn($x) => str_starts_with($x['what'], 'mendan')));
        $mt = $men ? implode('<br>', array_map(fn($x) => h(mb_substr($x['label'], 7, -1)) . ' ' . zr_lv($x['lv'], $x['date']), $men)) : '<span class="mut">—</span>';
        $left = $w['left_on'] !== '' && $w['left_on'] <= zr_today();
        $o .= '<tr>' . ($showCo ? '<td>' . h(zr_name('companies', (int)$w['company_id'])) . '</td>' : '') . '<td><a href="' . h(zr_u('worker', array('id' => $w['id']))) . '"><b>' . h($w['name']) . '</b></a>' . ($w['name_kana'] !== '' ? '<br><span class="mut">' . h($w['name_kana']) . '</span>' : '') . ($left ? ' ' . zr_tag('gray', '離職・終了') : '') . '</td><td>' . h(zr_status_name((string)$w['status'])) . '<br><span class="mut">' . h($w['status_note']) . '</span></td><td class="d">' . ($left ? h($w['period_until']) : zr_lv((string)$per['lv'], (string)$per['date'])) . ($per['note'] !== '' && !$left ? '<br><span class="mut">' . h($per['note']) . '</span>' : '') . '</td><td class="d">' . h(zr_mask((string)$w['card_no'])) . ($w['card_checked_on'] !== '' ? '<br><span class="mut">原本確認 ' . h($w['card_checked_on']) . '</span>' : '') . '</td><td>' . ($left ? '' : $mt) . '</td></tr>';
    }
    return $o . '</table></div>';
}
function zr_page_workers(): void
{
    $co = (int)($_GET['co'] ?? 0); $q = trim((string)($_GET['q'] ?? '')); $st = (string)($_GET['st'] ?? '');
    $w = 'WHERE 1'; $a = array();
    if ($co) { $w .= ' AND company_id = ?'; $a[] = $co; }
    if ($q !== '') { $w .= ' AND (name LIKE ? OR name_kana LIKE ? OR nationality LIKE ?)'; array_push($a, "%$q%", "%$q%", "%$q%"); }
    if (isset(zr_statuses()[$st])) { $w .= ' AND status = ?'; $a[] = $st; }
    if (empty($_GET['all'])) $w .= ' AND ' . zr_active('left_on');
    $ws = zr_all('SELECT * FROM workers ' . $w . ' ORDER BY company_id, name', $a);
    zr_head('外国人材｜' . ZR_NAME); zr_top('workers');
    $so = '<option value="">在留資格（すべて）</option>'; foreach (zr_statuses() as $k => $s) $so .= '<option value="' . h($k) . '"' . ($k === $st ? ' selected' : '') . '>' . h($s['name']) . '</option>';
    echo '<div class="card"><div class="bar"><h1 style="margin:0">外国人材</h1><span style="flex:1"></span><a class="btn sm" href="' . h(zr_u('worker_edit')) . '">＋ 外国人材を足す</a><a class="btn gray sm" target="_blank" href="' . h(zr_u('print', array('f' => 'workers', 'co' => $co))) . '">一覧を印刷</a><a class="btn gray sm" href="' . h(zr_u('csv', array('t' => 'workers', 'co' => $co))) . '">CSV</a></div>'
       . '<form class="bar noprint" style="margin-top:10px" method="get"><input type="hidden" name="p" value="workers"><select name="co">' . zr_company_opts($co) . '</select><select name="st">' . $so . '</select><input type="search" name="q" value="' . h($q) . '" placeholder="氏名・国籍"><label class="c" style="margin:0"><input type="checkbox" name="all" value="1"' . (!empty($_GET['all']) ? ' checked' : '') . '> <span>離職した人も</span></label><button class="btn gray sm">絞る</button></form>'
       . zr_worker_table($ws, true) . '</div>';
    zr_foot();
}
function zr_page_worker(int $id): void
{
    $w = zr_get('workers', $id); if (!$w) { zr_404(); return; }
    zr_head($w['name'] . '｜' . ZR_NAME); zr_top('workers');
    $c = zr_get('companies', (int)$w['company_id']);
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(zr_u('company', array('id' => $w['company_id']))) . '">← ' . h($c['name'] ?? '') . '</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . h($w['name']) . '</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(zr_u('worker_edit', array('id' => $id))) . '">直す</a></div>'
       . '<dl class="meta" style="margin-top:8px"><dt>呼び名</dt><dd>' . h($w['name_kana']) . '</dd><dt>国籍・地域</dt><dd>' . h($w['nationality']) . '</dd><dt>在留資格</dt><dd>' . h(zr_status_name((string)$w['status']) . ($w['status_note'] !== '' ? '（' . $w['status_note'] . '）' : '')) . '</dd>'
       . '<dt>在留カード</dt><dd>' . h(zr_mask((string)$w['card_no'])) . ($w['card_until'] !== '' ? '・有効期間の満了 ' . h($w['card_until']) : '') . ($w['card_checked_on'] !== '' ? '・原本を確かめた日 ' . h($w['card_checked_on']) : '') . '</dd><dt>就労制限</dt><dd>' . h($w['work_limit']) . ((int)$w['shikakugai'] ? '・資格外活動の許可あり（予定 ' . h($w['weekly_hours']) . '時間/週）' : '') . '</dd>'
       . '<dt>雇っている会社</dt><dd>' . ($w['employer'] === 'self' ? '当社（派遣元）' : '取引先') . ((int)$w['insured'] ? '・雇用保険の被保険者' : '') . '</dd><dt>雇入れ・受入れ</dt><dd>' . h($w['hire_on']) . ($w['left_on'] !== '' ? ' 〜 ' . h($w['left_on']) : '') . '</dd><dt>支援</dt><dd>' . ((int)$w['support'] ? '当社が1号特定技能外国人支援をしている（' . h($w['support_from']) . 'から）' : '—') . '</dd>'
       . '<dt>業務の内容</dt><dd>' . h($w['job']) . '</dd><dt>住居地</dt><dd>' . h($w['address']) . '</dd><dt>言語</dt><dd>' . h($w['lang']) . '</dd>' . ($w['note'] ? '<dt>メモ</dt><dd>' . h($w['note']) . '</dd>' : '') . '</dl></div>';
    echo '<div class="card"><h2>期限</h2><div class="scroll-x"><table><tr><th>期限</th><th>日付</th><th>メモ</th></tr>';
    foreach (zr_worker_dues($w) as $d) echo '<tr><td>' . h($d['label']) . '</td><td class="d">' . zr_lv((string)$d['lv'], (string)$d['date']) . '</td><td class="mut">' . h($d['note']) . '</td></tr>';
    echo '</table></div>'; foreach (zr_worker_issues($w) as $i) echo '<div class="note">' . h($i) . '</div>'; echo '</div>';
    $rs = zr_all('SELECT * FROM renewals WHERE worker_id = ? ORDER BY applied_on DESC', array($id));
    echo '<div class="card"><div class="bar"><h2 style="margin:0">更新・変更の申請</h2><span style="flex:1"></span><a class="btn sm" href="' . h(zr_u('renewal_edit', array('w' => $id))) . '">＋ 申請を記録する</a></div>';
    if ($rs) { echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>申請した日</th><th>種類</th><th>結果</th><th>新しい満了日</th><th>メモ</th></tr>'; foreach ($rs as $r) echo '<tr><td class="d"><a href="' . h(zr_u('renewal_edit', array('id' => $r['id']))) . '">' . h($r['applied_on']) . '</a></td><td>' . ($r['kind'] === 'change' ? '在留資格の変更' : '在留期間の更新') . '</td><td>' . zr_tag($r['result'] === 'pending' ? 'pending' : ($r['result'] === 'permit' ? 'ok' : 'gray'), array('pending' => '審査中', 'permit' => '許可', 'deny' => '不許可', 'withdraw' => '取り下げ')[$r['result']] ?? '') . ($r['decided_on'] !== '' ? ' ' . h($r['decided_on']) : '') . '</td><td class="d">' . h($r['new_until']) . '</td><td>' . h(mb_strimwidth((string)$r['note'], 0, 80, '…')) . '</td></tr>'; echo '</table></div>'; }
    else echo '<p class="mut" style="margin-top:8px">申請の記録はまだありません。</p>';
    echo '</div>';
    $es = zr_all('SELECT * FROM events WHERE worker_id = ? ORDER BY occurred_on DESC', array($id));
    echo '<div class="card"><div class="bar"><h2 style="margin:0">届出が要る出来事</h2><span style="flex:1"></span><a class="btn sm" href="' . h(zr_u('event_edit', array('co' => $w['company_id'], 'w' => $id))) . '">＋ 出来事を足す</a></div>' . zr_event_table($es, false) . '</div>';
    $is = zr_all('SELECT * FROM interviews WHERE worker_id = ? ORDER BY held_on DESC', array($id));
    echo '<div class="card"><div class="bar"><h2 style="margin:0">定期的な面談</h2><span style="flex:1"></span><a class="btn sm" href="' . h(zr_u('interview_edit', array('w' => $id))) . '">＋ 面談を記録する</a></div>' . zr_interview_table($is, false) . '</div>';
    zr_foot();
}
function zr_page_worker_edit(int $id): void
{
    $w = zr_get('workers', $id); if ($id && !$w) { zr_404(); return; }
    $err = ''; $v = $w ?: array('company_id' => (int)($_GET['co'] ?? 0), 'employer' => '', 'insured' => 1);
    if (zr_post()) {
        [$v, $err] = zr_read(zr_spec('worker'), $_POST);
        if (!zr_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $w) {
            if (zr_one('SELECT id FROM interviews WHERE worker_id = ? LIMIT 1', array($id))) $err = '面談の記録があるので消せません。離職・受入れが終わった日を入れてください（支援の記録は契約の終了の日から1年以上備えて置きます）。';
            else { zr_exec('DELETE FROM events WHERE worker_id = ?', array($id)); zr_exec('DELETE FROM workers WHERE id = ?', array($id)); zr_go(zr_u('company', array('id' => $w['company_id']))); return; }
        }
        if (!$err && !zr_get('companies', (int)$v['company_id'])) $err = '取引先を選んでください。';
        if (!$err) $err = zr_no_future($v, array('card_checked_on' => '在留カードの原本を確かめた日', 'birth' => '生年月日'));
        if (!$err && $v['left_on'] !== '' && $v['hire_on'] !== '' && $v['left_on'] < $v['hire_on']) $err = '離職・受入れが終わった日が、雇入れ・受入れの日より前です。';
        if (!$err && $v['weekly_hours'] !== '' && !is_numeric(mb_convert_kana((string)$v['weekly_hours'], 'n'))) $err = '予定の1週の労働時間は数字で入れてください。';
        if (!$err) {
            $v['weekly_hours'] = $v['weekly_hours'] !== '' ? (string)(float)mb_convert_kana((string)$v['weekly_hours'], 'n') : '';
            if ($w) zr_update('workers', $id, $v); else $id = zr_insert('workers', $v);
            zr_go(zr_u('worker', array('id' => $id))); return;
        }
    }
    zr_head(($w ? '外国人材を直す' : '外国人材を足す') . '｜' . ZR_NAME); zr_top('workers');
    echo '<div class="card"><h1>' . ($w ? '外国人材を直す' : '外国人材を足す') . '</h1>' . zr_msgs('', $err) . '<p class="mut">在留カードの写しを手元に置いて、書かれたとおりに入れてください。在留カードの番号は一覧では末尾4けただけを出します。</p><form method="post">' . zr_csrf() . zr_fields(zr_spec('worker'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h($w ? zr_u('worker', array('id' => $id)) : zr_u('workers')) . '">戻る</a>'
       . ($w ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この人の記録を消します（面談の記録がある人は消せません）。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    zr_foot();
}
function zr_page_renewal_edit(int $id): void
{
    $r = zr_get('renewals', $id); if ($id && !$r) { zr_404(); return; }
    $wid = $r ? (int)$r['worker_id'] : (int)($_GET['w'] ?? 0); $w = zr_get('workers', $wid); if (!$w) { zr_404('外国人材を選んでください'); return; }
    $err = ''; $v = $r ?: array('kind' => 'renew', 'result' => 'pending', 'applied_on' => zr_today());
    if (zr_post()) {
        [$v, $err] = zr_read(zr_spec('renewal'), $_POST);
        if (!zr_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $r) { zr_exec('DELETE FROM renewals WHERE id = ?', array($id)); zr_go(zr_u('worker', array('id' => $wid))); return; }
        if (!$err) $err = zr_no_future($v, array('applied_on' => '申請した日', 'decided_on' => '結果が出た日'));
        if (!$err && $v['result'] === 'permit' && $v['new_until'] === '') $err = '許可のときは、新しい在留期間の満了日を入れてください。';
        if (!$err && $v['kind'] === 'change' && $v['result'] === 'permit' && $v['new_status'] === '') $err = '在留資格の変更が許可されたときは、新しい在留資格を選んでください。';
        if (!$err && $v['decided_on'] !== '' && $v['decided_on'] < $v['applied_on']) $err = '結果が出た日が、申請した日より前です。';
        if (!$err) {
            $v['worker_id'] = $wid;
            if ($r) zr_update('renewals', $id, $v); else $id = zr_insert('renewals', $v);
            if ($v['result'] === 'permit') { $up = array('period_until' => $v['new_until']); if ($w['card_until'] === '' || $w['card_until'] === $w['period_until']) $up['card_until'] = ''; if ($v['kind'] === 'change' && $v['new_status'] !== '') $up['status'] = $v['new_status']; zr_update('workers', $wid, $up); }
            zr_go(zr_u('worker', array('id' => $wid))); return;
        }
    }
    $hint = $w['period_until'] !== '' ? '在留期間の満了日は ' . $w['period_until'] . '。更新の受付の目安は ' . zr_renew_from((string)$w['period_until']) . ' から、満了日まで。満了日までに申請していれば、特例期間の目安は ' . zr_add_months((string)$w['period_until'], ZR_TOKUREI_MONTHS) . ' までです。' : '';
    zr_head('更新・変更の申請｜' . ZR_NAME); zr_top('workers');
    echo '<div class="card"><h1>更新・変更の申請（' . h($w['name']) . '）</h1>' . zr_msgs('', $err) . ($hint ? '<div class="info">' . h($hint) . '</div>' : '') . '<form method="post">' . zr_csrf() . zr_fields(zr_spec('renewal'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(zr_u('worker', array('id' => $wid))) . '">戻る</a>' . ($r ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この申請の記録を消しますか？\')">消す</button>' : '') . '</p></form></div>';
    zr_foot();
}

/* ----- 届出が要る出来事 ----- */
function zr_event_table(array $es, bool $showCo): string
{
    if (!$es) return '<p class="mut" style="margin-top:8px">記録はまだありません。</p>';
    $o = '<div class="scroll-x" style="margin-top:8px"><table><tr>' . ($showCo ? '<th>取引先</th>' : '') . '<th>あった日</th><th>出来事</th><th>外国人材</th><th>届け出る人・先</th><th>期限</th><th>届け出た日</th></tr>';
    foreach ($es as $e) {
        $w = zr_get('workers', (int)$e['worker_id']); $k = zr_event_kinds()[$e['kind']] ?? array('who' => '', 'to' => ''); $due = zr_event_due($e, $w);
        $o .= '<tr>' . ($showCo ? '<td>' . h(zr_name('companies', (int)$e['company_id'])) . '</td>' : '') . '<td class="d">' . h($e['occurred_on']) . '</td><td><a href="' . h(zr_u('event_edit', array('id' => $e['id']))) . '">' . h(zr_event_label((string)$e['kind'])) . '</a>' . ($e['reported_by'] === 'company' ? '<br>' . zr_tag('gray', '取引先から') : '') . '</td><td>' . h($w['name'] ?? '') . '</td><td class="mut">' . h($k['who'] . ($k['to'] !== '' ? '→' . $k['to'] : '')) . '</td><td class="d">' . ($e['notified_on'] !== '' ? h($due) : zr_lv($due === '' ? 'missing' : zr_level($due, zr_soon('event')), $due)) . '</td><td class="d">' . ($e['notified_on'] !== '' ? zr_tag('ok', '届けた ' . $e['notified_on']) : zr_tag('near', 'まだ')) . '</td></tr>';
    }
    return $o . '</table></div>';
}
function zr_page_events(): void
{
    $co = (int)($_GET['co'] ?? 0); $show = (string)($_GET['s'] ?? 'open');
    $es = zr_all('SELECT * FROM events WHERE 1' . ($co ? ' AND company_id = ' . $co : '') . ($show === 'open' ? " AND notified_on = ''" : '') . ' ORDER BY occurred_on DESC LIMIT 300');
    zr_head('届出｜' . ZR_NAME); zr_top('events');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">届出が要る出来事</h1><span style="flex:1"></span><a class="btn sm" href="' . h(zr_u('event_edit', array('co' => $co))) . '">＋ 出来事を足す</a></div>'
       . '<form class="bar noprint" style="margin-top:10px" method="get"><input type="hidden" name="p" value="events"><select name="co">' . zr_company_opts($co) . '</select><select name="s"><option value="open"' . ($show === 'open' ? ' selected' : '') . '>届出がまだのもの</option><option value="all"' . ($show === 'all' ? ' selected' : '') . '>すべて</option></select><button class="btn gray sm">絞る</button></form>'
       . '<p class="mut" style="margin-top:6px">特定技能の雇用契約の変更・終了、受入れ困難、支援計画・支援委託契約の変更、本人の届出、外国人雇用状況届出などを、あった日と一緒に記録すると期限を出します。届け出たら「届け出た日」を入れます。</p>' . zr_event_table($es, true) . '</div>';
    zr_foot();
}
function zr_page_event_edit(int $id): void
{
    $e = zr_get('events', $id); if ($id && !$e) { zr_404(); return; }
    $co = $e ? (int)$e['company_id'] : (int)($_GET['co'] ?? 0);
    if (!$co && ($wq = zr_get('workers', (int)($_GET['w'] ?? 0)))) $co = (int)$wq['company_id'];
    $err = ''; $v = $e ?: array('worker_id' => (int)($_GET['w'] ?? 0), 'occurred_on' => zr_today());
    if (zr_post()) {
        $co = (int)($_POST['co'] ?? $co);
        [$v, $err] = zr_read(zr_spec('event'), $_POST);
        if (!zr_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $e) { zr_exec('DELETE FROM events WHERE id = ?', array($id)); zr_go(zr_u('events')); return; }
        if (!$err && !zr_get('companies', $co)) $err = '取引先を選んでください。';
        if (!$err && $v['worker_id'] && (int)(zr_get('workers', (int)$v['worker_id'])['company_id'] ?? 0) !== $co) $err = 'ほかの取引先の外国人材は選べません。';
        if (!$err) $err = zr_no_future($v, array('notified_on' => '届け出た日'));
        if (!$err && $v['notified_on'] !== '' && $v['notified_on'] < $v['occurred_on']) $err = '届け出た日が、出来事があった日より前です。';
        if (!$err && $v['kind'] === 'other' && $v['due_on'] === '') $err = '「その他」のときは期限を入れてください。';
        if (!$err) {
            $v['company_id'] = $co;
            if ($e) zr_update('events', $id, $v); else { $v['reported_by'] = 'admin'; $id = zr_insert('events', $v); }
            zr_go($v['worker_id'] ? zr_u('worker', array('id' => $v['worker_id'])) : zr_u('company', array('id' => $co))); return;
        }
    }
    zr_head('届出が要る出来事｜' . ZR_NAME); zr_top('events');
    echo '<div class="card"><h1>' . ($e ? '出来事を直す' : '出来事を足す') . '</h1>' . zr_msgs('', $err);
    if ($e && $e['reported_by'] === 'company') echo '<div class="info">取引先の担当者からの知らせです（' . h(zr_partner_kinds()[$e['report_kind']]['label'] ?? '') . '・' . h($e['created_at']) . '）。中身を確かめて、出来事の種類と日を直してください。</div>';
    if (!$co) { echo '<form method="get" class="bar"><input type="hidden" name="p" value="event_edit"><select name="co">' . zr_company_opts(0, false) . '</select><button class="btn sm">この取引先で</button></form></div>'; zr_foot(); return; }
    $rows = ''; foreach (zr_event_kinds() as $k => $x) if ($x['who'] !== '') $rows .= '<tr><td>' . h($x['label']) . '</td><td>' . h($x['who']) . '→' . h($x['to']) . '・' . ($x['days'] ? $x['days'] . '日以内' : ($k === 'hw_hire' ? '翌月10日（被保険者でなければ翌月末）' : '翌日から10日以内（被保険者でなければ翌月末）')) . '</td></tr>';
    echo '<p class="mut">取引先：' . h(zr_name('companies', $co)) . '</p><form method="post">' . zr_csrf() . '<input type="hidden" name="co" value="' . $co . '">' . zr_fields(zr_spec('event'), $v, $co)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(zr_u('company', array('id' => $co))) . '">戻る</a>' . ($e ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この出来事を消しますか？\')">消す</button>' : '') . '</p></form>'
       . '<h2 style="margin-top:16px">届け出る人と期限</h2><div class="scroll-x"><table><tr><th>出来事</th><th>届け出る人→先・期限</th></tr>' . $rows . '</table></div><p class="mut">特定技能所属機関の随時届出は、支援を委託された登録支援機関が代わりに出すことはできません（出入国在留管理庁の公表）。このシステムは届出の書類を作らず、出したかどうかと期限を記録します。</p></div>';
    zr_foot();
}

/* ----- 定期的な面談 ----- */
function zr_interview_table(array $is, bool $showWho): string
{
    if (!$is) return '<p class="mut" style="margin-top:8px">面談の記録はまだありません。</p>';
    $o = '<div class="scroll-x" style="margin-top:8px"><table><tr><th>面談した日</th>' . ($showWho ? '<th>取引先</th><th>外国人材</th>' : '') . '<th>相手</th><th>方法</th><th>面談した人</th><th>問題</th><th>中身</th></tr>';
    foreach ($is as $i) $o .= '<tr><td class="d"><a href="' . h(zr_u('interview_edit', array('id' => $i['id']))) . '">' . h($i['held_on']) . '</a></td>' . ($showWho ? '<td>' . h(zr_name('companies', (int)$i['company_id'])) . '</td><td>' . h(zr_name('workers', (int)$i['worker_id'])) . '</td>' : '') . '<td>' . h(zr_targets()[$i['target']] ?? '') . ($i['boss_name'] !== '' ? '<br><span class="mut">' . h($i['boss_name']) . '</span>' : '') . '</td><td>' . h(zr_methods()[$i['method']] ?? '') . '</td><td>' . h($i['interviewer']) . '</td><td>' . ($i['problem'] === 'yes' ? zr_tag('yes', 'あり') : zr_tag('none', 'なし')) . '</td><td>' . h(mb_strimwidth((string)$i['content'], 0, 90, '…')) . '</td></tr>';
    return $o . '</table></div>';
}
function zr_page_interviews(): void
{
    $co = (int)($_GET['co'] ?? 0); $ym = zr_month((string)($_GET['m'] ?? ''));
    $is = zr_all('SELECT * FROM interviews WHERE held_on >= ? AND held_on <= ?' . ($co ? ' AND company_id = ' . $co : '') . ' ORDER BY held_on DESC', array($ym . '-01', zr_month_end($ym)));
    $due = array(); foreach (zr_all('SELECT * FROM workers WHERE support = 1 AND status = \'ssw1\' AND ' . zr_active('left_on') . ($co ? ' AND company_id = ' . $co : '') . ' ORDER BY company_id, name') as $w) foreach (zr_mendan($w) as $t => $m) $due[] = array('w' => $w, 't' => $t) + $m;
    usort($due, fn($a, $b) => strcmp($a['due'] ?: '0000', $b['due'] ?: '0000'));
    zr_head('定期面談｜' . ZR_NAME); zr_top('interviews');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">定期的な面談</h1><span style="flex:1"></span><a class="btn gray sm" target="_blank" href="' . h(zr_u('print', array('f' => 'interviews', 'co' => $co, 'm' => $ym))) . '">この月の記録を印刷</a><a class="btn gray sm" href="' . h(zr_u('csv', array('t' => 'interviews', 'co' => $co, 'm' => $ym))) . '">CSV</a></div>'
       . '<p class="mut" style="margin-top:6px">1号特定技能外国人の支援をしている人ごとに、本人と監督する立場の人のそれぞれと、' . ZR_MENDAN_MONTHS . 'か月に1回以上面談します（運用要領）。次の目安は前回の面談の日に' . ZR_MENDAN_MONTHS . 'か月を足した日です。</p>'
       . '<h2>次の面談の目安</h2>';
    if ($due) { echo '<div class="scroll-x"><table><tr><th>取引先</th><th>外国人材</th><th>相手</th><th>前回</th><th>次の目安</th><th></th></tr>'; foreach ($due as $x) echo '<tr><td>' . h(zr_name('companies', (int)$x['w']['company_id'])) . '</td><td><a href="' . h(zr_u('worker', array('id' => $x['w']['id']))) . '">' . h($x['w']['name']) . '</a></td><td>' . h(zr_targets()[$x['t']]) . '</td><td class="d">' . h($x['last'] ?: '—') . '</td><td class="d">' . zr_lv($x['lv'], $x['due']) . '</td><td><a class="btn gray sm" href="' . h(zr_u('interview_edit', array('w' => $x['w']['id'], 't' => $x['t']))) . '">記録する</a></td></tr>'; echo '</table></div>'; }
    else echo '<p class="mut">支援をしている人がいません（外国人材の「当社が1号特定技能外国人支援をしている」に印を付けると出ます）。</p>';
    echo '<h2 style="margin-top:14px">' . h(zr_month_label($ym)) . 'の記録</h2><form class="bar noprint" method="get"><input type="hidden" name="p" value="interviews"><select name="co">' . zr_company_opts($co) . '</select><input type="text" name="m" value="' . h($ym) . '" style="width:120px"><button class="btn gray sm">見る</button></form>' . zr_interview_table($is, true) . '</div>';
    zr_foot();
}
function zr_page_interview_edit(int $id): void
{
    $i = zr_get('interviews', $id); if ($id && !$i) { zr_404(); return; }
    $wid = $i ? (int)$i['worker_id'] : (int)($_GET['w'] ?? 0); $w = zr_get('workers', $wid); if (!$w) { zr_404('外国人材を選んでください'); return; }
    $err = ''; $v = $i ?: array('held_on' => zr_today(), 'target' => (string)($_GET['t'] ?? 'self'), 'method' => 'face', 'lang' => $w['lang'], 'problem' => 'none');
    if (zr_post()) {
        [$v, $err] = zr_read(zr_spec('interview'), $_POST);
        if (!zr_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $i && ($w['left_on'] === '' || $w['left_on'] > zr_add_months(zr_today(), -12 * ZR_KEEP_YEARS))) $err = '面談の記録は支援の状況の記録なので、在籍中と、離職から' . ZR_KEEP_YEARS . '年のあいだは消せません（特定技能基準省令 第2条第2項第3号）。間違いは中身を直してください。';
        elseif (!empty($_POST['delete']) && $i) { zr_exec('DELETE FROM interviews WHERE id = ?', array($id)); zr_go(zr_u('worker', array('id' => $wid))); return; }
        if (!$err) $err = zr_no_future($v, array('held_on' => '面談した日'));
        if (!$err && $v['target'] === 'boss' && $v['boss_name'] === '') $err = '相手が監督する立場の人のときは、その人の名前を入れてください。';
        if (!$err && $v['problem'] === 'yes' && trim((string)$v['action']) === '') $err = '問題が「あり」のときは、対応したこと・通報したことを入れてください。';
        if (!$err) {
            $v['worker_id'] = $wid; $v['company_id'] = (int)$w['company_id'];
            if ($i) zr_update('interviews', $id, $v); else $id = zr_insert('interviews', $v);
            zr_go(zr_u('worker', array('id' => $wid))); return;
        }
    }
    zr_head('定期的な面談｜' . ZR_NAME); zr_top('interviews');
    echo '<div class="card"><h1>定期的な面談（' . h($w['name']) . '）</h1>' . zr_msgs('', $err) . '<div class="info">本人と、監督する立場の人（直接の上司や雇用先の代表者など。派遣のときは派遣先の人）のそれぞれと、' . ZR_MENDAN_MONTHS . 'か月に1回以上面談します。オンラインは相手の同意があるときに限り、録画を残します。受入れ後の初めての面談と、面談する人が変わったあとの初めての面談は対面が望まれます（運用要領）。</div><form method="post">' . zr_csrf() . zr_fields(zr_spec('interview'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(zr_u('worker', array('id' => $wid))) . '">戻る</a>' . ($i ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この面談の記録を消しますか？\')">消す</button>' : '') . '</p></form></div>';
    zr_foot();
}

/* ----- 定期届出の下準備 ----- */
function zr_page_annual(): void
{
    $y = (int)($_GET['y'] ?? 0); $now = (int)substr(zr_today(), 0, 4);
    if ($y < 2020 || $y > $now + 1) $y = zr_today() <= $now . '-' . ZR_TEIKI_DUE_MD ? $now : $now + 1;
    $s = zr_annual_span($y); $msg = '';
    if (zr_post() && zr_csrf_ok()) {
        $cid = (int)($_POST['co'] ?? 0); $d = zr_date((string)($_POST['submitted_on'] ?? ''));
        if (zr_get('companies', $cid) && ($d === '' || $d <= zr_today())) {
            zr_exec('INSERT INTO annuals (company_id, year, submitted_on, note, updated_at) VALUES (?, ?, ?, ?, ?) ON CONFLICT(company_id, year) DO UPDATE SET submitted_on = excluded.submitted_on, note = excluded.note, updated_at = excluded.updated_at', array($cid, $y, $d, mb_substr(trim((string)($_POST['note'] ?? '')), 0, 300), zr_now()));
            $msg = '保存しました。';
        } else $msg = '提出した日は 2026-05-20 のように、今日までの日を入れてください。';
    }
    zr_head('定期届出の下準備｜' . ZR_NAME); zr_top('annual');
    echo '<div class="card"><h1>定期届出の下準備（' . $y . '年5月31日まで）</h1>' . zr_msgs($msg, '')
       . '<p class="mut">特定技能所属機関（受入れ先）は、毎年5月31日までに、前年の4月1日からその年の3月31日までの分を届け出ます（入管法施行規則 第19条の18第3項）。支援の全部を委託されている登録支援機関は、支援の実施状況を受入れ先に渡します（出入国在留管理庁の公表）。ここでは対象期間（' . h($s['from'] . '〜' . $s['to']) . '）に在籍した特定技能の人と、その期間の面談の回数をまとめます。届出の書類そのものは作りません。</p>'
       . '<form class="bar noprint" method="get"><input type="hidden" name="p" value="annual"><select name="y">';
    for ($i = $now + 1; $i >= $now - 3; $i--) echo '<option value="' . $i . '"' . ($i === $y ? ' selected' : '') . '>' . $i . '年5月31日までの届出</option>';
    echo '</select><button class="btn gray sm">見る</button><a class="btn gray sm" href="' . h(zr_u('csv', array('t' => 'annual', 'y' => $y))) . '">CSV</a></form></div>';
    $any = false;
    foreach (zr_all('SELECT * FROM companies ORDER BY name') as $c) {
        $ws = zr_annual_workers((int)$c['id'], $y); if (!$ws) continue; $any = true;
        $a = zr_one('SELECT * FROM annuals WHERE company_id = ? AND year = ?', array((int)$c['id'], $y));
        $done = $a && $a['submitted_on'] !== '';
        echo '<div class="card"><div class="bar"><h2 style="margin:0">' . h($c['name']) . '</h2><span style="flex:1"></span>' . ($done ? zr_tag('ok', '提出済み ' . $a['submitted_on']) : zr_lv(zr_level($s['due'], zr_soon('annual')), $s['due'])) . '</div>'
           . '<div class="scroll-x" style="margin-top:8px"><table><tr><th>氏名</th><th>在留資格</th><th>国籍・地域</th><th>在留カード</th><th>期間中に在籍した日</th><th class="n">期間中の面談（本人・監督者）</th></tr>';
        foreach ($ws as $w) {
            $f = max($s['from'], (string)$w['hire_on']); $t = $w['left_on'] !== '' ? min($s['to'], (string)$w['left_on']) : $s['to'];
            $ns = (int)zr_one("SELECT COUNT(*) n FROM interviews WHERE worker_id = ? AND target = 'self' AND held_on BETWEEN ? AND ?", array((int)$w['id'], $s['from'], $s['to']))['n'];
            $nb = (int)zr_one("SELECT COUNT(*) n FROM interviews WHERE worker_id = ? AND target = 'boss' AND held_on BETWEEN ? AND ?", array((int)$w['id'], $s['from'], $s['to']))['n'];
            echo '<tr><td>' . h($w['name']) . '</td><td>' . h(zr_status_name((string)$w['status'])) . '</td><td>' . h($w['nationality']) . '</td><td class="d">' . h(zr_mask((string)$w['card_no'])) . '</td><td class="d">' . h($f . '〜' . $t) . '</td><td class="n">' . ((int)$w['support'] ? $ns . '・' . $nb : '—') . '</td></tr>';
        }
        echo '</table></div><form class="bar noprint" method="post" style="margin-top:8px">' . zr_csrf() . '<input type="hidden" name="co" value="' . (int)$c['id'] . '"><label class="mut">受入れ先が提出した日</label><input type="text" name="submitted_on" value="' . h($a['submitted_on'] ?? '') . '" placeholder="2026-05-20" style="width:140px"><input type="text" name="note" value="' . h($a['note'] ?? '') . '" placeholder="メモ" style="max-width:280px"><button class="btn gray sm">保存</button></form></div>';
    }
    if (!$any) echo '<div class="card"><p class="mut">この期間に在籍した特定技能の人はいません。</p></div>';
    zr_foot();
}

/* ----- 期限の一覧 ----- */
function zr_due_tables(array $d, bool $showCo, array $na = array()): string
{
    $o = '<h2 id="workers">在留期間・在留カード・面談</h2>';
    if ($d['workers']) { $o .= '<div class="scroll-x"><table><tr>' . ($showCo ? '<th>取引先</th>' : '') . '<th>外国人材</th><th>期限</th><th>日付</th><th>メモ</th></tr>'; foreach ($d['workers'] as $x) $o .= '<tr>' . ($showCo ? '<td>' . h(zr_name('companies', (int)$x['w']['company_id'])) . '</td>' : '') . '<td><a href="' . h(zr_u('worker', array('id' => $x['w']['id']))) . '">' . h($x['w']['name']) . '</a></td><td>' . h($x['label']) . '</td><td class="d">' . zr_lv($x['lv'], $x['date']) . '</td><td class="mut">' . h($x['note']) . '</td></tr>'; $o .= '</table></div>'; }
    else $o .= '<p class="mut">ありません。</p>';
    if ($na) { $o .= '<h2 id="notapplied" style="margin-top:14px">更新の受付の目安が始まったのに申請の記録が無い</h2><ul class="chk">'; foreach ($na as $w) $o .= '<li>' . ($showCo ? h(zr_name('companies', (int)$w['company_id'])) . '：' : '') . '<a href="' . h(zr_u('worker', array('id' => $w['id']))) . '">' . h($w['name']) . '</a>（満了 ' . h($w['period_until']) . '・受付の目安 ' . h(zr_renew_from((string)$w['period_until'])) . 'から）</li>'; $o .= '</ul>'; }
    $o .= '<h2 id="events" style="margin-top:14px">届出がまだの出来事</h2>';
    if ($d['events']) { $o .= '<div class="scroll-x"><table><tr>' . ($showCo ? '<th>取引先</th>' : '') . '<th>出来事</th><th>外国人材</th><th>届け出る人</th><th>期限</th></tr>'; foreach ($d['events'] as $x) $o .= '<tr>' . ($showCo ? '<td>' . h(zr_name('companies', (int)$x['e']['company_id'])) . '</td>' : '') . '<td><a href="' . h(zr_u('event_edit', array('id' => $x['e']['id']))) . '">' . h(zr_event_label((string)$x['e']['kind'])) . '</a>（' . h($x['e']['occurred_on']) . '）</td><td>' . h($x['w']['name'] ?? '') . '</td><td class="mut">' . h(zr_event_kinds()[$x['e']['kind']]['who'] ?? '') . '</td><td class="d">' . zr_lv($x['lv'], $x['date']) . '</td></tr>'; $o .= '</table></div>'; }
    else $o .= '<p class="mut">ありません。</p>';
    $o .= '<h2 id="annual" style="margin-top:14px">定期届出</h2>';
    if ($d['annual']) { $o .= '<ul class="chk">'; foreach ($d['annual'] as $x) $o .= '<li>' . h($x['c']['name']) . '：' . h($x['span']['from'] . '〜' . $x['span']['to']) . 'の分（' . $x['workers'] . '人）' . ($x['submitted_on'] !== '' ? ' 提出済み ' . h($x['submitted_on']) : ' ' . zr_lv($x['lv'], $x['date'])) . '</li>'; $o .= '</ul>'; }
    else $o .= '<p class="mut">ありません。</p>';
    $o .= '<h2 id="issues" style="margin-top:14px">確かめたいこと</h2>';
    if ($d['issues']) { $o .= '<ul class="chk">'; foreach ($d['issues'] as $x) $o .= '<li>' . ($showCo ? h(zr_name('companies', (int)$x['w']['company_id'])) . '：' : '') . h($x['w']['name']) . '：' . h($x['text']) . '</li>'; $o .= '</ul>'; }
    else $o .= '<p class="mut">ありません。</p>';
    return $o;
}
function zr_page_due(): void
{
    $co = (int)($_GET['co'] ?? 0); $all = !empty($_GET['all']);
    zr_head('期限の一覧｜' . ZR_NAME); zr_top('due');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">期限の一覧</h1><span style="flex:1"></span><a class="btn gray sm" target="_blank" href="' . h(zr_u('print', array('f' => 'due', 'co' => $co))) . '">印刷</a><a class="btn gray sm" href="' . h(zr_u('csv', array('t' => 'due', 'co' => $co))) . '">CSV</a></div>'
       . '<form class="bar noprint" style="margin-top:10px" method="get"><input type="hidden" name="p" value="due"><select name="co">' . zr_company_opts($co) . '</select><label class="c" style="margin:0"><input type="checkbox" name="all" value="1"' . ($all ? ' checked' : '') . '> <span>先のものも出す</span></label><button class="btn gray sm">絞る</button></form>'
       . zr_due_tables(zr_dues($co ?: null, $all), !$co, zr_not_applied($co ?: null)) . '</div>';
    zr_foot();
}

/* ----- 月次の報告（取引先ごと） ----- */
function zr_report(int $co, string $ym): array
{
    $from = $ym . '-01'; $to = zr_month_end($ym); $next_to = zr_month_end(substr(zr_add_months($from, 1), 0, 7));
    $ws = zr_all('SELECT * FROM workers WHERE company_id = ? AND (left_on = \'\' OR left_on >= ?) ORDER BY name', array($co, $from));
    $upcoming = array(); foreach ($ws as $w) foreach (zr_worker_dues($w) as $d) if ($d['lv'] === 'pending' || ($d['date'] !== '' && $d['date'] <= $next_to) || $d['lv'] === 'missing') $upcoming[] = $d + array('name' => $w['name']);
    usort($upcoming, fn($a, $b) => strcmp($a['date'] ?: '0000', $b['date'] ?: '0000'));
    $ints = zr_all('SELECT * FROM interviews WHERE company_id = ? AND held_on >= ? AND held_on <= ? ORDER BY held_on', array($co, $from, $to));
    $evs = zr_all('SELECT * FROM events WHERE company_id = ? AND ((occurred_on >= ? AND occurred_on <= ?) OR (notified_on >= ? AND notified_on <= ?) OR notified_on = \'\') ORDER BY occurred_on', array($co, $from, $to, $from, $to));
    $rens = zr_all('SELECT r.*, w.name FROM renewals r JOIN workers w ON w.id = r.worker_id WHERE w.company_id = ? AND (r.result = \'pending\' OR (r.decided_on >= ? AND r.decided_on <= ?) OR (r.applied_on >= ? AND r.applied_on <= ?)) ORDER BY r.applied_on', array($co, $from, $to, $from, $to));
    $issues = array(); foreach ($ws as $w) foreach (zr_worker_issues($w) as $i) $issues[] = $w['name'] . '：' . $i;
    return array('ym' => $ym, 'from' => $from, 'to' => $to, 'workers' => $ws, 'upcoming' => $upcoming, 'interviews' => $ints, 'events' => $evs, 'renewals' => $rens, 'issues' => $issues, 'annual' => zr_annual_dues($co));
}
function zr_report_html(array $c, array $r): string
{
    $o = '<h2>1. 期限（' . h(zr_month_label(substr(zr_add_months($r['from'], 1), 0, 7))) . '末までに来るもの・過ぎたもの・申請中）</h2>';
    if ($r['upcoming']) { $o .= '<table><tr><th>外国人材</th><th>期限</th><th>日付・メモ</th></tr>'; foreach ($r['upcoming'] as $x) $o .= '<tr><td>' . h($x['name']) . '</td><td>' . h($x['label']) . '</td><td>' . h($x['date'] !== '' ? $x['date'] : '未記入') . ($x['date'] !== '' && $x['lv'] !== 'pending' ? '（' . ($x['lv'] === 'over' ? (-zr_days(zr_today(), $x['date'])) . '日過ぎた' : 'あと' . zr_days(zr_today(), $x['date']) . '日') . '）' : '') . ($x['note'] !== '' ? '<br>' . h($x['note']) : '') . '</td></tr>'; $o .= '</table>'; }
    else $o .= '<p>ありません。</p>';
    $o .= '<h2>2. 更新・変更の申請</h2>';
    if ($r['renewals']) { $o .= '<table><tr><th>外国人材</th><th>申請</th><th>結果</th></tr>'; foreach ($r['renewals'] as $x) $o .= '<tr><td>' . h($x['name']) . '</td><td>' . h($x['applied_on']) . '　' . ($x['kind'] === 'change' ? '在留資格の変更' : '在留期間の更新') . '</td><td>' . h(array('pending' => '審査中', 'permit' => '許可', 'deny' => '不許可', 'withdraw' => '取り下げ')[$x['result']] ?? '') . ($x['new_until'] !== '' ? '（新しい満了日 ' . h($x['new_until']) . '）' : '') . '</td></tr>'; $o .= '</table>'; }
    else $o .= '<p>ありません。</p>';
    $o .= '<h2>3. 届出</h2>';
    if ($r['events']) { $o .= '<table><tr><th>あった日</th><th>出来事・外国人材</th><th>届け出る人</th><th>期限・届け出た日</th></tr>'; foreach ($r['events'] as $e) { $w = zr_get('workers', (int)$e['worker_id']); $due = zr_event_due($e, $w); $o .= '<tr><td class="d">' . h($e['occurred_on']) . '</td><td>' . h(zr_event_label((string)$e['kind'])) . ($w ? '<br>' . h($w['name']) : '') . '</td><td>' . h(zr_event_kinds()[$e['kind']]['who'] ?? '') . '</td><td>' . h($due) . 'まで　' . ($e['notified_on'] !== '' ? '届けた ' . h($e['notified_on']) : '<b>まだ</b>') . '</td></tr>'; } $o .= '</table>'; }
    else $o .= '<p>ありません。</p>';
    $o .= '<h2>4. この月の定期的な面談（' . count($r['interviews']) . '件）</h2>';
    if ($r['interviews']) { $o .= '<table><tr><th>面談した日</th><th>外国人材</th><th>相手・方法</th><th>問題</th></tr>'; foreach ($r['interviews'] as $i) $o .= '<tr><td class="d">' . h($i['held_on']) . '</td><td>' . h(zr_name('workers', (int)$i['worker_id'])) . '</td><td>' . h((zr_targets()[$i['target']] ?? '') . '・' . (zr_methods()[$i['method']] ?? '')) . '</td><td>' . ($i['problem'] === 'yes' ? 'あり' : 'なし') . '</td></tr>'; $o .= '</table>'; }
    if ($r['annual']) foreach ($r['annual'] as $x) $o .= '<p><b>定期届出：</b>' . h($x['span']['from'] . '〜' . $x['span']['to']) . 'の分を ' . h($x['date']) . ' までに（' . $x['workers'] . '人）</p>';
    $o .= '<h2>5. 確かめたいこと</h2>';
    $o .= $r['issues'] ? '<ul>' . implode('', array_map(fn($x) => '<li>' . h($x) . '</li>', $r['issues'])) . '</ul>' : '<p>ありません。</p>';
    return $o;
}
function zr_page_report(): void
{
    $co = (int)($_GET['co'] ?? 0); $ym = zr_month((string)($_GET['m'] ?? ''));
    if (!$co && ($f = zr_one('SELECT id FROM companies ORDER BY name LIMIT 1'))) $co = (int)$f['id'];
    $c = zr_get('companies', $co);
    zr_head('月次の報告｜' . ZR_NAME); zr_top('report');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">月次の報告</h1><span style="flex:1"></span>' . ($c ? '<a class="btn sm" target="_blank" href="' . h(zr_u('print', array('f' => 'report', 'co' => $co, 'm' => $ym))) . '">報告書を印刷</a>' : '') . '</div>'
       . '<form class="bar noprint" style="margin-top:10px" method="get"><input type="hidden" name="p" value="report"><select name="co">' . zr_company_opts($co, false) . '</select><input type="text" name="m" value="' . h($ym) . '" style="width:120px"><button class="btn gray sm">見る</button></form>'
       . '<p class="mut" style="margin-top:6px">取引先に毎月渡す報告です。在留期間・在留カード・面談の期限、申請の状況、届出の漏れ、この月の面談、確かめたいことを1枚にまとめます。在留カードの番号は載せません。</p>';
    if (!$c) { echo '<p class="mut">取引先がまだありません。</p></div>'; zr_foot(); return; }
    echo '<h2 style="margin-top:10px">' . h($c['name']) . '　' . h(zr_month_label($ym)) . '</h2><div class="scroll-x">' . zr_report_html($c, zr_report($co, $ym)) . '</div></div>';
    zr_foot();
}

/* ----- 取引先の担当者が知らせる ----- */
/** 取引先の知らせから入れる出来事の種類。特定技能の人だけ随時届出（受入れ困難・雇用契約）にし、ほかの在留資格の人の退職は本人の所属機関の届出、
 *  休業・契約の変更は「その他（確かめる）」にする。取引先が雇っている人の退職には、外国人雇用状況届出（離職）も足す。 */
function zr_partner_event_kinds(string $pk, array $w): array
{
    $k = zr_partner_kinds()[$pk]['kind']; $st = zr_statuses()[(string)$w['status']] ?? array();
    if ($k !== 'jukyo' && $k !== 'other' && empty($st['ssw'])) $k = ($pk === 'leave' && !empty($st['n16'])) ? 'kikan' : 'other';
    $ks = array($k);
    if ($pk === 'leave' && ($w['employer'] ?? '') === 'client') $ks[] = 'hw_leave';
    return $ks;
}
function zr_page_tell(): void
{
    $c = zr_co_user(); if (!$c) { zr_page_login(); return; }
    $err = ''; $msg = '';
    $ws = zr_all('SELECT id, name, name_kana FROM workers WHERE company_id = ? AND ' . zr_active('left_on') . ' ORDER BY name', array((int)$c['id']));
    if (zr_post()) {
        $wid = (int)($_POST['worker_id'] ?? 0); $pk = (string)($_POST['what'] ?? ''); $d = zr_date((string)($_POST['day'] ?? '')); $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 2000);
        if (!zr_csrf_ok()) $err = '画面を開き直してから、もう一度送ってください。';
        elseif (!in_array($wid, array_map(fn($x) => (int)$x['id'], $ws), true)) $err = '外国人材を選んでください。';
        elseif (!isset(zr_partner_kinds()[$pk])) $err = '知らせることを選んでください。';
        elseif ($d === '') $err = '日付を 2026-04-01 のように入れてください。';
        elseif ($d > zr_add_days(zr_today(), 90)) $err = '日付が先すぎます（90日より先は入れられません）。';
        elseif ($pk === 'other' && $note === '') $err = '「その他の相談」のときは、中身を書いてください。';
        else {
            foreach (zr_partner_event_kinds($pk, zr_get('workers', $wid) ?: array()) as $ek) zr_insert('events', array('company_id' => (int)$c['id'], 'worker_id' => $wid, 'kind' => $ek, 'occurred_on' => $d, 'due_on' => $ek === 'other' ? zr_add_days(zr_today(), 7) : '', 'notified_on' => '', 'notifier' => '', 'note' => '取引先からの知らせ：' . zr_partner_kinds()[$pk]['label'] . ($note !== '' ? "\n" . $note : ''), 'reported_by' => 'company', 'report_kind' => $pk));
            $msg = '知らせました。' . ZR_ORG_NAME . ' が中身を確かめて、届出の段取りをご連絡します。';
        }
    }
    zr_head('知らせる｜' . ZR_NAME); zr_top('tell');
    echo '<div class="card" style="max-width:640px;margin:12px auto"><h1>外国人材のことを知らせる</h1>' . zr_msgs($msg, $err)
       . '<p class="mut">退職・長い休み・契約の中身の変更・住所の変更があったら、ここから ' . h(ZR_ORG_NAME) . ' に知らせてください。届出には14日以内のものがあります。届け出るのは届出によって、特定技能の人を雇う会社・外国人材を雇う会社・ご本人のいずれかです。知らせを受けて、' . h(ZR_ORG_NAME) . ' から、だれが何をいつまでに出すかをご連絡します。</p>';
    if (ZR_DEMO) echo '<div class="demo">デモでは見本の取引先の担当者として入っています。<a href="' . h(zr_u('demo_admin')) . '">会社の画面に戻る</a></div>';
    if (!$ws) { echo '<p>この会社の外国人材が台帳にいません。</p></div>'; zr_foot(); return; }
    echo '<form method="post">' . zr_csrf() . '<label class="f">外国人材 <span class="req">*</span></label><select name="worker_id"><option value="">（選ぶ）</option>';
    foreach ($ws as $w) echo '<option value="' . (int)$w['id'] . '">' . h($w['name'] . ($w['name_kana'] !== '' ? '（' . $w['name_kana'] . '）' : '')) . '</option>';
    echo '</select><label class="f">知らせること <span class="req">*</span></label><div class="choice">';
    foreach (zr_partner_kinds() as $k => $x) echo '<label><input type="radio" name="what" value="' . h($k) . '">' . h($x['label']) . '</label>';
    echo '</div><label class="f">その日（退職した日・休み始める日・住所が変わった日など） <span class="req">*</span></label><input type="text" name="day" value="' . h(zr_today()) . '" autocomplete="off">'
       . '<label class="f">くわしく（分かる範囲で）</label><textarea name="note" placeholder="例：本人の都合で今月末に退職したいと申し出があった"></textarea><p style="margin-top:12px"><button class="btn big">知らせる</button></p></form></div>';
    zr_foot();
}
function zr_page_tell_list(): void
{
    $c = zr_co_user(); if (!$c) { zr_page_login(); return; }
    $es = zr_all("SELECT * FROM events WHERE company_id = ? AND reported_by = 'company' ORDER BY id DESC LIMIT 50", array((int)$c['id']));
    zr_head('知らせたこと｜' . ZR_NAME); zr_top('tell_list');
    echo '<div class="card" style="max-width:760px;margin:12px auto"><h1>知らせたこと</h1><div class="scroll-x"><table><tr><th>知らせた日</th><th>外国人材</th><th>知らせ</th><th>その日</th><th>届出</th></tr>';
    foreach ($es as $e) echo '<tr><td class="d">' . h(substr((string)$e['created_at'], 0, 10)) . '</td><td>' . h(zr_name('workers', (int)$e['worker_id'])) . '</td><td>' . h(zr_partner_kinds()[$e['report_kind']]['label'] ?? '') . '</td><td class="d">' . h($e['occurred_on']) . '</td><td>' . ($e['notified_on'] !== '' ? zr_tag('ok', '届けた ' . $e['notified_on']) : zr_tag('near', '段取り中')) . '</td></tr>';
    if (!$es) echo '<tr><td colspan="5">まだありません。</td></tr>';
    echo '</table></div><p class="mut">直したいときは ' . h(ZR_ORG_NAME) . ' にご連絡ください（この画面からは直せません）。</p></div>';
    zr_foot();
}

/* ----- CSV ----- */
function zr_csv_out(string $name)
{
    header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name . '_' . date('Ymd') . '.csv'));
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); return $o;
}
function zr_put($o, array $row): void { fputcsv($o, array_map(fn($x) => preg_match('/^([=+@\t\r]|-(?![0-9]))/', (string)$x) ? "'" . $x : (string)$x, $row), ',', '"', '\\'); }
function zr_page_csv(): void
{
    $t = (string)($_GET['t'] ?? ''); $co = (int)($_GET['co'] ?? 0); $cw = $co ? ' AND company_id = ' . $co : '';
    $map = array('workers' => '外国人材', 'interviews' => '定期的な面談', 'due' => '期限の一覧', 'annual' => '定期届出の下準備');
    if (!isset($map[$t])) { zr_404(); return; }
    $o = zr_csv_out($map[$t]);
    if ($t === 'workers') {
        zr_put($o, array('取引先', '氏名', '呼び名', '国籍・地域', '生年月日', '性別', '在留資格', '分野など', '在留期間の満了日', '在留カードの番号', '在留カードの有効期間の満了日', '在留カードの原本を確かめた日', '就労制限', '資格外活動の許可', '予定の1週の労働時間', '雇っている会社', '雇用保険', '支援', '支援を始めた日', '雇入れ・受入れの日', '離職・終了の日', '業務の内容', '住居地', '言語', 'メモ'));
        foreach (zr_all('SELECT * FROM workers WHERE 1' . $cw . ' ORDER BY company_id, name') as $w) zr_put($o, array(zr_name('companies', (int)$w['company_id']), $w['name'], $w['name_kana'], $w['nationality'], $w['birth'], array('m' => '男', 'f' => '女')[$w['sex']] ?? '', zr_status_name((string)$w['status']), $w['status_note'], $w['period_until'], $w['card_no'], $w['card_until'], $w['card_checked_on'], $w['work_limit'], (int)$w['shikakugai'] ? 'あり' : '', $w['weekly_hours'], $w['employer'] === 'self' ? '当社' : '取引先', (int)$w['insured'] ? '被保険者' : '', (int)$w['support'] ? '当社が支援' : '', $w['support_from'], $w['hire_on'], $w['left_on'], $w['job'], $w['address'], $w['lang'], $w['note']));
    } elseif ($t === 'interviews') {
        $ym = zr_month((string)($_GET['m'] ?? ''));
        zr_put($o, array('取引先', '外国人材', '面談した日', '相手', '監督する立場の人', '方法', '面談した人', '言語', '問題の有無', '聞いたこと・相談', '対応・通報'));
        foreach (zr_all('SELECT * FROM interviews WHERE held_on >= ? AND held_on <= ?' . $cw . ' ORDER BY company_id, held_on', array($ym . '-01', zr_month_end($ym))) as $i) zr_put($o, array(zr_name('companies', (int)$i['company_id']), zr_name('workers', (int)$i['worker_id']), $i['held_on'], zr_targets()[$i['target']] ?? '', $i['boss_name'], zr_methods()[$i['method']] ?? '', $i['interviewer'], $i['lang'], $i['problem'] === 'yes' ? 'あり' : 'なし', $i['content'], $i['action']));
    } elseif ($t === 'annual') {
        $y = (int)($_GET['y'] ?? substr(zr_today(), 0, 4)); $s = zr_annual_span($y);
        zr_put($o, array('取引先', '対象期間', '氏名', '生年月日', '性別', '国籍・地域', '在留カードの番号', '在留資格', '期間中に在籍した始め', '期間中に在籍した終わり', '業務の内容', '面談（本人）', '面談（監督する立場の人）'));
        foreach (zr_all('SELECT * FROM companies ORDER BY name') as $c) foreach (zr_annual_workers((int)$c['id'], $y) as $w) {
            $ns = (int)zr_one("SELECT COUNT(*) n FROM interviews WHERE worker_id = ? AND target = 'self' AND held_on BETWEEN ? AND ?", array((int)$w['id'], $s['from'], $s['to']))['n'];
            $nb = (int)zr_one("SELECT COUNT(*) n FROM interviews WHERE worker_id = ? AND target = 'boss' AND held_on BETWEEN ? AND ?", array((int)$w['id'], $s['from'], $s['to']))['n'];
            zr_put($o, array($c['name'], $s['from'] . '〜' . $s['to'], $w['name'], $w['birth'], array('m' => '男', 'f' => '女')[$w['sex']] ?? '', $w['nationality'], $w['card_no'], zr_status_name((string)$w['status']), max($s['from'], (string)$w['hire_on']), $w['left_on'] !== '' ? min($s['to'], (string)$w['left_on']) : $s['to'], $w['job'], $ns, $nb));
        }
    } else {
        $d = zr_dues($co ?: null); $dl = fn(string $x) => $x !== '' ? (string)zr_days(zr_today(), $x) : '';
        zr_put($o, array('取引先', '区分', '相手', '期限の目安', '残りの日数', '状態', 'メモ'));
        foreach ($d['workers'] as $x) zr_put($o, array(zr_name('companies', (int)$x['w']['company_id']), $x['label'], $x['w']['name'], $x['date'], $dl($x['date']), zr_lv_label($x['lv']), $x['note']));
        foreach ($d['events'] as $x) zr_put($o, array(zr_name('companies', (int)$x['e']['company_id']), zr_event_label((string)$x['e']['kind']), $x['w']['name'] ?? '', $x['date'], $dl($x['date']), zr_lv_label($x['lv']), 'あった日 ' . $x['e']['occurred_on']));
        foreach ($d['annual'] as $x) zr_put($o, array($x['c']['name'], '定期届出', $x['span']['from'] . '〜' . $x['span']['to'], $x['date'], $dl($x['date']), zr_lv_label($x['lv']), $x['workers'] . '人'));
        foreach ($d['issues'] as $x) zr_put($o, array(zr_name('companies', (int)$x['w']['company_id']), '確かめたいこと', $x['w']['name'], '', '', '', $x['text']));
    }
    fclose($o);
}

/* ================= AI（MCP）の窓口：読むだけ＋下書き ================= */
function zr_api_mcp(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $out = function (int $c, array $a): void { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE); };
    $tok = (string)ZR_API_TOKEN;
    if ($tok === '' || ZR_DEMO) { $out(404, array('ok' => false, 'error' => 'AI の窓口は閉じています（ZR_API_TOKEN が空）')); return; }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { $out(405, array('ok' => false, 'error' => 'POST で呼んでください')); return; }
    $ff = zr_dir() . '/mcp_fail.json'; $now = time(); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $fails = is_file($ff) ? (json_decode((string)file_get_contents($ff), true) ?: array()) : array();
    $mine = array_values(array_filter($fails[$ip] ?? array(), fn($t) => $t > $now - 600));
    if (count($mine) >= 10) { $out(429, array('ok' => false, 'error' => '合言葉の間違いが続いたため、しばらく止めています')); return; }
    $sent = (string)($_SERVER['HTTP_X_KZAIRYU_TOKEN'] ?? '');
    if ($sent === '' || !hash_equals($tok, $sent)) { $mine[] = $now; $fails[$ip] = $mine; @file_put_contents($ff, json_encode($fails), LOCK_EX); usleep(300000); $out(401, array('ok' => false, 'error' => '合言葉（トークン）が違います')); return; }
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) { $out(400, array('ok' => false, 'error' => '本文は JSON で送ってください')); return; }
    $res = zr_mcp_cmd((string)($in['cmd'] ?? ''), is_array($in['args'] ?? null) ? $in['args'] : array());
    if (isset($res['_error'])) { $out($res['_code'], array('ok' => false, 'error' => $res['_error'])); return; }
    $out(200, array('ok' => true, 'result' => $res));
}
/** AI に渡す外国人材（在留カードの番号は末尾4けた・生年月日と住居地は渡さない）。 */
function zr_mcp_worker(array $w): array
{
    $o = array('id' => (int)$w['id'], 'company' => zr_name('companies', (int)$w['company_id']), 'name' => $w['name'], 'status' => zr_status_name((string)$w['status']), 'status_note' => $w['status_note'] ?: null, 'nationality' => $w['nationality'] ?: null,
        'card_no_last4' => zr_mask((string)$w['card_no']) ?: null, 'employer' => $w['employer'] === 'self' ? '当社' : '取引先', 'supported_by_us' => (bool)(int)$w['support'], 'hire_on' => $w['hire_on'] ?: null, 'left_on' => $w['left_on'] ?: null);
    $o['dues'] = array_map(fn($d) => array('what' => $d['label'], 'date' => $d['date'] ?: null, 'state' => $d['lv'], 'note' => $d['note'] ?: null), zr_worker_dues($w));
    $o['issues'] = zr_worker_issues($w);
    return $o;
}
/** MCP の命令（試験から直接呼べるように分けてある）。読むだけ。draft_notice は文面を返すだけで、送らない・書き込まない。 */
function zr_mcp_cmd(string $cmd, array $a): array
{
    $note = '期限は、入れた記録と、条文・出入国在留管理庁の公表ページで確かめた日数・月数から出した目安。申請と届出をするのは法令で決まった人（本人・受入れ先・雇う事業主）で、最終判断もその人。state: over=過ぎた near=近い ok=先 missing=未記入 pending=申請中。在留カードの番号は末尾4けただけ。';
    $co = (int)($a['company_id'] ?? 0);
    if ($co && !zr_get('companies', $co)) return array('_error' => 'その company_id の取引先はありません', '_code' => 404);
    if ($cmd === 'summary') {
        $d = zr_dues();
        return array('today' => zr_today(), 'organization' => ZR_ORG_NAME, 'companies' => array_map(fn($c) => array('id' => (int)$c['id'], 'name' => $c['name'], 'kind' => zr_kind_label((string)$c['kind'])), zr_all('SELECT id, name, kind FROM companies ORDER BY name')),
            'workers_active' => (int)zr_one('SELECT COUNT(*) n FROM workers WHERE ' . zr_active('left_on'))['n'], 'over' => zr_due_count($d, 'over'), 'near' => zr_due_count($d, 'near'), 'pending_applications' => count(array_filter($d['workers'], fn($x) => $x['lv'] === 'pending')),
            'renewal_window_open_without_application' => count(zr_not_applied()), 'notifications_open' => count($d['events']), 'issues' => count($d['issues']), 'note' => $note);
    }
    if ($cmd === 'due') { $d = zr_dues($co ?: null); return array('today' => zr_today(),
        'workers' => array_map(fn($x) => array('company' => zr_name('companies', (int)$x['w']['company_id']), 'worker' => $x['w']['name'], 'what' => $x['label'], 'date' => $x['date'] ?: null, 'state' => $x['lv'], 'note' => $x['note'] ?: null), $d['workers']),
        'renewal_window_open_without_application' => array_map(fn($w) => array('company' => zr_name('companies', (int)$w['company_id']), 'worker' => $w['name'], 'period_until' => $w['period_until'], 'window_from' => zr_renew_from((string)$w['period_until'])), zr_not_applied($co ?: null)),
        'notifications' => array_map(fn($x) => array('company' => zr_name('companies', (int)$x['e']['company_id']), 'worker' => $x['w']['name'] ?? null, 'what' => zr_event_label((string)$x['e']['kind']), 'who_files' => zr_event_kinds()[$x['e']['kind']]['who'] ?? '', 'occurred_on' => $x['e']['occurred_on'], 'due' => $x['date'] ?: null, 'state' => $x['lv'], 'from_company' => $x['e']['reported_by'] === 'company'), $d['events']),
        'annual_reports' => array_map(fn($x) => array('company' => $x['c']['name'], 'period' => $x['span']['from'] . '〜' . $x['span']['to'], 'due' => $x['date'], 'workers' => $x['workers'], 'state' => $x['lv']), $d['annual']),
        'issues' => array_map(fn($x) => array('company' => zr_name('companies', (int)$x['w']['company_id']), 'worker' => $x['w']['name'], 'issue' => $x['text']), $d['issues']), 'note' => $note); }
    if ($cmd === 'workers') return array('workers' => array_map('zr_mcp_worker', zr_all('SELECT * FROM workers WHERE ' . zr_active('left_on') . ($co ? ' AND company_id = ' . $co : '') . ' ORDER BY company_id, name')), 'note' => $note);
    if ($cmd === 'interviews') {
        $ym = zr_month((string)($a['month'] ?? ''));
        return array('month' => $ym, 'records' => array_map(fn($i) => array('company' => zr_name('companies', (int)$i['company_id']), 'worker' => zr_name('workers', (int)$i['worker_id']), 'date' => $i['held_on'], 'target' => zr_targets()[$i['target']] ?? '', 'method' => zr_methods()[$i['method']] ?? '', 'interviewer' => $i['interviewer'], 'problem' => $i['problem'] === 'yes'), zr_all('SELECT * FROM interviews WHERE held_on >= ? AND held_on <= ?' . ($co ? ' AND company_id = ' . $co : '') . ' ORDER BY held_on', array($ym . '-01', zr_month_end($ym)))), 'note' => $note . ' 面談の中身（聞いたこと）は渡さない。');
    }
    if ($cmd === 'report') {
        if (!$co) return array('_error' => 'company_id を指定してください', '_code' => 400);
        $ym = zr_month((string)($a['month'] ?? '')); $r = zr_report($co, $ym);
        return array('company' => zr_name('companies', $co), 'month' => $ym, 'upcoming' => array_map(fn($x) => array('worker' => $x['name'], 'what' => $x['label'], 'date' => $x['date'] ?: null, 'state' => $x['lv'], 'note' => $x['note'] ?: null), $r['upcoming']),
            'applications' => array_map(fn($x) => array('worker' => $x['name'], 'kind' => $x['kind'] === 'change' ? '在留資格の変更' : '在留期間の更新', 'applied_on' => $x['applied_on'], 'result' => $x['result'], 'new_until' => $x['new_until'] ?: null), $r['renewals']),
            'notifications' => array_map(fn($e) => array('what' => zr_event_label((string)$e['kind']), 'worker' => zr_name('workers', (int)$e['worker_id']) ?: null, 'occurred_on' => $e['occurred_on'], 'due' => zr_event_due($e, zr_get('workers', (int)$e['worker_id'])), 'notified_on' => $e['notified_on'] ?: null), $r['events']),
            'interviews' => count($r['interviews']), 'issues' => $r['issues'], 'note' => $note);
    }
    if ($cmd === 'draft_notice') {
        if (!$co) return array('_error' => 'company_id を指定してください', '_code' => 400);
        $c = zr_get('companies', $co); $d = zr_dues($co); $lines = array();
        foreach ($d['workers'] as $x) if ($x['date'] !== '' && in_array(preg_replace('/_.*$/', '', $x['what']), array('period', 'card'), true)) $lines[] = '・' . $x['w']['name'] . ' 様　' . $x['label'] . '　' . $x['date'] . ($x['lv'] === 'over' ? '（過ぎています）' : '') . ($x['note'] !== '' ? '（' . $x['note'] . '）' : '');
        foreach (zr_not_applied($co) as $w) $lines[] = '・' . $w['name'] . ' 様　在留期間の更新の受付の目安が始まっています（満了 ' . $w['period_until'] . '）。必要な書類のご準備をお願いします';
        foreach ($d['events'] as $x) if (str_contains(zr_event_kinds()[$x['e']['kind']]['who'] ?? '', '受入れ先') && ($x['w']['employer'] ?? '') !== 'self' || ($x['e']['kind'] === 'hw_hire' || $x['e']['kind'] === 'hw_leave') && ($x['w']['employer'] ?? '') === 'client') $lines[] = '・' . ($x['w'] ? $x['w']['name'] . ' 様の' : '') . zr_event_label((string)$x['e']['kind']) . 'の届出　' . $x['date'] . ' まで（' . (zr_event_kinds()[$x['e']['kind']]['basis'] ?? '') . '）';
        foreach ($d['annual'] as $x) $lines[] = '・定期届出（' . $x['span']['from'] . '〜' . $x['span']['to'] . 'の分）　' . $x['date'] . ' まで（入管法施行規則 第19条の18第3項）';
        $body = ($c['contact'] !== '' ? $c['name'] . '　' . $c['contact'] . ' 様' : $c['name'] . ' ご担当者様') . "\n\nいつもお世話になっております。" . ZR_ORG_NAME . "です。\n外国人材の在留管理の台帳で、期限が近いもの・お手続きをお願いしたいものをお知らせします。\n\n" . ($lines ? implode("\n", $lines) : '・いまお知らせする期限はありません。') . "\n\n日付は台帳の記録から出した目安です。在留カードの記載もあわせてご確認ください。ご不明な点は、このメールへのご返信でお知らせください。\n";
        return array('draft' => true, 'to_company' => $c['name'], 'subject' => '【' . ZR_ORG_NAME . '】外国人材の在留期限・届出のお知らせ（' . zr_month_label(substr(zr_today(), 0, 7)) . '）', 'body' => $body, 'note' => '下書きです。送っていません。内容を人が確かめてから、メールで送ってください。' . $note);
    }
    if ($cmd === 'rules') return array('renewal' => array('window_from_months_before' => ZR_RENEW_FROM_MONTHS, 'basis' => '入管法 第21条・規則 第21条第1項・出入国在留管理庁「在留期間更新許可申請」（6か月以上の在留期間の人）'), 'special_period' => array('months_after_expiry' => ZR_TOKUREI_MONTHS, 'basis' => '入管法 第20条第6項・第21条第4項'),
        'notify_days' => array('days' => ZR_NOTIFY_DAYS, 'kinds' => array_values(array_map(fn($e) => array('what' => $e['label'], 'who' => $e['who'], 'to' => $e['to'], 'days' => $e['days'], 'basis' => $e['basis']), array_filter(zr_event_kinds(), fn($e) => $e['who'] !== '')))),
        'hello_work' => array('insured_hire' => '翌月' . ZR_HW_HIRE_DAY . '日まで', 'insured_leave' => '翌日から起算して' . ZR_HW_LEAVE_DAYS . '日以内', 'not_insured' => '翌月の末日まで', 'basis' => '労働施策総合推進法 第28条・規則 第12条'),
        'interview' => array('every_months' => ZR_MENDAN_MONTHS, 'face_to_face_every_months_when_online' => ZR_TAIMEN_MONTHS, 'basis' => '特定技能基準省令 第3条第1項第1号ヌ・１号特定技能外国人支援に関する運用要領'),
        'annual_report' => array('due' => ZR_TEIKI_DUE_MD, 'period' => '前年4月1日〜その年3月31日', 'basis' => '入管法 第19条の18第2項・規則 第19条の18第3項'), 'part_time_hours_per_week' => array('hours' => ZR_SHIKAKUGAI_HOURS, 'basis' => '入管法施行規則 第19条第5項第1号'),
        'laws' => array_values(array_map(fn($l) => $l['name'] . '（' . $l['ver'] . '）', zr_laws())), 'pages' => array_values(zr_pages()), 'note' => $note);
    return array('_error' => '知らない cmd です: ' . $cmd, '_code' => 400);
}

/* ================= デモの見本 ================= */
function zr_demo_seed(PDO $db): void
{
    $f = ZR_HOME . '/demo_seed/seed.php';
    if (is_file($f)) { require $f; zr_demo_seed_run($db); }
}
