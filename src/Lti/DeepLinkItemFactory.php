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

namespace EportalFixtures\Lti;

use InvalidArgumentException;

/**
 * Builds MEXCBT Deep Linking content items and (unsigned) LtiDeepLinkingResponse payloads.
 *
 * The item shape is the one the suite's mock MEXCBT and `mod_mexcbt` use. It is an **inference**
 * from the V6 p.53-54 table: no JSON sample of a Deep Linking response is published, so the exact
 * nesting is unconfirmed. `encoding` selects whether the MEXCBT metadata under
 * `custom["https://mexcbt.mext.go.jp/lti/metadata"]` is a JSON object or a JSON-encoded
 * string; `mod_mexcbt` must accept both.
 *
 * @package    eportal_fixtures
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class DeepLinkItemFactory {
    /** MEXCBT metadata key inside `custom`. */
    public const METADATA_KEY = 'https://mexcbt.mext.go.jp/lti/metadata';

    /** @var array<string,mixed> Default test, same as eportal-mock-mexcbt config.dist.json. */
    public const DEFAULT_TEST = [
        'delivery_id' => 'http://cbt.mock.local/tao.rdf#i0001',
        'test_id' => 'http://cbt.mock.local/tao.rdf#t0001',
        'title' => '全国学力・学習状況調査 練習 小6 算数',
        'score_maximum' => 20,
        'items' => 4,
        'academic_standard_codes' => ['8260263111100000'],
        'max_attempts' => 1,
        'reviewable' => true,
        'metadata_public' => true,
    ];

    /**
     * One `ltiResourceLink` content item.
     *
     * @param array<string,mixed> $test Keys as in DEFAULT_TEST.
     * @param string $baseurl Tool base URL, e.g. http://127.0.0.1:8301.
     * @param string $encoding object|json-string
     * @return array<string,mixed>
     */
    public static function item(array $test, string $baseurl, string $encoding = 'object'): array {
        if (!in_array($encoding, ['object', 'json-string'], true)) {
            throw new InvalidArgumentException('encoding must be object or json-string');
        }
        $test = array_merge(self::DEFAULT_TEST, $test);
        $baseurl = rtrim($baseurl, '/');
        $delivery = rawurlencode($test['delivery_id']);
        $metadata = [
            // V6 p.53: testReview is present with a null value when review is not allowed.
            'testReview' => $test['reviewable'] ? [
                'reviewableStatus' => ['Submitted', 'Completed'],
                'url' => $baseurl . '/ltiTestReview/ReviewTool/launch1p3?delivery=' . $delivery,
                'custom' => ['custom_show_score' => true, 'custom_show_correct' => true],
            ] : null,
            'maxAttempts' => $test['max_attempts'],
            'academicStandardCodes' => array_values($test['academic_standard_codes']),
        ];
        return [
            'type' => 'ltiResourceLink',
            'title' => $test['title'],
            'url' => $baseurl . '/ltiDeliveryProvider/DeliveryTool/launch1p3?delivery=' . $delivery,
            'lineItem' => ['scoreMaximum' => $test['score_maximum'], 'label' => $test['title']],
            'custom' => [
                self::METADATA_KEY => $encoding === 'object'
                    ? $metadata
                    : json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ],
        ];
    }

    /**
     * An unsigned LtiDeepLinkingResponse claim set (the JWT payload the tool would sign).
     *
     * @param array<int,array<string,mixed>> $items Content items.
     * @param array{client_id:string,platform_issuer:string,deployment_id:string,nonce:string,data?:string,iat?:int} $ctx
     * @return array<string,mixed>
     */
    public static function response_payload(array $items, array $ctx): array {
        $iat = $ctx['iat'] ?? 1780272000;
        $payload = [
            'iss' => $ctx['client_id'],
            'aud' => $ctx['platform_issuer'],
            'iat' => $iat,
            'exp' => $iat + 600,
            'nonce' => $ctx['nonce'],
            'https://purl.imsglobal.org/spec/lti/claim/message_type' => 'LtiDeepLinkingResponse',
            'https://purl.imsglobal.org/spec/lti/claim/version' => '1.3.0',
            'https://purl.imsglobal.org/spec/lti/claim/deployment_id' => $ctx['deployment_id'],
            'https://purl.imsglobal.org/spec/lti-dl/claim/content_items' => $items,
        ];
        if (isset($ctx['data'])) {
            $payload['https://purl.imsglobal.org/spec/lti-dl/claim/data'] = $ctx['data'];
        }
        return $payload;
    }
}
