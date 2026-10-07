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
use EportalFixtures\Roster\Csv\Columns;
use EportalFixtures\Roster\RosterBuilder;
use EportalFixtures\Roster\RosterReader;
use EportalFixtures\Roster\Variants;
use EportalFixtures\Uuid\SeededUuid;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Tests for RosterBuilder and Variants.
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(RosterBuilder::class)]
#[CoversClass(Variants::class)]
final class RosterBuilderTest extends TestCase {
    /** @var string Temporary output directory. */
    private string $dir;

    /** @var array<string,mixed> Small roster options. */
    private const SMALL = [
        'schools' => 1, 'grades' => 'P5-P6', 'classes-per-grade' => 1, 'students-per-class' => 5,
        'extra-teachers' => 1, 'seed' => 1, 'date' => '20260401',
    ];

    /**
     * Set up a fresh temporary state.
     */
    protected function setUp(): void {
        $this->dir = sys_get_temp_dir() . '/eportal-fixtures-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    /**
     * Remove the temporary state.
     */
    protected function tearDown(): void {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    /**
     * Manifest as name => value.
     *
     * @param array<string,array<int,array<string,string>>> $files
     * @return array<string,string>
     */
    private static function manifest(array $files): array {
        return array_column($files['manifest.csv'], 'value', 'propertyName');
    }

    /**
     * Test: zip name root layout and raw bytes.
     */
    public function test_zip_name_root_layout_and_raw_bytes(): void {
        $path = RosterBuilder::generate(self::SMALL, $this->dir);
        $this->assertMatchesRegularExpression('/\/RO_20260401_B1132\d{7}\d\.zip$/', $path);
        $code = substr(basename($path, '.zip'), 12);
        $this->assertSame(SchoolCode::VALID, SchoolCode::validate($code));

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $this->assertSame(['manifest.csv', 'academicSessions.csv', 'orgs.csv', 'courses.csv', 'classes.csv',
            'users.csv', 'roles.csv', 'enrollments.csv'], $names, 'All CSVs at the ZIP root, no directory');
        foreach ($names as $name) {
            $body = $zip->getFromName($name);
            $this->assertStringStartsNotWith("\xEF\xBB\xBF", $body, "{$name} has a BOM");
            $lines = explode("\r\n", rtrim($body, "\r\n"));
            $header = '"' . implode('","', Columns::for_file($name)) . '"';
            $this->assertSame($header, $lines[0], "{$name} header/column order");
            foreach ($lines as $line) {
                $this->assertMatchesRegularExpression('/^"(?:[^"]|"")*"(?:,"(?:[^"]|"")*")*$/u', $line,
                    "{$name}: every value quoted");
            }
        }
        $zip->close();
    }

    /**
     * Test: manifest values.
     */
    public function test_manifest_values(): void {
        $path = RosterBuilder::generate(self::SMALL, $this->dir);
        $m = self::manifest(RosterReader::read_zip($path));
        $this->assertSame('1.0', $m['manifest.version']);
        $this->assertSame('1.2_JP', $m['oneroster.version']);
        foreach (Columns::REQUIRED_FILES as $file) {
            $this->assertSame('bulk', $m['file.' . $file], $file);
        }
        $this->assertSame('absent', $m['file.demographics']);
        $this->assertSame('absent', $m['file.userProfiles']);
        $this->assertSame('absent', $m['file.lineItems']);
        $this->assertCount(2 + count(Columns::MANIFEST_FILES) + 2, $m);
    }

    /**
     * Test: manifest version 12 and optional files.
     */
    public function test_manifest_version_12_and_optional_files(): void {
        $path = RosterBuilder::generate(self::SMALL + ['manifest-version' => '1.2', 'with-userprofiles' => true,
            'with-demographics' => true], $this->dir);
        $files = RosterReader::read_zip($path);
        $m = self::manifest($files);
        $this->assertSame('1.2', $m['oneroster.version']);
        $this->assertSame('bulk', $m['file.userProfiles']);
        $this->assertSame('bulk', $m['file.demographics']);
        $this->assertCount(count($files['users.csv']), $files['userProfiles.csv']);
        $this->assertCount(count($files['users.csv']), $files['demographics.csv']);
        foreach ($files['userProfiles.csv'] as $row) {
            $this->assertSame('', $row['password']);
        }
    }

    /**
     * Test: content rules.
     */
    public function test_content_rules(): void {
        $files = RosterReader::read_zip(RosterBuilder::generate(self::SMALL, $this->dir));
        // 10 students + 2 homeroom teachers + 1 principal.
        $this->assertCount(13, $files['users.csv']);
        $students = array_filter($files['users.csv'], fn($u) => $u['grades'] !== '');
        $this->assertCount(10, $students);
        $uuids = array_column($files['users.csv'], 'userMasterIdentifier');
        $this->assertSame($uuids, array_unique($uuids));
        foreach ($files['users.csv'] as $u) {
            $this->assertTrue(SeededUuid::is_v4($u['userMasterIdentifier']));
            $this->assertSame('true', $u['enabledUser']);
            $this->assertMatchesRegularExpression('/^[ァ-ヶー]+$/u', $u['metadata.jp.kanaFamilyName']);
            $this->assertMatchesRegularExpression('/^[ァ-ヶー]+$/u', $u['metadata.jp.kanaGivenName']);
            $this->assertNotSame('', $u['preferredGivenName']);
            $this->assertNotSame('', $u['preferredFamilyName']);
            if ($u['grades'] !== '') {
                $this->assertSame('', $u['email'], 'children carry no e-mail address');
            }
        }
        $this->assertSame('2026年度', $files['academicSessions.csv'][0]['title']);
        $this->assertSame('2026', $files['academicSessions.csv'][0]['schoolYear']);
        $this->assertSame('schoolYear', $files['academicSessions.csv'][0]['type']);

        // Every homeroom class has exactly one staff enrolment (V6 p.91).
        $homerooms = array_filter($files['classes.csv'], fn($c) => $c['classType'] === 'homeroom');
        $this->assertCount(2, $homerooms);
        foreach ($homerooms as $class) {
            $staff = array_filter($files['enrollments.csv'], fn($e) => $e['classSourcedId'] === $class['sourcedId']
                && $e['role'] === 'teacher');
            $this->assertCount(1, $staff, $class['title']);
            $this->assertSame('true', array_values($staff)[0]['primary']);
            $numbers = array_column(array_filter($files['enrollments.csv'], fn($e) =>
                $e['classSourcedId'] === $class['sourcedId'] && $e['role'] === 'student'), 'metadata.jp.ShussekiNo');
            sort($numbers);
            $this->assertSame(['1', '2', '3', '4', '5'], $numbers);
        }
        // One principal as a secondary role on a teacher (V6 p.90).
        $secondary = array_filter($files['roles.csv'], fn($r) => $r['roleType'] === 'secondary');
        $this->assertCount(1, $secondary);
        $this->assertSame('principal', array_values($secondary)[0]['role']);
        // Students never primary.
        foreach ($files['enrollments.csv'] as $e) {
            if ($e['role'] === 'student') {
                $this->assertSame('false', $e['primary']);
            }
        }
        // School org has the 13-char code and the district as parent.
        $orgs = RosterReader::index($files['orgs.csv'], 'type');
        $this->assertSame('132123', $orgs['district']['identifier']);
        $this->assertSame($orgs['district']['sourcedId'], $orgs['school']['parentSourcedId']);
    }

    /**
     * Test: deterministic.
     */
    public function test_deterministic(): void {
        $a = RosterBuilder::render(RosterBuilder::build_model(self::SMALL), 1);
        $b = RosterBuilder::render(RosterBuilder::build_model(self::SMALL), 1);
        $this->assertSame($a, $b);
        $c = RosterBuilder::render(RosterBuilder::build_model(['seed' => 2] + self::SMALL), 2);
        $this->assertNotSame($a['users.csv'][0]['userMasterIdentifier'], $c['users.csv'][0]['userMasterIdentifier']);
    }

    /**
     * Test: several schools use board code.
     */
    public function test_several_schools_use_board_code(): void {
        $path = RosterBuilder::generate(['schools' => 2] + self::SMALL, $this->dir);
        $this->assertSame('RO_20260401_132123.zip', basename($path));
        $files = RosterReader::read_zip($path);
        $schools = array_filter($files['orgs.csv'], fn($o) => $o['type'] === 'school');
        $this->assertCount(2, $schools);
    }

    /**
     * Test: grade parsing and school type.
     */
    public function test_grade_parsing_and_school_type(): void {
        $this->assertSame(['P1', 'P2', 'P3', 'P4', 'P5', 'P6'], RosterBuilder::parse_grades('P1-P6'));
        $this->assertSame(['J1', 'J3'], RosterBuilder::parse_grades('j3,J1'));
        $this->assertSame('C2', RosterBuilder::school_type(RosterBuilder::parse_grades('P1-J3')));
        $this->assertSame('D1', RosterBuilder::school_type(['H1']));
        $this->assertSame(7, RosterBuilder::grade_number('J1', 'C2'));
        $this->assertSame(2026, RosterBuilder::school_year('20270331'));
        $this->assertSame(2027, RosterBuilder::school_year('20270401'));
    }

    /**
     * Variant expectations.
     *
     * @return array<string,array{0:string}>
     */
    public static function variants(): array {
        return array_combine(Variants::ALL, array_map(fn($v) => [$v], Variants::ALL));
    }

    /**
     * Test: variant.
     */
    #[DataProvider('variants')]
    public function test_variant(string $variant): void {
        $path = RosterBuilder::generate(['variant' => $variant] + self::SMALL, $this->dir);
        $files = RosterReader::read_zip($path);
        $users = $files['users.csv'];
        $students = array_values(array_filter($users, fn($u) => $u['grades'] !== ''));
        $school = RosterReader::index($files['orgs.csv'], 'type')['school'];
        switch ($variant) {
            case 'valid':
                $this->assertSame(SchoolCode::VALID, SchoolCode::validate($school['identifier']));
                break;
            case 'kana-hiragana':
                $this->assertMatchesRegularExpression('/^[ぁ-ゖー]+$/u', $users[0]['metadata.jp.kanaFamilyName']);
                break;
            case 'kana-halfwidth':
                $this->assertMatchesRegularExpression('/^[ｦ-ﾟ]+$/u', $users[0]['metadata.jp.kanaFamilyName']);
                break;
            case 'missing-uuid':
                $this->assertSame('', $students[0]['userMasterIdentifier']);
                break;
            case 'bad-checkdigit':
                $this->assertSame(SchoolCode::BAD_CHECKDIGIT, SchoolCode::validate($school['identifier']));
                $this->assertStringContainsString($school['identifier'], basename($path));
                break;
            case 'bool-uppercase':
                $this->assertSame('True', $users[0]['enabledUser']);
                $this->assertContains('False', array_column($files['enrollments.csv'], 'primary'));
                break;
            case 'duplicate-uuid':
                $this->assertSame($students[0]['userMasterIdentifier'], $students[1]['userMasterIdentifier']);
                break;
            case 'delta-manifest':
                $this->assertSame('delta', self::manifest($files)['file.users']);
                $this->assertSame('active', $users[0]['status']);
                $this->assertSame('2026-04-01T00:00:00.000Z', $users[0]['dateLastModified']);
                break;
        }
        if ($variant !== 'delta-manifest') {
            $this->assertSame('', $users[0]['status'], 'bulk rows leave status empty');
        }
    }
}
