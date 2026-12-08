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

use DateTimeImmutable;
use EportalFixtures\Lti\DeepLinkItemFactory;
use EportalFixtures\Xapi\StatementFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for StatementFactory and DeepLinkItemFactory.
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(StatementFactory::class)]
#[CoversClass(DeepLinkItemFactory::class)]
final class FactoriesTest extends TestCase {
    /**
     * Test: statements have spec shape and no personal data.
     */
    public function test_statements_have_spec_shape_and_no_personal_data(): void {
        $f = new StatementFactory(1);
        $uuid = '1fcdd088-66fc-41ec-b362-ebfd340b9cee';
        $s = $f->for_learner($uuid, 'https://example.platform.jp', 'http://cbt.mock.local/tao.rdf#i0001',
            'http://cbt.mock.local/tao.rdf#t0001', 'テスト', 3, new DateTimeImmutable('2026-06-01T01:00:00Z'));
        // attempted + 3 × (answered + viewed) + completed.
        $this->assertCount(8, $s);
        $this->assertSame('http://adlnet.gov/expapi/verbs/attempted', $s[0]['verb']['id']);
        $this->assertSame('http://adlnet.gov/expapi/verbs/completed', $s[7]['verb']['id']);
        foreach ($s as $statement) {
            $this->assertSame(['objectType' => 'Agent', 'account' => ['homePage' => 'https://example.platform.jp',
                'name' => $uuid]], $statement['actor']);
            $this->assertSame('http://cbt.mock.local/tao.rdf#i0001',
                $statement['context']['extensions'][StatementFactory::EXT_DELIVERY]);
            $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}\+00:00$/', $statement['timestamp']);
        }
        $this->assertSame(3, $s[7]['result']['score']['max']);
    }

    /**
     * Test: dl item both encodings.
     */
    public function test_dl_item_both_encodings(): void {
        $object = DeepLinkItemFactory::item([], 'http://127.0.0.1:8301/', 'object');
        $string = DeepLinkItemFactory::item([], 'http://127.0.0.1:8301', 'json-string');
        $meta = $object['custom'][DeepLinkItemFactory::METADATA_KEY];
        $this->assertSame(['Submitted', 'Completed'], $meta['testReview']['reviewableStatus']);
        $this->assertSame(['custom_show_score' => true, 'custom_show_correct' => true], $meta['testReview']['custom']);
        $this->assertStringStartsWith('http://127.0.0.1:8301/ltiTestReview/ReviewTool/launch1p3?delivery=',
            $meta['testReview']['url']);
        $this->assertSame($meta, json_decode($string['custom'][DeepLinkItemFactory::METADATA_KEY], true));
        $this->assertSame('ltiResourceLink', $object['type']);
        $this->assertSame(20, $object['lineItem']['scoreMaximum']);
        $none = DeepLinkItemFactory::item(['reviewable' => false], 'http://x', 'object');
        $this->assertArrayHasKey('testReview', $none['custom'][DeepLinkItemFactory::METADATA_KEY]);
        $this->assertNull($none['custom'][DeepLinkItemFactory::METADATA_KEY]['testReview']);
    }

    /**
     * Test: for_roster gives 10 statements per student of the prebuilt valid roster (10 students).
     */
    public function test_for_roster_covers_every_student(): void {
        $zip = glob(dirname(__DIR__) . '/oneroster/valid/RO_*.zip')[0];
        $s = (new StatementFactory(1))->for_roster($zip, 'http://cbt.mock.local/tao.rdf#i0001',
            'https://example.platform.jp');
        // 10 students × (attempted + 4 × (answered + viewed) + completed); staff get none.
        $this->assertCount(100, $s);
        $names = array_unique(array_map(fn(array $st): string => $st['actor']['account']['name'], $s));
        $this->assertCount(10, $names);
        $this->assertCount(100, array_unique(array_column($s, 'id')));
        foreach ($s as $statement) {
            // The test IRI is derived from the delivery id (#i… → #t…).
            $this->assertSame('http://cbt.mock.local/tao.rdf#t0001',
                $statement['context']['contextActivities']['grouping'][0]['id']);
            $this->assertSame('https://example.platform.jp', $statement['actor']['account']['homePage']);
        }
        // Deterministic for a given seed.
        $again = (new StatementFactory(1))->for_roster($zip, 'http://cbt.mock.local/tao.rdf#i0001',
            'https://example.platform.jp');
        $this->assertSame($s, $again);
    }
}
