#!/usr/bin/env python3
"""e-Gov 法令API v2 から法令の全文（XML 入りの JSON）を取って outputs/egov/<法令ID>.json に置く。
  /usr/bin/python3 scripts/egov_fetch.py [法令ID ...]   （省くと kzairyu が使う法令を全部）"""
import pathlib
import sys
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parent.parent
OUT = ROOT / "outputs" / "egov"
LAWS = {
    "326CO0000000319": "出入国管理及び難民認定法",
    "356M50000010054": "出入国管理及び難民認定法施行規則",
    "431M60000010005": "特定技能雇用契約及び一号特定技能外国人支援計画の基準等を定める省令",
    "341AC0000000132": "労働施策の総合的な推進並びに労働者の雇用の安定及び職業生活の充実等に関する法律",
    "341M50002000023": "労働施策の総合的な推進並びに労働者の雇用の安定及び職業生活の充実等に関する法律施行規則",
    "129AC0000000089": "民法",
}
UA = {"User-Agent": "kzairyu-verify/0.1"}


def fetch(law_id):
    OUT.mkdir(parents=True, exist_ok=True)
    req = urllib.request.Request(f"https://laws.e-gov.go.jp/api/2/law_data/{law_id}?law_full_text_format=xml&response_format=json", headers=UA)
    (OUT / f"{law_id}.json").write_bytes(urllib.request.urlopen(req, timeout=90).read())


if __name__ == "__main__":
    for i in sys.argv[1:] or LAWS:
        fetch(i)
        print(i, LAWS.get(i, ""))
