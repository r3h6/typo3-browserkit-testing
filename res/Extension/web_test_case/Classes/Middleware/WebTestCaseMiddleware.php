<?php

declare(strict_types=1);

namespace R3H6\WebTestCase\Middleware;

use Psr\Log\LoggerAwareTrait;
use Psr\Log\LoggerAwareInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\MiddlewareInterface;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;


class WebTestCaseMiddleware implements MiddlewareInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    private static ?int $overrideStatus = null;

    /**
     * @var array<string, string[]>
     */
    private static array $headers = [];

    /**
     * @see \TYPO3\CMS\Extbase\Core\Bootstrap::handleFrontendRequest()
     */
    public static function overrideStatus(int $status): void
    {
        self::$overrideStatus = $status;
    }

    /**
     * Headers of Extbase plugins, a later header replaces an earlier one with the same name like PHP's header() does.
     *
     * @param array<string, string[]> $headers
     * @see \TYPO3\CMS\Extbase\Core\Bootstrap::handleFrontendRequest()
     */
    public static function addHeaders(array $headers): void
    {
        foreach ($headers as $name => $values) {
            $key = strtolower($name);
            self::$headers[$key] = $key === 'set-cookie' ? [...self::$headers[$key] ?? [], ...$values] : $values;
        }
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        self::$overrideStatus = null;
        self::$headers = [];

        // $request = $request->withCookieParams($_COOKIE);
        $this->logger->info('Request', [
            'uri' => (string) $request->getUri(),
            'method' => $request->getMethod(),
            'headers' => $request->getHeaders(),
            'body' => (string) $request->getBody(),
            '_COOKIE' => $_COOKIE,
            '_GET' => $_GET,
            '_POST' => $_POST,
        ]);

        ArrayUtility::mergeRecursiveWithOverrule($GLOBALS['TYPO3_CONF_VARS'], $GLOBALS['__TYPO3_CONF_VARS'] ?? []);

        $response = $handler->handle($request);

        // TYPO3 v12/v13 only: TSFE is gone since v14, where the core sets the cookie itself.
        if (!$response->hasHeader('Set-Cookie') && isset($GLOBALS['TSFE']->fe_user)) {
            $response = $GLOBALS['TSFE']->fe_user->appendCookieToResponse($response);
        }

        $response = self::applyHeaders($response);

        $overrideStatus = self::consumeOverrideStatus();
        if ($overrideStatus !== null) {
            $response = $response->withStatus($overrideStatus);
        }

        $this->logger->info('Response', [
            'statusCode' => $response->getStatusCode(),
            'isOverrideStatus' => $overrideStatus !== null,
            'headers' => $response->getHeaders(),
            '_COOKIE' => $_COOKIE,
        ]);

        return $response;
    }

    /**
     * Headers of the page response win, cookies are appended.
     *
     * @see \TYPO3\CMS\Core\Http\AbstractApplication::sendResponse()
     */
    private static function applyHeaders(ResponseInterface $response): ResponseInterface
    {
        foreach (self::$headers as $name => $values) {
            if ($name === 'set-cookie') {
                $response = $response->withAddedHeader($name, $values);
            } elseif (!$response->hasHeader($name)) {
                $response = $response->withHeader($name, $values);
            }
        }
        self::$headers = [];

        return $response;
    }

    private static function consumeOverrideStatus(): ?int
    {
        $overrideStatus = self::$overrideStatus;
        self::$overrideStatus = null;

        return $overrideStatus;
    }
}
