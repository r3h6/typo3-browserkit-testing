<?php

namespace R3H6\Typo3BrowserkitTesting\Client;

use R3H6\Typo3BrowserkitTesting\WebTestCase;

class AnonymousVisitor
{
    use PhpBrowserTrait;

    public function __construct(?WebTestCase $testCase = null)
    {
        $this->createOwnClient($testCase);
    }
}
