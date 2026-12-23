<?php
// デモのトップ：Kurage 在留管理台帳 の説明。台帳の画面は kzairyu.php
$base = is_file(__DIR__ . '/kzairyu_seido.php') ? __DIR__ : dirname((string)$_SERVER['SCRIPT_FILENAME']);   // 手元の試験ではリンクで置くので、開いた場所の表を読む
require $base . '/kzairyu_seido.php';
$url = 'https://proto.exbridge.jp/kzairyu/';
$kapp = 'dc1d61fd524e3b7d';
$title = '外国人材の在留期限管理システム｜特定技能の届出・定期面談・在留カードを取引先ごとに（Kurage 在留管理台帳）';
$desc = '人材派遣会社・登録支援機関が、預かっている外国人材の在留期限をまとめて管理する台帳システムのデモです。取引先（派遣先・特定技能の受入れ先）ごとに、在留期間の満了日と更新の受付の目安・特例期間、在留カード、資格外活動、特定技能の随時届出（14日以内）と定期届出、外国人雇用状況届出、3か月に1回以上の定期的な面談を記録し、期限の一覧・月次の報告・印刷・CSV を出します。取引先はスマホで「退職した」などを知らせられます。';
$share = '【Kurage 在留管理台帳】外国人材の在留期限・特定技能の届出・定期面談を取引先ごとに1つの台帳で。日数は e-Gov で確かめた条文の値。';
$faq = array(
    array('在留期間の更新は、いつから申請できますか？', '出入国在留管理庁の案内では、申請期間は在留期間の満了する日以前で、6か月以上の在留期間を持つ人は満了する3か月前からです（入管法 第21条・規則 第21条）。台帳は満了日から3か月前の「受付の目安」を出し、目安が始まったのに申請の記録が無い人を一覧にします。'),
    array('満了日までに審査が終わらなかったら？', '満了の日までに申請していて処分がされないときは、処分がされる時か、満了の日から2か月を経過する日が終了する時の、早い方まで引き続き在留できます（特例期間・入管法 第20条第6項を第21条第4項で準用。30日以下の在留期間の人を除く）。台帳は申請中の人に特例期間の終わりの目安を出します。'),
    array('特定技能の届出は、誰がいつまでに出しますか？', '雇用契約の変更・終了、支援計画や支援委託契約の変更、受入れの継続が困難になったときなどは、特定技能所属機関（受入れ先）が該当することとなった日から14日以内に届け出ます（入管法 第19条の18・規則 第19条の17）。登録支援機関が代わりに出すことはできません。定期届出は毎年5月31日までに、前年4月1日からその年の3月31日までの分を出します（規則 第19条の18第3項）。'),
    array('定期的な面談は、どのくらいの間隔ですか？', '１号特定技能外国人支援に関する運用要領では、本人と監督する立場の人のそれぞれと3か月に1回以上です。相手が同意すればオンラインでもでき、その場合も1年に1回以上は対面が望まれるとされています。台帳は前回の面談から次の目安を出し、オンラインばかりの人も拾います。'),
    array('外国人雇用状況届出の期限は？', '雇用保険の被保険者を雇い入れたときは翌月10日まで、離職したときは翌日から起算して10日以内、被保険者でない人は雇入れ・離職とも翌月の末日までです（労働施策総合推進法 第28条・規則 第12条）。台帳は出来事の日から期限を出します。'),
    array('取引先の担当者は何を見られますか？', '取引先ごとに合言葉を決めると、その会社の担当者はスマホで入って「退職した」「1か月以上休む」「住所が変わった」などを知らせる画面と、知らせたことの一覧だけを見られます。在留カードの番号や他社の情報は見えません。知らせは届出の期限つきで会社の画面に出ます。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage 在留管理台帳', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）',
          'url' => $url, 'image' => $url . 'kzairyu-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(
        array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'),
        array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage 在留管理台帳', 'item' => $url))),
));
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="ja"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($url) ?>">
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="color-scheme" content="light only">
<meta property="og:type" content="website"><meta property="og:site_name" content="株式会社エクスブリッジ">
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>kzairyu-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>kzairyu-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#1f6f78;--bd:#16535a;--ink:#16202b;--mut:#5a6676;--line:#d9e4e5;--paper:#f3f8f8}
*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}
body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",sans-serif;line-height:1.8}
img{max-width:100%;height:auto}a{color:var(--bd)}
.wrap{width:min(1060px,calc(100% - 32px));margin:0 auto}
header{background:#fff;border-bottom:1px solid var(--line)}
header .wrap{display:flex;align-items:center;gap:10px;padding:12px 0}
header a.brand{display:flex;align-items:center;gap:9px;color:var(--ink);text-decoration:none;font-weight:900}
.brand-mark{width:32px;height:32px;object-fit:contain}
.hero{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.8fr);gap:28px;align-items:center;padding:36px 0 18px}
.hero>*{min-width:0}
.eyebrow{display:inline-block;background:#e2f0f1;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #c9d4d2}
.pshare .btn.xb{background:#17201f;color:#fff;border-color:#17201f}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
h3{font-size:17px;margin:0 0 6px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(23,32,31,.04);min-width:0}
.card p{margin:0;font-size:15px;color:#2c3634}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#e2f0f1;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch}
table{border-collapse:collapse;width:100%;font-size:14.5px;background:#fff}th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}th{background:#e7f1f2}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#2c3634}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
[hidden]{display:none!important}
@media(max-width:760px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:170px}}
</style><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage 在留管理台帳</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">人材派遣会社・登録支援機関の方へ</span>
    <h1>外国人材の在留期限・届出・定期面談を、取引先ごとに1つの台帳で預かる。</h1>
    <p class="lead">派遣先や特定技能の受入れ先ごとに、外国人材の在留期間の満了日と在留カード、更新・変更の申請、特定技能の随時届出と定期届出、外国人雇用状況届出、3か月に1回以上の定期的な面談を記録します。期限の近いものと届出の漏れを一覧で見て、毎月の報告を取引先に印刷して渡せます。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-kzairyu'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-kzairyu') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="kzairyu.php">デモを開く</a><a class="btn ghost" href="kzairyu.php?p=demo_partner&amp;co=1">取引先の担当者の画面</a></div>
    <p class="hint">デモには、架空の人材会社と取引先3社・外国人材12人の見本（更新を申請中の人・受付の目安が始まったのに申請していない人・面談が過ぎた人・退職の知らせで受入れ困難の届出がまだの例・資格外活動の確かめ）が入っています。あなた専用で、2日で消えます。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage-mascot-cutout.png" width="240" height="240" alt="Kurage のマスコット">
</div>

<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">在留期限</span><h3>満了日・受付の目安・特例期間</h3><p>在留期間の満了日から更新の受付の目安（3か月前）を出し、申請の記録が無い人を拾います。申請中の人には特例期間の終わりの目安を、許可が出たら新しい満了日に直します。</p></div>
  <div class="card"><span class="tag">届出</span><h3>14日以内の届出と期限</h3><p>特定技能の雇用契約の変更・終了、受入れ困難、支援計画・支援委託契約の変更、本人の所属機関・住居地の届出、外国人雇用状況届出を、出来事の日から期限つきで追います。</p></div>
  <div class="card"><span class="tag">定期面談</span><h3>3か月に1回・本人と上司</h3><p>1号特定技能外国人の支援をしている人ごとに、本人と監督する立場の人の面談の次の目安を出します。オンラインばかりで対面が1年ない人も拾います。</p></div>
  <div class="card"><span class="tag">定期届出</span><h3>5月31日までの下準備</h3><p>前年4月1日からその年の3月31日までに在籍した特定技能の人と、その期間の面談の回数を受入れ先ごとにまとめ、提出したかを記録します。</p></div>
  <div class="card"><span class="tag">取引先から</span><h3>スマホで「退職した」を知らせる</h3><p>取引先の担当者は合言葉で入り、退職・1か月以上の休み・契約の変更・住所の変更を知らせます。会社の画面に届出の期限つきで出ます。</p></div>
  <div class="card"><span class="tag">報告・CSV・AI</span><h3>月次の報告と読むだけの窓口</h3><p>取引先ごとの月次の報告と一覧を印刷し、CSV で書き出します。Claude などから読む MCP の窓口は読むだけで、期限のお知らせのメールの下書きを作れます（送るのは人）。</p></div>
</div></section>

<section><h2>期限の決まり（条文と公表ページで確かめた値）</h2>
<div class="scroll-x"><table><tr><th>こと</th><th>決まり</th><th>根拠</th></tr>
<tr><td>更新の申請</td><td>満了する日まで。6か月以上の在留期間の人は満了の<?= (int)ZR_RENEW_FROM_MONTHS ?>か月前から</td><td>入管法 第21条・規則 第21条、出入国在留管理庁の案内</td></tr>
<tr><td>特例期間</td><td>満了の日から<?= (int)ZR_TOKUREI_MONTHS ?>月を経過する日まで（処分がされればその時まで）</td><td>入管法 第20条第6項・第21条第4項</td></tr>
<tr><td>特定技能の随時届出</td><td>該当することとなった日から<?= (int)ZR_NOTIFY_DAYS ?>日以内（受入れ先が出す）</td><td>入管法 第19条の18・規則 第19条の17</td></tr>
<tr><td>定期届出</td><td>毎年5月31日まで（前年4月1日〜3月31日の分）</td><td>規則 第19条の18第3項</td></tr>
<tr><td>本人の届出</td><td>所属機関などの変更・住居地の変更は<?= (int)ZR_NOTIFY_DAYS ?>日以内</td><td>入管法 第19条の16・第19条の9</td></tr>
<tr><td>外国人雇用状況届出</td><td>被保険者の雇入れは翌月10日・離職は翌日から10日以内、被保険者でなければ翌月末</td><td>労働施策総合推進法 第28条・規則 第12条</td></tr>
<tr><td>定期的な面談</td><td>本人と監督する立場の人のそれぞれと<?= (int)ZR_MENDAN_MONTHS ?>か月に1回以上</td><td>特定技能基準省令 第3条・運用要領</td></tr>
<tr><td>資格外活動</td><td>包括的な許可は1週<?= (int)ZR_SHIKAKUGAI_HOURS ?>時間以内</td><td>入管法施行規則 第19条第5項</td></tr>
</table></div>
<p class="hint">条文は e-Gov 法令API で取り、試験で突き合わせています。台帳の表示は目安です。申請と届出をするのは法令で決まった人（本人・受入れ先・雇う事業主）で、最終判断もその人が行います。</p>
</section>

<section><h2>使い方</h2><div class="steps">
  <div class="card"><h3>取引先と外国人材を入れる</h3><p>取引先と、外国人材の在留カードの記載（在留資格・満了日・番号）を入れ、取引先ごとに知らせの合言葉を決めます。</p></div>
  <div class="card"><h3>取引先が変化を知らせる</h3><p>退職・長い休み・住所の変更があったら、取引先の担当者がスマホで知らせます。</p></div>
  <div class="card"><h3>会社が期限を追う</h3><p>期限の一覧で更新・届出・面談を追って段取りし、月末に月次の報告を印刷して渡します。</p></div>
</div></section>

<section><h2>できないこと</h2><div class="grid2">
  <div class="card rule"><h3>申請と届出はしません</h3><p>在留期間の更新の申請、出入国在留管理庁への届出、ハローワークへの届出、届出書の作成はしません。誰が出すかは法令で決まっていて、台帳は期限と出したかどうかを記録します。</p></div>
  <div class="card rule"><h3>在留カードの照会とはつながりません</h3><p>在留カードの番号の失効の照会や、読み取りの機器とはつながりません。在留カードの原本を確かめた日を記録します。</p></div>
</div></section>

<section><h2>よくあるご質問</h2>
<?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details>
<?php endforeach; ?>
</section>

<section><div class="card" style="text-align:center"><h2 style="margin-bottom:6px">自社で使いたい方へ</h2>
<p>PHP が動く社内のサーバーやレンタルサーバーに置くだけで動くシステムです。ソースコードごとお渡しするので、月額はかかりません。今お使いの外国人材の一覧（Excel など）の取り込みや、設置までご相談いただけます。</p>
<p class="btns" style="justify-content:center;margin-top:12px"><?php if ($kapp !== ''): ?><a class="btn" href="https://kappstore.exbridge.jp/app.php?id=<?= e($kapp) ?>#ref=kzairyu-demo">導入版を見る</a><?php endif; ?><a class="btn ghost" href="https://exbridge.jp/contact.php?ref=kzairyu-demo&amp;subject=<?= rawurlencode('「Kurage 在留管理台帳」の導入について') ?>#form">導入について相談する</a></p></div></section>
</main>
<footer><a href="https://proto.exbridge.jp/">デモ一覧</a>　｜　<a href="https://exbridge.jp/">株式会社エクスブリッジ</a>
<p style="margin:6px 0">これはデモです。デモの人材会社・取引先・人・在留カードの番号は架空の見本です。</p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script></footer>
<script>document.querySelectorAll("[data-copy]").forEach(function(b){b.onclick=function(){var t=b.dataset.copy,ok=b.parentNode.querySelector(".ok");function done(){if(ok){ok.hidden=false;setTimeout(function(){ok.hidden=true},2500)}}
if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done)}else{var a=document.createElement("textarea");a.value=t;document.body.appendChild(a);a.select();document.execCommand("copy");a.remove();done()}}});</script>
</body></html>
