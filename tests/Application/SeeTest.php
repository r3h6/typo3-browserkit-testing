<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\ExpectationFailedException;
use R3H6\Typo3BrowserkitTesting\Client\AnonymousVisitor;
use R3H6\Typo3BrowserkitTesting\WebTestCase;

class SeeTest extends WebTestCase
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
    public function seeFindsTextInLaterMatchingElement(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $I->see('Gamma', '.counter-items li');
    }

    #[Test]
    public function dontSeePassesWhenNoMatchingElementContainsText(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $I->dontSee('Delta', '.counter-items li');
    }

    #[Test]
    public function dontSeeFailsWhenTextIsInLaterMatchingElement(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $this->expectException(ExpectationFailedException::class);
        $I->dontSee('Gamma', '.counter-items li');
    }
}
