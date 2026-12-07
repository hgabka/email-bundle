<?php

namespace Hgabka\EmailBundle\Helper;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Hgabka\EmailBundle\Entity\EmailTemplate;
use Hgabka\EmailBundle\Form\Type\MessageRecipientFormType;
use Hgabka\EmailBundle\Form\Type\TemplateRecipientFormType;
use Hgabka\EmailBundle\Model\EmailTemplateRecipientTypeInterface;
use Hgabka\EmailBundle\Model\EmailTemplateTypeInterface;
use Hgabka\EmailBundle\Model\MessageRecipientTypeInterface;
use Hgabka\EmailBundle\Model\RecipientTypeInterface;
use function is_string;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

class RecipientManager
{
    public const RECIPIENT_TYPE_TO = 'to';
    public const RECIPIENT_TYPE_CC = 'cc';
    public const RECIPIENT_TYPE_BCC = 'bcc';

    /** @var Registry */
    protected $doctrine;

    /** @var TranslatorInterface */
    protected $translator;

    /** @var FormFactoryInterface */
    protected $formFactory;

    /** @var array|EmailTemplateRecipientTypeInterface[] */
    protected $templateRecipientTypes = [];

    /** @var array|MessageRecipientTypeInterface[] */
    protected $messageRecipientTypes = [];

    private ?iterable $pendingTemplateRecipientTypes;

    private ?iterable $pendingMessageRecipientTypes;

    /** @var TemplateTypeManager */
    protected $templateTypeManager;

    /** @var array */
    protected $excludedRecipientClasses;

    /** @var MailHelper */
    protected $mailHelper;

    /**
     * RecipientManager constructor.
     *
     * @param mixed $excludedRecipientClasses
     */
    public function __construct(Registry $doctrine, TranslatorInterface $translator, FormFactoryInterface $formFactory, TemplateTypeManager $templateTypeManager, MailHelper $mailHelper, $excludedRecipientClasses, iterable $templateRecipientTypes = [], iterable $messageRecipientTypes = [])
    {
        $this->pendingTemplateRecipientTypes = $templateRecipientTypes;
        $this->pendingMessageRecipientTypes = $messageRecipientTypes;
        $this->doctrine = $doctrine;
        $this->translator = $translator;
        $this->formFactory = $formFactory;
        $this->templateTypeManager = $templateTypeManager;
        $this->excludedRecipientClasses = $excludedRecipientClasses;
        $this->mailHelper = $mailHelper;
    }

    public function addTemplateRecipientType(EmailTemplateRecipientTypeInterface $type, $priority = null): void
    {
        $this->loadTypes();
        $this->registerType($this->templateRecipientTypes, $type, $priority);
    }

    public function addMessageRecipientType(MessageRecipientTypeInterface $type, $priority = null): void
    {
        $this->loadTypes();
        $this->registerType($this->messageRecipientTypes, $type, $priority);
    }

    private function loadTypes(): void
    {
        if (null !== $this->pendingTemplateRecipientTypes) {
            $pending = $this->pendingTemplateRecipientTypes;
            $this->pendingTemplateRecipientTypes = null;
            foreach ($pending as $type) {
                $this->registerType($this->templateRecipientTypes, $type);
            }
        }

        if (null !== $this->pendingMessageRecipientTypes) {
            $pending = $this->pendingMessageRecipientTypes;
            $this->pendingMessageRecipientTypes = null;
            foreach ($pending as $type) {
                $this->registerType($this->messageRecipientTypes, $type);
            }
        }
    }

    private function registerType(array &$types, $type, $priority = null): void
    {
        if (null === $type->getPriority() && null !== $priority) {
            $type->setPriority($priority);
        }

        $types[\get_class($type)] = $type;

        // uasort is stable (PHP 8), so equal priorities keep the tag priority order
        uasort($types, static function ($type1, $type2) {
            return ($type2->getPriority() ?? 0) <=> ($type1->getPriority() ?? 0);
        });
    }

    /**
     * @return null|EmailTemplateRecipientTypeInterface|mixed
     */
    public function getTemplateRecipientType(?string $type = null)
    {
        $this->loadTypes();

        return !empty($type) ? ($this->templateRecipientTypes[$type] ?? null) : null;
    }

    /**
     * @return null|MessageRecipientTypeInterface|mixed
     */
    public function getMessageRecipientType(?string $type = null)
    {
        $this->loadTypes();

        return !empty($type) ? ($this->messageRecipientTypes[$type] ?? null) : null;
    }

