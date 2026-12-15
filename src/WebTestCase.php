<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting;

use BlastCloud\Guzzler\Guzzler;
use Composer\InstalledVersions;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Psr\Http\Message\ResponseInterface;
use R3H6\WebTestCase\EventListener\MessageLoggerListener;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Mailer\Transport\NullTransport;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * @method static ?Typo3Browser getClient(?Typo3Browser $newClient = null)
 */
abstract class WebTestCase extends FunctionalTestCase
{
    use BrowserKitAssertionsTrait;
    use DomCrawlerAssertionsTrait;
    use MailerAssertionsTrait;

    protected bool $autoConfigure = true;
    protected ?string $typo3DatabaseDump = null;

    /**
     * Write a Markdown snapshot of every frontend request/response to
     * "<var path>/typo3-browserkit-testing/". The environment variable
     * "typo3BrowserkitSnapshots" overrides this value when it is set.
     */
    protected bool $createSnapshots = false;

    private static string $projectRoot;

    public static function setUpBeforeClass(): void
    {
        self::$projectRoot = self::detectProjectRoot();
    }

    private static function detectProjectRoot(): string
    {
        $installPath = InstalledVersions::getRootPackage()['install_path'];
        $projectRoot = realpath($installPath);
        if ($projectRoot === false) {
            throw new \RuntimeException(
                sprintf('Could not resolve the project root from the Composer root package install path "%s".', $installPath),
                1765800000
            );
        }
        return $projectRoot;
    }

    public function setUp(): void
    {
        MessageLoggerListener::setUp();
        $this->setUpDefaultConfiguration();
        $this->createClient(); // Initialize client early for context setup

        if (!$this->autoConfigure) {
            parent::setUp();
            self::$container = $this->getContainer();
            return;
        }

        $this->setUpTestExtensionsToLoad();
        $this->setUpCoreExtensionsToLoad();
        $this->setUpSitesConfiguration();
        parent::setUp();
        $this->setUpDatabase();
        self::$container = $this->getContainer();
    }

    protected function tearDown(): void
    {
        // Both are per-test state, they must not leak into the next test.
        unset($GLOBALS['__TYPO3_CONF_VARS']);
        self::getClient(null);

        parent::tearDown();
    }

    public function createClient(): Typo3Browser
    {
        return self::getClient($this->createBrowser());
    }

    /**
     * Creates a client without making it the current one; used for createClient() and for the actors.
     */
    public function createBrowser(?InternalRequestContext $context = null): Typo3Browser
    {
        return new Typo3Browser($this, $context, $this->shouldCreateSnapshots());
    }

    private function shouldCreateSnapshots(): bool
    {
        $envValue = getenv('typo3BrowserkitSnapshots');
        if ($envValue === false || $envValue === '') {
            return $this->createSnapshots;
        }
        return filter_var($envValue, FILTER_VALIDATE_BOOLEAN);
    }

    public function doFrontendRequest(InternalRequest $request, InternalRequestContext $context): ResponseInterface
    {
        return $this->executeFrontendSubRequest($request, $context, false);
    }

    /**
     * Only usable when the instance's sites folder is not linked to a path outside the test instance
     * (as done by $autoConfigure = true): set $autoConfigure = false, or instead of calling this method
     * link a dedicated fixture sites folder to 'typo3conf/sites' via $pathsToLinkInTestInstance.
     *
     * @param array<int, string> $sites
     */
    protected function setUpSites(int $pageId, array $sites = []): void
    {
        $this->assertSitesPathIsInsideInstance();

        if (empty($sites[$pageId])) {
            $sites[$pageId] = __DIR__ . '/../res/Fixtures/Frontend/site.yaml';
        }

        foreach ($sites as $identifier => $file) {
            $path = Environment::getConfigPath() . '/sites/' . $identifier . '/';
            $target = $path . 'config.yaml';
            if (!file_exists($target)) {
                GeneralUtility::mkdir_deep($path);
                if (!file_exists($file)) {
                    $file = GeneralUtility::getFileAbsFileName($file);
                }
                $fileContent = file_get_contents($file);
                $fileContent = str_replace('\'{rootPageId}\'', (string)$identifier, $fileContent);
                GeneralUtility::writeFile($target, $fileContent);
            }
        }
    }

