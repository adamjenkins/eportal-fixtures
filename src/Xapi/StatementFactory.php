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

namespace EportalFixtures\Xapi;

use DateTimeImmutable;
use DateTimeZone;
use EportalFixtures\Roster\RosterReader;
use EportalFixtures\Uuid\SeededUuid;

/**
 * Builds MEXCBT-shaped xAPI statements (the shapes of 相互運用標準モデル Ver. 6.00 資料8).
 *
 * Per learner and test: one `attempted` (object = the delivery), N type-1 `answered`
 * statements (one interaction per item, result.success/score/response), one `viewed` per item
 * and one `completed` (SCORM-profile style, result.success/score). The actor is
 * `{objectType: Agent, account: {homePage: <portal IRI>, name: <UUID>}}` and nothing else
 * (V6 Ⅱ-2.3.1.2, p.85); `context.extensions["https://mexcbt.mext.go.jp/deliveryId"]` carries the delivery.
 * Values are derived, not copied from MEXCBT: "a mock, not MEXCBT".
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class StatementFactory {
    /** MEXCBT delivery-id context extension (資料8). */
    public const EXT_DELIVERY = 'https://mexcbt.mext.go.jp/deliveryId';
    /** MEXCBT scoring-type result extension (資料8). */
    public const EXT_SCORING = 'https://mexcbt.mext.go.jp/scoringType';

    /** @var SeededUuid Seeded ids and randomness. */
    private SeededUuid $random;

    /**
     * Constructor.
     *
     * @param int|string $seed
     */
    public function __construct(int|string $seed = 1) {
        $this->random = new SeededUuid('xapi:' . $seed);
    }

    /**
     * Item activity IRI for item $n of a delivery (deterministic, TAO-like).
     *
     * @param string $delivery
     * @param int $n 1-based.
     * @return string
     */
    public static function item_iri(string $delivery, int $n): string {
        $base = str_contains($delivery, '#') ? substr($delivery, 0, strpos($delivery, '#')) : $delivery;
        return $base . '#i' . substr(hash('sha256', $delivery . '/item/' . $n), 0, 33);
    }

    /**
     * Statements for one learner taking one test.
     *
     * @param string $uuid Learner UUID (actor.account.name).
     * @param string $homepage Portal IRI (actor.account.homePage).
     * @param string $delivery Delivery activity IRI.
     * @param string $testid Test activity IRI (contextActivities.grouping).
     * @param string $title Test title (ja-jp).
     * @param int $items Number of items.
     * @param DateTimeImmutable $start When the test starts.
     * @return array<int,array<string,mixed>>
     */
    public function for_learner(string $uuid, string $homepage, string $delivery, string $testid, string $title,
            int $items, DateTimeImmutable $start): array {
        $actor = ['objectType' => 'Agent', 'account' => ['homePage' => $homepage, 'name' => $uuid]];
        $context = [
            'platform' => 'MEXCBT',
            'language' => 'en',
            'extensions' => [self::EXT_DELIVERY => $delivery],
            'contextActivities' => ['grouping' => [['id' => $testid]]],
        ];
        $t = $start->setTimezone(new DateTimeZone('UTC'));
        $out = [];
        $out[] = [
            'version' => '1.0.0',
            'id' => $this->random->next(),
            'actor' => $actor,
            'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/attempted', 'display' => ['en' => 'attempted']],
            'object' => [
                'objectType' => 'Activity',
                'id' => $delivery,
                'definition' => ['name' => ['ja-jp' => $title], 'type' => 'http://adlnet.gov/expapi/activities/assessment'],
            ],
            'context' => $context,
            'timestamp' => self::stamp($t),
        ];
        $correct = 0;
        for ($n = 1; $n <= $items; $n++) {
            $t = $t->modify('+' . $this->random->int(20, 180) . ' seconds');
            $success = $this->random->int(0, 3) > 0;
            $correct += $success ? 1 : 0;
            $choice = $this->random->int(1, 4);
            $out[] = [
                'version' => '1.0.0',
                'id' => $this->random->next(),
                'actor' => $actor,
                'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/answered', 'display' => ['en' => 'answered']],
                'object' => [
                    'objectType' => 'Activity',
                    'id' => self::item_iri($delivery, $n),
                    'definition' => [
                        'name' => ['ja-jp' => '大問' . mb_convert_kana((string) $n, 'N', 'UTF-8')],
                        'description' => ['en' => 'item-' . $n . ', RESPONSE'],
                        'type' => 'http://adlnet.gov/expapi/activities/cmi.interaction',
                        'interactionType' => 'choice',
                    ],
                ],
                'result' => [
                    'success' => $success,
                    'duration' => 'PT' . $this->random->int(5, 170) . '.' . $this->random->int(0, 9) . 'S',
                    'completion' => true,
                    'extensions' => [self::EXT_SCORING => 'auto'],
                    'response' => 'choice_' . ($success ? 1 : $choice),
                    'score' => ['scaled' => $success ? 1 : 0, 'max' => 1, 'raw' => $success ? 1 : 0],
                ],
                'context' => $context,
                'timestamp' => self::stamp($t),
            ];
            $out[] = [
                'version' => '1.0.0',
                'id' => $this->random->next(),
                'actor' => $actor,
                'verb' => ['id' => 'http://id.tincanapi.com/verb/viewed', 'display' => ['en' => 'viewed']],
                'object' => [
                    'objectType' => 'Activity',
                    'id' => self::item_iri($delivery, $n) . '-page',
                    'definition' => [
                        'name' => ['ja-jp' => '大問' . mb_convert_kana((string) $n, 'N', 'UTF-8')],
                        'type' => 'http://activitystrea.ms/schema/1.0/page',
                    ],
                ],
                'result' => ['duration' => 'PT' . $this->random->int(1, 9) . '.' . $this->random->int(10, 99) . 'S',
                    'completion' => true],
                'context' => $context,
                'timestamp' => self::stamp($t->modify('+1 second')),
            ];
        }
        $t = $t->modify('+' . $this->random->int(5, 60) . ' seconds');
        $scaled = $items > 0 ? round($correct / $items, 7) : 0;
        $out[] = [
            'version' => '1.0.0',
            'id' => $this->random->next(),
            'actor' => $actor,
            'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/completed', 'display' => ['en' => 'completed']],
            'object' => [
                'objectType' => 'Activity',
                'id' => $delivery,
                'definition' => ['name' => ['ja-jp' => $title], 'type' => 'http://adlnet.gov/expapi/activities/assessment'],
            ],
            'result' => [
                'success' => $scaled >= 0.6,
                'completion' => true,
                'score' => ['scaled' => $scaled, 'max' => $items, 'raw' => $correct],
            ],
            'context' => $context,
            'timestamp' => self::stamp($t),
        ];
        return $out;
    }

    /**
     * Statements for every student in a roster ZIP.
     *
     * @param string $rosterzip RO_….zip.
     * @param string $delivery Delivery activity IRI.
     * @param string $homepage Portal IRI.
     * @param array{testid?:string,title?:string,items?:int,start?:string} $options
     * @return array<int,array<string,mixed>>
     */
    public function for_roster(string $rosterzip, string $delivery, string $homepage, array $options = []): array {
        $files = RosterReader::read_zip($rosterzip);
        $testid = $options['testid'] ?? (str_contains($delivery, '#i')
            ? str_replace('#i', '#t', $delivery) : $delivery . '-test');
        $title = $options['title'] ?? '全国学力・学習状況調査 練習 小6 算数';
        $items = (int) ($options['items'] ?? 4);
        $start = new DateTimeImmutable($options['start'] ?? '2026-06-01T01:00:00.000+00:00');
        $out = [];
        foreach ($files['users.csv'] as $i => $user) {
            if (($user['grades'] ?? '') === '' || ($user['userMasterIdentifier'] ?? '') === '') {
                continue;
            }
            $begin = $start->modify('+' . ($i * 7) . ' seconds');
            array_push($out, ...$this->for_learner($user['userMasterIdentifier'], $homepage, $delivery, $testid,
                $title, $items, $begin));
        }
        return $out;
    }

    /**
     * xAPI timestamp with millisecond precision in UTC (`+00:00`, as in 資料8).
     *
     * @param DateTimeImmutable $t
     * @return string
     */
    public static function stamp(DateTimeImmutable $t): string {
        return $t->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.vP');
    }
}
