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
 * 年度更新: produce next year's roster from an existing RO_….zip.
 *
 * Usage:
 *   php bin/next-year.php --from=<RO_….zip> --out=<dir> [--date=20270401] [--seed=1]
 *
 * Promotes students, graduates the last grade, admits a new first-grade intake and keeps every
 * continuing person's userMasterIdentifier (UUID). All sourcedIds are new.
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

use EportalFixtures\Cli\Options;
use EportalFixtures\Roster\Rollover;

require __DIR__ . '/../src/autoload.php';

exit(Options::run(function () use ($argv): int {
    $opts = Options::parse($argv, ['from', 'out', 'date', 'seed']);
    if (!empty($opts['help']) || empty($opts['from']) || empty($opts['out'])) {
        fwrite(STDOUT, "Usage: php bin/next-year.php --from=<RO_….zip> --out=<dir> [--date=20270401] [--seed=1]\n");
        return empty($opts['help']) ? 2 : 0;
    }
    echo Rollover::generate($opts['from'], $opts['out'], $opts['date'] ?? null, $opts['seed'] ?? 1), PHP_EOL;
    return 0;
}));
