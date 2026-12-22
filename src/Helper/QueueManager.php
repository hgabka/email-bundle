<?php

namespace Hgabka\EmailBundle\Helper;

use DateMalformedStringException;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\ORM\NonUniqueResultException;
use Exception;
use Hgabka\EmailBundle\Entity\AbstractQueue;
use Hgabka\EmailBundle\Entity\Attachment;
use Hgabka\EmailBundle\Entity\EmailCampaign;
use Hgabka\EmailBundle\Entity\EmailQueue;
use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Entity\MessageQueue;
use Hgabka\EmailBundle\Enum\QueueStatusEnum;
use Hgabka\EmailBundle\Logger\MessageLogger;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use JsonException;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\RouterInterface;

use function in_array;
use function is_string;

use const JSON_THROW_ON_ERROR;

class QueueManager
{
    protected ?string $lastError = null;

    protected ?bool $forceLog = false;

    protected ?MailBuilder $mailBuilder = null;

    protected ?string $messageReturnPath = null;

    protected ?string $emailReturnPath = null;

    /**
     * @param array<string, mixed> $bounceConfig
     */
    public function __construct(
        protected Registry $doctrine,
        protected MailerInterface $mailer,
        protected MessageLogger $logger,
        protected RecipientManager $recipientManager,
        protected RouterInterface $router,
        protected HgabkaUtils $hgabkaUtils,
        protected array $bounceConfig,
        protected int $maxRetries,
        protected int $sendLimit,
        protected bool $loggingEnabled,
        protected int $deleteSentMessagesAfter,
        ?string $messageReturnPath,
        ?string $emailReturnPath,
    ) {
        $this->messageReturnPath = $messageReturnPath;
        $this->emailReturnPath = $emailReturnPath;
    }

    public function setMailBuilder(MailBuilder $mailBuilder): static
    {
        $this->mailBuilder = $mailBuilder;

        return $this;
    }

