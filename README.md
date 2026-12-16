# TYPO3 BrowserKit Testing

Brings [Symfony's BrowserKit Component](https://github.com/symfony/browser-kit) to [TYPO3 Testing Framework](https://github.com/TYPO3/testing-framework).

## Example

```php
class MyTestCase extends BrowserKitTestCase
{
    public function testExample()
    {
        $client = self::getClient($this);
        $crawler = $client->request('GET', '/');
        self::assertSelectorExists('.example');
    }
}
```

See also [tests/Functional/DomCrawlerAssertionsTest.php](tests/Functional/DomCrawlerAssertionsTest.php)

## Assertions

You can find details on [Symfony's Testing Documentation](https://symfony.com/doc/current/testing.html#testing-the-response-assertions).

❌ Response Assertions<br>
❌ Request Assertions<br>
❌ Browser Assertions<br>
✅ Crawler Assertions<br>
✅ Mailer Assertions<br>

## Snapshots

Set `protected bool $createSnapshots = true;` in a test case to write a Markdown snapshot
(request and full response) of every frontend request, including the requests of actors.
The environment variable `typo3BrowserkitSnapshots` (`1`/`true`/`on`/`yes` or `0`/`false`/`off`/`no`)
overrides the property when it is set, e.g. `typo3BrowserkitSnapshots=1 vendor/bin/phpunit ...`.

Snapshots are written to `typo3temp/var/typo3-browserkit-testing/` of the test instance,
e.g. `.Build/public/typo3temp/var/tests/functional-<hash>/typo3temp/var/typo3-browserkit-testing/000001-<testName>.md`.
The testing framework removes the test instance when the test case runs again.
