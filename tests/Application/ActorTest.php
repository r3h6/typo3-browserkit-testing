<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use R3H6\Typo3BrowserkitTesting\Client\AnonymousVisitor;
use R3H6\Typo3BrowserkitTesting\Client\AuthenticatedUser;
use R3H6\Typo3BrowserkitTesting\WebTestCase;
use Symfony\Component\Mailer\Transport\NullTransport;

class ActorTest extends WebTestCase
{
    protected bool $autoConfigure = false;
    protected array $coreExtensionsToLoad = [
        'fluid_styled_content',
        'felogin',
        'form',
    ];
    protected array $testExtensionsToLoad = [
        'typo3conf/ext/example_extension',
    ];
    protected array $configurationToUseInTestInstance = [
        'MAIL' => [
            'transport' => NullTransport::class,
        ],
        'LOG' => [
            'R3H6' => [
                'WebTestCase' => [
                    'writerConfiguration' => [
                        \TYPO3\CMS\Core\Log\LogLevel::DEBUG => [
                            \TYPO3\CMS\Core\Log\Writer\FileWriter::class => [],
                        ],
                    ],
                ],
            ],
            'TYPO3' => [
                'CMS' => [
                    'Frontend' => [
                        'Authentication' => [
                            'writerConfiguration' => [
                                \TYPO3\CMS\Core\Log\LogLevel::DEBUG => [
                                    \TYPO3\CMS\Core\Log\Writer\FileWriter::class => [],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ];

    protected array $pathsToLinkInTestInstance = [
        '../../../../../../tests/Application/Fixtures/Folder/fileadmin/form_definitions' => 'fileadmin/form_definitions',
    ];

    public function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/pages.csv');
        $this->setUpSites(1);
        $this->setUpFrontendRootPage(1, [
            'setup' => [
                'EXT:fluid_styled_content/Configuration/TypoScript/setup.typoscript',
                'EXT:form/Configuration/TypoScript/setup.typoscript',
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
    public function authenticatedUserStaysLoggedInAfterCreateClient(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/accessRestrictedContent.csv');

        $I = new AuthenticatedUser(1);
        $this->createClient();
        $I->amOnPage('/page2');

        $I->see('Only for your eyes');
    }

    #[Test]
    public function anonymousVisitorIsNotLoggedInByPreviousAuthenticatedUser(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/accessRestrictedContent.csv');

        $user = new AuthenticatedUser(1);
        $visitor = new AnonymousVisitor();

        $visitor->amOnPage('/page2');
        $visitor->dontSee('Only for your eyes');

        $user->amOnPage('/page2');
        $user->see('Only for your eyes');
    }

    #[Test]
    public function actorsKeepTheirOwnPage(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/accessRestrictedContent.csv');

        $user = new AuthenticatedUser(1);
        $visitor = new AnonymousVisitor();

        $user->amOnPage('/page2');
        $visitor->amOnPage('/page2');

        $user->see('Only for your eyes');
        $visitor->dontSee('Only for your eyes');
    }
}
