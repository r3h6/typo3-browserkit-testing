<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use R3H6\Typo3BrowserkitTesting\Client\AnonymousVisitor;
use R3H6\Typo3BrowserkitTesting\WebTestCase;
use TYPO3\CMS\Core\Mail\TransportFactory;

class MailerAssertionsSpoolTest extends WebTestCase
{
    protected bool $autoConfigure = false;
    protected array $coreExtensionsToLoad = [
        'fluid_styled_content',
    ];
    protected array $testExtensionsToLoad = [
        'typo3conf/ext/example_extension',
    ];
    protected array $configurationToUseInTestInstance = [
        'MAIL' => [
            // A file spool is used, as the destructor of the MemorySpool singleton flushes the queue
            // via GeneralUtility::makeInstance(MailerInterface::class) at an unpredictable point in time.
            'transport_spool_type' => TransportFactory::SPOOL_FILE,
            'transport_spool_filepath' => 'typo3temp/var/spool',
        ],
    ];

    public function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/webtestcase_mail.csv');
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
    }

    #[Test]
    public function spooledEmailIsQueued(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');
        $I->see('mail_sent');

        // Like in Symfony, assertEmailCount() only counts emails that are not queued
        self::assertEmailCount(0);
        self::assertQueuedEmailCount(1);
        self::assertCount(1, self::getMailerMessages());
        $event = self::getMailerEvent();
        self::assertNotNull($event);
        self::assertEmailIsQueued($event);
    }

    #[Test]
    public function spooledEmailIsRecordedWithRealTransportName(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        self::assertQueuedEmailCount(1, 'null://');
        self::assertQueuedEmailCount(0, 'smtp://');
        self::assertCount(1, self::getMailerEvents('null://'));
        self::assertCount(0, self::getMailerEvents('FileSpool'));
    }
}
