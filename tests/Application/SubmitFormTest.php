<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use R3H6\Typo3BrowserkitTesting\Client\AnonymousVisitor;
use R3H6\Typo3BrowserkitTesting\WebTestCase;

class SubmitFormTest extends WebTestCase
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
    public function submitFormWithoutButtonSubmitsOnce(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');
        $I->see('Submissions: 0', '.counter-result');

        $I->submitForm('#counter-form', ['tx_exampleextension_counter[message]' => 'Hello']);

        $I->see('Submissions: 1', '.counter-result');
        $I->see('Message: Hello', '.counter-result');
    }

    #[Test]
    public function submitFormWithButtonSubmitsOnce(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');
        $I->see('Submissions: 0', '.counter-result');

        $I->submitForm('#counter-form', ['tx_exampleextension_counter[message]' => 'Hello'], 'Send');

        $I->see('Submissions: 1', '.counter-result');
        $I->see('Message: Hello', '.counter-result');
    }
}