    /**
     * @param bool       $removable
     * @param mixed      $name
     * @param null|mixed $label
     *
     * @return null|\Symfony\Component\Form\FormBuilderInterface
     */
    public function createTemplateRecipientTypeFormBuilder($name, string $type, bool $removable = true, $label = null): ?\Symfony\Component\Form\FormBuilderInterface
    {
        $type = clone $this->getTemplateRecipientType($type);

        $params = array_merge($type->getParamDefaults(), (array) $type->getParams());
        $params['type'] = \get_class($type);

        if ($type) {
            $builder = $this->formFactory->createNamedBuilder($name, TemplateRecipientFormType::class, $params, [
                'block_title' => $label,
                'removable' => $removable,
                'recipient_type' => $type,
                'data_class' => null,
            ]);
            $type->addFormFields($builder);

            return $builder;
        }

        return null;
    }

    public function createMessageRecipientTypeFormBuilder($name, string $type)
    {
        $type = clone $this->getMessageRecipientType($type);

        $params = array_merge($type->getParamDefaults(), (array) $type->getParams());
        $params['type'] = \get_class($type);

        if ($type) {
            $builder = $this->formFactory->createNamedBuilder($name, MessageRecipientFormType::class, $params, [
                'recipient_type' => $type,
                'data_class' => null,
            ]);
            $type->addFormFields($builder);

            return $builder;
        }

        return null;
    }

    /**
     * @return array
     */
    public function getTemplateRecipientTypeChoices(): array
    {
        $this->loadTypes();

        $choices = [];
        foreach ($this->templateRecipientTypes as $class => $type) {
            if ($type->isPublic()) {
                if (\in_array($class, $this->excludedRecipientClasses['email_template'], true)) {
                    continue;
                }
                $choices[$this->translator->trans($type->getName())] = $class;
            }
        }

        return $choices;
    }

    /**
     * @return array
     */
    public function getMessageRecipientTypeChoices(): array
    {
        $this->loadTypes();

        $choices = [];
        foreach ($this->messageRecipientTypes as $class => $type) {
            if ($type->isPublic()) {
                if (\in_array($class, $this->excludedRecipientClasses['message'], true)) {
                    continue;
                }
                $choices[$this->translator->trans($type->getName())] = $class;
            }
        }

        return $choices;
    }

    /**
     * @param EmailTemplateTypeInterface $templateType
     *
     * @return array|mixed
     */
    public function getToDataByTemplate(EmailTemplate $template): ?array
    {
        $templateType = $this->templateTypeManager->getTemplateType($template->getType());
        $defRec = $templateType->getDefaultRecipients();

        if (empty($defRec)) {
            return $template->getToData();
        }

        if (isset($defRec['type'])) {
            $defRec = [$defRec];
        }

        $storedData = $template->getToData();

        // Nothing stored for the template: the recipients are the type's defaults.
        if (empty($storedData)) {
            $toData = [];
            foreach ($defRec as $defRecData) {
                $defRecType = clone $this->getTemplateRecipientType($defRecData['type']);
                $params = $defRecData['params'] ?? [];
                unset($params['type']);
                $defRecType->setParams($params);
                $toData[] = $defRecType;
            }

            return $toData;
        }

        // The stored recipients win. The type's default params are the base of the stored entry of
        // the same type, so params known only at send time (e.g. the sender of a form) are kept.
        $defaultParams = [];
        foreach ($defRec as $defRecData) {
            $defaultParams[$defRecData['type']] = array_merge($defaultParams[$defRecData['type']] ?? [], $defRecData['params'] ?? []);
        }

        $toData = [];
        foreach ($storedData as $td) {
            $storedType = $td['type'] ?? null;
            $recipientType = $this->getTemplateRecipientType($storedType);
            if (!$recipientType) {
                continue;
            }

            $params = array_merge($defaultParams[$storedType] ?? [], $td);
            unset($params['type']);
            $recipientType = clone $recipientType;
            $recipientType->setParams($params);
            $toData[] = $recipientType;
        }

        return $toData;
    }

    /**
     * @param EmailTemplateTypeInterface $templateType
     *
     * @return mixed[]
     */
    public function getCcDataByTemplate(EmailTemplate $template): array
    {
        $toData = [];
        $templateType = $this->templateTypeManager->getTemplateType($template->getType());
        if (!empty($templateType->getDefaultCc())) {
            $defRec = $templateType->getDefaultCc();
            if (isset($defRec['type'])) {
                $defRec = [$defRec];
            }
            foreach ($defRec as $defRecData) {
                $defRecType = $this->getTemplateRecipientType($defRecData['type']);
                $params = $defRecData['params'] ?? [];
                unset($params['type']);
                $defRecType->setParams($params);
                $toData[] = $defRecType;
            }
        }

        return $toData;
    }

