<?php

declare(strict_types=1);

namespace CodeRhapsodie\IbexaMigrationUiBundle\Tests\Mcp;

use CodeRhapsodie\IbexaMigrationUiBundle\Mcp\MigrationReader;
use CodeRhapsodie\IbexaMigrationUiBundle\Migration\Source\KaliopMigrationSource;
use CodeRhapsodie\IbexaMigrationUiBundle\Tests\Migration\Source\DatabaseTestCase;
use InvalidArgumentException;

final class MigrationReaderTest extends DatabaseTestCase
{
    private MigrationReader $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection->executeStatement('CREATE TABLE kaliop_migrations (migration VARCHAR(255), path VARCHAR(4000), md5 VARCHAR(32), execution_date INTEGER, status INTEGER, execution_error VARCHAR(4000))');
        $this->connection->executeStatement('INSERT INTO kaliop_migrations VALUES (?,?,?,?,?,?)', ['a.yml', '/p/a.yml', 'x', 1760000000, 2, null]);
        $this->connection->executeStatement('INSERT INTO kaliop_migrations VALUES (?,?,?,?,?,?)', ['b.yml', '/p/b.yml', 'x', 1760000100, 3, str_repeat('e', 5000)]);
        $this->reader = new MigrationReader([new KaliopMigrationSource($this->connection, 'kaliop_migrations', true)]);
    }

    public function testListSources(): void
    {
        $sources = $this->reader->listSources();
        self::assertSame('kaliop', $sources[0]['source']);
        self::assertSame(1, $sources[0]['counts']['failed']);
    }

    public function testListFiltersByStatusWithoutErrorBody(): void
    {
        $result = $this->reader->listMigrations('kaliop', 'failed');
        self::assertSame(1, $result['total']);
        self::assertSame('b.yml', $result['migrations'][0]['name']);
        self::assertTrue($result['migrations'][0]['has_error']);
        self::assertArrayNotHasKey('error', $result['migrations'][0]);
    }

    public function testPerPageIsBounded(): void
    {
        self::assertSame(MigrationReader::MAX_PER_PAGE, $this->reader->listMigrations('kaliop', null, null, 1, 10000)['per_page']);
    }

    public function testGetMigrationTruncatesError(): void
    {
        $migration = $this->reader->getMigration('kaliop', 'b.yml');
        self::assertNotNull($migration);
        self::assertSame(MigrationReader::MAX_ERROR_LENGTH + 1, mb_strlen((string) $migration['error']));
        self::assertNull($this->reader->getMigration('kaliop', 'nope.yml'));
    }

    public function testUnknownSourceOrStatusIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->reader->listMigrations('nope');
    }

    public function testUnknownStatusIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->reader->listMigrations('kaliop', 'bogus');
    }
}
