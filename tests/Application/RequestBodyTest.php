<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use R3H6\Typo3BrowserkitTesting\WebTestCase;

class RequestBodyTest extends WebTestCase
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
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/webtestcase_requestecho.csv');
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
    public function getRequestHasNoBodyAndNoContentType(): void
    {
        $client = $this->createClient();
        $client->request('GET', '/page2');

        self::assertSelectorTextSame('#request-method', 'GET');
        self::assertSelectorTextSame('#request-content-type', '');
        self::assertSelectorTextSame('#request-body', '');
    }

    #[Test]
    public function formPostIsUrlEncodedWithParsedBody(): void
    {
        $client = $this->createClient();
        $client->request('POST', '/page2', ['foo' => 'bar', 'list' => ['a', 'b'], 'number' => 1]);

        self::assertSelectorTextSame('#request-method', 'POST');
        self::assertSelectorTextSame('#request-content-type', 'application/x-www-form-urlencoded');
        self::assertSelectorTextSame('#request-parsed-body', '{"foo":"bar","list":["a","b"],"number":"1"}');
        self::assertSelectorTextSame('#request-body', 'foo=bar&list%5B0%5D=a&list%5B1%5D=b&number=1');
    }

    #[Test]
    public function explicitContentTypeIsNotOverridden(): void
    {
        $client = $this->createClient();
        $client->request('POST', '/page2', ['foo' => 'bar'], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded; charset=UTF-8']);

        self::assertSelectorTextSame('#request-content-type', 'application/x-www-form-urlencoded; charset=UTF-8');
        self::assertSelectorTextSame('#request-parsed-body', '{"foo":"bar"}');
    }

    #[Test]
    public function jsonPostKeepsRawBodyAndContentType(): void
    {
        $client = $this->createClient();
        $client->request('POST', '/page2', [], [], ['CONTENT_TYPE' => 'application/json'], '{"a":1}');

        self::assertSelectorTextSame('#request-method', 'POST');
        self::assertSelectorTextSame('#request-content-type', 'application/json');
        self::assertSelectorTextSame('#request-body', '{"a":1}');
        // Known limitation: the testing framework parse_str()s any non-empty body of a request without
        // parsedBody, so getParsedBody() is ['{"a":1}' => ''] here, while it is empty in a real request.
    }

    #[Test]
    public function fileUploadIsMultipartWithParsedBodyAndUploadedFiles(): void
    {
        $filePath = __DIR__ . '/Fixtures/Uploads/sample.txt';
        $client = $this->createClient();
        // Extbase only passes uploaded files within the plugin namespace on to the action.
        $client->request('POST', '/page2', ['foo' => 'bar'], [
            'tx_exampleextension_requestecho' => [
                'upload' => [
                    'tmp_name' => $filePath,
                    'name' => 'sample.txt',
                    'type' => 'text/plain',
                    'size' => filesize($filePath),
                    'error' => \UPLOAD_ERR_OK,
                ],
            ],
        ]);

        self::assertSelectorTextSame('#request-content-type', 'multipart/form-data');
        self::assertSelectorTextSame('#request-parsed-body', '{"foo":"bar"}');
        self::assertSelectorTextSame('#request-uploaded-files', 'sample.txt');
    }
}
