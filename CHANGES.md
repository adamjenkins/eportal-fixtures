# Changes

## 0.1.0 (unreleased, alpha)

- Source archives (`git archive`, GitHub downloads) now include `tests/` and `phpunit.xml.dist`.
- `spec/v6/README.md` cites the public V6 PDF (title, version, publisher, date, pages, URL)
  instead of links to files outside the repository.
- README rewritten for a public audience (English and Japanese); CONTRIBUTING.md and SECURITY.md
  added; code comments cite public sources only. New PHPUnit tests for the CLI option parser and
  for `StatementFactory::for_roster()`.
- First version: OneRoster 1.2 Japan Profile roster generator with eight variants, 年度更新
  (next-year) generator, MEXCBT-shaped xAPI statement generator, Deep Linking response
  payloads in both metadata encodings, 学校コード check-digit builder and validator,
  byte-identical copies of the Ver. 6.00 spec samples, prebuilt fixtures, PHPUnit tests and a
  dependency-free self-test.
