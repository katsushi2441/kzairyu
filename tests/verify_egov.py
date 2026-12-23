#!/usr/bin/env python3
"""一次情報との突き合わせ：kzairyu_seido.php の日数・月数を、e-Gov 法令API v2 の条文と版で確かめる。
  /usr/bin/python3 tests/verify_egov.py          （e-Gov から取り直して outputs/egov/ に置く）
  /usr/bin/python3 tests/verify_egov.py --cache  （手元に取ってあるものを使う）
版（law_revision_id）が kzairyu_seido.php と違えば NG にする（新しい版が出たら条文を読み直して、seido と data/NOTICE.md を直す）。
運用要領・公表ページの値（更新の受付の3か月前・面談の3か月・対面の1年）は条文に無いので、ここでは確かめない（data/NOTICE.md に取得日と一緒に書いてある）。
"""
import json
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "scripts"))
from egov_fetch import LAWS, fetch  # noqa: E402
from egov_text import article, load, txt  # noqa: E402

EG = ROOT / "outputs" / "egov"
if "--cache" not in sys.argv:
    for i in LAWS:
        fetch(i)

php = subprocess.run(["php", "-r", "require '" + str(ROOT / "public" / "kzairyu_seido.php") + "'; echo json_encode(array('laws' => zr_laws(), 'st' => zr_statuses(), 'ev' => zr_event_kinds(),"
                      " 'c' => array('notify' => ZR_NOTIFY_DAYS, 'tokurei' => ZR_TOKUREI_MONTHS, 'due' => ZR_TEIKI_DUE_MD, 'hwl' => ZR_HW_LEAVE_DAYS, 'hwh' => ZR_HW_HIRE_DAY, 'hours' => ZR_SHIKAKUGAI_HOURS, 'keep' => ZR_KEEP_YEARS)), JSON_UNESCAPED_UNICODE);"],
                     capture_output=True, text=True, check=True)
S = json.loads(php.stdout)
C = S["c"]
bad, n = [], [0]


def check(what, ok):
    n[0] += 1
    print(f"  {'OK' if ok else 'NG'}  {what}")
    if not ok:
        bad.append(what)


def flat(s):
    return re.sub(r"\s+", "", s)


ROOTS = {}


def law(key):
    if key not in ROOTS:
        d, r = load(EG / f"{S['laws'][key]['id']}.json")
        ROOTS[key] = (d["revision_info"]["law_revision_id"], r)
    return ROOTS[key][1]


def art(key, num, p=None):
    a = article(law(key), num)
    if a is None:
        return ""
    if p is None:
        return flat(txt(a))
    return "".join(flat(txt(x)) for x in a.iter("Paragraph") if x.get("Num") == str(p))


KAN = {1: "一", 2: "二", 3: "三", 5: "五", 8: "八", 10: "十", 14: "十四", 28: "二十八"}

print("■ 版（kzairyu_seido.php の zr_laws と e-Gov の現行の版）")
for k, l in S["laws"].items():
    law(k)
    check(f"{l['name']}：{ROOTS[k][0]}", ROOTS[k][0] == l["ver"])

print("■ 在留期間の更新・特例期間（入管法 第20条・第21条・規則 第21条）")
check("入管法 第21条第2項：法務大臣に在留期間の更新を申請", "在留期間の更新を申請しなければならない" in art("nyukan", "21", 2))
check("規則 第21条第1項：在留期間の満了する日までに申請書を出す", "在留期間の満了する日までに" in art("nyukis", "21", 1))
t = art("nyukan", "20", 6)
check(f"入管法 第20条第6項：満了の日から{C['tokurei']}月を経過する日が終了する時のいずれか早い時まで在留できる", f"従前の在留期間の満了の日から{KAN[C['tokurei']]}月を経過する日が終了する時のいずれか早い時まで" in t and "三十日以下の在留期間を決定されている者から申請があつた場合を除く" in t)
check("入管法 第21条第4項：第20条第6項を更新の申請に準用", "同条第六項の規定は第二項の規定による申請があつた場合について" in art("nyukan", "21", 4))

print("■ 特定技能所属機関の届出（入管法 第19条の18・規則 第19条の17・第19条の18）")
t = art("nyukan", "19_18", 1)
check("第19条の18第1項第1号〜第3号：雇用契約・支援計画・支援委託契約", "特定技能雇用契約の変更" in t and "一号特定技能外国人支援計画の変更" in t and "第二条の五第五項の契約の締結若しくは変更" in t)
check(f"規則 第19条の17第2項：該当することとなつた日から{C['notify']}日以内", f"該当することとなつた日から{KAN[C['notify']]}日以内に" in art("nyukis", "19_17", 2))
check("規則 第19条の17第6項：受け入れることが困難となつた場合・基準に適合しないこととなる事由", "特定技能外国人を受け入れることが困難となつた場合" in art("nyukis", "19_17", 6) and "基準のいずれかに適合しないこととなる事由が生じたことを知つた場合" in art("nyukis", "19_17", 6))
t = art("nyukis", "19_18", 3)
check(f"規則 第19条の18第3項：毎年五月三十一日まで・前年の四月一日からその年の三月三十一日まで（{C['due']}）", "毎年五月三十一日までに" in t and "その年の前年の四月一日からその年の三月三十一日までの期間" in t and C["due"] == "05-31")
check("第19条の18第2項：特定技能外国人の氏名・支援計画の実施の状況などを届け出る", "受け入れている特定技能外国人" in art("nyukan", "19_18", 2) and "その実施の状況" in art("nyukan", "19_18", 2))

