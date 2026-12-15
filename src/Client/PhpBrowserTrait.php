<?php

namespace R3H6\Typo3BrowserkitTesting\Client;

use PHPUnit\Framework\Constraint\LogicalNot;
use R3H6\Typo3BrowserkitTesting\Typo3Browser;
use R3H6\Typo3BrowserkitTesting\WebTestCase;
use Symfony\Component\CssSelector\CssSelectorConverter;
use Symfony\Component\CssSelector\Exception\SyntaxErrorException;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Test\Constraint\CrawlerAnySelectorTextContains;
use Symfony\Component\DomCrawler\Test\Constraint\CrawlerSelectorTextContains;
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

    /**
     * Passes if no element matching the selector contains the text,
     * including when nothing matches the selector at all.
     */
    public function dontSee(string $text, string $selector = 'body'): void
    {
        WebTestCase::assertThat(
            $this->activateClient()->getCrawler(),
            new LogicalNot(new CrawlerAnySelectorTextContains($selector, $text))
        );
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

    /**
     * Passes if the title does not contain the text, including when the page
     * has no title.
     */
    public function dontSeeInTitle(string $text): void
    {
        WebTestCase::assertThat(
            $this->activateClient()->getCrawler(),
            new LogicalNot(new CrawlerSelectorTextContains('html > head > title', $text))
        );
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

    /**
     * Returns the normalized text of the first element matching a CSS or XPath
     * selector. A regex returns its first capture group (or the full match)
     * from the page source.
     */
    public function grabTextFrom(string $selector): string
    {
        $content = $this->activateClient()->getInternalResponse()->getContent();
        $isRegex = @preg_match($selector, $content, $matches);
        if ($isRegex !== false) {
            if ($isRegex === 0) {
                WebTestCase::fail('No match for regex "' . $selector . '" in page source.');
            }
            return $matches[1] ?? $matches[0];
        }
        return $this->matchFirstElement($selector)->text();
    }

    public function grabAttributeFrom(string $selector, string $attribute): ?string
    {
        return $this->matchFirstElement($selector)->attr($attribute);
    }

    /**
     * Returns path, query and fragment of the current URL, or the first
     * capture group of the given regex applied to it.
     */
    public function grabFromCurrentUrl(?string $regex = null): string
    {
        $uri = new Uri($this->activateClient()->getRequest()->getUri());
        $current = ($uri->getPath() ?: '/')
            . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : '')
            . ($uri->getFragment() !== '' ? '#' . $uri->getFragment() : '');
        if ($regex === null) {
            return $current;
        }
        if (!preg_match($regex, $current, $matches)) {
            WebTestCase::fail('Could not match "' . $regex . '" in current URL "' . $current . '".');
        }
        if (!isset($matches[1])) {
            WebTestCase::fail('Nothing to grab, the regex "' . $regex . '" needs a capture group.');
        }
        return $matches[1];
    }

    /**
     * Returns the value of a form field found by CSS selector, name or label.
     * Checkboxes matched by name return the list of checked values.
     *
     * @return string|list<string>
     */
    public function grabValueFrom(string $selector): string|array
    {
        try {
            $field = $this->activateClient()->findField($selector);
        } catch (\RuntimeException $e) {
            WebTestCase::fail('Could not find form field "' . $selector . '": ' . $e->getMessage());
        }
        $node = $field->getNode(0);
        $tag = $node instanceof \DOMElement ? strtolower($node->tagName) : '';
        return match ($tag) {
            'input' => $this->grabInputValue($node, $field),
            'textarea' => $node->textContent,
            'select' => (new ChoiceFormField($node))->getValue() ?? '',
            default => WebTestCase::fail('Element "' . $selector . '" is not a form field.'),
        };
    }

    /**
     * @return string|list<string>
     */
    private function grabInputValue(\DOMElement $input, Crawler $matches): string|array
    {
        $type = strtolower($input->getAttribute('type'));
        if ($type !== 'checkbox' && $type !== 'radio') {
            return $input->getAttribute('value');
        }
        $sameType = $matches->filter('input[type="' . $type . '"]');
        $checked = $sameType->filter('[checked]')->each(static fn(Crawler $node): string => (string)$node->attr('value'));
        if ($type === 'checkbox' && $sameType->count() > 1) {
            return $checked;
        }
        return $checked[0] ?? '';
    }

    /**
     * Matches a CSS selector, falling back to XPath, and fails if nothing matches.
     */
    private function matchFirstElement(string $selector): Crawler
    {
        try {
            $xpath = (new CssSelectorConverter())->toXPath($selector);
        } catch (SyntaxErrorException) {
            $xpath = $selector;
        }
        $nodes = $this->activateClient()->getCrawler()->filterXPath($xpath);
        if ($nodes->count() === 0) {
            WebTestCase::fail('No element found matching "' . $selector . '".');
        }
        return $nodes->first();
    }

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
