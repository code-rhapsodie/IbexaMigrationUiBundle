<?php

declare(strict_types=1);

namespace CodeRhapsodie\IbexaMigrationUiBundle\Mcp;

use Ibexa\Contracts\Mcp\Attribute\McpTool;
use Ibexa\Contracts\Mcp\McpCapabilityInterface;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use InvalidArgumentException;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Read-only MCP tools exposing the migration information of the admin page.
 * Requires ibexa/mcp (Ibexa 5.0). Add this class to the "tools" list of an MCP server.
 */
final class MigrationTools implements McpCapabilityInterface
{
    public function __construct(
        private readonly MigrationReader $reader,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @return array{sources: list<array{source: string, label: string, counts: array<string, int>}>}
     */
    #[McpTool(
        name: 'list_migration_sources',
        title: 'List migration sources',
        description: 'Start here for any question about the state of database or content-model updates: which migrations have been applied, which are still pending (todo), and which failed or are stuck. Returns, for each migration source, the number of migrations per status: doctrine (application DB schema), ibexa_doctrine (Ibexa DB schema), ibexa_migrations (Ibexa YAML content/content-type migrations), kaliop (legacy format). Reads the database of the environment this MCP server runs on; the response includes an `environment` block saying which one. Next: list_migrations for the list, get_migration for error details.',
        annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
    )]
    public function listMigrationSources(): array
    {
        $this->denyUnlessGranted();

        $sources = $this->reader->listSources();
        foreach ($sources as &$source) {
            $source['label'] = $this->translator->trans($source['label'], [], 'ibexa_migration_ui');
        }

        return ['sources' => $sources];
    }

    /**
     * @param string      $source  Source identifier, as returned by list_migration_sources
     * @param string|null $status  Optional status filter: todo, started, done, failed, skipped, partially_done, suspended (kaliop); done/todo for sources with pending detection
     * @param string|null $search  Optional text searched in name, path and description
     * @param int         $page    Page number, starting at 1
     * @param int         $perPage Page size (max 100)
     *
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'list_migrations',
        title: 'List migrations',
        description: 'Lists the migrations of one source (from list_migration_sources) with name, status, description, target version, execution date, execution time and path. Use `status` (todo, done, failed, started, skipped, partially_done, suspended) to answer "what is pending?" or "what failed?", and `search` to find one by name. Paginated (max 100 per page). Error messages are not included: call get_migration for those. The `has_error` flag tells you when it is worth doing so.',
        annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
    )]
    public function listMigrations(string $source, ?string $status = null, ?string $search = null, int $page = 1, int $perPage = MigrationReader::DEFAULT_PER_PAGE): array
    {
        $this->denyUnlessGranted();

        try {
            return $this->reader->listMigrations($source, $status, $search, $page, $perPage);
        } catch (InvalidArgumentException $e) {
            throw new ToolCallException($e->getMessage(), 0, $e);
        }
    }

    /**
     * @param string $source Source identifier, as returned by list_migration_sources
     * @param string $name   Exact migration name (version, class or file name)
     *
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'get_migration',
        title: 'Get migration',
        description: 'Returns the details of one migration identified by its exact name (as given by list_migrations), including the Kaliop execution error message, truncated to 2000 characters, when there is one. Use it to diagnose a migration reported as failed or started.',
        annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
    )]
    public function getMigration(string $source, string $name): array
    {
        $this->denyUnlessGranted();

        try {
            $migration = $this->reader->getMigration($source, $name);
        } catch (InvalidArgumentException $e) {
            throw new ToolCallException($e->getMessage(), 0, $e);
        }

        return $migration
            ?? throw new ToolCallException(\sprintf('Migration "%s" not found in source "%s".', $name, $source));
    }

    private function denyUnlessGranted(): void
    {
        if (!$this->authorizationChecker->isGranted(new Attribute('migration_ui', 'view'))) {
            throw new ToolCallException('You are not allowed to view migrations (policy migration_ui/view).');
        }
    }
}
