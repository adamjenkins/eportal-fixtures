<?php
// This file is part of eportal-fixtures.
//
// eportal-fixtures is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// eportal-fixtures is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with eportal-fixtures.  If not, see <http://www.gnu.org/licenses/>.

namespace EportalFixtures\Roster;

use EportalFixtures\Codes\SchoolCode;
use InvalidArgumentException;

/**
 * Deliberate deviations from a valid roster, for importer tests.
 *
 * | Variant          | What changes                                                              | Importer should |
 * |------------------|---------------------------------------------------------------------------|-----------------|
 * | valid            | nothing                                                                   | accept          |
 * | kana-hiragana    | every kana column in hiragana (Japan Profile allows it, V6 p.97 does not) | normalise + warn |
 * | kana-halfwidth   | every kana column in half-width katakana                                  | normalise + warn |
 * | missing-uuid     | the first student's userMasterIdentifier is empty                         | row error (V6 REQUIRED) |
 * | bad-checkdigit   | every school's 学校コード has a wrong check digit (also in the ZIP name)    | warn, not reject (1) |
 * | bool-uppercase   | `True`/`False` in enabledUser, primary, PublicFlg, specialNeeds (V6 print) | accept both cases (2) |
 * | duplicate-uuid   | the second student gets the first student's userMasterIdentifier          | row error |
 * | delta-manifest   | manifest says `delta` and rows carry status/dateLastModified              | reject (V6 mandates bulk) |
 *
 * (1) The V6 sample school code `C113210000010` (資料5) fails the check digit itself.
 * (2) V6 prints `True`/`False`; the Japan Profile uses lower-case `true`/`false`.
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class Variants {
    /** @var array<int,string> All variant names (see README.md, Variants). */
    public const ALL = [
        'valid', 'kana-hiragana', 'kana-halfwidth', 'missing-uuid', 'bad-checkdigit', 'bool-uppercase',
        'duplicate-uuid', 'delta-manifest',
    ];

    /** @var array<int,string> users.csv kana columns. */
    public const KANA_COLUMNS = [
        'metadata.jp.kanaGivenName', 'metadata.jp.kanaFamilyName', 'metadata.jp.kanaMiddleName',
        'metadata.jp.kanaPreferredFamilyName', 'metadata.jp.kanaPreferredGivenName',
        'metadata.jp.kanaPreferredMiddleName',
    ];

    /**
     * Apply the model-level part of a variant (codes that also appear in the ZIP name).
     *
     * @param array<string,mixed> $model
     * @param string $variant
     * @return array<string,mixed>
     */
    public static function apply_to_model(array $model, string $variant): array {
        self::check($variant);
        if ($variant === 'bad-checkdigit') {
            foreach ($model['schools'] as $i => $school) {
                $model['schools'][$i]['code'] = SchoolCode::corrupt($school['code']);
            }
        }
        return $model;
    }

    /**
     * Apply the row-level part of a variant.
     *
     * @param array<string,array<int,array<string,string>>> $files
     * @param string $variant
     * @param array<string,mixed> $model
     * @return array<string,array<int,array<string,string>>>
     */
    public static function apply_to_files(array $files, string $variant, array $model): array {
        self::check($variant);
        switch ($variant) {
            case 'kana-hiragana':
            case 'kana-halfwidth':
                // Mode c: full-width katakana → hiragana; mode k: full-width katakana → half-width.
                $mode = $variant === 'kana-hiragana' ? 'c' : 'k';
                foreach ($files['users.csv'] as $i => $row) {
                    foreach (self::KANA_COLUMNS as $column) {
                        if (($row[$column] ?? '') !== '') {
                            $files['users.csv'][$i][$column] = mb_convert_kana($row[$column], $mode, 'UTF-8');
                        }
                    }
                }
                break;
            case 'missing-uuid':
            case 'duplicate-uuid':
                $students = array_keys(array_filter($files['users.csv'], fn($r) => ($r['grades'] ?? '') !== ''));
                if (count($students) < 2) {
                    throw new InvalidArgumentException($variant . ' needs at least two students');
                }
                if ($variant === 'missing-uuid') {
                    $files['users.csv'][$students[0]]['userMasterIdentifier'] = '';
                } else {
                    $files['users.csv'][$students[1]]['userMasterIdentifier'] =
                        $files['users.csv'][$students[0]]['userMasterIdentifier'];
                }
                break;
            case 'bool-uppercase':
                $boolcols = ['enabledUser', 'primary', 'metadata.jp.PublicFlg', 'metadata.jp.specialNeeds'];
                foreach ($files as $name => $rows) {
                    foreach ($rows as $i => $row) {
                        foreach ($boolcols as $column) {
                            if (isset($row[$column]) && in_array($row[$column], ['true', 'false'], true)) {
                                $files[$name][$i][$column] = ucfirst($row[$column]);
                            }
                        }
                    }
                }
                break;
            case 'delta-manifest':
                $stamp = substr($model['date'], 0, 4) . '-' . substr($model['date'], 4, 2) . '-'
                    . substr($model['date'], 6, 2) . 'T00:00:00.000Z';
                foreach ($files as $name => $rows) {
                    if ($name === 'manifest.csv') {
                        foreach ($rows as $i => $row) {
                            if ($row['value'] === 'bulk') {
                                $files[$name][$i]['value'] = 'delta';
                            }
                        }
                        continue;
                    }
                    foreach ($rows as $i => $row) {
                        $files[$name][$i]['status'] = 'active';
                        $files[$name][$i]['dateLastModified'] = $stamp;
                    }
                }
                break;
        }
        return $files;
    }

    /**
     * Throw on an unknown variant.
     *
     * @param string $variant
     */
    private static function check(string $variant): void {
        if (!in_array($variant, self::ALL, true)) {
            throw new InvalidArgumentException('Unknown variant: ' . $variant);
        }
    }
}
