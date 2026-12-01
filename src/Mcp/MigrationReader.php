<?php

declare(strict_types=1);

namespace CodeRhapsodie\IbexaMigrationUiBundle\Mcp;

use CodeRhapsodie\IbexaMigrationUiBundle\Migration\MigrationCriteria;
use CodeRhapsodie\IbexaMigrationUiBundle\Migration\MigrationEntry;
use CodeRhapsodie\IbexaMigrationUiBundle\Migration\MigrationStatus;
use CodeRhapsodie\IbexaMigrationUiBundle\Migration\Source\MigrationSourceInterface;
use CodeRhapsodie\IbexaMigrationUiBundle\Migration\Source\PendingMigrationSourceInterface;
use InvalidArgumentException;

/**
 * Read-only, framework-agnostic view of the migration sources, as plain arrays for MCP tools.
 */
final class MigrationReader
{
    public const MAX_PER_PAGE = 100;
    public const DEFAULT_PER_PAGE = 25;
    public const MAX_ERROR_LENGTH = 2000;
    public const MAX_PATH_LENGTH = 500;
    public const MAX_DESCRIPTION_LENGTH = 500;

    /** @param iterable<MigrationSourceInterface> $sources */
    public function __construct(private readonly iterable $sources)
    {
    }

    /** @return list<array{source: string, label: string, counts: array<string, int>}> */
    public function listSources(): array
    {
        $result = [];
        foreach ($this->availableSources() as $source) {
            $result[] = [
                'source' => $source->getIdentifier(),
                'label' => $source->getLabel(),
                'counts' => $source->countByStatus(),
            ];
        }

        return $result;
    }

    /**
     * @return array{source: string, total: int, page: int, per_page: int, migrations: list<array<string, mixed>>}
     */
    public function listMigrations(string $source, ?string $status = null, ?string $search = null, int $page = 1, int $perPage = self::DEFAULT_PER_PAGE): array
    {
        $current = $this->getSource($source);
        $statusEnum = $status !== null && $status !== '' ? MigrationStatus::tryFrom($status) : null;
        if ($status !== null && $status !== '' && $statusEnum === null) {
            throw new InvalidArgumentException(\sprintf('Unknown status "%s". Allowed: %s.', $status, implode(', ', array_column(MigrationStatus::cases(), 'value'))));
        }
        if ($statusEnum !== null && !$this->supportsStatus($current, $statusEnum)) {
            throw new InvalidArgumentException(\sprintf('Source "%s" does not support the status "%s".', $source, $statusEnum->value));
        }

        $page = max(1, $page);
        $perPage = min(self::MAX_PER_PAGE, max(1, $perPage));
        $search = $search !== null ? trim($search) : null;

        $result = $current->search(new MigrationCriteria(
            $search !== '' ? $search : null,
            $statusEnum,
            ($page - 1) * $perPage,
            $perPage,
        ));

        return [
            'source' => $current->getIdentifier(),
            'total' => $result->total,
            'page' => $page,
            'per_page' => $perPage,
            'migrations' => array_map(fn (MigrationEntry $e): array => $this->normalize($e, false), $result->entries),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getMigration(string $source, string $name): ?array
    {
        $current = $this->getSource($source);
        $page = $current->search(new MigrationCriteria($name, null, 0, self::MAX_PER_PAGE));
        foreach ($page->entries as $entry) {
            if ($entry->name === $name) {
                return $this->normalize($entry, true);
            }
        }

        return null;
    }

    /** @return array<string, MigrationSourceInterface> */
    private function availableSources(): array
    {
        $sources = [];
        foreach ($this->sources as $source) {
            if ($source->isAvailable()) {
                $sources[$source->getIdentifier()] = $source;
            }
        }

        return $sources;
    }

    private function getSource(string $identifier): MigrationSourceInterface
    {
        $sources = $this->availableSources();

        return $sources[$identifier] ?? throw new InvalidArgumentException(\sprintf('Unknown or unavailable source "%s". Available: %s.', $identifier, implode(', ', array_keys($sources)) ?: 'none'));
    }

    private function supportsStatus(MigrationSourceInterface $source, MigrationStatus $status): bool
    {
        if ($source->getIdentifier() === 'kaliop') {
            return true;
        }

        return $source instanceof PendingMigrationSourceInterface && \in_array($status, [MigrationStatus::Done, MigrationStatus::Todo], true);
    }

    /** @return array<string, mixed> */
    private function normalize(MigrationEntry $entry, bool $detailed): array
    {
        $data = [
            'name' => $entry->name,
            'status' => $entry->status->value,
            'description' => self::truncate($entry->description, self::MAX_DESCRIPTION_LENGTH),
            'target_version' => $entry->targetVersion,
            'executed_at' => $entry->executedAt?->format(\DATE_ATOM),
            'execution_time' => $entry->executionTime,
            'path' => self::truncate($entry->path, self::MAX_PATH_LENGTH),
            'has_error' => $entry->error !== null && $entry->error !== '',
        ];
        // The (potentially long) error is only returned by get_migration.
        if ($detailed) {
            $data['error'] = self::truncate($entry->error, self::MAX_ERROR_LENGTH);
        }

        return $data;
    }

    private static function truncate(?string $value, int $max): ?string
    {
        if ($value === null || mb_strlen($value) <= $max) {
            return $value;
        }

        return mb_substr($value, 0, $max) . '…';
    }
}
