<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\Test;
use R3H6\Typo3BrowserkitTesting\Client\AnonymousVisitor;
use R3H6\Typo3BrowserkitTesting\WebTestCase;

class GrabTest extends WebTestCase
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
    }

    #[Test]
    public function grabTextFromReturnsNormalizedTextOfFirstMatch(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        self::assertSame('Alpha', $I->grabTextFrom('.counter-items li'));
        self::assertStringStartsWith('Submissions: 0 Message:', $I->grabTextFrom('.counter-result'));
    }

    #[Test]
    public function grabTextFromAcceptsXPath(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        self::assertSame('Beta', $I->grabTextFrom('//ul[@class="counter-items"]/li[2]'));
    }

    #[Test]
    public function grabTextFromAcceptsRegex(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        self::assertSame('0', $I->grabTextFrom('/Submissions: (\d+)/'));
        self::assertSame('<li>Gamma</li>', $I->grabTextFrom('/<li>Gamma<\/li>/'));
    }

    #[Test]
    public function grabTextFromFailsIfNothingMatches(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('.does-not-exist');
        $I->grabTextFrom('.does-not-exist');
    }

    #[Test]
    public function grabTextFromFailsIfRegexDoesNotMatch(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $this->expectException(AssertionFailedError::class);
        $I->grabTextFrom('/Nothing like this (\d+)/');
    }

    #[Test]
    public function grabAttributeFromReturnsAttributeOfFirstMatch(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        self::assertSame('lookup-message', $I->grabAttributeFrom('#lookup-form label', 'for'));
        self::assertSame('checkbox', $I->grabAttributeFrom('#option-beta', 'type'));
    }

    #[Test]
    public function grabAttributeFromReturnsNullForMissingAttribute(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        self::assertNull($I->grabAttributeFrom('#option-alpha', 'checked'));
    }

    #[Test]
    public function grabAttributeFromFailsIfNothingMatches(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('#does-not-exist');
        $I->grabAttributeFrom('#does-not-exist', 'id');
    }

    #[Test]
    public function grabFromCurrentUrlReturnsPathAndQuery(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2?foo=bar');

        self::assertSame('/page2?foo=bar', $I->grabFromCurrentUrl());
    }

    #[Test]
    public function grabFromCurrentUrlReturnsFirstCaptureGroup(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2?foo=bar');

        self::assertSame('2', $I->grabFromCurrentUrl('~/page(\d+)~'));
    }

    #[Test]
    public function grabFromCurrentUrlFailsIfRegexDoesNotMatch(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $this->expectException(AssertionFailedError::class);
        $I->grabFromCurrentUrl('~/user/(\d+)~');
    }

    #[Test]
    public function grabFromCurrentUrlFailsIfRegexHasNoCaptureGroup(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $this->expectException(AssertionFailedError::class);
        $I->grabFromCurrentUrl('~/page\d+~');
    }

    #[Test]
    public function grabValueFromReturnsValueOfTextField(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');
        $I->fillField('#counter-message', 'Hello');

        self::assertSame('Hello', $I->grabValueFrom('#counter-message'));
        self::assertSame('Hello', $I->grabValueFrom('Message'));
        self::assertSame('', $I->grabValueFrom('Wrapped note'));
    }

    #[Test]
    public function grabValueFromReturnsValueOfTextarea(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');
        $I->fillField('quote"field', 'Some quote');

        self::assertSame('Some quote', $I->grabValueFrom('quote"field'));
    }

    #[Test]
    public function grabValueFromReturnsSelectedOptionValue(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        self::assertSame('', $I->grabValueFrom('Favourite color'));

        $I->fillField('Favourite color', 'green');

        self::assertSame('green', $I->grabValueFrom('Favourite color'));
    }

    #[Test]
    public function grabValueFromReturnsCheckedValues(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        self::assertSame('blue', $I->grabValueFrom('tx_exampleextension_counter[color]'));
        self::assertSame(['beta'], $I->grabValueFrom('tx_exampleextension_counter[options][]'));
    }

    #[Test]
    public function grabValueFromFailsIfNothingMatches(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('#does-not-exist');
        $I->grabValueFrom('#does-not-exist');
    }

    #[Test]
    public function grabValueFromFailsForNonFormElement(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $this->expectException(AssertionFailedError::class);
        $I->grabValueFrom('.counter-items');
    }
}
