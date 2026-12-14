<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use R3H6\Typo3BrowserkitTesting\Client\AnonymousVisitor;
use R3H6\Typo3BrowserkitTesting\WebTestCase;

class FillFieldTest extends WebTestCase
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
    public function fillFieldByLabelWithForAttribute(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $I->fillField('E-Mail (optional)', 'hello@example.com');
        $I->click('Send!');

        $I->see('Message: hello@example.com', '.counter-result');
    }

    #[Test]
    public function fillFieldByWrappingLabel(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $I->fillField('Wrapped note', 'Wrapped');
        $I->click('Apply');

        $I->see('Message: Wrapped', '.counter-result');
    }

    #[Test]
    public function fillFieldByLabelOfSelectWithSpecialCharacterId(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $I->fillField('Favourite color', 'Green');
        $I->click('Apply');

        $I->see('Color: [green]', '.counter-result');
    }
}
