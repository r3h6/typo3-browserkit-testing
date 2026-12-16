<?php

declare(strict_types=1);

namespace R3H6\WebTestCase\EventListener;

use R3H6\WebTestCase\Middleware\WebTestCaseMiddleware;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Extbase\Event\Mvc\AfterRequestDispatchedEvent;

/**
 * Mimics the header() calls of Extbase on the CLI (TYPO3 v12/v13).
 *
 * Since TYPO3 v14 Extbase hands headers and redirect status over to the
 * "frontend.response.data" request attribute, which the core applies itself.
 *
 * @see \TYPO3\CMS\Extbase\Core\Bootstrap::handleFrontendRequest()
 */
class RedirectResponseHandler
{
    public function __invoke(AfterRequestDispatchedEvent $event): void
    {
        $response = $event->getResponse();
        $statusCode = $response->getStatusCode();

        if ($response->hasHeader('Location')) {
            // PHP's header('Location: ...') sets status 302 unless a redirect status is already set
            if ($statusCode < 300 || $statusCode >= 400) {
                $response = $response->withStatus(302);
            }
            throw new PropagateResponseException($response, 1686774861414);
        }

        if ($event->getRequest()->getAttribute('frontend.response.data') !== null) {
            return;
        }

        // Extbase hands the Content-Type over to TSFE instead of sending it
        WebTestCaseMiddleware::addHeaders($response->withoutHeader('Content-Type')->getHeaders());

        if ($statusCode >= 300) {
            WebTestCaseMiddleware::overrideStatus($statusCode);
        }
    }
}