print("■ 本人の届出（入管法 第19条の16・第19条の9）")
t = art("nyukan", "19_16", 1)
check(f"第19条の16：事由が生じた日から{C['notify']}日以内", f"当該事由が生じた日から{KAN[C['notify']]}日以内に" in t)
for key, s in S["st"].items():
    if s["n16"] == 1:
        check(f"第19条の16第1号に {s['name']} がある", s["name"] in t.split("二高度専門職")[0])
    if s["n16"] == 2:
        part = t.split("二高度専門職", 1)[1].split("三家族滞在")[0] if "二高度専門職" in t else ""
        check(f"第19条の16第2号に {s['name']} がある", re.sub(r"[12]号$", "", s["name"]) in part)
check(f"第19条の9第1項：新住居地に移転した日から{C['notify']}日以内", f"移転した日から{KAN[C['notify']]}日以内に" in art("nyukan", "19_9", 1))
for k, e in S["ev"].items():
    if e["days"]:
        check(f"出来事「{e['label']}」は {C['notify']} 日", e["days"] == C["notify"])

print("■ 在留カード・資格外活動（入管法 第19条の4・第23条・規則 第19条）")
t = art("nyukan", "19_4", 1)
check("第19条の4第1項：在留資格及び在留期間の満了の日・在留カードの番号及び有効期間の満了の日・就労制限の有無", "在留資格及び在留期間の満了の日" in t and "在留カードの番号及び有効期間の満了の日" in t and "就労制限の有無" in t)
check("第23条第2項：在留カードを常に携帯", "常にこれを携帯していなければならない" in art("nyukan", "23", 2))
check(f"規則 第19条第5項第1号：一週について{C['hours']}時間以内", f"一週について{KAN[C['hours']]}時間以内" in art("nyukis", "19", 5) and "一日について八時間以内" in art("nyukis", "19", 5))

print("■ 特定技能基準省令")
check("第3条第1項第1号ヌ：支援責任者又は支援担当者が定期的な面談を実施し、労働基準監督署その他に通報", "定期的な面談を実施し" in art("tokki", "3", 1) and "労働基準監督署その他の関係行政機関に通報" in art("tokki", "3", 1))
check(f"第2条第2項第3号：支援の状況に係る文書を契約の終了の日から{C['keep']}年以上備えて置く", "一号特定技能外国人支援の状況に係る文書を作成し" in art("tokki", "2", 2) and f"特定技能雇用契約の終了の日から{KAN[C['keep']]}年以上備えて置く" in art("tokki", "2", 2))
check("第4条第1項第2号：事前の情報提供は対面又はテレビ電話装置その他の方法", "対面により又はテレビ電話装置その他の方法により" in art("tokki", "4", 1))

print("■ 外国人雇用状況届出（労働施策総合推進法 第28条・規則 第12条・第1条の2）")
check("法 第28条第1項：雇入れ・離職の際に氏名・在留資格・在留期間を確認し届け出る", "新たに外国人を雇い入れた場合又はその雇用する外国人が離職した場合" in art("roshi", "28", 1) and "厚生労働大臣に届け出なければならない" in art("roshi", "28", 1))
t = art("roshikis", "12", 1)
check(f"規則 第12条第1項：雇入れは翌月{C['hwh']}日まで・離職は翌日から起算して{C['hwl']}日以内", f"翌月{KAN[C['hwh']]}日までに" in t and f"翌日から起算して{KAN[C['hwl']]}日以内" in t)
check("規則 第12条第2項：被保険者でない外国人は翌月の末日まで", "被保険者でない外国人" in art("roshikis", "12", 2) and "翌月の末日までに" in art("roshikis", "12", 2))
check("規則 第1条の2：外交・公用の在留資格の人と特別永住者は除く", "外交又は公用の在留資格" in art("roshikis", "1_2", 1) and "特別永住者" in art("roshikis", "1_2", 1))
check("法 第7条：外国人の定義（厚生労働省令で定める者を除く。以下同じ）", "厚生労働省令で定める者を除く。以下同じ。" in art("roshi", "7"))

print("■ 民法")
check("第140条：期間の初日は算入しない", "期間の初日は、算入しない" in art("minpo", "140"))
check("第143条：月の期間は暦に従い、起算日に応当する日の前日に満了", "暦に従って計算する" in art("minpo", "143") and "起算日に応当する日の前日に満了する" in art("minpo", "143"))

print()
print(f"NG {len(bad)}/{n[0]}" if bad else f"すべて OK（{n[0]}件）")
sys.exit(1 if bad else 0)
