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
 * Generate MEXCBT-shaped xAPI statements for every student of a roster.
 *
 * Usage:
 *   php bin/generate-statements.php --roster=<RO_….zip> --delivery=<id> --out=<file.json>
 *       [--homepage=<portal IRI>] [--test=<test IRI>] [--title=<title>] [--items=4]
 *       [--start=2026-06-01T01:00:00.000+00:00] [--seed=1]
 *
 * Writes a JSON array of statements (資料8 shapes: attempted, answered, viewed, completed).
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

use EportalFixtures\Cli\Options;
use EportalFixtures\Xapi\StatementFactory;

require __DIR__ . '/../src/autoload.php';

exit(Options::run(function () use ($argv): int {
    $opts = Options::parse($argv, ['roster', 'delivery', 'out', 'homepage', 'test', 'title', 'items', 'start', 'seed']);
    if (!empty($opts['help']) || empty($opts['roster']) || empty($opts['delivery']) || empty($opts['out'])) {
        fwrite(STDOUT, "Usage: php bin/generate-statements.php --roster=<RO_….zip> --delivery=<id> --out=<file.json>"
            . " [--homepage=<portal IRI>] [--test=<IRI>] [--title=<title>] [--items=4] [--start=<ISO 8601>] [--seed=1]\n");
        return empty($opts['help']) ? 2 : 0;
    }
    $factory = new StatementFactory($opts['seed'] ?? 1);
    $options = [];
    foreach (['test' => 'testid', 'title' => 'title', 'items' => 'items', 'start' => 'start'] as $cli => $key) {
        if (isset($opts[$cli])) {
            $options[$key] = $opts[$cli];
        }
    }
    $statements = $factory->for_roster($opts['roster'], $opts['delivery'],
        $opts['homepage'] ?? 'https://example.platform.jp', $options);
    $json = json_encode($statements, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    if (file_put_contents($opts['out'], $json . "\n") === false) {
        throw new RuntimeException('Cannot write ' . $opts['out']);
    }
    echo $opts['out'], ' (', count($statements), ' statements)', PHP_EOL;
    return 0;
}));
