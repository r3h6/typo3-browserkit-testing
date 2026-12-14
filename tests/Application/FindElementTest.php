<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use R3H6\Typo3BrowserkitTesting\Client\AnonymousVisitor;
use R3H6\Typo3BrowserkitTesting\WebTestCase;

class FindElementTest extends WebTestCase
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
    public function clickButtonByTextThatIsNoValidCssSelector(): void
    {
        $I = new AnonymousVisitor();
        $I->amOnPage('/page2');
        $I->fillField('#lookup-message', 'Hello');

        $I->click('Send!');

        $I->see('Submissions: 1', '.counter-result');
        $I->see('Message: Hello', '.counter-result');
    }

    #[Test]
    public function findElementByLabelTextWithParentheses(): void
    {
        $client = $this->createClient();
        $client->request('GET', '/page2');

        $nodes = $client->findElement('E-Mail (optional)');

        self::assertSame('label', $nodes->nodeName());
        self::assertSame('lookup-message', $nodes->attr('for'));
    }

    #[Test]
    public function findElementByLabelTextWithQuotes(): void
    {
        $client = $this->createClient();
        $client->request('GET', '/page2');

        $nodes = $client->findElement('Quote "it\'s"');

        self::assertSame('label', $nodes->nodeName());
        self::assertSame('lookup-quote', $nodes->attr('for'));
    }

    #[Test]
    public function findTextareaByNameWithDoubleQuote(): void
    {
        $client = $this->createClient();
        $client->request('GET', '/page2');

        $nodes = $client->findElement('quote"field');

        self::assertSame('textarea', $nodes->nodeName());
        self::assertSame('lookup-quote', $nodes->attr('id'));
    }
}
