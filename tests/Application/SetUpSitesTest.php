<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use R3H6\Typo3BrowserkitTesting\WebTestCase;

class SetUpSitesTest extends WebTestCase
{
    private const SITE_IDENTIFIER = 4711;

    #[Test]
    public function setUpSitesDoesNotWriteIntoLinkedProjectSites(): void
    {
        $projectSitePath = dirname(__DIR__, 2) . '/config/sites/' . self::SITE_IDENTIFIER;
        self::assertDirectoryDoesNotExist($projectSitePath, 'Precondition failed: remove ' . $projectSitePath);

        $exception = null;
        try {
            $this->setUpSites(self::SITE_IDENTIFIER);
        } catch (\LogicException $e) {
            $exception = $e;
        }

        self::assertDirectoryDoesNotExist($projectSitePath, 'setUpSites() wrote into the project sites configuration');
        self::assertInstanceOf(\LogicException::class, $exception);
        self::assertStringContainsString('$autoConfigure = false', $exception->getMessage());
    }
}
