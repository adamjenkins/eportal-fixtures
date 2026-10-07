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

use EportalFixtures\Roster\Csv\Columns;
use EportalFixtures\Roster\Csv\CsvWriter;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

/**
 * Reads a OneRoster ZIP produced by this generator (or any root-level OneRoster CSV ZIP).
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class RosterReader {
    /**
     * Read every known CSV at the ZIP root.
     *
     * @param string $path
     * @return array<string,array<int,array<string,string>>> File name => rows.
     */
    public static function read_zip(string $path): array {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Cannot open ' . $path);
        }
        $files = [];
        foreach (array_keys(Columns::FILES) as $name) {
            $body = $zip->getFromName($name);
            if ($body !== false) {
                $files[$name] = CsvWriter::parse($body);
            }
        }
        $zip->close();
        if (!isset($files['manifest.csv'], $files['users.csv'])) {
            throw new RuntimeException('Not a OneRoster ZIP (manifest.csv and users.csv must be at the root): ' . $path);
        }
        return $files;
    }

    /**
     * Date part of an `RO_YYYYMMDD_<code>.zip` name.
     *
     * @param string $path
     * @return string YYYYMMDD
     */
    public static function date_from_name(string $path): string {
        if (!preg_match('/^RO_(\d{8})_[0-9A-Za-z]+\.zip$/', basename($path), $m)) {
            throw new InvalidArgumentException('Not an RO_YYYYMMDD_<code>.zip name: ' . basename($path));
        }
        return $m[1];
    }

    /**
     * Index rows by a column.
     *
     * @param array<int,array<string,string>> $rows
     * @param string $column
     * @return array<string,array<string,string>>
     */
    public static function index(array $rows, string $column = 'sourcedId'): array {
        $out = [];
        foreach ($rows as $row) {
            $out[$row[$column] ?? ''] = $row;
        }
        return $out;
    }
}
