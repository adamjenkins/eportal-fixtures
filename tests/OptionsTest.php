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

use EportalFixtures\Cli\Options;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the CLI option parser.
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(Options::class)]
final class OptionsTest extends TestCase {
    /** @var array<int,string> Options that take a value. */
    private const VALUED = ['out', 'date', 'variant'];

    /** @var array<int,string> Boolean flags. */
    private const FLAGS = ['with-userprofiles'];

    /**
     * Test: values, flags and help are parsed; the script name is skipped.
     */
    public function test_parses_values_flags_and_help(): void {
        $out = Options::parse(['bin/x.php', '--out=/tmp/a=b', '--with-userprofiles', '--date=20260401', '-h'],
            self::VALUED, self::FLAGS);
        $this->assertSame(['out' => '/tmp/a=b', 'with-userprofiles' => true, 'date' => '20260401', 'help' => true],
            $out);
        $this->assertSame([], Options::parse(['bin/x.php'], self::VALUED, self::FLAGS));
        $this->assertSame(['help' => true], Options::parse(['bin/x.php', '--help'], self::VALUED));
        // The last value wins.
        $this->assertSame(['date' => '2'], Options::parse(['x', '--date=1', '--date=2'], self::VALUED));
    }

    /**
     * Bad command lines.
     *
     * @return array<string,array{0:array<int,string>,1:string}>
     */
    public static function bad_provider(): array {
        return [
            'positional argument' => [['x', 'out'], 'Unexpected argument: out'],
            'single dash' => [['x', '-out=a'], 'Unexpected argument: -out=a'],
            'upper case name' => [['x', '--Out=a'], 'Unexpected argument: --Out=a'],
            'unknown option' => [['x', '--nope=1'], 'Unknown option: --nope'],
            'value without =' => [['x', '--out'], '--out needs a value'],
            'empty value' => [['x', '--out='], '--out needs a value'],
            'flag with value' => [['x', '--with-userprofiles=1'], '--with-userprofiles takes no value'],
        ];
    }

    /**
     * Test: bad command lines throw with a clear message.
     *
     * @param array<int,string> $argv
     * @param string $message Expected start of the message.
     */
    #[DataProvider('bad_provider')]
    public function test_rejects_bad_arguments(array $argv, string $message): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        Options::parse($argv, self::VALUED, self::FLAGS);
    }

    /**
     * Test: run() returns the body's status, or prints the error and returns 1.
     */
    public function test_run_returns_status(): void {
        $this->assertSame(0, Options::run(fn() => 0));
        $this->assertSame(3, Options::run(fn() => 3));
        // The error message goes to STDERR (visible in the test output as "Error: expected failure").
        $this->assertSame(1, Options::run(function () {
            throw new InvalidArgumentException('expected failure');
        }));
    }
}
