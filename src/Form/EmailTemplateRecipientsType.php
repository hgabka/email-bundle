<?php

namespace Hgabka\EmailBundle\Form;

use Hgabka\EmailBundle\Helper\RecipientManager;
use Hgabka\EmailBundle\Helper\TemplateTypeManager;
use Hgabka\EmailBundle\Model\EmailTemplateRecipientTypeInterface;
use Hgabka\EmailBundle\Recipient\DefaultEmailTemplateRecipientType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Exception\LogicException;
use Symfony\Component\Form\Exception\UnexpectedTypeException;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Exception\AccessException;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\OptionsResolver;

use function array_key_exists;
use function count;

class EmailTemplateRecipientsType extends AbstractType
{
    /**
     * RecipientsType constructor.
     */
    public function __construct(protected readonly RecipientManager $manager, protected readonly TemplateTypeManager $templateTypeManager)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($options) {
                $data = $event->getData();
                $form = $event->getForm();

                if (!empty($data)) {
                    foreach ($form->all() as $name => $field) {
                        $form->remove($name);
                    }
                }

                if (0 === count($form)) {
                    $templateType = $this->templateTypeManager->getTemplateType($options['template_type']);

                    if ($templateType) {
                        if (empty($data)) {
                            if (RecipientManager::RECIPIENT_TYPE_TO === $options['recipients_type'] && !empty($templateType->getDefaultRecipients())) {
                                $recipients = $templateType->getDefaultRecipients();
                                if (array_key_exists('type', $recipients)) {
                                    $recipients = [$recipients];
                                }

                                foreach ($recipients as $recTypeData) {
                                    if (!empty($recTypeData['type'])) {
                                        $this->addRecipientType(null, $form, $recTypeData['type'], $recTypeData['params'] ?? null, false, $recTypeData['label'] ?? null);
                                    }
                                }
                            } elseif (RecipientManager::RECIPIENT_TYPE_CC === $options['recipients_type'] && !empty($templateType->getDefaultCc())) {
                                $recipients = $templateType->getDefaultCc();
                                if (array_key_exists('type', $recipients)) {
                                    $recipients = [$recipients];
                                }

                                foreach ($recipients as $recTypeData) {
                                    if (!empty($recTypeData['type'])) {
                                        $this->addRecipientType(null, $form, $recTypeData['type'], $recTypeData['params'] ?? null, false, $recTypeData['label'] ?? null);
                                    }
                                }
                            } elseif (RecipientManager::RECIPIENT_TYPE_BCC === $options['recipients_type'] && !empty($templateType->getDefaultBcc())) {
                                $recipients = $templateType->getDefaultBcc();
                                if (array_key_exists('type', $recipients)) {
                                    $recipients = [$recipients];
                                }

                                foreach ($recipients as $recTypeData) {
                                    if (!empty($recTypeData['type'])) {
                                        $this->addRecipientType(null, $form, $recTypeData['type'], $recTypeData['params'] ?? null, false, $recTypeData['label'] ?? null);
                                    }
                                }
                            } else {
                                if (RecipientManager::RECIPIENT_TYPE_TO === $options['recipients_type']) {
                                    $this->addRecipientType(null, $form, DefaultEmailTemplateRecipientType::class);
                                }
                            }
                        } else {
                            $removable = (RecipientManager::RECIPIENT_TYPE_TO === $options['recipients_type'] && empty($templateType->getDefaultRecipients()))
                                || (RecipientManager::RECIPIENT_TYPE_CC === $options['recipients_type'] && empty($templateType->getDefaultCc()))
                                || (RecipientManager::RECIPIENT_TYPE_BCC === $options['recipients_type'] && empty($templateType->getDefaultBcc()));

                            foreach ($data as $name => $typeData) {
                                $label = null;
                                if (RecipientManager::RECIPIENT_TYPE_TO === $options['recipients_type']) {
                                    $defs = $templateType->getDefaultRecipients();
                                } elseif (RecipientManager::RECIPIENT_TYPE_CC === $options['recipients_type']) {
                                    $defs = $templateType->getDefaultCc();
                                } elseif (RecipientManager::RECIPIENT_TYPE_BCC === $options['recipients_type']) {
                                    $defs = $templateType->getDefaultBcc();
                                }

                                if (!empty($defs)) {
                                    if ($defs['type'] === $typeData['type'] && !empty($defs['label'])) {
                                        $label = $defs['label'];
                                    }
                                }

                                $this->addRecipientType($name, $form, $typeData['type'], $typeData, $removable, $label);
                            }
                        }
                    }
                }
            })
            ->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($options) {
                $data = $event->getData();
                $form = $event->getForm();
                foreach ($form->all() as $name => $field) {
                    $form->remove($name);
                }

                $templateType = $this->templateTypeManager->getTemplateType($options['template_type']);

                $removable = (RecipientManager::RECIPIENT_TYPE_TO === $options['recipients_type'] && empty($templateType->getDefaultRecipients()))
                    || (RecipientManager::RECIPIENT_TYPE_CC === $options['recipients_type'] && empty($templateType->getDefaultCc()))
                    || (RecipientManager::RECIPIENT_TYPE_BCC === $options['recipients_type'] && empty($templateType->getDefaultBcc()));

                if (0 === count($form) && !empty($data)) {
                    foreach ($data as $name => $typeData) {
                        $this->addRecipientType($name, $form, $typeData['type'] ?? null, $typeData, $removable);
                    }

                    $form->setData($data);
                } elseif (RecipientManager::RECIPIENT_TYPE_TO !== $options['recipients_type'] && $removable && empty($data)) {
                    $form->setData($data);
                }
            })
        ;
    }

    /**
     * @throws AccessException
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'recipients_type' => RecipientManager::RECIPIENT_TYPE_TO,
                'template_type' => null,
                'admin' => null,
            ])
        ;
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['admin'] = $options['admin'];
        $view->vars['recipientsType'] = $options['recipients_type'];
        $tplType = $this->templateTypeManager->getTemplateType($options['template_type']);
        $view->vars['add_button'] =
            (RecipientManager::RECIPIENT_TYPE_TO === $options['recipients_type'] && (!$tplType || empty($tplType->getDefaultRecipients())))
            || (RecipientManager::RECIPIENT_TYPE_CC === $options['recipients_type'] && (!$tplType || empty($tplType->getDefaultCc())))
            || (RecipientManager::RECIPIENT_TYPE_BCC === $options['recipients_type'] && (!$tplType || empty($tplType->getDefaultBcc())))
        ;
        $view->vars['dataType'] = 'template';
    }

    public function getBlockPrefix(): string
    {
        return 'template_recipients';
    }

    /**
     * @param null|array<string, mixed> $params
     *
     * @throws LogicException
     * @throws UnexpectedTypeException
     * @throws InvalidOptionsException
     */
    protected function addRecipientType(int|string|null $name, FormInterface $form, ?string $type, ?array $params = null, bool $removable = true, ?string $label = null): void
    {
        /** @var null|EmailTemplateRecipientTypeInterface $recType */
        $recType = $this->manager->getTemplateRecipientType($type);
        if (!$recType) {
            return;
        }
        if (null !== $params) {
            $recType->setParams($params);
        }

        $builder = $this->manager->createTemplateRecipientTypeFormBuilder((string) ($name ?? uniqid('rectype_')), $type, $removable, $label);
        if ($builder) {
            $form
                ->add($builder->getForm())
            ;
        }
    }
}
