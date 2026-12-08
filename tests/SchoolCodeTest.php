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

namespace EportalFixtures\Tests;

use EportalFixtures\Codes\SchoolCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SchoolCode (学校コード check digit, 別添1 別紙).
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(SchoolCode::class)]
final class SchoolCodeTest extends TestCase {
    /**
     * Test: mext worked example.
     */
    public function test_mext_worked_example(): void {
        // 別添1 別紙: B1-48-2-1234567 → sum 56 → check digit 4 (48 is MEXT's example prefecture).
        $this->assertSame(4, SchoolCode::check_digit('B14821234567'));
        $this->assertSame(SchoolCode::VALID, SchoolCode::validate('B148212345674'));
        $this->assertSame(SchoolCode::BAD_CHECKDIGIT, SchoolCode::validate('B148212345675'));
    }

    /**
     * Spec samples (V6 資料5 and 資料9; the 資料5 code has a wrong check digit).
     *
     * @return array<string,array{0:string,1:string,2:int}>
     */
    public static function samples(): array {
        return [
            '資料9 metadata sample passes' => ['B148210000013', SchoolCode::VALID, 3],
            '資料5 deployment_id sample fails (expected 2, has 0)' => ['C113210000010', SchoolCode::BAD_CHECKDIGIT, 2],
        ];
    }

    /**
     * Test: spec samples.
     */
    #[DataProvider('samples')]
    public function test_spec_samples(string $code, string $expected, int $digit): void {
        $this->assertSame($expected, SchoolCode::validate($code));
        $this->assertSame($digit, SchoolCode::check_digit($code));
    }

    /**
     * Test: build round trip and corrupt.
     */
    public function test_build_round_trip_and_corrupt(): void {
        $code = SchoolCode::build('C1', 13, 2, 1000001);
        $this->assertSame(13, strlen($code));
        $this->assertSame(SchoolCode::VALID, SchoolCode::validate($code));
        $bad = SchoolCode::corrupt($code);
        $this->assertSame(substr($code, 0, 12), substr($bad, 0, 12));
        $this->assertSame(SchoolCode::BAD_CHECKDIGIT, SchoolCode::validate($bad));
    }

    /**
     * Test: twelve characters is valid without check digit.
     */
    public function test_twelve_characters_is_valid_without_check_digit(): void {
        $this->assertSame(SchoolCode::VALID_NO_CHECKDIGIT, SchoolCode::validate('B14821000001'));
    }

    /**
     * Test: malformed.
     */
    public function test_malformed(): void {
        foreach (['', 'B1482100000', 'Z148210000013', 'B148210000013X', 'B100210000013', 'B148410000013',
                'B148200000013', 'b148210000013'] as $code) {
            $this->assertSame(SchoolCode::MALFORMED, SchoolCode::validate($code), $code);
        }
    }

    /**
     * Test: remainder zero gives zero.
     */
    public function test_remainder_zero_gives_zero(): void {
        // Find a body whose sum is a multiple of 10 and check that its digit is 0, not 10.
        for ($n = 1000000; $n < 1000100; $n++) {
            $body = 'B1132' . $n;
            if (SchoolCode::check_digit($body) === 0) {
                $this->assertSame(SchoolCode::VALID, SchoolCode::validate($body . '0'));
                return;
            }
        }
        $this->fail('No body with check digit 0 in the searched range');
    }
}
