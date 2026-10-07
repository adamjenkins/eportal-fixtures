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

use DateTimeImmutable;
use DateTimeZone;
use EportalFixtures\Codes\SchoolCode;
use EportalFixtures\Names\NameBank;
use EportalFixtures\Roster\Csv\Columns;
use EportalFixtures\Roster\Csv\CsvWriter;
use EportalFixtures\Uuid\SeededUuid;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

/**
 * Builds a fictional 校務支援システム roster and writes it as a OneRoster 1.2 Japan Profile ZIP.
 *
 * Two stages:
 *  1. {@see build_model()} creates a plain-array model (board, schools, classes, people) from
 *     the CLI options. {@see Rollover} reads a ZIP back into the same model shape.
 *  2. {@see render()} turns a model into CSV rows per file (new sourcedIds every export,
 *     because sourcedId persistence is optional in the Japan Profile, SPEC OR-14), and
 *     {@see write_zip()} packs them with every CSV at the ZIP root.
 *
 * Model person array keys: uuid, koumu, username, email, family, given, kanafamily, kanagiven,
 * sex, role (student|teacher), grade, class (homeroom class number, students only), shusseki,
 * principal (bool), birthdate (Y-m-d).
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class RosterBuilder {
    /** @var array<string,mixed> CLI defaults (dev-docs/gakushu-e-portal/RELATIONS.md §7.5). */
    public const DEFAULTS = [
        'date' => '20260401',
        'schools' => 1,
        'prefecture' => 13,
        'board-code' => '132123',
        'grades' => 'P1-P6',
        'classes-per-grade' => 2,
        'students-per-class' => 30,
        'extra-teachers' => 3,
        'seed' => 1,
        'manifest-version' => '1.2_JP',
        'with-userprofiles' => false,
        'with-demographics' => false,
        'variant' => 'valid',
    ];

    /** @var array<int,string> 学年コード in school order (資料3; SPEC C-1). */
    public const GRADE_ORDER = [
        'E1', 'E2', 'E3', 'P1', 'P2', 'P3', 'P4', 'P5', 'P6', 'J1', 'J2', 'J3', 'H1', 'H2', 'H3',
    ];

    /** @var array<string,int> Age on 1 April of the school year, per grade. */
    public const GRADE_AGE = [
        'E1' => 3, 'E2' => 4, 'E3' => 5, 'P1' => 6, 'P2' => 7, 'P3' => 8, 'P4' => 9, 'P5' => 10,
        'P6' => 11, 'J1' => 12, 'J2' => 13, 'J3' => 14, 'H1' => 15, 'H2' => 16, 'H3' => 17,
    ];

    /**
     * Placeholder subject codes. NOT the APPLIC 教科コード (those tables are images in the
     * Japan Profile and were not transcribed); the `X-` prefix marks them as placeholders.
     *
     * @var array<string,string>
     */
    public const PLACEHOLDER_SUBJECTS = [
        '算数' => 'X-SANSU',
        '数学' => 'X-SUGAKU',
    ];

    /**
     * Normalise and validate CLI options (merging defaults).
     *
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    public static function normalise_options(array $options): array {
        $o = array_merge(self::DEFAULTS, $options);
        foreach (['schools', 'prefecture', 'classes-per-grade', 'students-per-class', 'extra-teachers', 'seed'] as $int) {
            if (!is_numeric($o[$int])) {
                throw new InvalidArgumentException("--{$int} must be a number");
            }
            $o[$int] = (int) $o[$int];
        }
        if (!preg_match('/^\d{8}$/', (string) $o['date'])
                || !DateTimeImmutable::createFromFormat('!Ymd', (string) $o['date'])) {
            throw new InvalidArgumentException('--date must be YYYYMMDD');
        }
        if ($o['schools'] < 1 || $o['classes-per-grade'] < 1 || $o['students-per-class'] < 1
                || $o['extra-teachers'] < 1) {
            throw new InvalidArgumentException('--schools, --classes-per-grade, --students-per-class and '
                . '--extra-teachers must be at least 1 (the first extra teacher is the principal)');
        }
        if ($o['students-per-class'] > 99) {
            throw new InvalidArgumentException('--students-per-class must be at most 99');
        }
        if (!preg_match('/^\d{6}$/', (string) $o['board-code'])) {
            throw new InvalidArgumentException('--board-code must be the 6-digit 教育委員会コード');
        }
        if (!in_array($o['manifest-version'], ['1.2_JP', '1.2'], true)) {
            throw new InvalidArgumentException('--manifest-version must be 1.2_JP or 1.2');
        }
        if (!in_array($o['variant'], Variants::ALL, true)) {
            throw new InvalidArgumentException('--variant must be one of: ' . implode('|', Variants::ALL));
        }
        $o['with-userprofiles'] = (bool) $o['with-userprofiles'];
        $o['with-demographics'] = (bool) $o['with-demographics'];
        $o['grades'] = is_array($o['grades']) ? $o['grades'] : self::parse_grades((string) $o['grades']);
        return $o;
    }

    /**
     * Parse a grade specification such as `P1-P6`, `J1,J2,J3` or `P1-P6,J1-J3`.
     *
     * @param string $spec
     * @return array<int,string> Grades in school order.
     */
    public static function parse_grades(string $spec): array {
        $grades = [];
        foreach (explode(',', strtoupper(str_replace(' ', '', $spec))) as $part) {
            if ($part === '') {
                continue;
            }
            $ends = explode('-', $part);
            if (count($ends) > 2) {
                throw new InvalidArgumentException('Bad grade range: ' . $part);
            }
            $from = array_search($ends[0], self::GRADE_ORDER, true);
            $to = array_search($ends[count($ends) - 1], self::GRADE_ORDER, true);
            if ($from === false || $to === false || $to < $from) {
                throw new InvalidArgumentException('Bad grade range: ' . $part);
            }
            for ($i = $from; $i <= $to; $i++) {
                $grades[self::GRADE_ORDER[$i]] = true;
            }
        }
        if (!$grades) {
            throw new InvalidArgumentException('--grades is empty');
        }
        return array_values(array_filter(self::GRADE_ORDER, fn($g) => isset($grades[$g])));
    }

    /**
     * 学校種 for a set of grades.
     *
     * @param array<int,string> $grades
     * @return string
     */
    public static function school_type(array $grades): string {
        $levels = [];
        foreach ($grades as $grade) {
            $levels[$grade[0]] = true;
        }
        $key = implode('', array_keys($levels));
        return match ($key) {
            'E' => 'A1',
            'P' => 'B1',
            'J' => 'C1',
            'PJ' => 'C2',
            'H' => 'D1',
            'JH' => 'D2',
            default => throw new InvalidArgumentException('No single school type teaches grades ' . implode(',', $grades)),
        };
    }

    /**
     * Grade year number as shown in class titles (義務教育学校 counts 1-9).
     *
     * @param string $grade
     * @param string $schooltype
     * @return int
     */
    public static function grade_number(string $grade, string $schooltype): int {
        $n = (int) substr($grade, 1);
        if ($schooltype === 'C2' && $grade[0] === 'J') {
            $n += 6;
        }
        if ($schooltype === 'D2' && $grade[0] === 'H') {
            $n += 3;
        }
        return $n;
    }

    /**
     * Japanese school year (年度) of a YYYYMMDD date: April to March.
     *
     * @param string $date
     * @return int
     */
    public static function school_year(string $date): int {
        $year = (int) substr($date, 0, 4);
        return ((int) substr($date, 4, 2) >= 4) ? $year : $year - 1;
    }

    /**
     * Build the roster model from options.
     *
     * @param array<string,mixed> $options Raw or normalised options.
     * @return array<string,mixed>
     */
    public static function build_model(array $options): array {
        $o = self::normalise_options($options);
        $random = new SeededUuid('model:' . $o['seed']);
        $year = self::school_year($o['date']);
        $type = self::school_type($o['grades']);
        $model = [
            'date' => $o['date'],
            'year' => $year,
            'manifestversion' => $o['manifest-version'],
            'withuserprofiles' => $o['with-userprofiles'],
            'withdemographics' => $o['with-demographics'],
            'board' => ['code' => (string) $o['board-code'], 'name' => NameBank::board_name()],
            'schools' => [],
        ];
        $numbers = [];
        for ($s = 0; $s < $o['schools']; $s++) {
            do {
                $number = $random->int(1000000, 9999999);
            } while (isset($numbers[$number]));
            $numbers[$number] = true;
            $school = [
                'code' => SchoolCode::build($type, $o['prefecture'], 2, $number),
                'type' => $type,
                'name' => NameBank::school_name($s, SchoolCode::SCHOOL_TYPES[$type]),
                'domain' => 'school' . ($s + 1) . '.example.jp',
                'grades' => $o['grades'],
                'classes' => [],
                'people' => [],
            ];
            $seq = 0;
            // Homeroom teachers, one per class (V6 p.91: every homeroom has exactly one staff enrolment).
            foreach ($o['grades'] as $grade) {
                for ($c = 1; $c <= $o['classes-per-grade']; $c++) {
                    $teacher = self::new_person($random, $school, ++$seq, 'teacher', '', $year);
                    $school['people'][] = $teacher;
                    $school['classes'][] = ['grade' => $grade, 'number' => $c, 'teacher' => $teacher['uuid']];
                }
            }
            // Extra staff; the first one is the principal (primary role teacher + secondary principal, V6 p.90).
            for ($t = 0; $t < $o['extra-teachers']; $t++) {
                $extra = self::new_person($random, $school, ++$seq, 'teacher', '', $year);
                $extra['principal'] = ($t === 0);
                $school['people'][] = $extra;
            }
            // Students.
            foreach ($school['classes'] as $class) {
                for ($n = 0; $n < $o['students-per-class']; $n++) {
                    $student = self::new_person($random, $school, ++$seq, 'student', $class['grade'], $year);
                    $student['class'] = $class['number'];
                    $school['people'][] = $student;
                }
            }
            $school['people'] = self::number_students($school['people']);
            $model['schools'][] = $school;
        }
        return $model;
    }

    /**
     * Create one fictional person.
     *
     * @param SeededUuid $random
     * @param array<string,mixed> $school
     * @param int $seq Per-school sequence number (校務 ID).
     * @param string $role student|teacher
     * @param string $grade Grade code for students, '' for staff.
     * @param int $year School year.
     * @return array<string,mixed>
     */
    public static function new_person(SeededUuid $random, array $school, int $seq, string $role, string $grade,
            int $year): array {
        $name = NameBank::person($random);
        $koumu = sprintf('K%07d', $seq);
        $username = ($role === 'student' ? 's' : 't') . strtolower($koumu) . '@' . $school['domain'];
        if ($role === 'student') {
            $age = self::GRADE_AGE[$grade];
        } else {
            $age = $random->int(24, 60);
        }
        // Born between 2 April (year - age - 1) and 1 April (year - age).
        $start = new DateTimeImmutable(sprintf('%04d-04-02', $year - $age - 1), new DateTimeZone('UTC'));
        $birth = $start->modify('+' . $random->int(0, 364) . ' days')->format('Y-m-d');
        return [
            'uuid' => $random->next(),
            'koumu' => $koumu,
            'username' => $username,
            // Children get no e-mail address (privacy by default); staff use their login ID.
            'email' => $role === 'teacher' ? $username : '',
            'family' => $name['family'],
            'given' => $name['given'],
            'kanafamily' => $name['kanafamily'],
            'kanagiven' => $name['kanagiven'],
            'sex' => $name['sex'],
            'role' => $role,
            'grade' => $grade,
            'class' => null,
            'shusseki' => null,
            'principal' => false,
            'birthdate' => $birth,
        ];
    }

    /**
     * Assign 出席番号 per homeroom class in 五十音順 (kana order), as Japanese schools do.
     *
     * @param array<int,array<string,mixed>> $people
     * @return array<int,array<string,mixed>>
     */
    public static function number_students(array $people): array {
        $groups = [];
        foreach ($people as $i => $p) {
            if ($p['role'] === 'student') {
                $groups[$p['grade'] . '/' . $p['class']][] = $i;
            }
        }
        foreach ($groups as $indexes) {
            usort($indexes, function (int $a, int $b) use ($people): int {
                $ka = $people[$a]['kanafamily'] . ' ' . $people[$a]['kanagiven'];
                $kb = $people[$b]['kanafamily'] . ' ' . $people[$b]['kanagiven'];
                return [$ka, $people[$a]['uuid']] <=> [$kb, $people[$b]['uuid']];
            });
            foreach ($indexes as $n => $i) {
                $people[$i]['shusseki'] = $n + 1;
            }
        }
        return $people;
    }

    /**
     * Render a model into CSV rows per file.
     *
     * @param array<string,mixed> $model
     * @param int|string $seed Seed for the export's sourcedIds.
     * @return array<string,array<int,array<string,string>>> File name => rows.
     */
    public static function render(array $model, int|string $seed): array {
        $ids = new SeededUuid('ids:' . $seed . ':' . $model['date']);
        $year = (int) $model['year'];
        $session = $ids->next();
        $files = array_fill_keys(['academicSessions.csv', 'orgs.csv', 'courses.csv', 'classes.csv',
            'users.csv', 'roles.csv', 'enrollments.csv'], []);
        if ($model['withuserprofiles']) {
            $files['userProfiles.csv'] = [];
        }
        if ($model['withdemographics']) {
            $files['demographics.csv'] = [];
        }

        $files['academicSessions.csv'][] = [
            'sourcedId' => $session,
            'title' => $year . '年度',
            'type' => 'schoolYear',
            'startDate' => sprintf('%04d-04-01', $year),
            'endDate' => sprintf('%04d-03-31', $year + 1),
            'parentSourcedId' => '',
            'schoolYear' => (string) $year,
        ];
        $district = $ids->next();
        $files['orgs.csv'][] = [
            'sourcedId' => $district,
            'name' => $model['board']['name'],
            'type' => 'district',
            'identifier' => $model['board']['code'],
            'parentSourcedId' => '',
        ];

        foreach ($model['schools'] as $school) {
            $org = $ids->next();
            $files['orgs.csv'][] = [
                'sourcedId' => $org,
                'name' => $school['name'],
                'type' => 'school',
                'identifier' => $school['code'],
                'parentSourcedId' => $district,
            ];
            $homeroomcourse = $ids->next();
            $files['courses.csv'][] = [
                'sourcedId' => $homeroomcourse,
                'schoolYearSourcedId' => $session,
                'title' => $year . '年度ホームルーム',
                'courseCode' => '',
                'grades' => implode(',', $school['grades']),
                'orgSourcedId' => $org,
            ];
            $subject = ($school['grades'][0][0] === 'P' || $school['grades'][0][0] === 'E') ? '算数' : '数学';
            $subjectcourse = $ids->next();
            $files['courses.csv'][] = [
                'sourcedId' => $subjectcourse,
                'schoolYearSourcedId' => $session,
                'title' => $year . '年度' . $subject,
                'courseCode' => '',
                'grades' => implode(',', $school['grades']),
                'orgSourcedId' => $org,
                'subjects' => $subject,
                'subjectCodes' => self::PLACEHOLDER_SUBJECTS[$subject],
            ];

            // Users first, so classes can reference them.
            $usersourced = [];
            foreach ($school['people'] as $p) {
                $uid = $ids->next();
                $usersourced[$p['uuid']] = $uid;
                $profile = $model['withuserprofiles'] ? $ids->next() : '';
                $files['users.csv'][] = [
                    'sourcedId' => $uid,
                    'enabledUser' => 'true',
                    'username' => $p['username'],
                    'userIds' => '{Koumu:' . $p['koumu'] . '}',
                    'givenName' => $p['given'],
                    'familyName' => $p['family'],
                    'email' => $p['email'],
                    'grades' => $p['role'] === 'student' ? $p['grade'] : '',
                    'userMasterIdentifier' => $p['uuid'],
                    'preferredGivenName' => $p['given'],
                    'preferredFamilyName' => $p['family'],
                    'primaryOrgSourcedId' => $org,
                    'metadata.jp.kanaGivenName' => $p['kanagiven'],
                    'metadata.jp.kanaFamilyName' => $p['kanafamily'],
                    'metadata.jp.kanaPreferredFamilyName' => $p['kanafamily'],
                    'metadata.jp.kanaPreferredGivenName' => $p['kanagiven'],
                ];
                $files['roles.csv'][] = [
                    'sourcedId' => $ids->next(),
                    'userSourcedId' => $uid,
                    'roleType' => 'primary',
                    'role' => $p['role'],
                    'orgSourcedId' => $org,
                    'userProfileSourcedId' => $profile,
                ];
                if ($p['principal']) {
                    $files['roles.csv'][] = [
                        'sourcedId' => $ids->next(),
                        'userSourcedId' => $uid,
                        'roleType' => 'secondary',
                        'role' => 'principal',
                        'orgSourcedId' => $org,
                        'userProfileSourcedId' => $profile,
                    ];
                }
                if ($model['withuserprofiles']) {
                    $files['userProfiles.csv'][] = [
                        'sourcedId' => $profile,
                        'userSourcedId' => $uid,
                        'profileType' => 'gakushu-e-portal',
                        'vendorId' => 'eportal-fixtures',
                        'applicationId' => 'default',
                        'description' => '',
                        'credentialType' => 'sso',
                        'username' => $p['username'],
                        'password' => '',
                    ];
                }
                if ($model['withdemographics']) {
                    $files['demographics.csv'][] = [
                        'sourcedId' => $uid,
                        'birthDate' => $p['birthdate'],
                        'sex' => $p['sex'],
                    ];
                }
            }

            foreach ($school['grades'] as $grade) {
                $gradeno = self::grade_number($grade, $school['type']);
                $gradestudents = [];
                $firstteacher = null;
                foreach ($school['classes'] as $class) {
                    if ($class['grade'] !== $grade) {
                        continue;
                    }
                    $firstteacher ??= $class['teacher'];
                    $classid = $ids->next();
                    $files['classes.csv'][] = [
                        'sourcedId' => $classid,
                        'title' => $gradeno . '年' . $class['number'] . '組',
                        'grades' => $grade,
                        'courseSourcedId' => $homeroomcourse,
                        'classCode' => sprintf('%02d%02d', $gradeno, $class['number']),
                        'classType' => 'homeroom',
                        'schoolSourcedId' => $org,
                        'termSourcedIds' => $session,
                        'metadata.jp.specialNeeds' => 'false',
                    ];
                    $files['enrollments.csv'][] = [
                        'sourcedId' => $ids->next(),
                        'classSourcedId' => $classid,
                        'schoolSourcedId' => $org,
                        'userSourcedId' => $usersourced[$class['teacher']],
                        'role' => 'teacher',
                        'primary' => 'true',
                        'metadata.jp.PublicFlg' => 'true',
                    ];
                    $members = array_filter($school['people'], fn($p) => $p['role'] === 'student'
                        && $p['grade'] === $grade && $p['class'] === $class['number']);
                    usort($members, fn($a, $b) => $a['shusseki'] <=> $b['shusseki']);
                    foreach ($members as $p) {
                        $gradestudents[] = $p;
                        $files['enrollments.csv'][] = [
                            'sourcedId' => $ids->next(),
                            'classSourcedId' => $classid,
                            'schoolSourcedId' => $org,
                            'userSourcedId' => $usersourced[$p['uuid']],
                            'role' => 'student',
                            'primary' => 'false',
                            'metadata.jp.ShussekiNo' => (string) $p['shusseki'],
                            'metadata.jp.PublicFlg' => 'true',
                        ];
                    }
                }
                if ($firstteacher === null) {
                    continue;
                }
                // One scheduled (習熟度別) subject class per grade, taught by the class-1 teacher.
                $classid = $ids->next();
                $files['classes.csv'][] = [
                    'sourcedId' => $classid,
                    'title' => $gradeno . '年 ' . $subject . '（習熟度別）',
                    'grades' => $grade,
                    'courseSourcedId' => $subjectcourse,
                    'classCode' => sprintf('%02d90', $gradeno),
                    'classType' => 'scheduled',
                    'schoolSourcedId' => $org,
                    'termSourcedIds' => $session,
                    'subjects' => $subject,
                    'subjectCodes' => self::PLACEHOLDER_SUBJECTS[$subject],
                    'metadata.jp.specialNeeds' => 'false',
                ];
                $files['enrollments.csv'][] = [
                    'sourcedId' => $ids->next(),
                    'classSourcedId' => $classid,
                    'schoolSourcedId' => $org,
                    'userSourcedId' => $usersourced[$firstteacher],
                    'role' => 'teacher',
                    'primary' => 'true',
                    'metadata.jp.PublicFlg' => 'true',
                ];
                foreach ($gradestudents as $p) {
                    $files['enrollments.csv'][] = [
                        'sourcedId' => $ids->next(),
                        'classSourcedId' => $classid,
                        'schoolSourcedId' => $org,
                        'userSourcedId' => $usersourced[$p['uuid']],
                        'role' => 'student',
                        'primary' => 'false',
                        'metadata.jp.PublicFlg' => 'true',
                    ];
                }
            }
        }

        $files = ['manifest.csv' => self::manifest_rows($model, array_keys($files))] + $files;
        return $files;
    }

    /**
     * manifest.csv rows (V6 p.92-93; binding §3.1 property order).
     *
     * @param array<string,mixed> $model
     * @param array<int,string> $present Data file names present in the package.
     * @return array<int,array<string,string>>
     */
    public static function manifest_rows(array $model, array $present): array {
        $rows = [
            ['propertyName' => 'manifest.version', 'value' => '1.0'],
            ['propertyName' => 'oneroster.version', 'value' => $model['manifestversion']],
        ];
        foreach (Columns::MANIFEST_FILES as $file) {
            $rows[] = [
                'propertyName' => 'file.' . $file,
                'value' => in_array($file . '.csv', $present, true) ? 'bulk' : 'absent',
            ];
        }
        $rows[] = ['propertyName' => 'source.systemName', 'value' => 'eportal-fixtures 模擬校務支援システム'];
        $rows[] = ['propertyName' => 'source.systemCode', 'value' => 'eportal-fixtures'];
        return $rows;
    }

    /**
     * ZIP base name per V6 p.89: one school → its 学校コード, several → 教育委員会コード.
     *
     * @param array<string,mixed> $model
     * @return string e.g. RO_20260401_B113212345675.zip
     */
    public static function zip_name(array $model): string {
        $code = count($model['schools']) === 1 ? $model['schools'][0]['code'] : $model['board']['code'];
        return 'RO_' . $model['date'] . '_' . $code . '.zip';
    }

    /**
     * Write files into a ZIP with every CSV at the root, deflated, with a fixed timestamp.
     *
     * @param array<string,array<int,array<string,string>>> $files
     * @param string $path Target ZIP path (overwritten).
     * @param string $date YYYYMMDD used as the entries' modification time (reproducible output).
     * @return string The path.
     */
    public static function write_zip(array $files, string $path, string $date): string {
        if (is_file($path) && !unlink($path)) {
            throw new RuntimeException('Cannot replace ' . $path);
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Cannot create ' . $path);
        }
        $mtime = (new DateTimeImmutable($date . ' 00:00:00', new DateTimeZone('UTC')))->getTimestamp();
        foreach ($files as $name => $rows) {
            $zip->addFromString($name, CsvWriter::render(Columns::for_file($name), $rows));
            $zip->setCompressionName($name, ZipArchive::CM_DEFLATE);
            $zip->setMtimeName($name, $mtime);
        }
        if (!$zip->close()) {
            throw new RuntimeException('Cannot write ' . $path);
        }
        return $path;
    }

    /**
     * Full pipeline used by bin/generate-roster.php.
     *
     * @param array<string,mixed> $options Raw options (see DEFAULTS).
     * @param string $outdir Existing or creatable directory.
     * @return string Path of the written ZIP.
     */
    public static function generate(array $options, string $outdir): string {
        $o = self::normalise_options($options);
        $model = self::build_model($o);
        $model = Variants::apply_to_model($model, $o['variant']);
        $files = self::render($model, $o['seed']);
        $files = Variants::apply_to_files($files, $o['variant'], $model);
        if (!is_dir($outdir) && !mkdir($outdir, 0777, true) && !is_dir($outdir)) {
            throw new RuntimeException('Cannot create ' . $outdir);
        }
        return self::write_zip($files, rtrim($outdir, '/') . '/' . self::zip_name($model), $model['date']);
    }
}
