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
        description: 'Lists the migration sources detected on the repository (doctrine, ibexa_doctrine, ibexa_migrations, kaliop) with the number of migrations per status.',
        annotations: new ToolAnnotations(title: 'List migration sources', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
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
        description: 'Lists the migrations of one source (name, status, description, target version, executed at, execution time, path), with optional filters and pagination. Does not return error messages: use get_migration for those.',
        annotations: new ToolAnnotations(title: 'List migrations', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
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
        description: 'Returns the details of one migration, including the Kaliop execution error message when there is one.',
        annotations: new ToolAnnotations(title: 'Get migration', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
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