    public function log(string $message, bool $force = false): bool
    {
        if (!$this->forceLog && !$this->loggingEnabled && !$force) {
            return false;
        }

        $this->logger->getLogger()->info($message);

        return true;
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

    /**
     * @throws TransportExceptionInterface
     * @throws InvalidArgumentException
     */
    public function sendEmailQueue(EmailQueue $queue): bool
    {
        $to = unserialize($queue->getTo());
        $from = unserialize($queue->getFrom());

        $cc = $queue->getCc();
        if (!empty($cc)) {
            $cc = unserialize($cc);
        }

        $bcc = $queue->getBcc();
        if (!empty($bcc)) {
            $bcc = unserialize($bcc);
        }

        $embeds = $queue->getEmbeds();

        try {
            $message =
                new Email()
                    ->from(...$from)
                    ->to(...$to)
                    ->subject($queue->getSubject())
            ;

            if (!empty($cc)) {
                $message->cc(...$cc);
            }

            if (!empty($bcc)) {
                $message->bcc(...$bcc);
            }

            $contentText = $queue->getContentText();
            $contentHtml = $this->mailBuilder->embedImages($queue->getContentHtml(), $message);

            if (!empty($contentText)) {
                $message->text($contentText);
            }
            if (!empty($contentHtml)) {
                $message->html($contentHtml);
            }

            foreach ($embeds as $embed) {
                $message->embedFromPath($embed['path'], $embed['name'], $embed['content-type']);
            }

            foreach ($this->getAttachments($queue) as $attachment) {
                $content = $attachment->getContent();

                if ($content) {
                    $message->attach($content, $attachment->getFilename(), $attachment->getContentType());
                }
            }

            $headers = $message->getHeaders();
            $headers->addTextHeader('Hg-Email-Id', (string) $queue->getId());

            $returnPath = $queue->getReturnPath();

            if (!empty($returnPath)) {
                $message->returnPath(unserialize($returnPath));
            } else {
                $message->returnPath(...$message->getFrom());
            }

            $headers = $queue->getHeaders();

            if (!empty($headers)) {
                $this->mailBuilder->addHeadersFromArray($message, $headers);
            }

            try {
                $this->mailer->send($message);
            } catch (TransportException) {
                $this->setError('Sikertelen küldés', $queue);
                $this->doctrine->getManager()->flush();

                return false;
            }
            $queue->setStatus(QueueStatusEnum::STATUS_ELKULDVE);
            $this->doctrine->getManager()->flush();

            return true;
        } catch (Exception $e) {
            $this->setError($e->getMessage(), $queue);
            $this->doctrine->getManager()->flush();

            return false;
        }
    }

    /**
     * @throws TransportExceptionInterface
     * @throws InvalidArgumentException
     */
    public function sendMessageQueue(MessageQueue $queue): bool
    {
        $mailer = $this->mailer;
        $message = $queue->getMessage();

        if (!$message) {
            $queue->setStatus(QueueStatusEnum::STATUS_SIKERTELEN);
            $this->doctrine->getManager()->flush();
            $this->lastError = 'Hianyzo uzenet';
        }

        if (in_array($queue->getStatus(), [QueueStatusEnum::STATUS_SIKERTELEN, QueueStatusEnum::STATUS_VISSZAPATTANT], true)) {
            return false;
        }

        $toName = $queue->getToName();
        $toEmail = $queue->getToEmail();

        $to = empty($toName) ? new Address($toEmail) : new Address($toEmail, $toName);

        $bounceConfig = $this->bounceConfig;

        try {
            $params = json_decode($queue->getParameters(), true);

            if (!isset($params['type'])) {
                return false;
            }
            $recType = $this->recipientManager->getMessageRecipientType($params['type']);
            if (!$recType) {
                return false;
            }
            $recType->setParams($params['typeParams'] ?? []);
            if (!isset($params['vars'])) {
                $params['vars'] = [];
            }
            // $params['vars']['webversion'] = $this->router->generate('hgabka_email_message_webversion', ['id' => $queue->getId(), 'hash' => $queue->getHash()], UrlGeneratorInterface::ABSOLUTE_URL);

            ['mail' => $mail] = $this->mailBuilder->createMessageMail($message, $to, $queue->getLocale(), true, $params, $recType, true, false, $queue);
            /** @var Email $mail */
            $headers = $mail->getHeaders();
            $headers->addTextHeader('Hg-Message-Id', (string) $message->getId());

            if (isset($bounceConfig['account']['address'])) {
                $mail->returnPath($bounceConfig['account']['address']);
            } else {
                if (null === $this->messageReturnPath) {
                    $from = $mail->getFrom();
                    $mail->returnPath(...$from);
                } elseif (is_string($this->messageReturnPath)) {
                    $mail->returnPath($this->messageReturnPath);
                }
            }

            try {
                $mailer->send($mail);
            } catch (TransportException) {
                $this->setError('Sikertelen kuldes', $queue);
                $this->doctrine->getManager()->flush();

                return false;
            }
            $queue->setStatus(QueueStatusEnum::STATUS_ELKULDVE);
            $this->doctrine->getManager()->flush();

            return true;
        } catch (Exception $e) {
            $this->setError($e->getMessage(), $queue);
            $this->doctrine->getManager()->flush();

            return false;
        }
    }

    /**
     * @return Attachment[]
     */
    public function getAttachments(AbstractQueue $queue): array
    {
        return $this->doctrine->getRepository(Attachment::class)->getByQueue($queue);
    }

    public function setError(string $message, AbstractQueue $queue): void
    {
        $retries = $queue->getRetries();
        $this->lastError = $message;
        if (empty($retries)) {
            $retries = 0;
        }

        if (++$retries > $this->maxRetries) {
            $queue->setStatus(QueueStatusEnum::STATUS_SIKERTELEN);
            $this->lastError .= "\n$this->maxRetries probalkozas elerve, sikertelen statusz beallitva";
        } else {
            $queue->setRetries($retries)->setStatus(QueueStatusEnum::STATUS_HIBA);
        }
    }

    /**
     * @throws InvalidArgumentException
     * @throws JsonException
     * @throws NonUniqueResultException
     */
    public function addMessageToQueue(Message $message): bool
    {
        $this->deleteMessageFromQueue($message);

        $recipients = [];
        foreach ($message->getToData() as $toData) {
            $recType = $this->recipientManager->getMessageRecipientType($toData['type']);
            if (!$recType) {
                continue;
            }

            $recType->setParams($toData);
            $recTypeRecipients = $recType->getRecipients();
            if (isset($recTypeRecipients['to'])) {
                $recTypeRecipients = [$recTypeRecipients];
            }

            foreach ($recTypeRecipients as $recData) {
                $recipients[] = array_merge(['type' => $recType::class, 'typeParams' => $toData], $recData);
            }
        }

        foreach ($recipients as $recipient) {
            if (!isset($recipient['to'])) {
                continue;
            }

            $to = $this->translateEmailAddress($recipient['to']);
            $locale = $recipient['locale'] ?? null;

            $existing = $this
                ->doctrine
                ->getRepository(MessageQueue::class)
                ->getForMessageAndEmail($message, $to->getAddress())
            ;

            if ($existing) {
                continue;
            }
            $queue = new MessageQueue();
            $queue->setMessage($message);
            $queue->setToEmail($to->getAddress());
            $queue->setToName($to->getName());
            $queue->setLocale($locale);
            $queue->setParameters(json_encode($recipient, JSON_THROW_ON_ERROR));
            $queue->setRetries(0);
            $queue->setStatus(QueueStatusEnum::STATUS_INIT);

            $em = $this->doctrine->getManager();
            $em->persist($queue);
            $em->flush();
        }

        return true;
    }

    /**
     * @param iterable<Attachment> $attachments
     * @param array<string, mixed> $headers
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function addEmailMessageToQueue(?Email $message, iterable $attachments, array $headers = [], ?DateTimeImmutable $sendAt = null, bool|EmailCampaign $campaign = false): ?Email
    {
        if (!$message) {
            return null;
        }

        /** @var Email $message */
        $queue = new EmailQueue();
        $queue->setSendAt($sendAt);
        $queue->setFrom(serialize($message->getFrom()));
        $queue->setTo(serialize($message->getTo()));
        $queue->setCc(serialize($message->getCc()));
        $queue->setBcc(serialize($message->getBcc()));
        $queue->setSubject($message->getSubject());
        $queue->setContentText(MailHelper::bodyToString($message->getTextBody()));
        $queue->setContentHtml(MailHelper::bodyToString($message->getHtmlBody()));
        $queue->setHeaders($headers);

        $returnPath = $message->getReturnPath();
        $queue->setReturnPath(empty($returnPath) ? null : serialize($returnPath));

        $r = new ReflectionProperty(Email::class, 'attachments');
        $atts = $r->getValue($message);
        $queueAtts = [];
        if (!empty($atts)) {
            foreach ($atts as $att) {
                if ($att['inline']) {
                    $queueAtts[] = $att;
                }
            }
        }
        $queue->setEmbeds($queueAtts);

        if ($campaign instanceof EmailCampaign) {
            $queue->setCampaign($campaign);
        }

        $em = $this->doctrine->getManager();
        $em->persist($queue);
        $em->flush();

        foreach ($attachments as $attachment) {
            $newAttachment = new Attachment();
            $newAttachment->setType($queue::class);
            $newAttachment->setOwnerId($queue->getId());
            /** @var Media $media */
            $media = $attachment->getMedia();
            $name = $media->translate($this->hgabkaUtils->getCurrentLocale())->getName();
            $newAttachment->setFilename(empty($name) ? $media->getOriginalFilename() : $name);
            $newAttachment->setContent($this->mailBuilder->getMediaContent($media));
            $newAttachment->setContentType($media->getContentType());
            $newAttachment->setLocale($attachment->getLocale());

            $em->persist($newAttachment);
        }

        $em->flush();

        return $message;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * @throws InvalidArgumentException
     * @throws TransportExceptionInterface
     *
     * @return array{total: int, sent: int, fail: int}
     */
    public function sendEmails(?int $limit = null): array
    {
        if (empty($limit)) {
            $limit = $this->sendLimit;
        }

        $this->log('Uzenetek kuldese (limit: ' . $limit . ')');

        $count = $sent = $fail = 0;

        $queueRepo = $this->doctrine->getRepository(EmailQueue::class);
        $errorQueues = $queueRepo->getErrorQueuesForSend($limit);

        foreach ($errorQueues as $queue) {
            $to = $this->translateEmailAddress(unserialize($queue->getTo()));
            $email = $to->getAddress();

            if ($this->sendEmailQueue($queue)) {
                $this->log('Sikertelen kuldes ujra. Email kuldese sikeres. Email: ' . $email);
                $this->doctrine->getManager()->remove($queue);
                ++$sent;
            } else {
                $this->log('Sikertelen kuldes ujra. Email kuldes sikertelen. Email: ' . $email . ' Hiba: ' . $this->getLastError());
                ++$fail;
            }
        }

        $this->doctrine->getManager()->flush();

        if ($sent >= $limit) {
            $this->log('Limit elerve, kuldes vege');

            return ['total' => $count, 'sent' => $sent, 'fail' => $fail];
        }

        $queues = $queueRepo->getNotSentQueuesForSend($limit - $sent);

        foreach ($queues as $queue) {
            ++$count;
            $to = $this->translateEmailAddress(unserialize($queue->getTo()));
            $email = $to->getAddress();

            if ($this->sendEmailQueue($queue)) {
                $this->log('Email kuldese sikeres. Email: ' . $email);

                $days = $this->deleteSentMessagesAfter;

                if (empty($days)) {
                    $this->doctrine->getManager()->remove($queue);
                }
                ++$sent;
            } else {
                $this->log('Email kuldes sikertelen. Email: ' . $email . ' Hiba: ' . $this->getLastError());
                ++$fail;
            }
        }

        $this->doctrine->getManager()->flush();

        if ($count >= $limit) {
            $this->log('Limit elerve, kuldes vege');
        } else {
            $this->log('Nincs tobb kuldendo email, kuldes vege');
        }

        return ['total' => $count, 'sent' => $sent, 'fail' => $fail];
    }

    /**
     * @throws TransportExceptionInterface
     * @throws InvalidArgumentException
     *
     * @return array{total: int, sent: int, fail: int}
     */
    public function sendMessages(?int $limit = null): array
    {
        if (empty($limit)) {
            $limit = $this->sendLimit;
        }

        $this->log('Uzenetek kuldese (limit: ' . $limit . ')');

        $count = $sent = $fail = 0;

        $queueRepo = $this->doctrine->getRepository(MessageQueue::class);
        $errorQueues = $queueRepo->getErrorQueuesForSend($limit);

        foreach ($errorQueues as $queue) {
            ++$count;
            $email = $queue->getToEmail();

            if ($this->sendMessageQueue($queue)) {
                $this->log('Sikertelen kuldes ujra. Email kuldese sikeres. Email: ' . $email);
                ++$sent;
            } else {
                $this->log('Sikertelen kuldes ujra. Email kuldes sikertelen. Email: ' . $email . ' Hiba: ' . $this->getLastError());
                ++$fail;
            }
        }

        if ($sent >= $limit) {
            $this->log('Limit elerve, kuldes vege');

            return ['total' => $count, 'sent' => $sent, 'fail' => $fail];
        }

        $queues = $queueRepo->getNotSentQueuesForSend($limit - $sent);

        foreach ($queues as $queue) {
            ++$count;
            $email = $queue->getToEmail();
            if ($this->sendMessageQueue($queue)) {
                $this->log('Email kuldese sikeres. Email: ' . $email);
                ++$sent;
            } else {
                $this->log('Email kuldes sikertelen. Email: ' . $email . ' Hiba: ' . $this->getLastError());
                ++$fail;
            }
        }

        if ($count >= $limit) {
            $this->log('Limit elerve, kuldes vege');
        } else {
            $this->log('Nincs tobb kuldendo email, kuldes vege');
        }

        return ['total' => $count, 'sent' => $sent, 'fail' => $fail];
    }

    public function deleteMessageFromQueue(Message $message): void
    {
        $this->doctrine->getRepository(MessageQueue::class)->deleteMessageFromQueue($message);
    }

    public function deleteEmailFromQueue(string $email): void
    {
        $this->doctrine->getRepository(MessageQueue::class)->deleteEmailFromQueue($email);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function deleteEmailFromEmailQueue(string $email, ?EmailCampaign $campaign = null, bool $withFlush = true): void
    {
        $em = $this->doctrine->getManager();

        $queues = $this->doctrine->getRepository(EmailQueue::class)->getQueues($campaign);
        foreach ($queues as $queue) {
            if ($queue->isForEmail($email)) {
                $em->remove($queue);
            }
        }

        if ($withFlush) {
            $em->flush();
        }
    }

    /**
     * @throws DateMalformedStringException
     */
    public function clearMessageQueue(): int
    {
        return $this->doctrine->getRepository(MessageQueue::class)->clearQueue($this->deleteSentMessagesAfter);
    }

    /**
     * @param Address|array<int|string, null|Address|string>|string $address
     */
    public function translateEmailAddress(Address|array|string $address): Address
    {
        return $this->recipientManager->translateEmailAddress($address);
    }
}
