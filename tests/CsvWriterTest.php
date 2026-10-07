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

use EportalFixtures\Roster\Csv\Columns;
use EportalFixtures\Roster\Csv\CsvWriter;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CsvWriter.
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(CsvWriter::class)]
final class CsvWriterTest extends TestCase {
    /**
     * Test: every value is quoted and quotes doubled.
     */
    public function test_every_value_is_quoted_and_quotes_doubled(): void {
        $csv = CsvWriter::render(['a', 'b', 'c'], [['a' => 'x', 'b' => 'say "hi"', 'c' => '']]);
        $this->assertSame("\"a\",\"b\",\"c\"\r\n\"x\",\"say \"\"hi\"\"\",\"\"\r\n", $csv);
    }

    /**
     * Test: no bom and utf8 kept.
     */
    public function test_no_bom_and_utf8_kept(): void {
        $csv = CsvWriter::render(['name'], [['name' => '佐藤']]);
        $this->assertStringStartsNotWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('"佐藤"', $csv);
        $this->assertTrue(mb_check_encoding($csv, 'UTF-8'));
    }

    /**
     * Test: missing columns written empty and order follows columns.
     */
    public function test_missing_columns_written_empty_and_order_follows_columns(): void {
        $csv = CsvWriter::render(['b', 'a'], [['a' => '1']]);
        $this->assertSame("\"b\",\"a\"\r\n\"\",\"1\"\r\n", $csv);
    }

    /**
     * Test: unknown column rejected.
     */
    public function test_unknown_column_rejected(): void {
        $this->expectException(InvalidArgumentException::class);
        CsvWriter::render(['a'], [['z' => '1']]);
    }

    /**
     * Test: line break in field rejected.
     */
    public function test_line_break_in_field_rejected(): void {
        $this->expectException(InvalidArgumentException::class);
        CsvWriter::render(['a'], [['a' => "x\ny"]]);
    }

    /**
     * Test: parse round trip and bom tolerated.
     */
    public function test_parse_round_trip_and_bom_tolerated(): void {
        $rows = [['a' => 'x,y', 'b' => '"q"'], ['a' => '', 'b' => 'ア']];
        $csv = CsvWriter::render(['a', 'b'], $rows);
        $this->assertSame($rows, CsvWriter::parse($csv));
        $this->assertSame($rows, CsvWriter::parse("\xEF\xBB\xBF" . str_replace("\r\n", "\n", $csv)));
    }

    /**
     * Test: jp metadata columns are to the right.
     */
    public function test_jp_metadata_columns_are_to_the_right(): void {
        foreach (Columns::FILES as $file => $columns) {
            $seenjp = false;
            foreach ($columns as $column) {
                if (str_starts_with($column, 'metadata.')) {
                    $seenjp = true;
                } else {
                    $this->assertFalse($seenjp, "{$file}: base column {$column} after a metadata column");
                }
            }
        }
        $this->assertSame('sourcedId', Columns::FILES['users.csv'][0]);
        $this->assertSame('userMasterIdentifier', Columns::FILES['users.csv'][16]);
    }
}
