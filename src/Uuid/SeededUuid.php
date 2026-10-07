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

namespace EportalFixtures\Uuid;

use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * Deterministic UUID version 4 generator and shared seeded randomness.
 *
 * NOT a CSPRNG. The 相互運用標準モデル Ver. 6.00 requires production UUIDs to come from a
 * TRNG/CSPRNG (資料2, p.133-136); these UUIDs exist only so that test fixtures are
 * reproducible from a seed. Never use them for real users.
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class SeededUuid {
    /** @var Randomizer Seeded PRNG (xoshiro256**). */
    private Randomizer $random;

    /**
     * Constructor.
     *
     * @param int|string $seed Any integer or string; the same seed gives the same sequence.
     */
    public function __construct(int|string $seed) {
        // Xoshiro256StarStar takes a 32-byte string seed; derive one from the seed value.
        $this->random = new Randomizer(new Xoshiro256StarStar(hash('sha256', 'eportal-fixtures:' . $seed, true)));
    }

    /**
     * Next UUID version 4 (RFC 4122 variant) in canonical lower-case form.
     *
     * @return string
     */
    public function next(): string {
        $bytes = $this->random->getBytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-'
            . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
    }

    /**
     * Seeded integer in [min, max].
     *
     * @param int $min
     * @param int $max
     * @return int
     */
    public function int(int $min, int $max): int {
        return $this->random->getInt($min, $max);
    }

    /**
     * Seeded pick of one element of a non-empty list.
     *
     * @param array $list
     * @return mixed
     */
    public function pick(array $list): mixed {
        $list = array_values($list);
        return $list[$this->random->getInt(0, count($list) - 1)];
    }

    /**
     * Whether a string is a canonical RFC 4122 version 4 UUID.
     *
     * @param string $value
     * @return bool
     */
    public static function is_v4(string $value): bool {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $value);
    }
}
