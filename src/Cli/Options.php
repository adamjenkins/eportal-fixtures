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

namespace EportalFixtures\Cli;

use InvalidArgumentException;

/**
 * Minimal `--name=value` / `--flag` parser for the CLIs (no getopt quirks).
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class Options {
    /**
     * Parse argv.
     *
     * @param array<int,string> $argv Including the script name at index 0.
     * @param array<int,string> $valued Options that take a value.
     * @param array<int,string> $flags Options that are boolean flags.
     * @return array<string,string|bool>
     */
    public static function parse(array $argv, array $valued, array $flags = []): array {
        $out = [];
        foreach (array_slice($argv, 1) as $arg) {
            if ($arg === '--help' || $arg === '-h') {
                $out['help'] = true;
                continue;
            }
            if (!preg_match('/^--([a-z0-9-]+)(?:=(.*))?$/s', $arg, $m)) {
                throw new InvalidArgumentException('Unexpected argument: ' . $arg);
            }
            $name = $m[1];
            if (in_array($name, $flags, true)) {
                if (isset($m[2])) {
                    throw new InvalidArgumentException("--{$name} takes no value");
                }
                $out[$name] = true;
            } else if (in_array($name, $valued, true)) {
                if (!isset($m[2]) || $m[2] === '') {
                    throw new InvalidArgumentException("--{$name} needs a value (--{$name}=…)");
                }
                $out[$name] = $m[2];
            } else {
                throw new InvalidArgumentException('Unknown option: --' . $name);
            }
        }
        return $out;
    }

    /**
     * Run a CLI body, printing errors to STDERR and returning the exit status.
     *
     * @param callable $body Returns the exit status.
     * @return int
     */
    public static function run(callable $body): int {
        try {
            return (int) $body();
        } catch (\Throwable $e) {
            fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
            return 1;
        }
    }
}
