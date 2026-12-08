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

namespace EportalFixtures\Roster;

use EportalFixtures\Uuid\SeededUuid;
use RuntimeException;

/**
 * 年度更新 (annual rollover) of a roster: promote, graduate, admit a new intake.
 *
 * The rules the next-year roster follows, so importer tests can rely on them:
 *  - every continuing person keeps their userMasterIdentifier (UUID), name, username and 校務 ID;
 *  - every sourcedId is new (the Japan Profile v1.2.1 makes sourcedId persistence optional), so
 *    importers must key on UUID;
 *  - students move up one grade within the school's grade range and keep their class number;
 *    students in the school's last grade graduate and are absent from the new roster;
 *  - the first grade gets a new intake (same class sizes as last year's first grade) with new UUIDs;
 *  - staff and homeroom assignments stay as they were; 出席番号 are renumbered in kana order.
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class Rollover {
    /**
     * Rebuild a model from the CSV rows of a OneRoster ZIP made by this generator.
     *
     * @param array<string,array<int,array<string,string>>> $files
     * @param string $date YYYYMMDD of the source file.
     * @return array<string,mixed>
     */
    public static function model_from_files(array $files, string $date): array {
        $manifest = [];
        foreach ($files['manifest.csv'] as $row) {
            $manifest[$row['propertyName']] = $row['value'];
        }
        $session = $files['academicSessions.csv'][0] ?? null;
        if ($session === null) {
            throw new RuntimeException('academicSessions.csv has no rows');
        }
        $model = [
            'date' => $date,
            'year' => (int) $session['schoolYear'],
            'manifestversion' => $manifest['oneroster.version'] ?? '1.2_JP',
            'withuserprofiles' => isset($files['userProfiles.csv']),
            'withdemographics' => isset($files['demographics.csv']),
            'board' => null,
            'schools' => [],
        ];
        $users = RosterReader::index($files['users.csv']);
        $demographics = RosterReader::index($files['demographics.csv'] ?? []);
        $classes = RosterReader::index($files['classes.csv']);

        $roles = [];
        foreach ($files['roles.csv'] as $row) {
            $roles[$row['userSourcedId']][] = $row;
        }
        foreach ($files['orgs.csv'] as $org) {
            if ($org['type'] === 'district') {
                $model['board'] ??= ['code' => $org['identifier'], 'name' => $org['name']];
                continue;
            }
            if ($org['type'] !== 'school') {
                continue;
            }
            $school = [
                'code' => $org['identifier'],
                'type' => substr($org['identifier'], 0, 2),
                'name' => $org['name'],
                'domain' => '',
                'grades' => [],
                'classes' => [],
                'people' => [],
            ];
            $people = [];
            foreach ($users as $uid => $u) {
                if ($u['primaryOrgSourcedId'] !== $org['sourcedId']) {
                    continue;
                }
                $primary = 'student';
                $principal = false;
                foreach ($roles[$uid] ?? [] as $r) {
                    if ($r['roleType'] === 'primary') {
                        $primary = $r['role'];
                    } else if ($r['role'] === 'principal') {
                        $principal = true;
                    }
                }
                preg_match('/\{Koumu:([^}]*)\}/', $u['userIds'], $m);
                $people[$uid] = [
                    'uuid' => $u['userMasterIdentifier'],
                    'koumu' => $m[1] ?? '',
                    'username' => $u['username'],
                    'email' => $u['email'],
                    'family' => $u['familyName'],
                    'given' => $u['givenName'],
                    // Normalise kana back to full-width katakana in case the input was a variant.
                    'kanafamily' => mb_convert_kana($u['metadata.jp.kanaFamilyName'] ?? '', 'KVC', 'UTF-8'),
                    'kanagiven' => mb_convert_kana($u['metadata.jp.kanaGivenName'] ?? '', 'KVC', 'UTF-8'),
                    'sex' => $demographics[$uid]['sex'] ?? '',
                    'role' => $primary,
                    'grade' => $primary === 'student' ? $u['grades'] : '',
                    'class' => null,
                    'shusseki' => null,
                    'principal' => $principal,
                    'birthdate' => $demographics[$uid]['birthDate'] ?? '',
                ];
                if ($school['domain'] === '' && str_contains($u['username'], '@')) {
                    $school['domain'] = substr($u['username'], strpos($u['username'], '@') + 1);
                }
            }
            $grades = [];
            foreach ($files['enrollments.csv'] as $e) {
                $class = $classes[$e['classSourcedId']] ?? null;
                if ($class === null || $class['classType'] !== 'homeroom' || $e['schoolSourcedId'] !== $org['sourcedId']) {
                    continue;
                }
                $number = (int) substr($class['classCode'], -2);
                $grades[$class['grades']] = true;
                $key = $class['grades'] . '/' . $number;
                if ($e['role'] === 'teacher' && in_array(strtolower($e['primary']), ['true'], true)) {
                    $school['classes'][$key] = ['grade' => $class['grades'], 'number' => $number,
                        'teacher' => $people[$e['userSourcedId']]['uuid'] ?? ''];
                } else if ($e['role'] === 'student' && isset($people[$e['userSourcedId']])) {
                    $people[$e['userSourcedId']]['class'] = $number;
                    $people[$e['userSourcedId']]['shusseki'] = (int) $e['metadata.jp.ShussekiNo'];
                }
            }
            $school['grades'] = array_values(array_filter(RosterBuilder::GRADE_ORDER, fn($g) => isset($grades[$g])));
            $school['classes'] = array_values($school['classes']);
            usort($school['classes'], fn($a, $b) => [array_search($a['grade'], RosterBuilder::GRADE_ORDER, true),
                $a['number']] <=> [array_search($b['grade'], RosterBuilder::GRADE_ORDER, true), $b['number']]);
            $school['people'] = array_values($people);
            if ($school['domain'] === '') {
                $school['domain'] = 'school' . (count($model['schools']) + 1) . '.example.jp';
            }
            $model['schools'][] = $school;
        }
        if ($model['board'] === null) {
            throw new RuntimeException('orgs.csv has no district row');
        }
        return $model;
    }

    /**
     * Promote a model to the next school year.
     *
     * @param array<string,mixed> $model
     * @param string $newdate YYYYMMDD of the new roster.
     * @param int|string $seed Seed for the new intake.
     * @return array<string,mixed>
     */
    public static function next_year(array $model, string $newdate, int|string $seed): array {
        $newyear = RosterBuilder::school_year($newdate);
        if ($newyear <= (int) $model['year']) {
            throw new RuntimeException('--date must fall in a later school year than ' . $model['year']);
        }
        $random = new SeededUuid('intake:' . $seed . ':' . $newdate);
        $next = $model;
        $next['date'] = $newdate;
        $next['year'] = $newyear;
        $steps = $newyear - (int) $model['year'];
        foreach ($next['schools'] as $s => $school) {
            $first = $school['grades'][0];
            $classsize = [];
            foreach ($school['people'] as $p) {
                if ($p['role'] === 'student' && $p['grade'] === $first) {
                    $classsize[$p['class']] = ($classsize[$p['class']] ?? 0) + 1;
                }
            }
            $people = [];
            $maxseq = 0;
            foreach ($school['people'] as $p) {
                $maxseq = max($maxseq, (int) substr($p['koumu'], 1));
                if ($p['role'] === 'student') {
                    $index = array_search($p['grade'], RosterBuilder::GRADE_ORDER, true) + $steps;
                    $newgrade = RosterBuilder::GRADE_ORDER[$index] ?? null;
                    if ($newgrade === null || !in_array($newgrade, $school['grades'], true)) {
                        continue; // Graduated (卒業).
                    }
                    $p['grade'] = $newgrade;
                }
                $people[] = $p;
            }
            foreach ($school['classes'] as $class) {
                if ($class['grade'] !== $first) {
                    continue;
                }
                $size = $classsize[$class['number']] ?? 0;
                for ($n = 0; $n < $size; $n++) {
                    $student = RosterBuilder::new_person($random, $school, ++$maxseq, 'student', $first, $newyear);
                    $student['class'] = $class['number'];
                    $people[] = $student;
                }
            }
            $next['schools'][$s]['people'] = RosterBuilder::number_students($people);
        }
        return $next;
    }

    /**
     * Full pipeline used by bin/next-year.php.
     *
     * @param string $from Source RO_….zip.
     * @param string $outdir Output directory.
     * @param string|null $date New date (default: 1 April of the next school year).
     * @param int|string $seed Seed for new intake and new sourcedIds.
     * @return string Path of the written ZIP.
     */
    public static function generate(string $from, string $outdir, ?string $date = null, int|string $seed = 1): string {
        $olddate = RosterReader::date_from_name($from);
        $model = self::model_from_files(RosterReader::read_zip($from), $olddate);
        $date ??= sprintf('%04d0401', (int) $model['year'] + 1);
        if (!preg_match('/^\d{8}$/', $date)) {
            throw new RuntimeException('--date must be YYYYMMDD');
        }
        $next = self::next_year($model, $date, $seed);
        $files = RosterBuilder::render($next, 'rollover:' . $seed);
        if (!is_dir($outdir) && !mkdir($outdir, 0777, true) && !is_dir($outdir)) {
            throw new RuntimeException('Cannot create ' . $outdir);
        }
        return RosterBuilder::write_zip($files, rtrim($outdir, '/') . '/' . RosterBuilder::zip_name($next), $date);
    }
}
