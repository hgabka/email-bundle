<?php

namespace Hgabka\EmailBundle\Helper;

use Hgabka\EmailBundle\Entity\EmailLayout;
use Hgabka\EmailBundle\Entity\EmailTemplate;
use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Model\EmailTemplateTypeInterface;
use Hgabka\EmailBundle\Recipient\DefaultMessageRecipientType;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\Intl\Exception\MissingResourceException;
use Symfony\Component\Intl\Locales;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;

use function in_array;
use function is_array;
use function is_string;

/**
 * Previews of the mail of a template and of a layout in the admin, with what the editor has on the screen.
 *
 * The template and the layout are built from the posted values and are never persisted (nothing here touches the
 * entity manager), so a preview cannot change the database. The mail is rendered by MailBuilder::renderTemplate(),
 * the code that renders the real mails, with sample values instead of real data (see TemplateSampleValues).
 */
readonly class TemplatePreview
{
    public function __construct(
        private MailBuilder $builder,
        private TemplateTypeManager $templateTypeManager,
        private TemplateSampleValues $sampleValues,
        private ParamSubstituter $paramSubstituter,
        private LayoutManager $layoutManager,
        private HgabkaUtils $hgabkaUtils,
        private TranslatorInterface $translator,
        private ?RecipientManager $recipientManager = null,
    ) {
    }

    /**
     * An EmailTemplate (not persisted) of the posted values: locale => [subject, contentText, contentHtml, fromName,
     * fromEmail]. Other fields and the locales that are not enabled are ignored.
     *
     * @param array<mixed> $translations
     *
     * @throws RuntimeException
     * @throws ParameterNotFoundException
     */
    public function createTemplate(string $type, ?EmailLayout $layout, array $translations): EmailTemplate
    {
        $template = new EmailTemplate();
        $template->setType($type)->setLayout($layout);

        foreach ($this->postedTranslations($translations) as $locale => $data) {
            $translation = $template->translate($locale);
            foreach (['subject' => 'setSubject', 'contentText' => 'setContentText', 'contentHtml' => 'setContentHtml', 'fromName' => 'setFromName', 'fromEmail' => 'setFromEmail'] as $field => $setter) {
                if (isset($data[$field]) && is_string($data[$field])) {
                    $translation->{$setter}($data[$field]);
                }
            }
        }

        return $template;
    }

    /**
     * An EmailLayout (not persisted) of the posted values: locale => [contentHtml].
     *
     * @param array<mixed> $translations
     *
     * @throws RuntimeException
     * @throws ParameterNotFoundException
     */
    public function createLayout(array $translations): EmailLayout
    {
        $layout = new EmailLayout();

        foreach ($this->postedTranslations($translations) as $locale => $data) {
            if (isset($data['contentHtml']) && is_string($data['contentHtml'])) {
                $layout->translate($locale)->setContentHtml($data['contentHtml']);
            }
        }

        return $layout;
    }

    /**
     * @throws InvalidArgumentException when the template has no (known) type
     * @throws RuntimeException
     *
     * @return array{locale: string, subject: string, html: string, text: string, from: string, to: string}
     */
    public function previewTemplate(EmailTemplate $template, string $locale): array
    {
        $to = new Address('sample@example.com', $this->translator->trans('hg_email.preview.recipient_name', [], null, $locale));
        ['type' => $type, 'from' => $from, 'params' => $params] = $this->context($template, $locale, $to);

        $mail = new Email();
        $parts = $this->builder->renderTemplate($template, $type, $params, $locale, $mail, [], false, true);

        return [
            'locale' => $locale,
            'subject' => $parts['subject'],
            'html' => $this->inlineImages((string) $parts['html'], $mail),
            'text' => (string) $parts['text'],
            'from' => $this->builder->translateEmailAddress($from)->toString(),
            'to' => $to->toString(),
        ];
    }

    /**
     * The mail of the template for a test send: the same as the real one (embedded images too), with the sample
     * data, from the sender of the template to the given address, and "[TEST]" in front of the subject.
     *
     * It has no attachments of the template and the template type does not alter it (alterEmail() needs the real
     * data), and the listeners know it is a preview. Never put it into the queue of the real mails.
     *
     * @throws InvalidArgumentException when the template has no (known) type, or no content in the language
     * @throws RuntimeException
     */
    public function createTestMail(EmailTemplate $template, string $locale, Address $to, string $subjectPrefix): Email
    {
        ['type' => $type, 'from' => $from, 'params' => $params] = $this->context($template, $locale, $to);

        $mail = new Email();
        $parts = $this->builder->renderTemplate($template, $type, $params, $locale, $mail, [], true, true);

        // a mail needs a part to show (the template is empty in this language)
        if ('' === trim((string) $parts['html']) && '' === trim((string) $parts['text'])) {
            throw new InvalidArgumentException($this->translator->trans('hg_email.preview.empty_template', [], null, $locale));
        }

        $sender = $this->builder->translateEmailAddress($from);
        $mail
            ->subject(trim($subjectPrefix . ' ' . $parts['subject']))
            ->from($sender)
            ->to($to)
            ->returnPath($sender)
        ;
        $mail->getHeaders()->addTextHeader('X-Hgabka-Test-Mail', '1');

        return $mail;
    }

    /**
     * The names of the languages for the language switch of a preview, as the Intl component knows them, in the
     * language of the admin ("Magyar", "Angol"); the code in capitals where the name is not known.
     *
     * @param list<string> $locales
     *
     * @return array<string, string> locale => name
     */
    public function localeNames(array $locales, string $displayLocale): array
    {
        $names = [];
        foreach ($locales as $locale) {
            try {
                $name = Locales::getName($locale, $displayLocale);
            } catch (MissingResourceException) {
                $name = strtoupper($locale);
            }
            $names[$locale] = mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1);
        }

        return $names;
    }

    /**
     * The languages a message has content in (a subject or a body): the ones worth previewing. It does not add an
     * empty translation to the message, which translate() would do.
     *
     * @throws ParameterNotFoundException
     *
     * @return list<string>
     */
    public function getMessageLocales(Message $message): array
    {
        $locales = [];
        foreach ($this->hgabkaUtils->getAvailableLocales() as $locale) {
            $translation = $message->getTranslations()->get($locale);
            if (null !== $translation && '' !== trim($translation->getSubject() . $translation->getContentHtml() . $translation->getContentText())) {
                $locales[] = $locale;
            }
        }

        return $locales;
    }

    /**
     * The web version of a message as an editor sees it in the admin: the mail with a sample recipient, the variables
     * made of the queue (the unsubscribe address) with samples and the others shown as their labels.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     *
     * @return array{locale: string, subject: string, html: string, text: string, from: string, to: string}
     */
    public function previewMessage(Message $message, string $locale): array
    {
        $to = new Address('sample@example.com', $this->translator->trans('hg_email.preview.recipient_name', [], null, $locale));

        $recipientType = $this->recipientManager?->getMessageRecipientType(DefaultMessageRecipientType::class);
        $recipientType?->setParams([]);

        ['bodyHtml' => $html, 'mail' => $mail] = $this->builder->createMessageMail(
            $message,
            $to,
            $locale,
            false,
            ['vars' => [], 'final_vars' => $this->builder->getMessagePreviewVars($message, $locale)],
            $recipientType,
            false,
            true,
        );

        return [
            'locale' => $locale,
            'subject' => (string) $mail->getSubject(),
            'html' => $this->inlineImages((string) $html, $mail),
            'text' => (string) $mail->getTextBody(),
            'from' => $mail->getFrom()[0]->toString(),
            'to' => $to->toString(),
        ];
    }

    /**
     * The layout around a sample text, with the variables of the layout shown as their labels.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     *
     * @return array{locale: string, html: string}
     */
    public function previewLayout(EmailLayout $layout, string $locale): array
    {
        $params = ['send_params' => []];
        foreach ($this->layoutManager->getVariables() as $placeholder => $label) {
            $params[$placeholder] = '«' . $label . '»';
        }
        $params['subject'] = $this->translator->trans('hg_email.preview.layout_subject', [], null, $locale);

        $body = $this->translator->trans('hg_email.preview.layout_body', [], null, $locale);
        // a mail to put the images of the layout into (the variables of a layout may embed them)
        $mail = new Email();
        $html = $this->layoutManager->applyLayout($body, $layout, $mail, $locale, $params, null);

        return ['locale' => $locale, 'html' => $this->inlineImages((string) $html, $mail)];
    }

    /**
     * The template type, the sender and the variables (sample values, the sender and the recipient) of a mail.
     *
     * @throws InvalidArgumentException          when the template has no (known) type
     * @throws ServiceCircularReferenceException
     * @throws RuntimeException
     *
     * @return array{type: EmailTemplateTypeInterface, from: Address|array<string, string>|string, params: array<string, mixed>}
     */
    private function context(EmailTemplate $template, string $locale, Address $to): array
    {
        $type = $this->templateTypeManager->getTemplateType((string) $template->getType());
        if (null === $type) {
            throw new InvalidArgumentException('Unknown template type: ' . $template->getType());
        }

        $type->setLocale($locale);

        $from = $this->builder->getTemplateSender($type, $template, $locale);
        $params = array_merge(
            $this->paramSubstituter->normalizeParams($this->sampleValues->resolve($type, $locale)),
            $this->builder->createFromToParams($from, $to),
        );

        return ['type' => $type, 'from' => $from, 'params' => $params];
    }

    /**
     * A browser cannot show "cid:" images (the parts embedded into the mail): they become data URIs.
     */
    private function inlineImages(string $html, Email $mail): string
    {
        foreach ($mail->getAttachments() as $part) {
            if ('image' !== $part->getMediaType() || !str_contains($html, 'cid:')) {
                continue;
            }

            $html = str_replace(
                'cid:' . $part->getContentId(),
                'data:' . $part->getMediaType() . '/' . $part->getMediaSubtype() . ';base64,' . base64_encode($part->getBody()),
                $html,
            );
        }

        return $html;
    }

    /**
     * @param array<mixed> $translations
     *
     * @throws ParameterNotFoundException
     *
     * @return array<string, array<mixed>> only the enabled locales, with array values
     */
    private function postedTranslations(array $translations): array
    {
        $locales = $this->hgabkaUtils->getAvailableLocales();

        $result = [];
        foreach ($translations as $locale => $data) {
            if (is_string($locale) && in_array($locale, $locales, true) && is_array($data)) {
                $result[$locale] = $data;
            }
        }

        return $result;
    }
}
