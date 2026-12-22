<?php

namespace Hgabka\EmailBundle\Recipient;

use Doctrine\ORM\NonUniqueResultException;
use Hgabka\EmailBundle\Entity\MessageSubscriber;
use Hgabka\EmailBundle\Helper\SubscriptionManager;
use Hgabka\EmailBundle\Model\AbstractMessageRecipientType;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\PropertyAccess\Exception\AccessException;
use Symfony\Component\PropertyAccess\Exception\UnexpectedTypeException;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Polyfill\Intl\Icu\Exception\MethodNotImplementedException;

use function array_key_exists;
use function is_array;

class SubscribersMessageRecipientType extends AbstractMessageRecipientType implements SubscriberRecipientTypeInterface
{
    /**
     * SubscribersMessageRecipientType constructor.
     */
    public function __construct(
        protected readonly SubscriptionManager $subscriptionManager,
        protected readonly HgabkaUtils $hgabkaUtils,
        protected readonly RouterInterface $router,
        protected readonly bool $subscriptionEnabled,
    ) {
    }

    public function getName(): string
    {
        return 'hg_email.recipient_type.subscribers.name';
    }

    /**
     * @throws InvalidArgumentException
     */
    public function getTitle(): string
    {
        return $this->translator->trans('hg_email.recipient_type.subscribers.title', ['%count%' => $this->getRecipientCount()]);
    }

    /**
     * @throws InvalidArgumentException
     * @throws MethodNotImplementedException
     * @throws ServiceCircularReferenceException
     */
    public function addFormFields(FormBuilderInterface $formBuilder): void
    {
        if ($this->subscriptionManager->isEditableLists()) {
            $formBuilder
                ->add('lists', ChoiceType::class, [
                    'label' => 'hg_email.label.lists',
                    'required' => true,
                ]);
        }
        $formBuilder
            ->add('addUnsubscribe', CheckboxType::class, [
                'label' => 'hg_email.label.add_unsubscribe_link',
                'required' => false,
            ])
        ;
        foreach ($this->hgabkaUtils->getAvailableLocales() as $locale) {
            $formBuilder
                ->add(
                    'linkText_' . $locale,
                    TextType::class,
                    [
                        'label' => $this->translator->trans('hg_email.label.unsubscribe_link_text', ['%locale%' => $this->hgabkaUtils->getIntlLocale($locale)]),
                        'required' => false,
                        'attr' => [
                            'class' => 'unsub-link-text',
                        ],
                    ]
                )
            ;
        }
    }

    public function isPublic(): bool
    {
        return $this->subscriptionEnabled;
    }

    /**
     * @return null|array<int|string, mixed>
     */
    public function getParams(): ?array
    {
        if (is_array($this->params)) {
            $this->params['addUnsubscribe'] = array_key_exists('addUnsubscribe', $this->params) && (bool) $this->params['addUnsubscribe'];
        }

        return $this->params;
    }

    /**
     * @return array<string, mixed>
     */
    public function getMessageVariables(): array
    {
        return [];
    }

    /**
     * @throws InvalidArgumentException
     *
     * @return array<int|string, mixed>
     */
    public function getParamDefaults(): array
    {
        $defaults = [
            'addUnsubscribe' => true,
        ];

        foreach ($this->hgabkaUtils->getAvailableLocales() as $locale) {
            $defaults['linkText_' . $locale] = $this->translator->trans('hg_email.title.unsubscribe', [], 'messages', $locale);
        }

        return $defaults;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @throws InvalidArgumentException
     */
    public function alterHtmlBody(string $html, array $params, ?string $locale): string
    {
        $unsub = $this->getParams()['addUnsubscribe'] ?? null;
        if (!$unsub) {
            return $html;
        }

        $text = $this->getParams()['linkText_' . $locale] ?? $this->translator->trans('hg_email.title.unsubscribe', [], 'messages', $locale);

        return $html . '<br /><a href="' . $params['unsubscribeUrl'] . '">' . $text . '</a>';
    }

    public function getFormTemplate(): string
    {
        return '@HgabkaEmail/Admin/Message/subscriber_recipient_form.html.twig';
    }

    /**
     * @throws InvalidArgumentException
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws AccessException
     * @throws UnexpectedTypeException
     * @throws NonUniqueResultException
     *
     * @return array<int|string, mixed>
     */
    protected function computeRecipients(): array
    {
        $lists = $this->getParams()['list'] ?? null;
        $subscribers = $this->subscriptionManager->getSubscribers($lists);

        $result = [];
        foreach ($subscribers as $subscriber) {
            /** @var MessageSubscriber $subscriber */
            $text = $this->getParams()['linkText_' . $subscriber->getLocale()] ?? $this->translator->trans('hg_email.title.unsubscribe', [], 'messages', $subscriber->getLocale());
            $unsubscribeUrl = $this->router->generate('hgabka_email_message_unsubscribe', ['token' => $subscriber->getToken()], UrlGeneratorInterface::ABSOLUTE_URL);

            /** @var MessageSubscriber $subscriber */
            $params = [
                'token' => $subscriber->getToken(),
                'unsubscribeUrl' => $unsubscribeUrl,
                'unsubscribeLink' => '<a href="' . $unsubscribeUrl . '">' . $text . '</a>',
            ];

            $result[] = [
                'to' => [$subscriber->getEmail() => $subscriber->getName()],
                'locale' => $subscriber->getLocale(),
                'vars' => $this->getVariableValues($params),
                'params' => $params,
            ];
        }

        return $result;
    }
}
