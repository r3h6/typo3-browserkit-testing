<?php

declare(strict_types=1);

namespace R3H6\WebTestCase\EventListener;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Event\MessageEvents;
use Symfony\Component\Mailer\MailerInterface;
use TYPO3\CMS\Core\Mail\DelayedTransportInterface;
use TYPO3\CMS\Core\Mail\Event\BeforeMailerSentMessageEvent;
use TYPO3\CMS\Core\Mail\Mailer;

class MessageLoggerListener
{
    private const UNKNOWN_TRANSPORT = 'unknown';

    private static ?MessageEvents $events = null;

    public static function setUp(): void
    {
        self::$events = new MessageEvents();
    }

    public function __invoke(BeforeMailerSentMessageEvent $event): void
    {
        $mailer = $event->getMailer();

        $clonedMessage = clone $event->getMessage();
        $clonedEnvelope = $event->getEnvelope() ?
            clone $event->getEnvelope() :
            Envelope::create($clonedMessage);

        $symfonyEvent = new MessageEvent(
            $clonedMessage,
            $clonedEnvelope,
            $this->getTransportName($mailer),
            $this->isQueued($mailer)
        );

        $this->getEvents()->add($symfonyEvent);
    }

    public function getEvents(): MessageEvents
    {
        if (self::$events === null) {
            throw new \RuntimeException('MessageEvents not initialized. Call MessageLoggerListener::setUp() before using the listener.', 1776107085);
        }

        return self::$events;
    }

    /**
     * Name of the transport that finally delivers the message (e.g. "null://"),
     * also when the message is queued in a spool first.
     */
    private function getTransportName(MailerInterface $mailer): string
    {
        if (!$mailer instanceof Mailer) {
            return self::UNKNOWN_TRANSPORT;
        }

        return (string)$mailer->getRealTransport();
    }

    /**
     * A message is queued when it is sent to a spool (memory, file or custom),
     * which delivers it later on instead of sending it right away.
     */
    private function isQueued(MailerInterface $mailer): bool
    {
        return $mailer instanceof Mailer && $mailer->getTransport() instanceof DelayedTransportInterface;
    }
}
