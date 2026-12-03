<?php

/**
 * SEO module for Craft CMS 5.x
 *
 * @see      https://www.xmmedia.com
 *
 * @copyright Copyright (c) 2026 XM Media Inc.
 */

declare(strict_types=1);

namespace modules\seomodule\mcp;

use craft\db\ActiveQuery;
use craft\mcp\attributes\RequiresPermission;
use ether\seo\records\RedirectRecord;
use ether\seo\Seo;
use ether\seo\services\RedirectsService;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;

/**
 * Craft MCP tools for the SEO plugin's redirects, which live in its own table rather than
 * project config, so they change the database of the environment the server runs in.
 */
class Redirects
{
    private const string URI_DESCRIPTION = 'The path to redirect from, without the domain, e.g. `old-page` or `blog/2020/post?id=1`. A regex is allowed, e.g. `blog/([0-9]{4})/(.*)`, with its groups used in `to` as $1, $2.';

    private const string TO_DESCRIPTION = 'Where to redirect to: a path on the site (e.g. `new-page`, or `news/$2` with regex groups) or a full URL.';

    private const string SITE_DESCRIPTION = 'The site ID the redirect applies to, or null for all sites.';

    private const array TYPES = ['301', '302'];

    private const int DEFAULT_LIMIT = 100;

    private const int MAX_LIMIT = 500;

    private const array ATTRIBUTES_SCHEMA = [
        'uri' => ['type' => 'string', 'minLength' => 1, 'description' => self::URI_DESCRIPTION],
        'to' => ['type' => 'string', 'minLength' => 1, 'description' => self::TO_DESCRIPTION],
        'type' => ['type' => 'string', 'enum' => self::TYPES, 'description' => '301 (permanent) or 302 (temporary).'],
        'siteId' => ['type' => ['integer', 'null'], 'description' => self::SITE_DESCRIPTION],
    ];

    /**
     * @return array{count: int, limit: int, offset: int, nextOffset: int|null, redirects: list<array{id: int, order: int, uri: string, to: string, type: string, siteId: int|null}>}
     */
    #[McpTool(
        name: 'seo_redirects_list',
        description: 'Lists the SEO plugin’s redirects, in the order they’re checked: when a request 404s, the first redirect matching its path wins. Redirects for all sites (siteId null) and the current site’s are checked together.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission('manageRedirects')]
    public function list(
        #[Schema(description: 'Only redirects whose `uri` or `to` contains this text (case-insensitive).')]
        ?string $search = null,
        #[Schema(description: 'Only redirects for this site ID, plus those for all sites.')]
        ?int $siteId = null,
        #[Schema(description: 'Number of redirects to skip.', minimum: 0)]
        int $offset = 0,
        #[Schema(description: 'Maximum number of redirects to return.', minimum: 1, maximum: self::MAX_LIMIT)]
        int $limit = self::DEFAULT_LIMIT,
    ): array {
        $query = RedirectRecord::find()->orderBy(['order' => \SORT_ASC, 'id' => \SORT_ASC]);

        if (null !== $search && '' !== $search) {
            $query->andWhere(['or', ['like', 'uri', $search], ['like', 'to', $search]]);
        }

        if (null !== $siteId) {
            $query->andWhere(['or', ['siteId' => null], ['siteId' => $siteId]]);
        }

        // one extra row shows whether there's another page
        $records = $query->offset($offset)->limit($limit + 1)->all();
        $redirects = array_map($this->serialise(...), \array_slice($records, 0, $limit));

        return [
            'count' => \count($redirects),
            'limit' => $limit,
            'offset' => $offset,
            'nextOffset' => \count($records) > $limit ? $offset + $limit : null,
            'redirects' => $redirects,
        ];
    }

