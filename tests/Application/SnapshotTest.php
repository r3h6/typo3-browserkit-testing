<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use R3H6\Typo3BrowserkitTesting\Client\AnonymousVisitor;
use R3H6\Typo3BrowserkitTesting\WebTestCase;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class SnapshotTest extends WebTestCase
{
    private const ENV_NAME = 'typo3BrowserkitSnapshots';

    protected bool $autoConfigure = false;
    protected array $coreExtensionsToLoad = [
        'fluid_styled_content',
    ];
    protected array $testExtensionsToLoad = [
        'typo3conf/ext/example_extension',
    ];

    private string|false $originalEnvValue = false;

    public function setUp(): void
    {
        // The env var overrides $createSnapshots, so keep it out of these tests.
        $this->originalEnvValue = getenv(self::ENV_NAME);
        putenv(self::ENV_NAME);

        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/webtestcase_counter.csv');
        $this->setUpSites(1);
        $this->setUpFrontendRootPage(1, [
            'setup' => [
                'EXT:fluid_styled_content/Configuration/TypoScript/setup.typoscript',
            ],
            'constants' => [
                'EXT:fluid_styled_content/Configuration/TypoScript/constants.typoscript',
            ],
        ], [
            'config' => '
                page = PAGE
                page.10 =< styles.content.get
            ',
        ]);
        GeneralUtility::rmdir($this->getSnapshotDirectory(), true);
    }

    protected function tearDown(): void
    {
        putenv($this->originalEnvValue === false ? self::ENV_NAME : self::ENV_NAME . '=' . $this->originalEnvValue);
        parent::tearDown();
    }

    #[Test]
    public function noSnapshotIsWrittenByDefault(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');
        $I->see('Submissions: 0', '.counter-result');

        self::assertSame([], $this->getSnapshotFiles());
    }

    #[Test]
    public function snapshotIsWrittenWhenEnabled(): void
    {
        $this->createSnapshots = true;
        $this->createClient()->request('GET', '/page2');

        $files = $this->getSnapshotFiles();
        self::assertCount(1, $files);
        self::assertStringContainsString('snapshotIsWrittenWhenEnabled', basename($files[0]));
        $snapshot = (string)file_get_contents($files[0]);
        self::assertStringContainsString('- **URI:** http://localhost/page2', $snapshot);
        self::assertStringContainsString('- **Status Code:** 200', $snapshot);
    }

    #[Test]
    public function actorsHonourTheSnapshotSetting(): void
    {
        $this->createSnapshots = true;
        $alice = new AnonymousVisitor();
        $bob = new AnonymousVisitor();

        $alice->amOnPage('/page2');
        $bob->amOnPage('/page2?bob=1');

        $files = $this->getSnapshotFiles();
        self::assertCount(2, $files, 'Each request of each actor writes its own snapshot');
        self::assertStringContainsString('- **URI:** http://localhost/page2' . "\n", (string)file_get_contents($files[0]), 'Snapshots sort in request order');
        self::assertStringContainsString('- **URI:** http://localhost/page2?bob=1', (string)file_get_contents($files[1]), 'Snapshots sort in request order');
    }

    #[Test]
    public function environmentVariableEnablesSnapshots(): void
    {
        putenv(self::ENV_NAME . '=1');
        $this->createClient()->request('GET', '/page2');

        self::assertCount(1, $this->getSnapshotFiles());
    }

    #[Test]
    public function environmentVariableDisablesSnapshots(): void
    {
        $this->createSnapshots = true;
        putenv(self::ENV_NAME . '=0');
        $this->createClient()->request('GET', '/page2');

        self::assertSame([], $this->getSnapshotFiles());
    }

    private function getSnapshotDirectory(): string
    {
        return Environment::getVarPath() . '/typo3-browserkit-testing';
    }

    /**
     * @return list<string>
     */
    private function getSnapshotFiles(): array
    {
        $files = glob($this->getSnapshotDirectory() . '/*.md') ?: [];
        sort($files);
        return $files;
    }
}
