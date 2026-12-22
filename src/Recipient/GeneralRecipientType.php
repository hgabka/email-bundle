<?php

namespace Hgabka\EmailBundle\Recipient;

use Hgabka\EmailBundle\Model\AbstractRecipientType;
use Hgabka\UtilsBundle\Form\Type\LocaleType;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\NotBlank;

use function count;

abstract class GeneralRecipientType extends AbstractRecipientType
{
    /**
     * GeneralEmailTemplateRecipientType constructor.
     */
    public function __construct(protected HgabkaUtils $hgabkaUtils)
    {
    }

    public function getName(): string
    {
        return 'hg_email.recipient_type.general.name';
    }

    /**
     * @throws InvalidArgumentException
     */
    public function getTitle(): string
    {
        return $this->translator->trans('hg_email.recipient_type.general.title', ['%recipient%' => $this->getRecipientDisplay($this->getRecipient())]);
    }

    /**
     * @throws ParameterNotFoundException
     */
    public function addFormFields(FormBuilderInterface $formBuilder): void
    {
        $formBuilder
            ->add('name', TextType::class, [
                'label' => 'hg_email.recipient_type.general.label.name',
                'required' => false,
            ])
            ->add('email', EmailType::class, [
                'label' => 'hg_email.recipient_type.general.label.email',
                'required' => false,
                'constraints' => [
                    new NotBlank(),
                    new Email(),
                ],
            ])
        ;

        $locales = $this->hgabkaUtils->getAvailableLocales();
        if (count($locales) > 1) {
            $formBuilder
                ->add('locale', LocaleType::class, [
                    'label' => 'hg_email.recipient_type.general.label.locale',
                    'required' => false,
                ])
            ;
        }
    }

    public function getRecipient(): string
    {
        return $this->getRecipientText($this->getRecipientEmail(), $this->getRecipientName());
    }

    public function isPublic(): bool
    {
        return true;
    }

    /**
     * @return array<int|string, mixed>|string
     */
    protected function computeRecipients(): array|string
    {
        if (empty($this->getRecipientEmail())) {
            return [];
        }

        if (empty($this->getRecipientName())) {
            return $this->getRecipientEmail();
        }

        return [
            'to' => [$this->getRecipientEmail() => $this->getRecipientName()],
            'locale' => $this->getRecipientLocale(),
        ];
    }

    protected function getRecipientName(): string
    {
        return $this->getParams()['name'] ?? '';
    }

    protected function getRecipientEmail(): string
    {
        return $this->getParams()['email'] ?? '';
    }

    protected function getRecipientLocale(): ?string
    {
        return $this->getParams()['locale'] ?? null;
    }
}