    /**
     * @param EmailTemplateTypeInterface $templateType
     *
     * @return mixed[]
     */
    public function getBccDataByTemplate(EmailTemplate $template): array
    {
        $toData = [];
        $templateType = $this->templateTypeManager->getTemplateType($template->getType());
        if (!empty($templateType->getDefaultBcc())) {
            $defRec = $templateType->getDefaultBcc();
            if (isset($defRec['type'])) {
                $defRec = [$defRec];
            }
            foreach ($defRec as $defRecData) {
                $defRecType = $this->getTemplateRecipientType($defRecData['type']);
                $params = $defRecData['params'] ?? [];
                unset($params['type']);
                $defRecType->setParams($params);
                $toData[] = $defRecType;
            }
        }

        return $toData;
    }

    /**
     * @param                            $sendParams
     * @param EmailTemplateTypeInterface $templateType
     * @param                            $defaultTo
     * @param mixed                      $locale
     *
     * @return null|array|bool|mixed
     */
    public function getTemplateParamTos($sendParams, EmailTemplate $template, $locale, $defaultTo)
    {
        $templateType = $this->templateTypeManager->getTemplateType($template->getType());
        $toData = [];
        if (!empty($sendParams['to'])) {
            $toData = $sendParams['to'];
        } else {
            if (!$templateType->isToEditable()) {
                throw new \InvalidArgumentException('The template type ' . \get_class($templateType) . ' has no recipient set. Provide recipient for the email.');
            }

            $toData = $this->getToDataByTemplate($template);
        }

        return $this->getTosByData($toData, $locale, $defaultTo);
    }

    /**
     * @param $ccData
     * @param $locale
     * @param mixed $defaultTo
     *
     * @return array
     */
    public function composeCc($ccData, $locale, $defaultTo): array
    {
        $paramCc = [];
        if (empty($ccData)) {
            return $paramCc;
        }

        $ccData = $this->getTosByData($ccData, $locale, $defaultTo);
        foreach ($ccData as $ccRow) {
            $paramTo = $ccRow['to'];
            $to = $this->translateEmailAddress($paramTo);

            $paramCc[] = $to;
        }

        return $paramCc;
    }

    /**
     * email cím formázás.
     *
     * @param array $address
     *
     * @return Address
     */
    public function translateEmailAddress(array $address): Address
    {
        return $this->mailHelper->translateEmailAddress($address);
    }

    /**
     * @param $toData
     * @param $locale
     *
     * @return null|array|bool|mixed
     */
    public function getToArray($toData, $locale)
    {
        if (empty($toData)) {
            return false;
        }

        if (is_string($toData)) {
            return [
                ['to' => $toData, 'locale' => $locale],
            ];
        }

        if ($toData instanceof RecipientTypeInterface) {
            return $toData->getRecipients();
        }

        if (!\is_array($toData)) {
            return false;
        }

        reset($toData);

        if (isset($toData['to'])) {
            return [
                $toData,
            ];
        }

        if (isset($toData['type'])) {
            $type = $this->hasTemplateRecipientType($toData['type']) ? $this->getTemplateRecipientType($toData['type']) : $this->getMessageRecipientType($toData['type']);
            if (!$type) {
                return null;
            }
            unset($toData['type']);

            $type->setParams($toData);

            return $type->getRecipients();
        }

        if (is_string(current($toData))) {
            return [
                ['to' => $toData, 'locale' => $locale],
            ];
        }

        return null;
    }

    protected function hasTemplateRecipientType($type): bool
    {
        $this->loadTypes();

        return \array_key_exists($type, $this->templateRecipientTypes);
    }

    protected function hasMessageRecipientType($type): bool
    {
        $this->loadTypes();

        return \array_key_exists($type, $this->messageRecipientTypes);
    }

    /**
     * @param $toData
     * @param $locale
     * @param $defaultTo
     *
     * @return null|array|bool|mixed
     */
    protected function getTosByData($toData, $locale, $defaultTo)
    {
        $toArray = $this->getToArray($toData, $locale);

        if (false === $toArray) {
            return $defaultTo;
        }

        if (null !== $toArray) {
            return $toArray;
        }

        $result = [];
        foreach ($toData as $data) {
            $toArray = $this->getToArray($data, $locale);

            if ($toArray) {
                foreach ($toArray as $to) {
                    $result[] = $to;
                }
            }
        }

        return $result;
    }
}
