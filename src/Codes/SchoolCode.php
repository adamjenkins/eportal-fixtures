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

namespace EportalFixtures\Codes;

use InvalidArgumentException;

/**
 * 文科省学校コード (MEXT school code): build, check digit, validate.
 *
 * Layout (13 characters): 学校種 (2, letter A-H + digit) + 都道府県番号 (2, 01-47) +
 * 設置区分 (1: 1 国立, 2 公立, 3 私立) + 学校番号 (7, first digit never 0) + 検査数字 (1).
 *
 * Check digit (学校コードの取り扱いについて, 別添1 別紙): replace the leading letter with two
 * digits (A=01 … H=08), multiply the 13 digits alternately by 1 and 2 from the left, replace
 * any product of 10 or more by the sum of its two digits, sum, take the remainder mod 10;
 * the check digit is 10 minus the remainder, or 0 when the remainder is 0.
 * Worked example from the source: B1-48-2-1234567 → sum 56 → check digit 4.
 *
 * validate() also accepts 都道府県番号 48: it is not a prefecture, but MEXT's own examples
 * (別添1 別紙 `B1-48-2-1234567`, the 学校コード table `B1-48-2-1000001-3`) and the V6 資料9
 * sample `B148210000013` use it as an example value. build() only makes 01-47.
 *
 * The check digit may be omitted where systems prevent typing errors, so a 12-character
 * code is "valid without check digit" (文部科学省「学校コードの取り扱いについて」別添1). The V6 sample
 * deployment id `S_C113210000010` (資料5, V6 p.143) itself has a wrong check digit (2 expected).
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class SchoolCode {
    /** Validation result: 13 characters, correct check digit. */
    public const VALID = 'valid';
    /** Validation result: 12 characters, well-formed, check digit omitted. */
    public const VALID_NO_CHECKDIGIT = 'valid_no_checkdigit';
    /** Validation result: well-formed but the check digit is wrong. */
    public const BAD_CHECKDIGIT = 'bad_checkdigit';
    /** Validation result: not a school code at all. */
    public const MALFORMED = 'malformed';

    /** @var array<string,string> 学校種 codes and their Japanese names. */
    public const SCHOOL_TYPES = [
        'A1' => '幼稚園',
        'A2' => '幼保連携型認定こども園',
        'B1' => '小学校',
        'C1' => '中学校',
        'C2' => '義務教育学校',
        'D1' => '高等学校',
        'D2' => '中等教育学校',
        'E1' => '特別支援学校',
        'F1' => '大学',
        'F2' => '短期大学',
        'G1' => '高等専門学校',
        'H1' => '専修学校',
        'H2' => '各種学校',
    ];

    /**
     * Compute the check digit of the first 12 characters of a school code.
     *
     * @param string $code12 The 12-character code without check digit (a longer string is truncated).
     * @return int 0-9
     */
    public static function check_digit(string $code12): int {
        $code12 = strtoupper(substr($code12, 0, 12));
        if (!preg_match('/^[A-H][0-9]{11}$/', $code12)) {
            throw new InvalidArgumentException('Not a school code body: ' . $code12);
        }
        $digits = sprintf('%02d', ord($code12[0]) - ord('A') + 1) . substr($code12, 1);
        $sum = 0;
        for ($i = 0; $i < strlen($digits); $i++) {
            $product = (int) $digits[$i] * (($i % 2 === 0) ? 1 : 2);
            if ($product >= 10) {
                $product = intdiv($product, 10) + ($product % 10);
            }
            $sum += $product;
        }
        $remainder = $sum % 10;
        return $remainder === 0 ? 0 : 10 - $remainder;
    }

    /**
     * Build a 13-character school code.
     *
     * @param string $type 学校種, e.g. B1.
     * @param int $prefecture 都道府県番号 1-47.
     * @param int $setup 設置区分 1 国立, 2 公立, 3 私立.
     * @param int $number 学校番号, 1000000-9999999.
     * @return string
     */
    public static function build(string $type, int $prefecture, int $setup, int $number): string {
        if (!isset(self::SCHOOL_TYPES[$type])) {
            throw new InvalidArgumentException('Unknown school type: ' . $type);
        }
        if ($prefecture < 1 || $prefecture > 47) {
            throw new InvalidArgumentException('Prefecture number must be 01-47');
        }
        if ($setup < 1 || $setup > 3) {
            throw new InvalidArgumentException('Setup class must be 1, 2 or 3');
        }
        if ($number < 1000000 || $number > 9999999) {
            throw new InvalidArgumentException('School number must be 7 digits, first digit not 0');
        }
        $body = $type . sprintf('%02d', $prefecture) . $setup . $number;
        return $body . self::check_digit($body);
    }

    /**
     * Validate a school code.
     *
     * @param string $code
     * @return string One of the class constants.
     */
    public static function validate(string $code): string {
        if (!preg_match('/^([A-H][0-9])(0[1-9]|[1-3][0-9]|4[0-8])([1-3])([1-9][0-9]{6})([0-9]?)$/', $code, $m)) {
            return self::MALFORMED;
        }
        if (!isset(self::SCHOOL_TYPES[$m[1]])) {
            return self::MALFORMED;
        }
        if ($m[5] === '') {
            return self::VALID_NO_CHECKDIGIT;
        }
        return ((int) $m[5] === self::check_digit($code)) ? self::VALID : self::BAD_CHECKDIGIT;
    }

    /**
     * Return the code with a deliberately wrong check digit (for negative fixtures).
     *
     * @param string $code A 13-character code.
     * @return string
     */
    public static function corrupt(string $code): string {
        $good = self::check_digit($code);
        return substr($code, 0, 12) . (($good + 5) % 10);
    }
}
