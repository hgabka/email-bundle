<?php

namespace Hgabka\EmailBundle\Recipient;

use Hgabka\EmailBundle\Model\AbstractRecipientType;
use Hgabka\UtilsBundle\Form\Type\StaticControlType;
use InvalidArgumentException;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Mime\Address;

abstract class DefaultRecipientType extends AbstractRecipientType
{
    public function getName(): string
    {
        return 'hg_email.recipient_type.default.name';
    }

    /**
     * @throws InvalidArgumentException
     */
    public function getTitle(): string
    {
        return $this->translator->trans('hg_email.recipient_type.default.title', ['%count%' => $this->getRecipientCount()]);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function addFormFields(FormBuilderInterface $formBuilder): void
    {
        $html = $this->getRecipientCount() > 0 ? '<ul>' : '';
        if ($this->getRecipientCount() > 0) {
            foreach (array_map($this->getRecipientDisplay(...), $this->getRecipients()) as $r) {
                $html .= '<li>' . ($r instanceof Address ? htmlentities($r->toString()) : $r) . '</li>';
            }
            $html .= '</ul>';
        }

        $formBuilder
            ->add('info', StaticControlType::class, [
                'label' => false,
                'html' => $this->translator->trans(
                    'hg_email.recipient_type.default.info',
                    [
                        '%recipients%' => $html,
                        '%count%' => $this->getRecipientCount(),
                    ]
                ),
            ]);
    }

    public function isPublic(): bool
    {
        return true;
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function computeRecipients(): array
    {
        return $this->builder->getDefaultTo();
    }
}
