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

/**
 * Generate a fictional 校務支援システム OneRoster 1.2 Japan Profile ZIP.
 *
 * Usage:
 *   php bin/generate-roster.php --out=<dir>
 *       [--date=20260401] [--schools=1] [--prefecture=13] [--board-code=132123]
 *       [--grades=P1-P6] [--classes-per-grade=2] [--students-per-class=30] [--extra-teachers=3]
 *       [--seed=1] [--manifest-version=1.2_JP|1.2] [--with-userprofiles] [--with-demographics]
 *       [--variant=valid|kana-hiragana|kana-halfwidth|missing-uuid|bad-checkdigit|bool-uppercase|duplicate-uuid|delta-manifest]
 *
 * Prints the path of the written RO_<YYYYMMDD>_<code>.zip.
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

use EportalFixtures\Cli\Options;
use EportalFixtures\Roster\RosterBuilder;

require __DIR__ . '/../src/autoload.php';

exit(Options::run(function () use ($argv): int {
    $valued = ['out', 'date', 'schools', 'prefecture', 'board-code', 'grades', 'classes-per-grade',
        'students-per-class', 'extra-teachers', 'seed', 'manifest-version', 'variant'];
    $opts = Options::parse($argv, $valued, ['with-userprofiles', 'with-demographics']);
    if (!empty($opts['help']) || empty($opts['out'])) {
        $doc = file_get_contents(__FILE__);
        preg_match('/Usage:.*?\n \*\n/s', $doc, $m);
        fwrite(STDOUT, str_replace(' * ', '', $m[0] ?? "Usage: php bin/generate-roster.php --out=<dir>\n"));
        return empty($opts['help']) ? 2 : 0;
    }
    $out = $opts['out'];
    unset($opts['out'], $opts['help']);
    echo RosterBuilder::generate($opts, $out), PHP_EOL;
    return 0;
}));
