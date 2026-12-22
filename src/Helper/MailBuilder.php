<?php

namespace Hgabka\EmailBundle\Helper;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\Persistence\ObjectRepository;
use Exception;
use Gaufrette\Exception\FileNotFound;
use Hgabka\EmailBundle\Entity\Attachment;
use Hgabka\EmailBundle\Entity\EmailTemplate;
use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Entity\MessageQueue;
use Hgabka\EmailBundle\Entity\MessageSubscriber;
use Hgabka\EmailBundle\Event\BuildMessageMailEvent;
use Hgabka\EmailBundle\Event\BuildTemplateMailEvent;
use Hgabka\EmailBundle\Event\MailBuilderEvents;
use Hgabka\EmailBundle\Event\MailRecipientEvent;
use Hgabka\EmailBundle\Event\MailSenderEvent;
use Hgabka\EmailBundle\Message\UnsubscribeLinkMessageVar;
use Hgabka\EmailBundle\Message\UnsubscribeUrlMessageVar;
use Hgabka\EmailBundle\Model\EmailTemplateTypeInterface;
use Hgabka\EmailBundle\Model\MessageRecipientTypeInterface;
use Hgabka\EmailBundle\Model\MessageVarInterface;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\MediaManager;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function is_array;
use function is_string;

use const FILTER_VALIDATE_URL;

class MailBuilder
{
    /**
     * @var null|array<string, mixed>
     */
    protected ?array $config = null;

    /**
     * @var array<class-string, MessageVarInterface>
     */
    protected array $messageVars = [];

    /** @var null|iterable<MessageVarInterface> tagged (hg_email.message_var) services, ordered by tag priority */
    private ?iterable $pendingMessageVars;

    /**
     * MailBuilder constructor.
     *
     * @param iterable<MessageVarInterface> $messageVars
     */
    public function __construct(
        protected Registry $doctrine,
        protected RequestStack $requestStack,
        protected ParamSubstituter $paramSubstituter,
        protected TranslatorInterface $translator,
        protected HgabkaUtils $hgabkaUtils,
        protected RouterInterface $router,
        protected MediaManager $mediaManager,
        protected RecipientManager $recipientManager,
        protected EventDispatcherInterface $eventDispatcher,
        protected TemplateTypeManager $templateTypeManager,
        protected LayoutManager $layoutManager,
        protected MailHelper $mailHelper,
        iterable $messageVars = [],
    ) {
        $this->pendingMessageVars = $messageVars;
    }

    public function addMessageVar(MessageVarInterface $messageVar, ?int $priority = null): void
    {
        $this->loadMessageVars();
        $alias = $messageVar::class;

        if (null !== $priority) {
            $messageVar->setPriority($priority);
        }

        $this->messageVars[$alias] = $messageVar;
        uasort($this->messageVars, static function ($type1, $type2) {
            $p1 = (null === $type1->getPriority() ? 0 : $type1->getPriority());
            $p2 = (null === $type2->getPriority() ? 0 : $type2->getPriority());

            return $p2 <=> $p1;
        });
    }

