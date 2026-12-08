# spec/v6 — samples copied from the published standard

Every file here is copied from a public primary source; nothing is invented. Source of all
files:

> ICT CONNECT 21, 「初等中等教育におけるシステム間連携のための相互運用標準モデル」 **Ver. 6.00**
> (2026-03-27), 165 pages, PDF:
> <https://ictconnect21.jp/ict/wp-content/uploads/2026/03/PSE_interoperability_standard_V6p00.pdf>
> (© ICT CONNECT 21).

File names carry the section (`appxN` = 付録 資料 N, `s…` = section number) and the PDF
page(s). The standard was prepared under contract to 文部科学省 and is published on its 教育データ標準
page, <https://www.mext.go.jp/a_menu/other/data_00001.htm>. These files are not covered by this
repository's GPL licence.

| File | Source |
|---|---|
| `v6-appx5_p143_mexcbt-launch_id-token-payload.json` | 資料 5 MEXCBT テスト受検 LTI Resource Link Request サンプル (payload only), pp.143–144 |
| `v6-appx6_p144-145_mexcbt-review_id-token-payload.json` | 資料 6 MEXCBT テスト結果レビュー LTI Resource Link Request サンプル, pp.144–145 |
| `v6-appx7_p146_mexcbt-deeplinking-request_id-token-payload.json` | 資料 7 MEXCBT 内のテスト検索を開始 Deep Linking Request サンプル, p.146 |
| `v6-appx8_p147-148_xapi_attempted.json` … `v6-appx8_p154-155_xapi_viewed.json` | 資料 8 MEXCBT が提供する xAPI ステートメントのサンプル (6 statements), pp.147–155 |
| `v6-appx9_p156-160_mexcbt-metainfo-api-response.json` | 資料 9 MEXCBT 問題メタ情報 API データサンプル, pp.156–160 |
| `v6-s1.3.2.2_p63_mexcbt-token-error-example.txt` | Ⅱ-1.3.2.2 ⅰ) token-endpoint error example, p.63 (verbatim text) |
| `v6-s1.3.2.2_p66_mexcbt-studylog-get-response-example.txt` | Ⅱ-1.3.2.2 ⅱ) study-log API GET body example, p.66 (verbatim, contains `（省略）` placeholders, not valid JSON) |
| `v6-s2.3.1.3_p85-86_xapi-context-category-example.txt` | Ⅱ-2.3.1.3 context `category` 記述例, pp.85–86 (verbatim fragment with placeholders) |
| `v6-s4.1.1_p100_lrs-agent-filter-example.txt` | Ⅱ-4.1.1 GET Statements `agent` 指定例, p.100 (verbatim, typographic quotes as in the PDF) |

## How the JSON files were produced (and what that changes)

Extracted from the PDF above with `pdftotext -raw -f 143 -l 160`, page-number lines removed, lines that ended inside an open string joined with **no** separator
(PDF line wraps inside URLs and one Japanese title), parsed with Python `json.loads` and
re-serialised with `indent=2, ensure_ascii=False`. So: key order and every value are as in
the PDF; whitespace/indentation is not.

## Quirks kept on purpose (they are in the source; do not "fix" them in fixtures)

- 資料 6 uses the claim key `https://purl.imsglobal.org/spec/lti/claim/resource link` (space,
  not underscore) — almost certainly an underscore lost to PDF rendering (資料 5 has
  `resource_link`). A conforming platform sends `resource_link`.
- 資料 5 has `"https://purl.imsglobal.org/spec/lti/claim/custom": []` (empty JSON array, not an object).
- 資料 8 `completed`: `actor.account.homePage` is `"https://example.platform.jp "` (trailing
  space); the other statements have no trailing space.
- 資料 8 statements use `"version": "1.0.0"` although the study-log API speaks
  `X-Experience-API-Version: 1.0.3` (p.65).
- 資料 9 `school_list[0].school_id` is `" B148210000013"` (leading space).
- pdftotext may insert a space between half-width digits and Japanese characters
  (`"6 年 1 組 MEXCBT 練習用"`, `"大問 2"` vs `"大問１"`); the original PDF glyph spacing cannot be
  confirmed from text extraction — do not string-compare those titles in tests.
- The deployment_id `S_C113210000010` has an **invalid** MEXT check digit (computed 2, sample
  has 0; algorithm from 文部科学省「学校コードの取り扱いについて」 (2021-01 revision) 別添1 別紙,
  published at <https://www.mext.go.jp/b_menu/toukei/mext_01087.html>, which reproduces MEXT's
  own worked examples). Validators must not hard-reject on the check digit.

## Not available in public sources

- **No OneRoster CSV sample** exists in Ver. 6.00 or in the public Japan Profile v1.2.1
  (PDF/XLSX) — only column tables. OneRoster fixtures must be generated from the tables
  (this repository's `src/Roster/Csv/Columns.php` and `bin/generate-roster.php`) and labelled as
  derived. The Japan Profile v1.2.1 is published by 日本1EdTech協会 at
  <https://www.1edtechjapan.org/orjpp>.
- **No Deep Linking Response (content_items) JSON sample** — only the table on p.53.
