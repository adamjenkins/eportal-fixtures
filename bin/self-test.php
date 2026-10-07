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
 * Dependency-free self-test (no PHPUnit needed): a quick smoke check of the generators.
 *
 * Usage: php bin/self-test.php      (exit status 0 = all checks passed)
 *
 * Writes only into a fresh directory under the system temp dir and removes it afterwards.
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

use EportalFixtures\Codes\SchoolCode;
use EportalFixtures\Lti\DeepLinkItemFactory;
use EportalFixtures\Roster\Rollover;
use EportalFixtures\Roster\RosterBuilder;
use EportalFixtures\Roster\RosterReader;
use EportalFixtures\Roster\Variants;
use EportalFixtures\Uuid\SeededUuid;
use EportalFixtures\Xapi\StatementFactory;

require __DIR__ . '/../src/autoload.php';

$failures = 0;
$check = function (string $label, bool $ok) use (&$failures): void {
    echo ($ok ? 'ok   ' : 'FAIL '), $label, PHP_EOL;
    $failures += $ok ? 0 : 1;
};

$tmp = sys_get_temp_dir() . '/eportal-fixtures-selftest-' . bin2hex(random_bytes(4));
mkdir($tmp);
try {
    $check('check digit B148210000013 (資料9) is valid', SchoolCode::validate('B148210000013') === SchoolCode::VALID);
    $check('check digit C113210000010 (資料5) is wrong, expected 2',
        SchoolCode::validate('C113210000010') === SchoolCode::BAD_CHECKDIGIT && SchoolCode::check_digit('C11321000001') === 2);
    $check('MEXT worked example digit is 4', SchoolCode::check_digit('B14821234567') === 4);

    $small = ['grades' => 'P5-P6', 'classes-per-grade' => 1, 'students-per-class' => 5, 'extra-teachers' => 1];
    foreach (Variants::ALL as $variant) {
        $dir = $tmp . '/' . $variant;
        $zip = RosterBuilder::generate($small + ['variant' => $variant], $dir);
        $files = RosterReader::read_zip($zip);
        $check("variant {$variant}: 13 users, manifest at root", count($files['users.csv']) === 13);
    }
    $valid = glob($tmp . '/valid/RO_*.zip')[0];
    $raw = (new ZipArchive());
    $raw->open($valid);
    $users = $raw->getFromName('users.csv');
    $raw->close();
    $check('users.csv has no BOM', !str_starts_with($users, "\xEF\xBB\xBF"));
    $check('users.csv header quoted', str_starts_with($users, '"sourcedId","status","dateLastModified"'));

    $next = Rollover::generate($valid, $tmp . '/next', null, 1);
    $old = RosterReader::index(RosterReader::read_zip($valid)['users.csv'], 'userMasterIdentifier');
    $new = RosterReader::index(RosterReader::read_zip($next)['users.csv'], 'userMasterIdentifier');
    $kept = array_intersect_key($old, $new);
    $check('rollover keeps 5 promoted students + 3 staff', count($kept) === 8);
    $check('rollover admits 5 new students', count($new) - count($kept) === 5);

    $statements = (new StatementFactory(1))->for_roster($valid, 'http://cbt.mock.local/tao.rdf#i0001',
        'https://example.platform.jp');
    $check('statements: 10 students × 10 statements', count($statements) === 100);
    $check('statement ids are UUID v4', SeededUuid::is_v4($statements[0]['id']));

    $item = DeepLinkItemFactory::item([], 'http://127.0.0.1:8301', 'json-string');
    $check('DL json-string metadata decodes',
        is_array(json_decode($item['custom'][DeepLinkItemFactory::METADATA_KEY], true)));
} catch (Throwable $e) {
    $check('no exception: ' . $e->getMessage(), false);
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($tmp);
}
echo $failures === 0 ? 'All checks passed.' : "{$failures} check(s) failed.", PHP_EOL;
exit($failures === 0 ? 0 : 1);
