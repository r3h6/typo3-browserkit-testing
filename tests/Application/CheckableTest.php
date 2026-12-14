<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use R3H6\Typo3BrowserkitTesting\Client\AnonymousVisitor;
use R3H6\Typo3BrowserkitTesting\WebTestCase;

class CheckableTest extends WebTestCase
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
    public function clickUncheckedCheckboxSubmitsIt(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $I->click('#option-alpha');
        $I->submitForm('#checkable-form', [], 'Save');

        $I->see('Options: [alpha,beta]', '.counter-result');
    }

    #[Test]
    public function clickCheckboxTwiceDoesNotSubmitIt(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $I->click('#option-alpha');
        $I->click('#option-alpha');
        $I->submitForm('#checkable-form', [], 'Save');

        $I->see('Options: [beta]', '.counter-result');
    }

    #[Test]
    public function clickCheckedCheckboxUnchecksIt(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $I->click('#option-beta');
        $I->submitForm('#checkable-form', [], 'Save');

        $I->see('Options: []', '.counter-result');
    }

    #[Test]
    public function clickRadioUnchecksOtherRadiosOfSameGroup(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $I->click('#color-green');
        $I->submitForm('#checkable-form', [], 'Save');

        $I->see('Color: [green]', '.counter-result');
    }

    #[Test]
    public function clickWrappingLabelTogglesItsCheckbox(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $I->click('Option wrapped');
        $I->submitForm('#checkable-form', [], 'Save');

        $I->see('Options: [beta,wrapped]', '.counter-result');
    }
}
