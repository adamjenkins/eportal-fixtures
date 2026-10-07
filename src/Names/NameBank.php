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

namespace EportalFixtures\Names;

use EportalFixtures\Uuid\SeededUuid;

/**
 * Built-in lists of common Japanese family and given names with full-width katakana readings.
 *
 * Every person generated is a random combination of a common family name and a common
 * given name, so the people are fictional. No real roster was used.
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class NameBank {
    /** @var array<int,array{0:string,1:string}> Family names [kanji, katakana]. */
    public const FAMILY = [
        ['佐藤', 'サトウ'], ['鈴木', 'スズキ'], ['高橋', 'タカハシ'], ['田中', 'タナカ'],
        ['伊藤', 'イトウ'], ['渡辺', 'ワタナベ'], ['山本', 'ヤマモト'], ['中村', 'ナカムラ'],
        ['小林', 'コバヤシ'], ['加藤', 'カトウ'], ['吉田', 'ヨシダ'], ['山田', 'ヤマダ'],
        ['佐々木', 'ササキ'], ['山口', 'ヤマグチ'], ['松本', 'マツモト'], ['井上', 'イノウエ'],
        ['木村', 'キムラ'], ['林', 'ハヤシ'], ['斎藤', 'サイトウ'], ['清水', 'シミズ'],
        ['山崎', 'ヤマザキ'], ['森', 'モリ'], ['池田', 'イケダ'], ['橋本', 'ハシモト'],
        ['阿部', 'アベ'], ['石川', 'イシカワ'], ['山下', 'ヤマシタ'], ['中島', 'ナカジマ'],
        ['石井', 'イシイ'], ['小川', 'オガワ'], ['前田', 'マエダ'], ['岡田', 'オカダ'],
        ['長谷川', 'ハセガワ'], ['藤田', 'フジタ'], ['後藤', 'ゴトウ'], ['近藤', 'コンドウ'],
        ['村上', 'ムラカミ'], ['遠藤', 'エンドウ'], ['青木', 'アオキ'], ['坂本', 'サカモト'],
    ];

    /** @var array<int,array{0:string,1:string}> Given names (usually boys) [kanji, katakana]. */
    public const GIVEN_MALE = [
        ['蓮', 'レン'], ['湊', 'ミナト'], ['陽翔', 'ハルト'], ['大和', 'ヤマト'], ['悠真', 'ユウマ'],
        ['樹', 'イツキ'], ['蒼', 'アオイ'], ['朝陽', 'アサヒ'], ['悠人', 'ユウト'], ['颯太', 'ソウタ'],
        ['大翔', 'ヒロト'], ['陸', 'リク'], ['翔太', 'ショウタ'], ['健太', 'ケンタ'], ['拓海', 'タクミ'],
        ['和也', 'カズヤ'], ['直樹', 'ナオキ'], ['誠', 'マコト'], ['浩二', 'コウジ'], ['隆', 'タカシ'],
    ];

    /** @var array<int,array{0:string,1:string}> Given names (usually girls) [kanji, katakana]. */
    public const GIVEN_FEMALE = [
        ['陽葵', 'ヒマリ'], ['凛', 'リン'], ['結菜', 'ユイナ'], ['葵', 'アオイ'], ['紬', 'ツムギ'],
        ['芽依', 'メイ'], ['澪', 'ミオ'], ['結衣', 'ユイ'], ['咲良', 'サクラ'], ['美桜', 'ミオ'],
        ['花', 'ハナ'], ['莉子', 'リコ'], ['彩花', 'アヤカ'], ['優子', 'ユウコ'], ['恵', 'メグミ'],
        ['裕子', 'ユウコ'], ['真由美', 'マユミ'], ['陽子', 'ヨウコ'], ['千尋', 'チヒロ'], ['美咲', 'ミサキ'],
    ];

    /** @var array<int,string> Kanji numerals used in fictional school names. */
    public const ORDINALS = ['一', '二', '三', '四', '五', '六', '七', '八', '九', '十'];

    /**
     * Pick a fictional person name.
     *
     * @param SeededUuid $random Seeded randomness.
     * @return array{family:string,given:string,kanafamily:string,kanagiven:string,sex:string}
     */
    public static function person(SeededUuid $random): array {
        $family = $random->pick(self::FAMILY);
        $sex = $random->int(0, 1) === 0 ? 'male' : 'female';
        $given = $random->pick($sex === 'male' ? self::GIVEN_MALE : self::GIVEN_FEMALE);
        return [
            'family' => $family[0],
            'given' => $given[0],
            'kanafamily' => $family[1],
            'kanagiven' => $given[1],
            'sex' => $sex,
        ];
    }

    /**
     * Fictional school name.
     *
     * @param int $index 0-based school index.
     * @param string $typename e.g. 小学校.
     * @return string
     */
    public static function school_name(int $index, string $typename): string {
        $ordinal = self::ORDINALS[$index % count(self::ORDINALS)];
        if ($index >= count(self::ORDINALS)) {
            $ordinal = (string) ($index + 1);
        }
        return '架空市立第' . $ordinal . $typename;
    }

    /**
     * Fictional board of education name.
     *
     * @return string
     */
    public static function board_name(): string {
        return '架空市教育委員会';
    }
}
