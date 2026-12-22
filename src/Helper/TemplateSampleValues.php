<?php

namespace Hgabka\EmailBundle\Helper;

use Hgabka\EmailBundle\Model\EmailTemplateTypeInterface;
use InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The variables of a template type for a preview, where there is no real data (no order, no user).
 *
 * The real values come from getters that need the data (getVariableValues()), so they are never called here.
 * A variable gets, in this order: the value of EmailTemplateTypeInterface::getSampleValues(), the "sample" of its
 * TemplateVar, or its label between guillemets ("«Order number»"), which shows where it stands in the mail.
 */
readonly class TemplateSampleValues
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    /**
     * @throws InvalidArgumentException
     *
     * @return array<string, array{value: string, type?: string}> placeholder => value, like getVariableValues()
     */
    public function resolve(EmailTemplateTypeInterface $templateType, ?string $locale = null): array
    {
        $custom = $templateType->getSampleValues() ?? [];

        $values = [];
        foreach ($templateType->getVariables() ?? [] as $placeholder => $variable) {
            $given = $custom[$placeholder] ?? null;
            if (is_array($given)) {
                $given = $given['value'] ?? null;
            }

            $value = null !== $given ? (string) $given : ($variable['sample'] ?? null);
            $value ??= '«' . $this->translator->trans((string) ($variable['label'] ?? $placeholder), [], null, $locale) . '»';

            $values[$placeholder] = ['value' => (string) $value];
            if (isset($variable['type'])) {
                $values[$placeholder]['type'] = $variable['type'];
            }
        }

        return $values;
    }
}
