<?php

namespace Hgabka\EmailBundle\Helper;

use Hgabka\EmailBundle\Entity\EmailLayout;
use Hgabka\EmailBundle\Entity\EmailTemplate;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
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
class TemplatePreview
{
    public function __construct(
        private readonly MailBuilder $builder,
        private readonly TemplateTypeManager $templateTypeManager,
        private readonly TemplateSampleValues $sampleValues,
        private readonly ParamSubstituter $paramSubstituter,
        private readonly LayoutManager $layoutManager,
        private readonly HgabkaUtils $hgabkaUtils,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * An EmailTemplate (not persisted) of the posted values: locale => [subject, contentText, contentHtml, fromName,
     * fromEmail]. Other fields and the locales that are not enabled are ignored.
     *
     * @param array<mixed> $translations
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
     *
     * @return array{locale: string, subject: string, html: string, text: string, from: string, to: string}
     */
    public function previewTemplate(EmailTemplate $template, string $locale): array
    {
        $type = $this->templateTypeManager->getTemplateType((string) $template->getType());
        if (null === $type) {
            throw new InvalidArgumentException('Unknown template type: ' . $template->getType());
        }

        $type->setLocale($locale);

        $from = $this->builder->getTemplateSender($type, $template, $locale);
        $to = new Address('sample@example.com', $this->translator->trans('hg_email.preview.recipient_name', [], null, $locale));

        $params = array_merge(
            $this->paramSubstituter->normalizeParams($this->sampleValues->resolve($type, $locale)),
            $this->builder->createFromToParams($from, $to),
        );

        $mail = new Email();
        $parts = $this->builder->renderTemplate($template, $type, $params, $locale, $mail, [], false, true);

        return [
            'locale' => $locale,
            'subject' => (string) $parts['subject'],
            'html' => $this->inlineImages((string) $parts['html'], $mail),
            'text' => (string) $parts['text'],
            'from' => $this->builder->translateEmailAddress($from)->toString(),
            'to' => $to->toString(),
        ];
    }

    /**
     * The layout around a sample text, with the variables of the layout shown as their labels.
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
