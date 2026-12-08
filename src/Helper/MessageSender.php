<?php

namespace Hgabka\EmailBundle\Helper;

use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Registry;
use Exception;
use Hgabka\EmailBundle\Entity\Attachment;
use Hgabka\EmailBundle\Entity\EmailQueue;
use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Entity\MessageQueue;
use Hgabka\EmailBundle\Enum\MessageStatusEnum;
use Hgabka\EmailBundle\Enum\QueueStatusEnum;
use Hgabka\EmailBundle\Event\MailExceptionEvent;
use Hgabka\EmailBundle\Event\MailSenderEvents;
use Hgabka\EmailBundle\Model\EmailTemplateTypeInterface;
use Hgabka\EmailBundle\Repository\EmailQueueRepository;
use Hgabka\EmailBundle\Repository\MessageQueueRepository;
use Hgabka\EmailBundle\Repository\MessageRepository;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function count;
use function is_array;

class MessageSender
{
    protected ?array $config = null;

    protected ?bool $forceLog = false;

    /**
     * MailBuilder constructor.
     */
    public function __construct(
        protected Registry $doctrine,
        protected MailerInterface $mailer,
        protected QueueManager $queueManager,
        protected TranslatorInterface $translator,
        protected HgabkaUtils $hgabkaUtils,
        protected MailBuilder $mailBuilder,
        protected EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function isForceLog(): bool
    {
        return $this->forceLog;
    }

    public function setForceLog(?bool $forceLog): static
    {
        $this->forceLog = $forceLog;

        return $this;
    }

    public function getConfig(): ?array
    {
        return $this->config;
    }

    public function setConfig(array $config): void
    {
        $this->config = $config;
    }

    public function deleteMessageFromQueue(Message $message): void
    {
        $this->queueManager->deleteMessageFromQueue($message);
    }

    public function addMessageToQueue(Message $message): void
    {
        $this->queueManager->addMessageToQueue($message);
        $message->setStatus(MessageStatusEnum::STATUS_FOLYAMATBAN);
        $this->updateMessageSendData($message);
    }

    public function log(string $message): void
    {
        $this->queueManager->log($message, $this->forceLog);
    }

    public function prepareMessage(Message $message): void
    {
        $sendAt = $message->getSendAt();
        $message->setStatus(MessageStatusEnum::STATUS_KULDENDO);

        if (empty($sendAt) || $sendAt < new DateTimeImmutable()) {
            $this->addMessageToQueue($message);
        } else {
            $this->doctrine->getManager()->flush();
        }
    }

    public function updateMessageSendData(Message $message): void
    {
        if (MessageStatusEnum::STATUS_FOLYAMATBAN !== $message->getStatus()) {
            return;
        }

        $sendData = $this->getSendDataForMessage($message);

        $message
            ->setSentMail($sendData['sum'])
            ->setSentSuccess($sendData[QueueStatusEnum::STATUS_ELKULDVE])
            ->setSentFail($sendData[QueueStatusEnum::STATUS_SIKERTELEN])
        ;

        if ($sendData[QueueStatusEnum::STATUS_ELKULDVE] + $sendData[QueueStatusEnum::STATUS_SIKERTELEN] + $sendData[QueueStatusEnum::STATUS_VISSZAPATTANT] === $sendData['sum']) {
            $message->setStatus(MessageStatusEnum::STATUS_ELKULDVE);
            $days = $this->config['delete_sent_messages_after'];

            if (empty($days)) {
                $this->deleteMessageFromQueue($message);
            }
        }

        $em = $this->doctrine->getManager();
        $em->flush();
    }

    public function prepareMessages(): void
    {
        $messages = $this->getMessageRepository()->getMessagesToQueue();

        foreach ($messages as $message) {
            $this->prepareMessage($message);
        }
    }

    public function updateMessages(): void
    {
        $messages = $this->getMessageRepository()->getMessagesToUpdate();

        foreach ($messages as $message) {
            $this->updateMessageSendData($message);
        }
    }

    public function sendEmailQueue(?int $limit = null): array
    {
        return $this->queueManager->sendEmails($limit);
    }

    public function sendMessageQueue(?int $limit = null): array
    {
        $this->prepareMessages();

        $result = $this->queueManager->sendMessages($limit);

        $this->updateMessages();

        return $result;
    }

    public function unPrepareMessage(Message $message): void
    {
        $this->deleteMessageFromQueue($message);
        $message
            ->setSentMail(0)
            ->setSentSuccess(0)
            ->setSentFail(0)
            ->setStatus(MessageStatusEnum::STATUS_INIT)
        ;

        $em = $this->doctrine->getManager();
        $em->flush();
    }

    /**
     * @return mixed[]
     */
    public function getDefinedRecipientListChoices(): array
    {
        $recipientsConfig = $this->config['pre_defined_message_recipients'];

        if (empty($recipientsConfig) || !is_array($recipientsConfig)) {
            return [];
        }

        $choices = [];
        foreach ($recipientsConfig as $key => $config) {
            $choices[$key] = isset($config['label']) ? $this->translator->trans($config['label']) : $key;
        }

        return $choices;
    }

    /**
     * @throws Exception
     */
    public function enqueueTemplateMessage(EmailTemplateTypeInterface|string $class, array $params = [], array $sendParams = [], ?string $locale = null, ?DateTimeImmutable $sendAt = null, bool $campaign = false): bool|array
    {
        $messages = $this->mailBuilder->createTemplateMessage($class, $params, $sendParams, $locale, false);

        if (!$messages) {
            return false;
        }
        $template = $this->mailBuilder->getTemplatetypeEntity($class);

        foreach ($messages as $messageData) {
            $attachments = $this->doctrine->getRepository(Attachment::class)->getByTemplate($template, $messageData['locale']);
            $this->queueManager->addEmailMessageToQueue($messageData['message'], $attachments, $sendParams['headers'] ?? [], $sendAt, $campaign);
        }

        return $messages;
    }

    public function sendTemplateMail(EmailTemplateTypeInterface|string $class, array $params = [], array $sendParams = [], ?string $locale = null): int|false
    {
        if ($this->config['force_queueing']) {
            $queued = $this->enqueueTemplateMessage($class, $params, $sendParams, $locale, null);

            return is_array($queued) ? count($queued) : false;
        }

        $messages = $this->mailBuilder->createTemplateMessage($class, $params, $sendParams, $locale);

        if (!$messages) {
            return false;
        }

        $count = 0;
        foreach ($messages as $messageData) {
            try {
                $this->mailer->send($messageData['message']);
                ++$count;
            } catch (TransportExceptionInterface $e) {
                $event = new MailExceptionEvent();
                $event
                    ->setException($e)
                    ->setClass($class)
                    ->setEmail(!empty($messageData['message']) && $messageData['message'] instanceof Email ? $messageData['message'] : null)
                ;

                $this->eventDispatcher->dispatch($event, MailSenderEvents::EXCEPTION);
            }
        }

        return $count;
    }

    /**
     * @return mixed[]
     */
    public function getSendDataForMessage(Message $message): array
    {
        $data = $this->doctrine
            ->getRepository(MessageQueue::class)
            ->getSendDataForMessage($message);

        $sum = 0;
        $res = [
            QueueStatusEnum::STATUS_INIT => 0,
            QueueStatusEnum::STATUS_ELKULDVE => 0,
            QueueStatusEnum::STATUS_HIBA => 0,
            QueueStatusEnum::STATUS_SIKERTELEN => 0,
            QueueStatusEnum::STATUS_VISSZAPATTANT => 0,
        ];

        foreach ($data as $row) {
            $res[$row['status']] = $row['num'];
            $sum += $row['num'];
        }

        $res['sum'] = $sum;

        return $res;
    }

    protected function getQueueRepository(): MessageQueueRepository
    {
        return $this->doctrine->getRepository(MessageQueue::class);
    }

    protected function getEmailQueueRepository(): EmailQueueRepository
    {
        return $this->doctrine->getRepository(EmailQueue::class);
    }

    protected function getMessageRepository(): MessageRepository
    {
        return $this->doctrine->getRepository(Message::class);
    }
}
