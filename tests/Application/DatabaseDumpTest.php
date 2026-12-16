<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use PHPUnit\Framework\Attributes\Test;
use R3H6\Typo3BrowserkitTesting\WebTestCase;

class DatabaseDumpTest extends WebTestCase
{
    private const PAGE_UID = 4711;

    #[Test]
    public function projectRootIsTheComposerRootPackage(): void
    {
        $projectRoot = (new \ReflectionProperty(WebTestCase::class, 'projectRoot'))->getValue();

        self::assertSame(dirname(__DIR__, 2), $projectRoot);
    }

    #[Test]
    public function patternWithoutMatchesThrows(): void
    {
        $this->typo3DatabaseDump = 'tests/Application/Fixtures/Database/Dump/does-not-exist-*.sql';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(dirname(__DIR__, 2) . '/tests/Application/Fixtures/Database/Dump/does-not-exist-*.sql');

        $this->callSetUpDatabase();
    }

    #[Test]
    public function unsupportedExtensionThrowsBeforeImportingAnything(): void
    {
        $directory = self::getInstancePath() . '/database-dump';
        mkdir($directory);
        copy(__DIR__ . '/Fixtures/Database/databaseDump.csv', $directory . '/a.csv');
        file_put_contents($directory . '/b.txt', '');
        $this->typo3DatabaseDump = $directory . '/*';

        $exception = null;
        try {
            $this->callSetUpDatabase();
        } catch (\RuntimeException $e) {
            $exception = $e;
        }

        self::assertInstanceOf(\RuntimeException::class, $exception);
        self::assertStringContainsString($directory . '/b.txt', $exception->getMessage());
        self::assertFalse($this->pageExists(), 'No file must be imported when the dump set is invalid');
    }

    #[Test]
    public function csvPatternIsImported(): void
    {
        self::assertFalse($this->pageExists(), 'Precondition failed: page ' . self::PAGE_UID . ' already exists');
        $this->typo3DatabaseDump = 'tests/Application/Fixtures/Database/databaseDump.csv';

        $this->callSetUpDatabase();

        self::assertTrue($this->pageExists());
    }

    #[Test]
    public function sqlImportRejectsNonMysqlPlatforms(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/PostgreSQLPlatform.*CSV/');

        $this->callAssertSqlImportSupported(new PostgreSQLPlatform());
    }

    #[Test]
    public function sqlImportAcceptsMysqlAndMariaDbPlatforms(): void
    {
        $this->callAssertSqlImportSupported(new MySQLPlatform());
        $this->callAssertSqlImportSupported(new MariaDBPlatform());

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function missingMysqlBinaryThrows(): void
    {
        $path = getenv('PATH');
        putenv('PATH=/does-not-exist');
        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('"mysql" client binary');

            (new \ReflectionMethod(WebTestCase::class, 'findMysqlBinary'))->invoke($this);
        } finally {
            putenv('PATH=' . $path);
        }
    }

    private function callSetUpDatabase(): void
    {
        (new \ReflectionMethod(WebTestCase::class, 'setUpDatabase'))->invoke($this);
    }

    private function callAssertSqlImportSupported(AbstractPlatform $platform): void
    {
        (new \ReflectionMethod(WebTestCase::class, 'assertSqlImportSupported'))->invoke($this, $platform);
    }

    private function pageExists(): bool
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();
        $count = $queryBuilder
            ->count('uid')
            ->from('pages')
            ->where($queryBuilder->expr()->eq('uid', self::PAGE_UID))
            ->executeQuery()
            ->fetchOne();

        return (int)$count > 0;
    }
}
