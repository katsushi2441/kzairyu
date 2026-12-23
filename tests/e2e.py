#!/usr/bin/env python3
"""画面を通しで確かめる（playwright・/usr/bin/python3）。
デモの置き場（tests/serve_local.sh <ポート> demo）:
  説明のページ → ホーム（見本）→ 取引先 → 外国人材 → 更新の許可を記録（満了日が直る）→ 届出（期限）→ 面談を記録 → 定期面談 → 定期届出
  → 取引先の担当者の画面（スマホ幅で退職を知らせる）→ 期限の一覧 → 月次の報告 → 印刷（報告・期限・一覧・面談。PNG と PDF）→ CSV → 決まりと出どころ
普通の置き場（tests/serve_local.sh <ポート>・合言葉 localtest・AI の窓口の合言葉 testtoken123）も --plain で:
  ログイン前は入れない → noindex → ログイン → 取引先と知らせの合言葉 → 取引先の合言葉で入る（知らせる画面だけ・他社の人は選べない）
  → 合言葉を変えると入り直し → AI の窓口（?api=mcp）を合言葉あり・なしで
  /usr/bin/python3 tests/e2e.py http://127.0.0.1:18406/kzairyu.php --plain http://127.0.0.1:18408/kzairyu.php
公開したデモは  /usr/bin/python3 tests/e2e.py https://proto.exbridge.jp/kzairyu/kzairyu.php
撮影は outputs/shots/、印刷は outputs/print/（PNG と PDF）。
"""
import datetime
import json
import pathlib
import re
import sys
import urllib.error
import urllib.request

from playwright.sync_api import sync_playwright

ROOT = pathlib.Path(__file__).resolve().parent.parent
argv = sys.argv[1:]
PLAIN = None
if "--plain" in argv:
    i = argv.index("--plain"); PLAIN = argv[i + 1]; del argv[i:i + 2]
URL = argv[0] if argv else "http://127.0.0.1:18406/kzairyu.php"
LP = URL.rsplit("/", 1)[0] + "/"
SHOTS = ROOT / "outputs" / "shots"; SHOTS.mkdir(parents=True, exist_ok=True)
PRINT = ROOT / "outputs" / "print"; PRINT.mkdir(parents=True, exist_ok=True)
errors, n = [], [0]
TODAY = datetime.date.today().isoformat()


def check(what, got, want):
    n[0] += 1
    ok = got == want
    print(f"  {'OK' if ok else 'NG'}  {what}: {got!r}" + ("" if ok else f"（答え {want!r}）"))
    if not ok:
        errors.append(what)


def has(page, text):
    return text in page.inner_text("body")


def errs(page):
    return bool(re.search(r"Fatal error|Warning:|Notice:|Deprecated:|Uncaught", page.content()))


def narrow(p):
    return p.evaluate("document.documentElement.scrollWidth <= window.innerWidth + 1")


