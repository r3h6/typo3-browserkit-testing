<?php

namespace R3H6\Typo3BrowserkitTesting\Client;

use R3H6\Typo3BrowserkitTesting\Typo3Browser;
use R3H6\Typo3BrowserkitTesting\WebTestCase;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

trait PhpBrowserTrait
{
    private Typo3Browser $client;
    private string $baseUrl = '';

    public function amOnUrl(string $url): void
    {
        $this->baseUrl = $url;
        $this->activateClient()->request('GET', $url);
    }

    public function amOnPage(string $page): void
    {
        $this->activateClient()->request('GET', (string)$this->mergeUrl($page));
    }

    public function fillField(string $selector, string|int $value): void
    {
        $this->activateClient()->setInputValue($selector, $value);
    }

    public function click(string $selector, ?string $context = null): void
    {
        $this->activateClient()->clickElement($selector, $context);
    }

    public function selectOption(string ...$selectors): void
    {
        if (empty($selectors)) {
            throw new \RuntimeException('No selectors provided to selectOption');
        }
        foreach ($selectors as $selector) {
            $option = $this->activateClient()->findElement($selector);
            $optionNode = $option->getNode(0);
            if (!$optionNode instanceof \DOMElement) {
                throw new \RuntimeException('The selected option is not a valid DOM element.');
            }
            $select = $option->closest('select');
            $selectNode = $select->getNode(0);
            if (!$selectNode instanceof \DOMElement) {
                throw new \RuntimeException('The option is not inside a select element.');
            }
            $multiple = $selectNode->hasAttribute('multiple');
            if ($multiple === false) {
                $options = $select->filter('option[selected]');
                foreach ($options as $i => $opt) {
                    if (!$opt instanceof \DOMElement) {
                        continue;
                    }
                    $opt->removeAttribute('selected');
                }
            }
            $optionNode->setAttribute('selected', 'selected');
        }
    }

    public function submitForm(string $selector, array $params = [], ?string $button = null): void
    {
        $client = $this->activateClient();
        if ($button) {
            $button = $client->findElement($button, $selector);
            $client->clickButton($button, $params);
            return;
        }
        $form = $client->getCrawler()->filter($selector)->form($params);
        $client->submit($form);
    }

    public function see(string $text, string $selector = 'body'): void
    {
        $this->activateClient();
        WebTestCase::assertAnySelectorTextContains($selector, $text);
    }

    public function dontSee(string $text, string $selector = 'body'): void
    {
        $this->activateClient();
        WebTestCase::assertAnySelectorTextNotContains($selector, $text);
    }

    public function seeElement(string $selector): void
    {
        $this->activateClient();
        WebTestCase::assertSelectorExists($selector);
    }

    public function dontSeeElement(string $selector): void
    {
        $this->activateClient();
        WebTestCase::assertSelectorNotExists($selector);
    }

    public function seeInTitle(string $text): void
    {
        $this->activateClient();
        WebTestCase::assertSelectorTextContains('html > head > title', $text);
    }

    public function dontSeeInTitle(string $text): void
    {
        $this->activateClient();
        WebTestCase::assertSelectorTextNotContains('html > head > title', $text);
    }

    public function seeInCurrentUrl(string $expected): void
    {
        $currentUrl = $this->activateClient()->getRequest()->getUri();
        WebTestCase::assertStringContainsString($expected, $currentUrl);
    }

    public function dontSeeInCurrentUrl(string $expected): void
    {
        $currentUrl = $this->activateClient()->getRequest()->getUri();
        WebTestCase::assertStringNotContainsString($expected, $currentUrl);
    }

    public function seeLink(string $link): void
    {
        $this->activateClient();
        WebTestCase::assertSelectorExists('a:contains("' . $link . '")');
    }

    public function dontSeeLink(string $link): void
    {
        $this->activateClient();
        WebTestCase::assertSelectorNotExists('a:contains("' . $link . '")');
    }

    public function grabFromCurrentPage(string $selector): void {}

    private function createOwnClient(?WebTestCase $testCase, ?InternalRequestContext $context = null): void
    {
        if ($testCase === null) {
            $currentClient = WebTestCase::getClient();
            if (!$currentClient instanceof Typo3Browser) {
                throw new \LogicException('No current test case found. Pass the test case to the actor explicitly.', 1765700000);
            }
            $testCase = $currentClient->getTestCase();
        }
        $this->client = new Typo3Browser($testCase, $context);
    }

    /**
     * Makes this actor's client the current one, so that the static
     * WebTestCase assertions operate on this actor's request/response.
     */
    private function activateClient(): Typo3Browser
    {
        WebTestCase::getClient($this->client);
        return $this->client;
    }

    private function mergeUrl(string $url): Uri
    {
        $baseUri = new Uri($this->baseUrl);
        $uri = new Uri($url);
        $uri->getScheme() ?: $uri = $uri->withScheme($baseUri->getScheme());
        $uri->getHost() ?: $uri = $uri->withHost($baseUri->getHost());
        return $uri;
    }
}