    /**
     * @return array{redirect: array{id: int, order: int, uri: string, to: string, type: string, siteId: int|null}}
     */
    #[McpTool(
        name: 'seo_redirects_create',
        description: 'Adds a redirect to the end of the SEO plugin’s redirects for its site. Redirects only apply to requests that would otherwise 404, so a redirect from a live page has no effect.',
    )]
    #[RequiresPermission('manageRedirects')]
    public function create(
        #[Schema(description: self::URI_DESCRIPTION, minLength: 1)]
        string $uri,
        #[Schema(description: self::TO_DESCRIPTION, minLength: 1)]
        string $to,
        #[Schema(description: '301 (permanent) or 302 (temporary).', enum: self::TYPES)]
        string $type = '301',
        #[Schema(description: self::SITE_DESCRIPTION)]
        ?int $siteId = null,
    ): array {
        $this->assertSite($siteId);

        $order = (int) RedirectRecord::find()->where(['siteId' => $siteId])->count();
        $result = $this->service()->save($order, trim($uri), trim($to), $type, $siteId);

        return ['redirect' => $this->serialise($this->findRecord($this->savedId($result)))];
    }

    /**
     * @param array{uri?: string, to?: string, type?: string, siteId?: int|null} $attributes
     *
     * @return array{redirect: array{id: int, order: int, uri: string, to: string, type: string, siteId: int|null}}
     */
    #[McpTool(
        name: 'seo_redirects_update',
        description: 'Updates an SEO plugin redirect, found by its id or current uri. Only the attributes given are changed.',
        annotations: new ToolAnnotations(destructiveHint: true),
    )]
    #[RequiresPermission('manageRedirects')]
    public function update(
        ?int $id = null,
        #[Schema(description: 'The redirect’s current uri, as an alternative to id.')]
        ?string $uri = null,
        #[Schema(
            type: 'object',
            description: 'The values to change.',
            properties: self::ATTRIBUTES_SCHEMA,
            additionalProperties: false,
        )]
        array $attributes = [],
    ): array {
        $record = $this->find($id, $uri);

        $newUri = isset($attributes['uri']) ? trim($attributes['uri']) : $record->uri;
        $siteId = \array_key_exists('siteId', $attributes) ? $attributes['siteId'] : $record->siteId;
        $this->assertSite($siteId);

        // the plugin only checks for a duplicate when adding a redirect
        $duplicate = $this->findByUri($newUri)
            ->andWhere(['siteId' => $siteId])
            ->andWhere(['not', ['id' => $record->id]])
            ->exists();

        if ($duplicate) {
            throw new ToolCallException('A redirect with that URI already exists for that site.');
        }

        $result = $this->service()->save(
            $record->order,
            $newUri,
            isset($attributes['to']) ? trim($attributes['to']) : $record->to,
            $attributes['type'] ?? $record->type,
            $siteId,
            $record->id,
        );

        return ['redirect' => $this->serialise($this->findRecord($this->savedId($result)))];
    }

    /**
     * @return array{deleted: true}
     */
    #[McpTool(
        name: 'seo_redirects_delete',
        description: 'Deletes an SEO plugin redirect, found by its id or uri. This can’t be undone.',
        annotations: new ToolAnnotations(destructiveHint: true),
    )]
    #[RequiresPermission('manageRedirects')]
    public function delete(
        ?int $id = null,
        #[Schema(description: 'The redirect’s uri, as an alternative to id.')]
        ?string $uri = null,
    ): array {
        $record = $this->find($id, $uri);

        if ($error = $this->service()->delete($record->id)) {
            throw new ToolCallException($error);
        }

        return ['deleted' => true];
    }

    private function service(): RedirectsService
    {
        return Seo::$i->redirects;
    }

    private function find(?int $id, ?string $uri): RedirectRecord
    {
        if ((null === $id) === (null === $uri)) {
            throw new ToolCallException('Provide exactly one of: id, uri.');
        }

        if (null !== $id) {
            return $this->findRecord($id);
        }

        $records = $this->findByUri(trim($uri))->all();

        if ([] === $records) {
            throw new ToolCallException("No redirect has the uri `{$uri}`. Call seo_redirects_list to find it.");
        }

        // the same uri can have a redirect for all sites & one for each site
        if (\count($records) > 1) {
            $matches = array_map(
                static fn (RedirectRecord $record): string => \sprintf('%d (siteId %s)', $record->id, $record->siteId ?? 'null'),
                $records,
            );

            throw new ToolCallException('More than one redirect has that uri. Use its id instead: '.implode(', ', $matches).'.');
        }

        return $records[0];
    }

    /**
     * Matches the uri case-sensitively, as the plugin does.
     */
    private function findByUri(string $uri): ActiveQuery
    {
        $binary = \Craft::$app->getDb()->getIsMysql() ? 'BINARY ' : '';

        return RedirectRecord::find()->where($binary.'[[uri]]=:uri', ['uri' => $uri]);
    }

    private function findRecord(int $id): RedirectRecord
    {
        $record = RedirectRecord::findOne(['id' => $id]);

        if (!$record instanceof RedirectRecord) {
            throw new ToolCallException("Redirect {$id} not found. Call seo_redirects_list for the IDs.");
        }

        return $record;
    }

    private function assertSite(?int $siteId): void
    {
        if (null !== $siteId && null === \Craft::$app->getSites()->getSiteById($siteId, true)) {
            throw new ToolCallException("Site {$siteId} not found.");
        }
    }

    /**
     * The plugin's save() returns the ID, or an error message or array of validation errors.
     *
     * @param array<string, string[]>|int|string $result
     */
    private function savedId(array|int|string $result): int
    {
        if (\is_int($result) || (\is_string($result) && ctype_digit($result))) {
            return (int) $result;
        }

        if (\is_array($result)) {
            $result = implode(' ', array_merge(...array_values($result)));
        }

        throw new ToolCallException($result);
    }

    /**
     * @return array{id: int, order: int, uri: string, to: string, type: string, siteId: int|null}
     */
    private function serialise(RedirectRecord $record): array
    {
        return [
            'id' => (int) $record->id,
            'order' => (int) $record->order,
            'uri' => $record->uri,
            'to' => $record->to,
            'type' => (string) ($record->type ?: '301'),
            'siteId' => null !== $record->siteId ? (int) $record->siteId : null,
        ];
    }
}
