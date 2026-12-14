<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\ExpectationFailedException;
use R3H6\Typo3BrowserkitTesting\WebTestCase;

class BrowserKitAssertionsTest extends WebTestCase
{
    protected bool $autoConfigure = false;
    protected array $coreExtensionsToLoad = [
        'fluid_styled_content',
        'felogin',
    ];
    protected array $testExtensionsToLoad = [
        'typo3conf/ext/example_extension',
    ];

    public function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/pages.csv');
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
    public function assertResponseIsSuccessfulAndStatusCode(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/webtestcase_show.csv');

        $this->createClient()->request('GET', '/page2');

        self::assertResponseIsSuccessful();
        self::assertResponseStatusCodeSame(200);
    }

    #[Test]
    public function assertResponseStatusCodeSameFailsOnOtherStatus(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/webtestcase_httpstatus.csv');

        $this->createClient()->request('GET', '/page2');

        self::assertResponseStatusCodeSame(400);
        $this->expectException(ExpectationFailedException::class);
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function assertResponseHeaders(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/webtestcase_show.csv');

        $this->createClient()->request('GET', '/page2');

        self::assertResponseHasHeader('Content-Type');
        self::assertResponseNotHasHeader('X-Not-Existing');
        self::assertResponseHeaderSame('Content-Type', 'text/html; charset=utf-8');
        self::assertResponseHeaderNotSame('Content-Type', 'application/json');
    }

    #[Test]
    public function assertResponseRedirectsWithAbsoluteLocation(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/webtestcase_redirect.csv');

        $client = $this->createClient();
        $client->followRedirects(false);
        $client->request('GET', '/page2');

        self::assertResponseRedirects();
        self::assertResponseRedirects(null, 303);
        $location = (string)$client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('http://localhost/page2', $location);
        self::assertResponseRedirects($location);
        self::assertResponseRedirects($location, 303);
        self::assertResponseRedirects(substr($location, strlen('http://localhost')), 303);
    }

    #[Test]
    public function redirectKeepsStatusAndHeadersOfExtbaseResponse(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/webtestcase_redirectwithstatus.csv');

        $client = $this->createClient();
        $client->followRedirects(false);
        $client->request('GET', '/page2');

        self::assertResponseRedirects(null, 307);
        self::assertResponseHeaderSame('X-Example', 'foo');
    }

    #[Test]
    public function extbaseResponseHeadersAreAddedToPageResponse(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/webtestcase_header.csv');

        $this->createClient()->request('GET', '/page2');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Example', 'foo');
        self::assertResponseHeaderSame('Content-Type', 'text/html; charset=utf-8');
    }

    #[Test]
    public function assertResponseRedirectsWithRelativeLocation(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/webtestcase_response.csv');

        $client = $this->createClient();
        $client->followRedirects(false);
        $client->request('GET', '/page2');

        $location = (string)$client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('/page2', $location);
        self::assertResponseRedirects($location);
        self::assertResponseRedirects('http://localhost' . $location);
    }

    #[Test]
    public function assertResponseRedirectsFailsOnWrongLocation(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/webtestcase_redirect.csv');

        $client = $this->createClient();
        $client->followRedirects(false);
        $client->request('GET', '/page2');

        $this->expectException(ExpectationFailedException::class);
        self::assertResponseRedirects('/somewhere-else');
    }

    #[Test]
    public function assertResponseRedirectsFailsOnNonRedirect(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/webtestcase_show.csv');

        $this->createClient()->request('GET', '/page2');

        $this->expectException(ExpectationFailedException::class);
        self::assertResponseRedirects();
    }

    #[Test]
    public function assertCookies(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/felogin_login.csv');

        $client = $this->createClient();
        $client->request('GET', '/page2');
        self::assertResponseNotHasCookie('not_existing');
        self::assertBrowserNotHasCookie('not_existing');

        $client->clickButton('Login', [
            'user' => 'testuser',
            'pass' => 'password',
        ]);

        self::assertResponseHasCookie('fe_typo_user');
        self::assertBrowserHasCookie('fe_typo_user');
        $cookie = $client->getCookieJar()->get('fe_typo_user');
        self::assertNotNull($cookie);
        self::assertResponseCookieValueSame('fe_typo_user', $cookie->getValue());
        self::assertBrowserCookieValueSame('fe_typo_user', $cookie->getValue());
    }
}