with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(viewport={"width": 1280, "height": 900}, locale="ja-JP", user_agent="Mozilla/5.0 (X11; Linux x86_64) e2e-browser")
    page = ctx.new_page()
    print("■ デモ")
    page.goto(LP); page.wait_for_load_state("networkidle")
    check("説明のページの題名", "外国人材の在留期限管理システム" in page.title(), True)
    check("説明のページは noindex でない", page.locator('meta[name=robots]').get_attribute("content"), "index,follow,max-image-preview:large")
    check("説明のページ：エラーなし", errs(page), False)
    page.screenshot(path=str(SHOTS / "e2e_01_lp.png"), full_page=True)
    page.goto(URL)
    check("ホーム：取引先3社", all(has(page, x) for x in ("見本製作所株式会社（架空）", "見本ロジスティクス株式会社（架空）", "社会福祉法人 見本ケア会（架空）")), True)
    check("ホーム：デモの案内", has(page, "これはデモです"), True)
    check("ホーム：取引先から届いた知らせ", has(page, "取引先から届いた知らせ") and has(page, "退職した・退職することになった"), True)
    check("ホーム：エラーなし", errs(page), False)
    page.screenshot(path=str(SHOTS / "e2e_02_home.png"), full_page=True)
    page.click("a:has-text('見本製作所株式会社（架空）') >> nth=0")
    check("取引先：外国人材の一覧と申請中", has(page, "MIHON TARO（架空）") and has(page, "申請中"), True)
    check("取引先：在留カードの番号は末尾4けた", has(page, "ZZ9") , False)
    page.screenshot(path=str(SHOTS / "e2e_03_company.png"), full_page=True)
    page.goto(URL + "?p=workers")
    check("外国人材：在留期間を過ぎた人", has(page, "SANGO ICHIRO（架空）") and has(page, "日過ぎた"), True)
    page.screenshot(path=str(SHOTS / "e2e_04_workers.png"), full_page=True)
    page.click("text=MIHON HANAKO（架空）")
    check("外国人材：受付の目安が始まっている", has(page, "更新の受付の目安が始まっている"), True)
    page.click("text=＋ 申請を記録する")
    check("申請：受付の目安と特例期間の案内", "特例期間の目安は" in page.inner_text(".info"), True)
    page.select_option("#f_result", "permit"); page.fill("#f_decided_on", TODAY); page.fill("#f_new_until", "2029-12-24"); page.fill("#f_note", "更新の許可（e2e）")
    page.screenshot(path=str(SHOTS / "e2e_05_renewal_form.png"), full_page=True)
    page.click("button:has-text('保存')")
    check("申請：許可で満了日が直る", has(page, "2029-12-24") and has(page, "許可"), True)
    page.click("text=＋ 面談を記録する")
    page.fill("#f_interviewer", "支援担当 e2e"); page.fill("#f_content", "面談の記録（e2e）"); page.click("button:has-text('保存')")
    check("面談：記録が出る", has(page, "面談の記録（e2e）"), True)
    page.click("text=＋ 面談を記録する")
    page.select_option("#f_target", "boss"); page.fill("#f_interviewer", "支援担当 e2e"); page.click("button:has-text('保存')")
    check("面談：上司の名前が無いと止まる", has(page, "その人の名前を入れてください"), True)
    page.fill("#f_held_on", "2099-01-01"); page.fill("#f_boss_name", "上司 e2e"); page.click("button:has-text('保存')")
    check("面談：先の日付は止まる", has(page, "先の日付は入れられません"), True)
    page.goto(URL + "?p=events")
    check("届出：受入れ困難（取引先から）がまだ", has(page, "受入れの継続が困難") and has(page, "取引先から"), True)
    check("届出：外国人雇用状況届出（雇入れ）がまだ", has(page, "外国人雇用状況届出（雇入れ）"), True)
    page.screenshot(path=str(SHOTS / "e2e_06_events.png"), full_page=True)
    page.goto(URL + "?p=interviews")
    check("定期面談：次の目安に面談の記録が無い人", has(page, "SORA AOI（架空）"), True)
    page.screenshot(path=str(SHOTS / "e2e_07_interviews.png"), full_page=True)
    page.goto(URL + "?p=annual")
    check("定期届出：見本ケア会の特定技能の人", has(page, "社会福祉法人 見本ケア会（架空）") and has(page, "SORA AOI（架空）"), True)
    page.screenshot(path=str(SHOTS / "e2e_08_annual.png"), full_page=True)
    # 取引先の担当者（スマホ幅）
    m = b.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2, is_mobile=True, has_touch=True, locale="ja-JP", user_agent="Mozilla/5.0 (iPhone) e2e-browser")
    m.add_cookies(ctx.cookies())
    mp = m.new_page(); mp.goto(URL + "?p=demo_partner&co=1")
    check("スマホ：知らせる画面", has(mp, "外国人材のことを知らせる"), True)
    check("スマホ：横にはみ出さない", narrow(mp), True)
    mp.screenshot(path=str(SHOTS / "e2e_m_tell.png"), full_page=True)
    opts = mp.locator("select[name=worker_id] option").all_inner_texts()
    check("スマホ：選べるのは自分の会社の人だけ", ("KURAGE JIRO（架空）（ジロウ）" in opts, any("SANGO" in o for o in opts)), (True, False))
    mp.select_option("select[name=worker_id]", label="KURAGE JIRO（架空）（ジロウ）"); mp.click(".choice label:has-text('1か月以上')"); mp.fill("textarea[name=note]", "けがで休む（e2e）")
    mp.click("button:has-text('知らせる')")
    check("スマホ：知らせました", has(mp, "知らせました。"), True)
    mp.goto(URL + "?p=tell_list")
    check("スマホ：知らせたことに出る", has(mp, "1か月以上、仕事を休む"), True)
    mp.goto(URL + "?p=workers")
    check("スマホ：担当者は外国人材の台帳を開けない", has(mp, "外国人材のことを知らせる") and not has(mp, "離職した人も"), True)
    mp.screenshot(path=str(SHOTS / "e2e_m_tell_done.png"), full_page=True)
    mp.goto(URL + "?p=demo_admin")
    for name, path in (("home", ""), ("due", "?p=due"), ("report", "?p=report&co=1"), ("worker", "?p=worker&id=1"), ("interviews", "?p=interviews")):
        mp.goto(URL + path); mp.screenshot(path=str(SHOTS / f"e2e_m_{name}.png"), full_page=True)
        check(f"スマホ：{name} 横にはみ出さない", narrow(mp), True)
    m.close()
    page.goto(URL)
    check("ホーム：知らせが会社の画面に出る", has(page, "1か月以上、仕事を休む"), True)
    page.goto(URL + "?p=due")
    check("期限の一覧：受付の目安が始まったのに申請の記録が無い人は消えた（許可にしたので）", has(page, "更新の受付の目安が始まったのに申請の記録が無い"), False)
    check("期限の一覧：資格外活動の確かめ", has(page, "資格外活動の許可がないと働けません"), True)
    page.screenshot(path=str(SHOTS / "e2e_09_due.png"), full_page=True)
    page.goto(URL + "?p=report&co=1")
    check("月次の報告：5つの見出し", all(has(page, x) for x in ("1. 期限", "2. 更新・変更の申請", "3. 届出", "4. この月の定期的な面談", "5. 確かめたいこと")), True)
    check("月次の報告：在留カードの番号を載せない", has(page, "ZZ"), False)
    page.screenshot(path=str(SHOTS / "e2e_10_report.png"), full_page=True)
    for f, q, size in (("report", "&co=1", "A4"), ("due", "", "A4"), ("workers", "&co=2", "A4 landscape"), ("interviews", "", "A4 landscape")):
        page.goto(URL + "?p=print&f=" + f + q)
        check(f"印刷 {f}：エラーなし", errs(page), False)
        page.screenshot(path=str(PRINT / f"{f}.png"), full_page=True)
        page.pdf(path=str(PRINT / f"{f}.pdf"), format="A4", landscape="landscape" in size, print_background=True)
    for t in ("workers", "interviews", "due", "annual"):
        r = ctx.request.get(URL + "?p=csv&t=" + t)
        check(f"CSV {t}：BOM つき", r.body()[:3] == b"\xef\xbb\xbf" and r.status == 200, True)
    page.goto(URL + "?p=rules")
    check("決まり：e-Gov の版", has(page, "356M50000010054_20261116_508M60000010052"), True)
    page.screenshot(path=str(SHOTS / "e2e_11_rules.png"), full_page=True)
    r = ctx.request.post(URL + "?api=mcp", data="{}", headers={"X-KZAIRYU-Token": "x"})
    check("デモでは AI の窓口は閉じている", r.status, 404)
    ctx.close()

    if PLAIN:
        print("■ 普通の置き場")
        c = b.new_context(locale="ja-JP"); pg = c.new_page()
        pg.goto(PLAIN)
        check("ログイン前はログインの画面", has(pg, "合言葉"), True)
        check("noindex", pg.locator('meta[name=robots]').get_attribute("content"), "noindex")
        pg.fill("input[name=pass]", "localtest"); pg.click("button:has-text('入る')")
        check("会社の合言葉で入れた", has(pg, "外国人材の在留期限・届出・面談の台帳"), True)
        pg.screenshot(path=str(SHOTS / "e2e_20_plain_home.png"), full_page=True)

        def new_company(name, pw):
            pg.goto(PLAIN + "?p=company_edit"); pg.fill("#f_name", name); pg.select_option("#f_kind", "ukeire"); pg.fill("input[name=rec_pass]", pw); pg.click("button:has-text('保存')")
            return int(re.search(r"id=(\d+)", pg.url).group(1))
        a = new_company("試験A製作所（e2e）", "a-kaisha-pass"); bb = new_company("試験B食品（e2e）", "b-kaisha-pass")
        for cid, nm in ((a, "TEST A"), (bb, "TEST B")):
            pg.goto(PLAIN + f"?p=worker_edit&co={cid}"); pg.fill("#f_name", nm); pg.select_option("#f_status", "ssw1"); pg.select_option("#f_employer", "client"); pg.fill("#f_period_until", "2027-06-30"); pg.fill("#f_card_no", "ZZ12345678ZZ"); pg.click("button:has-text('保存')")
        check("外国人材の画面に番号は末尾4けた", has(pg, "＊＊＊＊＊＊＊＊78ZZ") and not has(pg, "ZZ12345678ZZ"), True)
        pg.goto(PLAIN + f"?p=company_edit&id={bb}"); pg.fill("input[name=rec_pass]", "a-kaisha-pass"); pg.click("button:has-text('保存')")
        check("ほかの取引先と同じ合言葉は使えない", has(pg, "ほかの取引先と同じ合言葉は使えません"), True)
        co = b.new_context(locale="ja-JP"); cp = co.new_page(); cp.goto(PLAIN)
        cp.fill("input[name=pass]", "a-kaisha-pass"); cp.click("button:has-text('入る')")
        check("取引先の合言葉で知らせる画面に入る", has(cp, "試験A製作所（e2e）") and has(cp, "外国人材のことを知らせる"), True)
        cp.goto(PLAIN + "?p=workers")
        check("取引先は台帳を開けない（知らせる画面になる）", has(cp, "外国人材のことを知らせる") and not has(cp, "離職した人も"), True)
        opts = cp.locator("select[name=worker_id] option").all_inner_texts()
        check("取引先の選ぶ欄は自分の会社の人だけ", ("TEST A" in opts, "TEST B" in opts), (True, False))
        pg.goto(PLAIN + f"?p=company&id={bb}"); bid = int(re.search(r"p=worker&(?:amp;)?id=(\d+)", pg.content()).group(1))
        bd = cp.evaluate("""async (bid) => { const f = document.querySelector('form[method=post]'); const d = new FormData(f);
            d.set('worker_id', String(bid)); d.set('what', 'leave'); d.set('day', '%s');
            const r = await fetch(location.href, {method:'POST', body:d}); return await r.text(); }""" % TODAY, bid)
        check("他社の人を書き換えて送っても止まる", "外国人材を選んでください" in bd, True)
        cp.select_option("select[name=worker_id]", label="TEST A"); cp.click(".choice label:has-text('退職した')"); cp.click("button:has-text('知らせる')")
        check("取引先が知らせられた", has(cp, "知らせました。"), True)
        check("取引先の画面には直すリンクが無い", cp.locator("a[href*=event_edit]").count(), 0)
        pg.goto(PLAIN + f"?p=events&co={a}")
        check("A社に受入れ困難の出来事（取引先から）が入った", has(pg, "受入れの継続が困難") and has(pg, "取引先から"), True)
        pg.goto(PLAIN + f"?p=events&co={bb}")
        check("B社には入っていない", has(pg, "記録はまだありません"), True)
        pg.goto(PLAIN + f"?p=company_edit&id={a}"); pg.fill("input[name=rec_pass]", "a-kaisha-pass-2"); pg.click("button:has-text('保存')")
        cp.goto(PLAIN + "?p=tell")
        check("合言葉を変えると取引先は入り直し", has(cp, "ログイン"), True)

        def mcp(tok, body):
            rq = urllib.request.Request(PLAIN + "?api=mcp", data=json.dumps(body).encode(), headers={"X-KZAIRYU-Token": tok, "Content-Type": "application/json"})
            try:
                with urllib.request.urlopen(rq) as r:
                    return r.status, json.loads(r.read())
            except urllib.error.HTTPError as e:
                return e.code, json.loads(e.read())
        check("AI の窓口：合言葉なしは 401", mcp("bad", {"cmd": "summary"})[0], 401)
        st, js = mcp("testtoken123", {"cmd": "workers", "args": {"company_id": a}})
        check("AI の窓口：外国人材を読める・番号は末尾4けた", (st, js["result"]["workers"][0]["card_no_last4"]), (200, "＊＊＊＊＊＊＊＊78ZZ"))
        st, js = mcp("testtoken123", {"cmd": "draft_notice", "args": {"company_id": a}})
        check("AI の窓口：下書きは送らない", (st, js["result"]["draft"]), (200, True))
        co.close(); c.close()
    b.close()

print()
print(f"NG {len(errors)}/{n[0]}: {errors}" if errors else f"すべて OK（{n[0]}件）")
sys.exit(1 if errors else 0)