    private function assertSitesPathIsInsideInstance(): void
    {
        $sitesPath = realpath(Environment::getConfigPath() . '/sites');
        $instancePath = realpath(self::getInstancePath());
        if ($sitesPath === false || $instancePath === false || str_starts_with($sitesPath, $instancePath . '/')) {
            return;
        }

        throw new \LogicException(
            sprintf(
                'setUpSites() refuses to write into "%s" because it is outside the test instance (e.g. the project\'s own sites linked by auto configuration). '
                . 'Set "protected bool $autoConfigure = false;", or link a dedicated fixture sites folder to "typo3conf/sites" via $pathsToLinkInTestInstance instead of calling setUpSites().',
                $sitesPath
            ),
            1765750000
        );
    }

    protected function importSQLDataSet(string $sqlFile): void
    {
        if (!is_file($sqlFile) || !is_readable($sqlFile)) {
            throw new \RuntimeException('SQL file not readable: ' . $sqlFile);
        }

        $sqlContent = file_get_contents($sqlFile);
        if ($sqlContent === false) {
            throw new \RuntimeException('Could not read SQL file: ' . $sqlFile);
        }

        $connection = $this->getConnectionPool()->getConnectionByName('Default');
        $this->assertSqlImportSupported($connection->getDatabasePlatform());
        $params = $connection->getParams();
        $command = $this->buildMysqlCommand($this->findMysqlBinary(), $params);
        $env = $this->buildMysqlEnvironment($params);

        $process = new Process($command, null, $env, $sqlContent);
        $process->setTimeout(120);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new \RuntimeException(
                sprintf('MySQL import failed (%s): %s', $sqlFile, $process->getErrorOutput() ?: $process->getOutput())
            );
        }
    }

    private function assertSqlImportSupported(AbstractPlatform $platform): void
    {
        if ($platform instanceof AbstractMySQLPlatform) {
            return;
        }

        throw new \RuntimeException(
            sprintf(
                'SQL dumps can only be imported into MySQL/MariaDB, but connection "Default" uses %s. '
                . 'Use CSV dumps (importCSVDataSet()) for other database platforms.',
                $platform::class
            ),
            1765800001
        );
    }

    private function findMysqlBinary(): string
    {
        $binary = (new ExecutableFinder())->find('mysql');
        if ($binary === null) {
            throw new \RuntimeException(
                'Importing SQL dumps requires the "mysql" client binary, but it was not found in PATH. '
                . 'Install the MySQL/MariaDB client or use CSV dumps instead.',
                1765800002
            );
        }
        return $binary;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<int, string>
     */
    private function buildMysqlCommand(string $binary, array $params): array
    {
        $database = $params['dbname'] ?? $params['database'] ?? null;
        if ($database === null) {
            throw new \RuntimeException('No database name configured for connection "Default".');
        }

        $command = [$binary, '--default-character-set=utf8mb4'];

        if (!empty($params['unix_socket'])) {
            $command[] = '--socket=' . $params['unix_socket'];
        } else {
            $command[] = '--host=' . ($params['host'] ?? '127.0.0.1');
            if (!empty($params['port'])) {
                $command[] = '--port=' . $params['port'];
            }
        }

        if (!empty($params['user'])) {
            $command[] = '--user=' . $params['user'];
        }

        $command[] = $database;

        return $command;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, string>
     */
    private function buildMysqlEnvironment(array $params): array
    {
        $env = [];
        if (!empty($params['password'])) {
            $env['MYSQL_PWD'] = (string)$params['password'];
        }
        // Cast $_ENV to array to satisfy static analysis and keep runtime behavior.
        return $env + (array)$_ENV;
    }

    private function setUpDatabase(): void
    {
        $pattern = $this->typo3DatabaseDump ?? '';
        if ($pattern === '') {
            return;
        }

        if (PathUtility::isAbsolutePath($pattern) === false) {
            $pattern = self::$projectRoot . '/' . ltrim($pattern, '/\\');
        }

        $files = array_values(array_filter(glob($pattern) ?: [], is_file(...)));
        if ($files === []) {
            throw new \RuntimeException(
                sprintf('The database dump pattern "%s" (typo3DatabaseDump) matches no files.', $pattern),
                1765800003
            );
        }
        sort($files);

        // Validate the whole set first, so an invalid set leaves the database untouched.
        foreach ($files as $file) {
            $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (!in_array($extension, ['csv', 'sql'], true)) {
                throw new \RuntimeException(
                    sprintf('Unsupported database dump file "%s" (pattern "%s"): only .csv and .sql files can be imported.', $file, $pattern),
                    1765800004
                );
            }
        }

        foreach ($files as $file) {
            if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'csv') {
                $this->importCSVDataSet($file);
            } else {
                $this->importSQLDataSet($file);
            }
        }
    }

    private function setUpDefaultConfiguration(): void
    {
        $defaultConfiguration = [
            'MAIL' => [
                'transport' => NullTransport::class,
            ],
        ];
        $this->configurationToUseInTestInstance = array_replace_recursive($defaultConfiguration, $this->configurationToUseInTestInstance);

        // Normalize environment value: getenv() can return false on failure.
        // Avoid complex ??/:? expressions to make intent explicit for static analysis.
        if ($this->typo3DatabaseDump === null) {
            $envValue = getenv('typo3DatabaseDump');
            $this->typo3DatabaseDump = ($envValue === false) ? null : $envValue;
        }

        if (isset($this->guzzler) && $this->guzzler instanceof Guzzler) {
            $GLOBALS['__TYPO3_CONF_VARS']['HTTP']['handler']['mock'] = function () {
                return $this->guzzler->getHandlerStack();
            };
        }

        $this->testExtensionsToLoad = array_merge(
            [__DIR__ . '/../res/Extension/web_test_case'],
            $this->testExtensionsToLoad,
        );
    }

    private function setUpTestExtensionsToLoad(): void
    {
        $this->testExtensionsToLoad = array_merge(
            $this->getExtensionPaths('typo3-cms-extension'),
            $this->testExtensionsToLoad
        );
    }

    private function setUpCoreExtensionsToLoad(): void
    {
        $this->coreExtensionsToLoad = array_merge(
            $this->getExtensionPaths('typo3-cms-framework'),
            $this->coreExtensionsToLoad
        );
    }

    private function setUpSitesConfiguration(): void
    {
        // Don't override a site configuration the test already declared explicitly
        // (e.g. a dedicated fixture site instead of the real project sites) - both
        // would otherwise try to link to the same 'typo3conf/sites' destination.
        if (in_array('typo3conf/sites', $this->pathsToLinkInTestInstance, true)) {
            return;
        }

        $fs = new Filesystem();

        $sitesPath = self::$projectRoot . '/config/sites';
        $instancePath = self::getInstancePath();

        $relativeSitesPath = $fs->makePathRelative($sitesPath, $instancePath);

        $this->pathsToLinkInTestInstance = array_merge([
            $relativeSitesPath => 'typo3conf/sites',
        ], $this->pathsToLinkInTestInstance);
    }

    private function getExtensionPaths(string $packageType): array
    {
        $pathPrefix = match ($packageType) {
            'typo3-cms-extension' => 'typo3conf/ext/',
            'typo3-cms-framework' => 'typo3/sysext/',
            default => throw new \InvalidArgumentException('Unsupported package type: ' . $packageType),
        };
        $extensionsToLoad = [];
        $packageManager = new \TYPO3\TestingFramework\Composer\ComposerPackageManager();
        $packages = \Composer\InstalledVersions::getInstalledPackagesByType($packageType);
        foreach ($packages as $package) {
            $extensionPath = realpath(\Composer\InstalledVersions::getInstallPath($package));
            if ($extensionPath === false || !is_file($extensionPath . '/composer.json')) {
                continue;
            }
            $json = json_decode(file_get_contents($extensionPath . '/composer.json'), true);
            $extensionKey = $json['extra']['typo3/cms']['extension-key'] ?? null;
            if ($extensionKey === null) {
                continue;
            }
            // ComposerPackageManager silently drops any package from its extension-key lookup
            // map whose own composer "replace" entry targets its own package name (a common
            // TER-migration pattern, used by all intersim/* packages), because it treats that
            // entry the same as a package being replaced by another one. Both Testbase's
            // extension symlinking and its PackageStates.php generation resolve test extensions
            // through that map by extension key, so a dropped package would otherwise be
            // unresolvable there and fail with "Test extension path ... not found" or get
            // symlinked/registered under the wrong (directory-guessed) name. Resolving through
            // the absolute install path here forces ComposerPackageManager to register the
            // package under its real extension key as a side effect, healing the map before
            // any other code needs to look it up - so plain "typo3conf/ext/<key>" (or
            // "typo3/sysext/<key>") keeps working correctly everywhere afterwards, the same as
            // for any package the map already knew about.
            $packageManager->getPackageInfoWithFallback($extensionPath);
            $extensionsToLoad[] = $pathPrefix . $extensionKey;
        }
        return $extensionsToLoad;
    }
}
