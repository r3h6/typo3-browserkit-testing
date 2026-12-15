<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use R3H6\Typo3BrowserkitTesting\Client\AnonymousVisitor;
use R3H6\Typo3BrowserkitTesting\WebTestCase;

class MailerAssertionsTest extends WebTestCase
{
    protected bool $autoConfigure = false;
    protected array $coreExtensionsToLoad = [
        'fluid_styled_content',
    ];
    protected array $testExtensionsToLoad = [
        'typo3conf/ext/example_extension',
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
    public function noEmailIsRecordedWithoutRequest(): void
    {
        self::assertEmailCount(0);
        self::assertNull(self::getMailerEvent());
    }

    #[Test]
    public function sentEmailIsCountedAndNotQueued(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');
        $I->see('mail_sent');

        self::assertEmailCount(1);
        self::assertQueuedEmailCount(0);
        $event = self::getMailerEvent();
        self::assertNotNull($event);
        self::assertEmailIsNotQueued($event);
    }

    #[Test]
    public function emailCanBeFilteredByTransportName(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        self::assertEmailCount(1, 'null://');
        self::assertEmailCount(0, 'smtp://');
        self::assertCount(1, self::getMailerEvents('null://'));
        self::assertNotNull(self::getMailerMessage(0, 'null://'));
        self::assertNull(self::getMailerMessage(0, 'smtp://'));
    }

    #[Test]
    public function emailContentCanBeAsserted(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailSubjectContains($email, 'Example mail');
        self::assertEmailSubjectNotContains($email, 'Other subject');
        self::assertEmailHeaderSame($email, 'subject', 'Example mail');
        self::assertEmailHasHeader($email, 'X-Example');
        self::assertEmailHeaderSame($email, 'X-Example', 'foo');
        self::assertEmailNotHasHeader($email, 'X-Missing');
        self::assertEmailAddressContains($email, 'to', 'recipient@example.com');
        self::assertEmailAddressContains($email, 'from', 'sender@example.com');
        self::assertEmailTextBodyContains($email, 'Hello from the example extension');
        self::assertEmailHtmlBodyContains($email, '<p>Hello from the example extension</p>');
        self::assertEmailAttachmentCount($email, 0);
    }
}
