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

use EportalFixtures\Roster\Rollover;
use EportalFixtures\Roster\RosterBuilder;
use EportalFixtures\Roster\RosterReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Rollover (年度更新).
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(Rollover::class)]
final class RolloverTest extends TestCase {
    /** @var string Temporary output directory. */
    private string $dir;

    /**
     * Set up a fresh temporary state.
     */
    protected function setUp(): void {
        $this->dir = sys_get_temp_dir() . '/eportal-rollover-test-' . bin2hex(random_bytes(4));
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
     * Test: uuids kept graduates leave intake arrives.
     */
    public function test_uuids_kept_graduates_leave_intake_arrives(): void {
        $from = RosterBuilder::generate(['schools' => 1, 'grades' => 'P5-P6', 'classes-per-grade' => 1,
            'students-per-class' => 5, 'extra-teachers' => 1, 'seed' => 1, 'date' => '20260401'], $this->dir);
        $to = Rollover::generate($from, $this->dir, null, 1);
        $this->assertStringContainsString('/RO_20270401_', $to);
        $old = RosterReader::read_zip($from);
        $new = RosterReader::read_zip($to);

        $oldbyuuid = RosterReader::index($old['users.csv'], 'userMasterIdentifier');
        $newbyuuid = RosterReader::index($new['users.csv'], 'userMasterIdentifier');

        // P5 → P6 with the same UUID, name and username.
        $p5 = array_filter($old['users.csv'], fn($u) => $u['grades'] === 'P5');
        $this->assertCount(5, $p5);
        foreach ($p5 as $u) {
            $this->assertArrayHasKey($u['userMasterIdentifier'], $newbyuuid);
            $n = $newbyuuid[$u['userMasterIdentifier']];
            $this->assertSame('P6', $n['grades']);
            $this->assertSame($u['username'], $n['username']);
            $this->assertSame($u['familyName'], $n['familyName']);
        }
        // P6 graduated.
        foreach (array_filter($old['users.csv'], fn($u) => $u['grades'] === 'P6') as $u) {
            $this->assertArrayNotHasKey($u['userMasterIdentifier'], $newbyuuid);
        }
        // New P5 intake with new UUIDs and new usernames.
        $intake = array_filter($new['users.csv'], fn($u) => $u['grades'] === 'P5');
        $this->assertCount(5, $intake);
        foreach ($intake as $u) {
            $this->assertArrayNotHasKey($u['userMasterIdentifier'], $oldbyuuid);
            $this->assertNotContains($u['username'], array_column($old['users.csv'], 'username'));
        }
        // Staff kept.
        foreach (array_filter($old['users.csv'], fn($u) => $u['grades'] === '') as $u) {
            $this->assertArrayHasKey($u['userMasterIdentifier'], $newbyuuid);
        }
        // All sourcedIds are new (sourcedId persistence is optional: importers must key on the UUID).
        $this->assertSame([], array_intersect(array_column($old['users.csv'], 'sourcedId'),
            array_column($new['users.csv'], 'sourcedId')));
        $this->assertSame('2027年度', $new['academicSessions.csv'][0]['title']);
        // The school keeps its code, so the file name keeps it too.
        $this->assertSame(substr(basename($from), 12), substr(basename($to), 12));
    }

    /**
     * Test: date must be later.
     */
    public function test_date_must_be_later(): void {
        $from = RosterBuilder::generate(['grades' => 'P6', 'classes-per-grade' => 1, 'students-per-class' => 2,
            'extra-teachers' => 1], $this->dir);
        $this->expectException(\RuntimeException::class);
        Rollover::generate($from, $this->dir, '20260501', 1);
    }
}