    /**
     * @return null|array<string, mixed>
     */
    public function getConfig(): ?array
    {
        return $this->config;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function setConfig(array $config): void
    {
        $this->config = $config;
    }

    public function getDefaultFromName(): ?string
    {
        $default = $this->getDefaultFrom();

        return $default->getName();
    }

    public function getDefaultFromEmail(): string
    {
        $default = $this->getDefaultFrom();

        return $default->getAddress();
    }

    public function getDefaultFrom(): Address
    {
        $senderData = $this->config['default_sender'];
        $event = new MailSenderEvent($this);
        $event->setSenderData($senderData);

        $this->eventDispatcher->dispatch($event, MailBuilderEvents::SET_DEFAULT_SENDER);

        return $this->translateEmailAddress($event->getSenderData());
    }

    /**
     * @return array<string, mixed>
     */
    public function getDefaultTo(): array
    {
        $recipientData = [];
        $recipientData['to'] = $this->translateEmailAddress($this->config['default_recipient']);
        $recipientData['locale'] = $this->config['default_recipient']['locale'] ?? null;
        $event = new MailRecipientEvent($this);
        $event->setRecipientData($recipientData);

        $this->eventDispatcher->dispatch($event, MailBuilderEvents::SET_DEFAULT_RECIPIENT);

        $recipientData = $event->getRecipientData();
        $recipientData['locale'] ??= null;

        return $recipientData;
    }

    /**
     * email cím formázás.
     *
     * @param Address|array<int|string, null|Address|string>|string $address
     */
    public function translateEmailAddress(Address|array|string $address): Address
    {
        return $this->recipientManager->translateEmailAddress($address);
    }

    /**
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $sendParams
     *
     * @throws Exception
     *
     * @return false|list<array{message: Email, locale: string}>
     */
    public function createTemplateMessage(EmailTemplateTypeInterface|string $class, array $parameters = [], array $sendParams = [], ?string $locale = null, bool $embedImages = true): array|false
    {
        if ($class instanceof EmailTemplateTypeInterface) {
            $templateType = $class;
        } elseif (!$templateType = $this->templateTypeManager->getTemplateType($class)) {
            throw new InvalidArgumentException('Invalid template type: ' . $class);
        }

        $template = $this->templateTypeManager->getTemplateEntity($templateType);

        $paramArray = $parameters;
        $templateType->setParameters($paramArray);

        $paramFrom = !empty($sendParams['from']) ? $sendParams['from'] : $this->getTemplateSender($templateType, $template, $locale);

        $paramTos = $this->recipientManager->getTemplateParamTos($sendParams, $template, $locale, $this->getDefaultTo());

        if (!empty($sendParams['cc'])) {
            $paramCc = $sendParams['cc'];
        } elseif ($templateType->isCcEditable()) {
            $paramCc = $this->recipientManager->composeCc($template->getCcData(), $locale, $this->getDefaultTo());
        } elseif (!empty($templateType->getDefaultCc())) {
            $ccData = $this->recipientManager->getCcDataByTemplate($template);
            $paramCc = $this->recipientManager->composeCc($ccData, $locale, $this->getDefaultTo());
        }

        if (!empty($sendParams['bcc'])) {
            $paramBcc = $sendParams['bcc'];
        } elseif ($templateType->isBccEditable()) {
            $paramBcc = $this->recipientManager->composeCc($template->getBccData(), $locale, $this->getDefaultTo());
        } elseif (!empty($templateType->getDefaultBcc())) {
            $bccData = $this->recipientManager->getBccDataByTemplate($template);
            $paramBcc = $this->recipientManager->composeCc($bccData, $locale, $this->getDefaultTo());
        }

        if (empty($paramFrom) || empty($paramTos)) {
            return false;
        }
        $messages = [];

        if (isset($paramTos['to'])) {
            $paramTos = [$paramTos];
        }

        foreach ($paramTos as $paramToRow) {
            $locale = $this->hgabkaUtils->getCurrentLocale($paramToRow['locale'] ?? null);

            $templateType->setLocale($locale);
            $params = [];
            foreach ($templateType->getVariableValues() as $placeholder => $data) {
                $params[$placeholder] = [
                    'value' => $data['value'],
                ];

                if (isset($data['type'])) {
                    $params[$placeholder]['type'] = $data['type'];
                }
            }
            $params = $this->paramSubstituter->normalizeParams($params);
            $paramTo = $paramToRow['to'];
            $this->addDefaultParams($paramFrom, $paramTo, $params);

            $mail = new Email();
            $this->renderTemplate($template, $templateType, $params, $locale, $mail, $sendParams, $embedImages);

            $attachments = $this->doctrine->getRepository(Attachment::class)->getByTemplate($template, $locale);

            foreach ($attachments as $attachment) {
                /** @var Attachment $attachment */
                $media = $attachment->getMedia();

                if ($media) {
                    $path = $this->mediaManager->getMediaPath($media);
                    $name = $media->translate($this->hgabkaUtils->getCurrentLocale())->getName();
                    $mail->attachFromPath($path, empty($name) ? $media->getOriginalFilename() : $name, $media->getContentType());
                }
            }

            try {
                $mail->from($this->translateEmailAddress($paramFrom));
                $mail->to($this->translateEmailAddress($paramTo));

                if (!empty($paramCc)) {
                    $this->addCcToMail($mail, $paramCc, RecipientManager::RECIPIENT_TYPE_CC);
                }

                if (!empty($paramBcc)) {
                    $this->addCcToMail($mail, $paramBcc, RecipientManager::RECIPIENT_TYPE_BCC);
                }

                if (!empty($sendParams['attachments'])) {
                    $attachments = $sendParams['attachments'];
                    if (is_string($attachments)) {
                        $attachments = [$attachments];
                    }

                    foreach ($attachments as $attachment) {
                        if (is_string($attachment)) {
                            if (!is_file($attachment)) {
                                continue;
                            }
                            $mail->attachFromPath($attachment);
                        } elseif (isset($attachment['media']) || isset($attachment['media_id'])) {
                            $media = isset($attachment['media']) && $attachment['media'] instanceof Media
                                ? $attachment['media']
                                : (!empty($attachment['media_id']) ? $this->doctrine->getRepository(Media::class)->find($attachment['media_id']) : null)
                            ;
                            if (!$media instanceof Media) {
                                continue;
                            }

                            $mail->attachFromPath(
                                $this->mediaManager->getMediaPath($media),
                                $attachment['filename'] ?? $media->getOriginalFilename(),
                                $attachment['mime'] ?? $media->getContentType(),
                            );
                        } else {
                            $filename = $attachment['path'] ?? '';
                            if (!is_file($filename)) {
                                continue;
                            }

                            $mail->attachFromPath($filename, $attachment['filename'] ?? null, $attachment['mime'] ?? null);
                        }
                    }
                }

                if (!isset($sendParams['return_path'])) {
                    $from = $mail->getFrom();
                    $mail->returnPath(...$from);
                } else {
                    $mail->returnPath($this->translateEmailAddress($sendParams['return_path']));
                }

                if (isset($sendParams['reply_to'])) {
                    $mail->replyTo($sendParams['reply_to']);
                }

                if (isset($sendParams['headers'])) {
                    $this->mailHelper->addHeadersFromArray($mail, $sendParams['headers']);
                }

                $templateType->alterEmail($mail);

                $messages[] = ['message' => $mail, 'locale' => $locale];
            } catch (Exception $e) {
                throw $e;
            }
        }

        return $messages;
    }

    /**
     * The sender of a template: the default of the type, or (editable sender) the one set on the template.
     *
     * @throws InvalidArgumentException          when the type has no sender
     * @throws ServiceCircularReferenceException
     * @throws RuntimeException
     *
     * @return Address|array<string, string>|string
     */
    public function getTemplateSender(EmailTemplateTypeInterface $templateType, ?EmailTemplate $template, ?string $locale = null): array|string|Address
    {
        if ($templateType->isSenderEditable()) {
            return $this->getFromFromTemplate($template, $this->hgabkaUtils->getCurrentLocale($locale));
        }

        if (empty($templateType->getDefaultFromEmail())) {
            throw new InvalidArgumentException('The template type ' . $templateType::class . ' has no sender set. Provide sender for the email or return a default email in the getDefaultFromName method of the type.');
        }

        return empty($templateType->getDefaultFromName())
            ? $templateType->getDefaultFromEmail()
            : [$templateType->getDefaultFromEmail() => $templateType->getDefaultFromName()]
        ;
    }

    /**
     * The variables of the sender and the recipient of a mail (the ones every template has).
     *
     * @param Address|array<int|string, null|Address|string>|string $from
     * @param Address|array<int|string, null|Address|string>|string $to
     *
     * @throws InvalidArgumentException
     *
     * @return array<string, string>
     */
    public function createFromToParams(Address|array|string $from, Address|array|string $to): array
    {
        $params = [];
        $this->addDefaultParams($from, $to, $params);

        return $params;
    }

    /**
     * Renders the subject, the bodies and the layout of a template into the mail: the one place that knows how a
     * template becomes a mail, so a preview shows exactly what the recipient gets.
     *
     * @param array<string, mixed> $params     the normalized variables, with the sender and recipient ones (see addDefaultParams())
     * @param array<string, mixed> $sendParams passed on to the layout
     * @param bool                 $preview    true for a preview in the admin (the event listeners get to know it)
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     *
     * @return array{subject: string, html: null|string, text: null|string}
     */
    public function renderTemplate(
        EmailTemplate $template,
        EmailTemplateTypeInterface $templateType,
        array $params,
        string $locale,
        Email $mail,
        array $sendParams = [],
        bool $embedImages = true,
        bool $preview = false,
    ): array {
        // an empty subject is an empty string, not null (Email::subject() takes a string)
        $subject = (string) $this->paramSubstituter->substituteParams($template->translate($locale)->getSubject(), $params, true);

        $mail->subject($subject);

        $bodyText = $this->paramSubstituter->substituteParams($template->translate($locale)->getContentText(), $params, true);
        $bodyHtml = $this->paramSubstituter->prepareHtml($mail, $template->translate($locale)->getContentHtml(), $params, true, $embedImages);
        $event = new BuildTemplateMailEvent();
        $event
            ->setBuilder($this)
            ->setTemplateType($templateType)
            ->setBody($bodyHtml)
            ->setLocale($locale)
            ->setParams($params)
            ->setParamSubstituter($this->paramSubstituter)
            ->setPreview($preview)
        ;
        $this->eventDispatcher->dispatch($event, MailBuilderEvents::BUILD_TEMPLATE_MAIL);
        if (!empty($event->getBody())) {
            $bodyHtml = $event->getBody();
        }

        if ($this->config['auto_create_text_parts'] && !empty(trim((string) $bodyHtml)) && empty(trim((string) $bodyText))) {
            $bodyText = $this->hgabkaUtils->convertHtml($bodyHtml);
        }

        $layout = $template->getLayout();

        $layoutParams = array_merge($params, [
            'subject' => $subject,
            'send_params' => $sendParams,
        ]);
        $bodyHtml = $this->layoutManager->applyLayout($bodyHtml, $layout, $mail, $locale, $layoutParams, $sendParams['layout_file'] ?? null);

        if ('' !== $bodyText) {
            $mail->text($bodyText);
        }

        if ('' !== $bodyHtml) {
            $mail->html($bodyHtml);
        }

        return ['subject' => $subject, 'html' => $bodyHtml, 'text' => $bodyText];
    }

    public function layoutsEditable(): bool
    {
        return $this->config['editable_layouts'];
    }

    public function embedImages(string $html, Email $mail): ?string
    {
        return $this->paramSubstituter->embedImages($html, $mail);
    }

    /**
     * @param array<string, mixed>                                  $parameters
     * @param Address|array<int|string, null|Address|string>|string $to
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     * @throws ServiceCircularReferenceException
     *
     * @return array<int|string, mixed>
     */
    public function createMessageMail(Message $message, Address|array|string $to, ?string $locale = null, bool $addCcs = true, array $parameters = [], ?MessageRecipientTypeInterface $recType = null, bool $embedImages = true, bool $webversion = false, ?MessageQueue $queue = null): array
    {
        $locale = $this->hgabkaUtils->getCurrentLocale($locale);
        /** @var array<string, mixed> $params */
        $params = [];
        $paramFrom = $this->getFromFromMessage($message, $locale);

        $this->addDefaultParams($paramFrom, $to, $params);

        /*        $subscriber = $this->getSubscriberRepository()->findOneBy(['email' => $params['email']]);

                $unsubscribeUrl = $this->router->generate('hg_email_message_unsubscribe', ['token' => $subscriber ? $subscriber->getToken() : 'XXX', '_locale' => $locale], UrlGeneratorInterface::ABSOLUTE_URL);
                $unsubscribeLink = '<a href="'.$unsubscribeUrl.'">'.$this->translator->trans('hg_email.message_unsubscribe_default_text').'</a>';
                $params['unsubscribe'] = $unsubscribeUrl;
                $params['unsubscribe_link'] = $unsubscribeLink;*/

        $vars = $parameters['vars'] ?? [];
        foreach ($vars as $key => $value) {
            $params[$key] = $value;
        }

        $toAddress = $this->translateEmailAddress($to);

        $this->loadMessageVars();
        foreach ($this->messageVars as $messageVar) {
            $value = $messageVar->getValue($message, $paramFrom, $toAddress, $locale, $queue);

            if (null !== $value) {
                $params[$messageVar->getPlaceholder()] = [
                    'type' => $messageVar->getType(),
                    'value' => $value,
                ];
            }
        }

        // the variables that win over the ones of the message (a preview has no queue, so the variables made of it
        // are empty: the caller gives their sample)
        foreach ($parameters['final_vars'] ?? [] as $key => $value) {
            $params[$key] = $value;
        }

        $subject = $this->paramSubstituter->substituteParams($message->translate($locale)->getSubject(), $params);
        $mail = new Email();
        $mail->subject($subject);

        $bodyText = $this->paramSubstituter->substituteParams($message->translate($locale)->getContentText(), $params);
        $bodyHtml = $this->paramSubstituter->prepareHtml($mail, $message->translate($locale)->getContentHtml(), $params, false, $embedImages);

        $event = new BuildMessageMailEvent();
        $event
            ->setBuilder($this)
            ->setParams($parameters['params'] ?? [])
            ->setRecipientType($recType)
            ->setMessage($message)
            ->setBody($bodyHtml)
            ->setLocale($locale)
        ;

        $this->eventDispatcher->dispatch($event, MailBuilderEvents::BUILD_MESSAGE_MAIL);
        if (!empty($event->getBody())) {
            $bodyHtml = $event->getBody();
        }

        if ($this->config['auto_create_text_parts'] && !empty(trim((string) $bodyHtml)) && empty(trim((string) $bodyText))) {
            $bodyText = $this->hgabkaUtils->convertHtml($bodyHtml);
        }

        $layout = $message->getLayout();
        $layoutParams = array_merge($params, [
            'subject' => $subject,
        ]);

        $bodyHtml = $this->layoutManager->applyLayout($bodyHtml, $layout, $mail, $locale, $layoutParams, null, $webversion);

        if ('' !== $bodyText) {
            $mail->text($bodyText);
        }

        if ('' !== $bodyHtml) {
            $mail->html($bodyHtml);
        }

        $attachments = $this
            ->doctrine
            ->getRepository(Attachment::class)
            ->getByMessage($message, $locale)
        ;

        foreach ($attachments as $attachment) {
            /** @var Attachment $attachment */
            $media = $attachment->getMedia();

            if ($media) {
                $path = $this->mediaManager->getMediaPath($media);
                $name = $media->translate($this->hgabkaUtils->getCurrentLocale())->getName();
                $mail->attachFromPath($path, empty($name) ? $media->getOriginalFilename() : $name, $media->getContentType());
            }
        }

        $mail->to($toAddress);

        $mail->from($this->translateEmailAddress($paramFrom));
        if (!empty($params['unsubscribe_url'])) {
            $url = is_string($params['unsubscribe_url']) ? $params['unsubscribe_url'] : ($params['unsubscribe_url']['value'] ?? '');

            // an address only (a preview has "#")
            if (!empty($url) && false !== filter_var($url, FILTER_VALIDATE_URL)) {
                $mail->getHeaders()->addTextHeader('List-Unsubscribe', '<' . $url . '>');
            }
        }

        if ($addCcs) {
            $this->addCcToMail($mail, $this->recipientManager->composeCc($message->getCcData(), $locale, $this->getDefaultTo()), RecipientManager::RECIPIENT_TYPE_CC);
            $this->addCcToMail($mail, $this->recipientManager->composeCc($message->getBccData(), $locale, $this->getDefaultTo()), RecipientManager::RECIPIENT_TYPE_BCC);
        }

        return ['bodyHtml' => $bodyHtml, 'mail' => $mail];
    }

    /**
     * @throws FileNotFound
     * @throws InvalidArgumentException
     */
    public function getMediaContent(Media $media): ?string
    {
        return $this->mediaManager->getMediaContent($media);
    }

    /**
     * The variables of a message for a preview, where there is no queue (no recipient, no unsubscribe token): the
     * variables that are made of a queue get a sample ("#" for the unsubscribe address), the others that would be
     * empty and the variables of the recipient types are shown as their labels ("«Name»"). Pass the result as
     * $parameters['final_vars'] of createMessageMail().
     *
     * @throws InvalidArgumentException
     *
     * @return array<int|string, array<string, string>|string>
     */
    public function getMessagePreviewVars(Message $message, string $locale): array
    {
        $this->loadMessageVars();

        $vars = [];
        foreach ($this->getMessageVariablesByToData($message->getToData()) as $placeholder => $varData) {
            $vars[$placeholder] = '«' . $this->translator->trans((string) ($varData['label'] ?? $placeholder), [], null, $locale) . '»';
        }

        foreach ($this->messageVars as $messageVar) {
            if (!$messageVar->isEnabled($message)) {
                continue;
            }

            if ($messageVar instanceof UnsubscribeLinkMessageVar) {
                $value = '<a href="#">' . $this->translator->trans('hg_email.title.unsubscribe', [], 'messages', $locale) . '</a>';
            } elseif ($messageVar instanceof UnsubscribeUrlMessageVar) {
                $value = '#';
            } else {
                $value = $messageVar->getValue($message, null, null, $locale);
                if ('' === $value) {
                    $value = '«' . $messageVar->getLabel() . '»';
                }
            }

            if (null !== $value) {
                $vars[$messageVar->getPlaceholder()] = ['type' => $messageVar->getType(), 'value' => $value];
            }
        }

        return $vars;
    }

    /**
     * @throws InvalidArgumentException
     *
     * @return array<int|string, mixed>
     */
    public function getMessageVars(?Message $message = null): array
    {
        $vars = $this->getFromToParams();

        $this->loadMessageVars();
        foreach ($this->messageVars as $messageVar) {
            $enabled = $messageVar->isEnabled($message);
            if ($enabled) {
                $vars[$messageVar->getLabel()] = $messageVar->getPlaceholder();
            }
        }

        $messageVars = $message ? $this->getMessageVariablesByToData($message->getToData()) : [];

        foreach ($messageVars as $placeholder => $varData) {
            $vars[$this->translator->trans($varData['label'])] = $placeholder;
        }

        return $vars;
    }

    /**
     * @param null|array<int|string, array<string, mixed>> $toData
     *
     * @return array<int|string, array<string, mixed>>
     */
    public function getMessageVariablesByToData(?array $toData): array
    {
        if (empty($toData)) {
            return [];
        }

        $vars = [];
        foreach ($toData as $recipientTypeData) {
            if (empty($recipientTypeData['type']) || !($recType = $this->recipientManager->getMessageRecipientType($recipientTypeData['type']))) {
                continue;
            }

            $vars = array_merge($vars, $recType->getMessageVariables());
        }

        return $vars;
    }

    /**
     * @throws InvalidArgumentException
     *
     * @return array<string, string>
     */
    public function getFromToParams(): array
    {
        $toNameLabel = $this->translateDefaultVariable('hg_email.variables.to') . '_' . $this->translateDefaultVariable('hg_email.variables.name');
        $toEmailLabel = $this->translateDefaultVariable('hg_email.variables.to') . '_' . $this->translateDefaultVariable('hg_email.variables.email');

        $fromNameLabel = $this->translateDefaultVariable('hg_email.variables.from') . '_' . $this->translateDefaultVariable('hg_email.variables.name');
        $fromEmailLabel = $this->translateDefaultVariable('hg_email.variables.from') . '_' . $this->translateDefaultVariable('hg_email.variables.email');

        return [
            $this->translator->trans('hg_email.variables.labels.to_email') => $toEmailLabel,
            $this->translator->trans('hg_email.variables.labels.to_name') => $toNameLabel,
            $this->translator->trans('hg_email.variables.labels.from_email') => $fromEmailLabel,
            $this->translator->trans('hg_email.variables.labels.from_name') => $fromNameLabel,
        ];
    }

    public function isMessageCcEditable(): bool
    {
        return $this->config['message_with_cc'] ?? false;
    }

    public function isMessageBccEditable(): bool
    {
        return $this->config['message_with_bcc'] ?? false;
    }

    /**
     * @throws RuntimeException
     */
    public function getFromFromMessage(Message $message, ?string $locale = null): Address
    {
        $defaultName = $this->getDefaultFromName();
        $defaultEmail = $this->getDefaultFromEmail();
        $name = $message->getFromName($locale) ?? $defaultName;
        $email = $message->getFromEmail($locale) ?? $defaultEmail;

        return empty($name) ? new Address($email) : new Address($email, $name);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function translateDefaultVariable(string $code): string
    {
        return $this->translator->trans($code, [], 'messages', $this->hgabkaUtils->getDefaultLocale());
    }

    /**
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function getTemplatetypeEntity(EmailTemplateTypeInterface|string $typeOrClass): ?EmailTemplate
    {
        if (is_string($typeOrClass)) {
            $type = $this->templateTypeManager->getTemplateType($typeOrClass);
        } else {
            $type = $typeOrClass;
        }

        if (!$type instanceof EmailTemplateTypeInterface) {
            throw new InvalidArgumentException('Invalid template type: ' . get_debug_type($typeOrClass));
        }

        return $this->templateTypeManager->getTemplateEntity($type);
    }

    /**
     * @param null|array<string, mixed> $headers
     */
    public function addHeadersFromArray(Email $message, ?array $headers): void
    {
        $this->mailHelper->addHeadersFromArray($message, $headers);
    }

    /**
     * @param Address|array<int|string, null|Address|array<string, string>|string>|string $paramCc
     */
    protected function addCcToMail(Email $mail, Address|array|string $paramCc, string $type): void
    {
        $method = RecipientManager::RECIPIENT_TYPE_BCC === $type ? 'bcc' : 'cc';
        if (is_string($paramCc)) {
            $mail->{$method}(Address::create($paramCc));

            return;
        }

        if (is_array($paramCc)) {
            reset($paramCc);
            if (is_numeric(key($paramCc))) {
                foreach ($paramCc as $cc) {
                    if (null !== $cc) {
                        $mail->{'add' . ucfirst($method)}($this->translateEmailAddress($cc));
                    }
                }

                return;
            }
        }

        // the list form has been handled above, what is left is a single address definition
        /** @var Address|array<int|string, null|Address|string> $paramCc */
        $mail->{$method}($this->translateEmailAddress($paramCc));
    }

    /**
     * @throws RuntimeException
     */
    protected function getFromFromTemplate(?EmailTemplate $template = null, ?string $locale = null): Address
    {
        $defaultName = $this->getDefaultFromName();
        $defaultEmail = $this->getDefaultFromEmail();

        $name = $template ? $template->getFromName($locale) : null;
        if (empty($name)) {
            $name = empty($defaultName) ? null : $defaultName;
        }

        $email = $template ? $template->getFromEmail($locale) : null;
        if (empty($email)) {
            $email = $defaultEmail;
        }

        return empty($name) ? new Address($email) : new Address($email, $name);
    }

    /**
     * @param Address|array<int|string, null|Address|string>|string $paramFrom
     * @param Address|array<int|string, null|Address|string>|string $paramTo
     * @param array<string, mixed>                                  $params
     *
     * @throws InvalidArgumentException
     */
    protected function addDefaultParams(Address|array|string $paramFrom, Address|array|string $paramTo, array &$params): void
    {
        $to = $this->translateEmailAddress($paramTo);
        $from = $this->translateEmailAddress($paramFrom);

        $toName = $to->getName();
        $toEmail = $to->getAddress();

        $fromName = $from->getName();
        $fromEmail = $from->getAddress();

        foreach (array_combine(
            array_values($this->getFromToParams()),
            [
                $toEmail,
                $toName,
                $fromEmail,
                $fromName,
            ],
        ) as $fromToParamKey => $fromToParamValue) {
            $params[$fromToParamKey] = $fromToParamValue;
        }
    }

    /**
     * @return null|ObjectRepository<MessageSubscriber>
     */
    protected function getSubscriberRepository(): ?ObjectRepository
    {
        return $this->doctrine->getRepository(MessageSubscriber::class);
    }

    private function loadMessageVars(): void
    {
        if (null === $this->pendingMessageVars) {
            return;
        }

        $pending = $this->pendingMessageVars;
        $this->pendingMessageVars = null;

        // the iterator already yields the services in tag priority order
        $loaded = [];
        foreach ($pending as $messageVar) {
            $loaded[$messageVar::class] = $messageVar;
        }
        $this->messageVars = $loaded + $this->messageVars;
    }
}
