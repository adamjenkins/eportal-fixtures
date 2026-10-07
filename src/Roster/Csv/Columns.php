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

namespace EportalFixtures\Roster\Csv;

/**
 * Exact column order of every OneRoster 1.2 CSV file the generator writes.
 *
 * Base columns: OneRoster 1.2 CSV binding 1.2.1 §3 (INTL-SPEC-NOTES §1.4, which quotes the
 * binding's tables in order). Japan Profile `metadata.jp.*` columns follow, to the right, in
 * the order of the Japan Profile v1.2.1 tables (SPEC-NOTES §4). The binding requires
 * extension columns to the right of the base columns.
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class Columns {
    /** @var array<string,array<int,string>> File name => ordered columns. */
    public const FILES = [
        'manifest.csv' => ['propertyName', 'value'],
        'academicSessions.csv' => [
            'sourcedId', 'status', 'dateLastModified', 'title', 'type', 'startDate', 'endDate',
            'parentSourcedId', 'schoolYear',
        ],
        'orgs.csv' => [
            'sourcedId', 'status', 'dateLastModified', 'name', 'type', 'identifier', 'parentSourcedId',
        ],
        'courses.csv' => [
            'sourcedId', 'status', 'dateLastModified', 'schoolYearSourcedId', 'title', 'courseCode',
            'grades', 'orgSourcedId', 'subjects', 'subjectCodes',
        ],
        'classes.csv' => [
            'sourcedId', 'status', 'dateLastModified', 'title', 'grades', 'courseSourcedId', 'classCode',
            'classType', 'location', 'schoolSourcedId', 'termSourcedIds', 'subjects', 'subjectCodes',
            'periods', 'metadata.jp.specialNeeds',
        ],
        'users.csv' => [
            'sourcedId', 'status', 'dateLastModified', 'enabledUser', 'username', 'userIds', 'givenName',
            'familyName', 'middleName', 'identifier', 'email', 'sms', 'phone', 'agentSourcedIds', 'grades',
            'password', 'userMasterIdentifier', 'preferredGivenName', 'preferredMiddleName',
            'preferredFamilyName', 'primaryOrgSourcedId', 'pronouns',
            'metadata.jp.kanaGivenName', 'metadata.jp.kanaFamilyName', 'metadata.jp.kanaMiddleName',
            'metadata.jp.homeClass', 'metadata.jp.kanaPreferredFamilyName',
            'metadata.jp.kanaPreferredGivenName', 'metadata.jp.kanaPreferredMiddleName',
        ],
        'roles.csv' => [
            'sourcedId', 'status', 'dateLastModified', 'userSourcedId', 'roleType', 'role', 'beginDate',
            'endDate', 'orgSourcedId', 'userProfileSourcedId',
        ],
        'enrollments.csv' => [
            'sourcedId', 'status', 'dateLastModified', 'classSourcedId', 'schoolSourcedId', 'userSourcedId',
            'role', 'primary', 'beginDate', 'endDate', 'metadata.jp.ShussekiNo', 'metadata.jp.PublicFlg',
        ],
        'userProfiles.csv' => [
            'sourcedId', 'status', 'dateLastModified', 'userSourcedId', 'profileType', 'vendorId',
            'applicationId', 'description', 'credentialType', 'username', 'password',
        ],
        'demographics.csv' => [
            'sourcedId', 'status', 'dateLastModified', 'birthDate', 'sex', 'americanIndianOrAlaskaNative',
            'asian', 'blackOrAfricanAmerican', 'nativeHawaiianOrOtherPacificIslander', 'white',
            'demographicRaceTwoOrMoreRaces', 'hispanicOrLatinoEthnicity', 'countryOfBirthCode',
            'stateOfBirthAbbreviation', 'cityOfBirth', 'publicSchoolResidenceStatus',
        ],
    ];

    /** @var array<int,string> Every `file.*` manifest property, in binding order (§3.1). */
    public const MANIFEST_FILES = [
        'academicSessions', 'categories', 'classes', 'classResources', 'courses', 'courseResources',
        'demographics', 'enrollments', 'lineItemLearningObjectiveIds', 'lineItems',
        'lineItemScoreScales', 'orgs', 'resources', 'resultLearningObjectiveIds', 'results',
        'resultScoreScales', 'roles', 'scoreScales', 'userProfiles', 'userResources', 'users',
    ];

    /** @var array<int,string> Files that V6 requires as `bulk` (p.92-93). */
    public const REQUIRED_FILES = [
        'academicSessions', 'classes', 'courses', 'enrollments', 'orgs', 'roles', 'users',
    ];

    /**
     * Columns for one file.
     *
     * @param string $file e.g. users.csv
     * @return array<int,string>
     */
    public static function for_file(string $file): array {
        if (!isset(self::FILES[$file])) {
            throw new \InvalidArgumentException('Unknown OneRoster file: ' . $file);
        }
        return self::FILES[$file];
    }
}
