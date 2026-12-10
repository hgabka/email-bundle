<?php

namespace Hgabka\EmailBundle\EventListener;

use Hgabka\EmailBundle\Helper\MailHelper;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Email;

readonly class AddHeadersMailerSubscriber implements EventSubscriberInterface
{
    /**
     * @param array<string, mixed> $headersConfig
     */
    public function __construct(protected MailHelper $mailHelper, protected array $headersConfig)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            MessageEvent::class => 'onMessage',
        ];
    }

    public function onMessage(MessageEvent $event): void
    {
        if (empty($this->headersConfig)) {
            return;
        }

        $message = $event->getMessage();

        if (!$message instanceof Email) {
            return;
        }

        $this->mailHelper->addHeadersFromArray($message, $this->headersConfig);
    }
}
