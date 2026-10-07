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

namespace EportalFixtures\Roster\Csv;

use InvalidArgumentException;

/**
 * Writes and reads OneRoster CSV in the 相互運用標準モデル format.
 *
 * Output rules (V6 p.46, p.88; OneRoster CSV binding §3): UTF-8 **without** BOM, a header
 * row, **every** value in double quotes, `"` escaped as `""`, CRLF record separator
 * (RFC 4180), no line breaks inside a field.
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class CsvWriter {
    /** Record separator. */
    public const EOL = "\r\n";

    /**
     * Quote one value.
     *
     * @param string $value
     * @return string
     */
    public static function quote(string $value): string {
        if (preg_match('/[\r\n]/', $value)) {
            throw new InvalidArgumentException('OneRoster CSV fields must not contain line breaks');
        }
        return '"' . str_replace('"', '""', $value) . '"';
    }

    /**
     * Render a CSV file body.
     *
     * Rows are associative arrays keyed by column name; missing keys are written as "".
     *
     * @param array<int,string> $columns Column names in order.
     * @param array<int,array<string,string|int|null>> $rows
     * @return string
     */
    public static function render(array $columns, array $rows): string {
        $lines = [implode(',', array_map([self::class, 'quote'], $columns))];
        foreach ($rows as $row) {
            $unknown = array_diff(array_keys($row), $columns);
            if ($unknown) {
                throw new InvalidArgumentException('Unknown column(s): ' . implode(', ', $unknown));
            }
            $cells = [];
            foreach ($columns as $column) {
                $cells[] = self::quote((string) ($row[$column] ?? ''));
            }
            $lines[] = implode(',', $cells);
        }
        return implode(self::EOL, $lines) . self::EOL;
    }

    /**
     * Parse a CSV body into associative rows (tolerates a BOM and LF-only line ends).
     *
     * @param string $body
     * @return array<int,array<string,string>>
     */
    public static function parse(string $body): array {
        if (str_starts_with($body, "\xEF\xBB\xBF")) {
            $body = substr($body, 3);
        }
        $lines = preg_split('/\r\n|\n|\r/', $body);
        $header = null;
        $rows = [];
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $cells = str_getcsv($line, ',', '"', '');
            if ($header === null) {
                $header = $cells;
                continue;
            }
            $cells = array_pad($cells, count($header), '');
            $rows[] = array_combine($header, array_slice($cells, 0, count($header)));
        }
        return $rows;
    }
}
