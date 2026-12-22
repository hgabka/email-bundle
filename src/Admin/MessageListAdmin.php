<?php

namespace Hgabka\EmailBundle\Admin;

use A2lix\TranslationFormBundle\Form\Type\TranslationsType;
use Hgabka\EmailBundle\Entity\MessageList;
use Hgabka\EmailBundle\Helper\SubscriptionManager;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Sonata\AdminBundle\Admin\AbstractAdmin;
use Sonata\AdminBundle\Datagrid\DatagridInterface;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\AdminBundle\Route\RouteCollectionInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractAdmin<MessageList>
 */
class MessageListAdmin extends AbstractAdmin
{
    protected ?SubscriptionManager $manager = null;

    public function getManager(): ?SubscriptionManager
    {
        return $this->manager;
    }

    public function setManager(SubscriptionManager $subscriptionManager): static
    {
        $this->manager = $subscriptionManager;

        return $this;
    }

    public function generateBaseRoutePattern(bool $isChildAdmin = false): string
    {
        return 'message-list';
    }

    /**
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function toString(object $object): string
    {
        return $this->getTranslator()->trans('hg_email.label.message_list', ['%name%' => (string) $object->getName()]);
    }

    protected function configureBatchActions(array $actions): array
    {
        return [];
    }

    /**
     * Get the list of actions that can be accessed directly from the dashboard.
     */
    protected function configureDashboardActions(array $actions): array
    {
        return $this->manager->isEditableLists() ? parent::configureDashboardActions($actions) : [];
    }

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY] = 'translations.name';
    }

    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        $collection->remove('export');
    }

    /**
     * @throws LogicException
     */
    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->add('translations.name', null, [
                'label' => 'hg_email.label.name',
                'sortable' => true,
                'template' => '@HgabkaEmail/Admin/MessageList/list_name.html.twig',
            ])
            ->add('subscribers', null, [
                'label' => 'hg_email.label.subscribers',
                'template' => '@HgabkaEmail/Admin/MessageList/list_subscribers.html.twig',
            ])
            ->add(ListMapper::NAME_ACTIONS, null, [
                'actions' => [
                    'edit' => [],
                    'delete' => [],
                ],
            ])
        ;
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $form
            ->add('translations', TranslationsType::class, [
                'label' => false,
                'translatable_class' => MessageList::class,
                'children_excluded' => '*',
                'children' => [
                    'name' => [
                        'label' => 'hg_email.label.name',
                        'constraints' => new NotBlank(),
                    ],
                ],
            ])
        ;
    }
}
