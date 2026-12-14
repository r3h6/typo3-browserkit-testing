<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting\Tests\Functional;

use BlastCloud\Guzzler\UsesGuzzler;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\ExcludeGlobalVariableFromBackup;
use PHPUnit\Framework\Attributes\Test;
use R3H6\Typo3BrowserkitTesting\Typo3Browser;
use R3H6\Typo3BrowserkitTesting\WebTestCase;

/**
 * Regression test: no state of a finished test may leak into the next one.
 *
 * The state left behind by the previous test is captured at the very start of
 * setUp(), before WebTestCase::setUp() re-initializes it for the current test.
 * #[Depends] guarantees that the second test only runs after the first one.
 * The global is excluded from PHPUnit's global state backup, as WebTestCase
 * must not rely on the consumer's PHPUnit configuration (backupGlobals="true")
 * to clean up after itself.
 */
#[ExcludeGlobalVariableFromBackup('__TYPO3_CONF_VARS')]
class StateIsolationTest extends WebTestCase
{
    use UsesGuzzler;

    protected bool $autoConfigure = false;

    private static mixed $confVarsLeftBehind = null;
    private static ?object $clientLeftBehind = null;
    private static ?object $clientOfFirstTest = null;

    public function setUp(): void
    {
        self::$confVarsLeftBehind = $GLOBALS['__TYPO3_CONF_VARS'] ?? null;
        self::$clientLeftBehind = self::peekClient();
        parent::setUp();
    }

    #[Test]
    public function firstTestRegistersGuzzlerMockAndClient(): void
    {
        self::assertInstanceOf(\Closure::class, $GLOBALS['__TYPO3_CONF_VARS']['HTTP']['handler']['mock'] ?? null);
        self::assertInstanceOf(Typo3Browser::class, self::peekClient());
        self::$clientOfFirstTest = self::peekClient();
    }

    #[Test]
    #[Depends('firstTestRegistersGuzzlerMockAndClient')]
    public function nextTestDoesNotInheritConfigurationOverrides(): void
    {
        self::assertNull(self::$confVarsLeftBehind, 'Configuration overrides of the previous test leaked.');
    }

    #[Test]
    #[Depends('firstTestRegistersGuzzlerMockAndClient')]
    public function nextTestDoesNotInheritClient(): void
    {
        self::assertNull(self::$clientLeftBehind, 'Client of the previous test leaked.');
        self::assertNotSame(self::$clientOfFirstTest, self::peekClient());
    }

    /**
     * Reads the static client without getClient()'s "client must be set" assertion.
     */
    private static function peekClient(): ?object
    {
        return (new \ReflectionMethod(self::class, 'getClient'))->getStaticVariables()['client'] ?? null;
    }
}
