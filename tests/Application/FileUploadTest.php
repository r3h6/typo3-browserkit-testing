<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use R3H6\Typo3BrowserkitTesting\WebTestCase;
use Symfony\Component\Mailer\Transport\NullTransport;
use TYPO3\CMS\Core\Information\Typo3Version;

class FileUploadTest extends WebTestCase
{
    protected bool $autoConfigure = false;
    protected array $coreExtensionsToLoad = [
        'fluid_styled_content',
    ];
    protected array $testExtensionsToLoad = [
        'typo3conf/ext/example_extension',
    ];
    protected array $configurationToUseInTestInstance = [
        'MAIL' => [
            'transport' => NullTransport::class,
        ],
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
                'EXT:fluid_styled_content/Configuration/TypoScript/constants.typoscript'
            ],
        ], [
            'config' => '
                page = PAGE
                page.10 =< styles.content.get
            '
        ]);
    }

    #[Test]
    public function uploadFileIsHandled(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 13) {
            // TYPO3 12 Extbase still maps uploaded files to $_FILES like arrays (name, size, tmp_name, ...),
            // the mapping to UploadedFile objects in action arguments exists since TYPO3 13.0.
            // RequestBodyTest covers the uploaded files arriving in the request on TYPO3 12.
            self::markTestSkipped('Extbase maps uploaded files to UploadedFile objects since TYPO3 13.');
        }
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/webtestcase_upload.csv');

        $client = $this->createClient();
        $client->request('GET', '/page2');

        $filePath = __DIR__ . '/Fixtures/Uploads/sample.txt';
        $client->setInputValue('#upload-file', $filePath);
        $crawler = $client->clickButton('Upload');

        self::assertSelectorTextContains('.upload-result', basename($filePath));
        self::assertSelectorTextContains('.upload-result', (string)filesize($filePath));
    }
}
