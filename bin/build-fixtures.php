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
 * Regenerate every committed fixture: oneroster/<variant>/, oneroster/next-year/,
 * oneroster/valid-with-profiles/, xapi/ and lti/.
 *
 * Usage: php bin/build-fixtures.php
 *
 * Small rosters: 1 school, grades P5-P6, 1 class per grade (2 classes), 5 students per class
 * (10 students), 1 extra teacher (the principal). Deterministic (seed 1), so re-running gives
 * the same CSV content; commit the result.
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

use EportalFixtures\Cli\Options;
use EportalFixtures\Lti\DeepLinkItemFactory;
use EportalFixtures\Roster\Rollover;
use EportalFixtures\Roster\RosterBuilder;
use EportalFixtures\Roster\Variants;
use EportalFixtures\Xapi\StatementFactory;

require __DIR__ . '/../src/autoload.php';

exit(Options::run(function () use ($argv): int {
    $opts = Options::parse($argv, []);
    if (!empty($opts['help'])) {
        fwrite(STDOUT, "Usage: php bin/build-fixtures.php\n");
        return 0;
    }
    $root = dirname(__DIR__);
    $small = [
        'date' => '20260401',
        'schools' => 1,
        'grades' => 'P5-P6',
        'classes-per-grade' => 1,
        'students-per-class' => 5,
        'extra-teachers' => 1,
        'seed' => 1,
    ];
    $json = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    $clean = function (string $dir): void {
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        foreach (glob($dir . '/RO_*.zip') ?: [] as $old) {
            unlink($old);
        }
    };

    $written = [];
    foreach (Variants::ALL as $variant) {
        $dir = $root . '/oneroster/' . $variant;
        $clean($dir);
        $written[$variant] = RosterBuilder::generate($small + ['variant' => $variant], $dir);
    }
    $dir = $root . '/oneroster/valid-with-profiles';
    $clean($dir);
    $written['valid-with-profiles'] = RosterBuilder::generate($small + ['with-userprofiles' => true,
        'with-demographics' => true], $dir);
    $dir = $root . '/oneroster/next-year';
    $clean($dir);
    $written['next-year'] = Rollover::generate($written['valid'], $dir, '20270401', 1);

    // Study-log statements for the valid roster, against the default mock test.
    if (!is_dir($root . '/xapi')) {
        mkdir($root . '/xapi', 0777, true);
    }
    $factory = new StatementFactory(1);
    $test = DeepLinkItemFactory::DEFAULT_TEST;
    $statements = $factory->for_roster($written['valid'], $test['delivery_id'], 'https://example.platform.jp',
        ['testid' => $test['test_id'], 'title' => $test['title'], 'items' => $test['items']]);
    file_put_contents($root . '/xapi/statements_valid-roster.json', json_encode($statements, $json) . "\n");
    $written['xapi'] = $root . '/xapi/statements_valid-roster.json';

    // Deep Linking response payloads in both metadata encodings.
    if (!is_dir($root . '/lti')) {
        mkdir($root . '/lti', 0777, true);
    }
    $ctx = [
        'client_id' => 'MDAwMDAx',
        'platform_issuer' => 'https://platform.example.jp',
        'deployment_id' => 'S_B113212345675',
        'nonce' => 'fixture-nonce-0001',
        'data' => 'fixture-data-0001',
        'iat' => 1780272000,
    ];
    foreach (['object', 'json-string'] as $encoding) {
        $payload = DeepLinkItemFactory::response_payload(
            [DeepLinkItemFactory::item($test, 'http://127.0.0.1:8301', $encoding)], $ctx);
        $file = $root . '/lti/dl-response_' . $encoding . '.json';
        file_put_contents($file, json_encode($payload, $json) . "\n");
        $written['lti-' . $encoding] = $file;
    }
    $payload = DeepLinkItemFactory::response_payload([DeepLinkItemFactory::item(['reviewable' => false,
        'max_attempts' => null] + $test, 'http://127.0.0.1:8301', 'object')], $ctx);
    $file = $root . '/lti/dl-response_object_not-reviewable.json';
    file_put_contents($file, json_encode($payload, $json) . "\n");
    $written['lti-not-reviewable'] = $file;

    foreach ($written as $label => $path) {
        echo str_pad($label, 22), substr($path, strlen($root) + 1), PHP_EOL;
    }
    return 0;
}));
