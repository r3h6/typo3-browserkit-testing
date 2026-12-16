<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\Test;
use R3H6\Typo3BrowserkitTesting\Client\AnonymousVisitor;
use R3H6\Typo3BrowserkitTesting\WebTestCase;

class SelectOptionTest extends WebTestCase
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
    public function selectOptionByLabelAndOptionText(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $I->selectOption('Favourite color', 'Green');
        $I->submitForm('#label-form', [], 'Apply');

        $I->see('Color: [green]', '.counter-result');
    }

    #[Test]
    public function selectOptionByCssAndOptionValueReplacesPreviousSelection(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $I->selectOption('select[name="tx_exampleextension_counter[color]"]', 'green');
        $I->selectOption('select[name="tx_exampleextension_counter[color]"]', 'red');
        $I->submitForm('#label-form', [], 'Apply');

        $I->see('Color: [red]', '.counter-result');
    }

    #[Test]
    public function selectOptionSelectsExactlyTheGivenOptionsOfMultiSelect(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $I->selectOption('Topics', ['news', 'Jobs']);
        $I->submitForm('#topics-form', [], 'Filter');

        $I->see('Topics: [news,jobs]', '.counter-result');
    }

    #[Test]
    public function selectOptionChecksRadioByValueAndUnchecksItsGroup(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $I->selectOption('tx_exampleextension_counter[color]', 'green');
        $I->submitForm('#checkable-form', [], 'Save');

        $I->see('Color: [green]', '.counter-result');
    }

    #[Test]
    public function selectOptionChecksRadioByLabelText(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $I->selectOption('#color-blue', 'Paint it red');
        $I->submitForm('#checkable-form', [], 'Save');

        $I->see('Color: [red]', '.counter-result');
    }

    #[Test]
    public function selectOptionFailsForUnknownOption(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Purple');
        $I->selectOption('Favourite color', 'Purple');
    }

    #[Test]
    public function selectOptionFailsForUnknownField(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('No such field');
        $I->selectOption('No such field', 'Green');
    }

    #[Test]
    public function selectOptionFailsForArrayOnSingleSelect(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('multiple');
        $I->selectOption('Favourite color', ['red', 'green']);
    }
}
