<?php

namespace Hgabka\EmailBundle\Admin;

use A2lix\TranslationFormBundle\Form\Type\TranslationsType;
use Hgabka\EmailBundle\Entity\EmailLayout;
use Hgabka\EmailBundle\Helper\MailBuilder;
use Hgabka\UtilsBundle\Form\Type\StaticControlType;
use Hgabka\UtilsBundle\Form\WysiwygType;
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
 * @extends AbstractAdmin<EmailLayout>
 */
class EmailLayoutAdmin extends AbstractAdmin
{
    protected ?MailBuilder $mailBuilder = null;

    public function getMailBuilder(): ?MailBuilder
    {
        return $this->mailBuilder;
    }

    public function setMailBuilder(?MailBuilder $mailBuilder): self
    {
        $this->mailBuilder = $mailBuilder;

        return $this;
    }

    public function generateBaseRoutePattern(bool $isChildAdmin = false): string
    {
        return 'email-layout';
    }

    /**
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function toString(object $object): string
    {
        return $this->getTranslator()->trans('hg_email.label.message_list', ['%name%' => (string) $object->getName()]);
    }

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY] = 'translations.name';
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
        return $this->mailBuilder->layoutsEditable() ? parent::configureDashboardActions($actions) : [];
    }

    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        $collection->remove('export');
        $collection->add('preview', 'preview', [], [], [], '', [], ['POST']);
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
            ->add(ListMapper::NAME_ACTIONS, null, [
                'actions' => [
                    'edit' => [],
                    'delete' => [],
                ],
            ])
        ;
    }

    /**
     * @throws LogicException
     */
    protected function configureFormFields(FormMapper $form): void
    {
        $form
            ->with('hg_email.block.layout.usable_vars')
                ->add('usableVars', StaticControlType::class, [
                    'template' => '@HgabkaEmail/Admin/EmailLayout/usable_vars.html.twig',
                    'mapped' => false,
                    'label' => false,
                ])
            ->end()
            ->with('hg_email.block.layout.general')
                ->add('translations', TranslationsType::class, [
                    'label' => false,
                    'translatable_class' => EmailLayout::class,
                    'children_excluded' => '*',
                    'children' => [
                        'name' => [
                            'label' => 'hg_email.label.name',
                            'constraints' => new NotBlank(),
                        ],
                        'contentHtml' => [
                            'child_type' => WysiwygType::class,
                            'label' => 'hg_email.label.content_html',
                            'constraints' => new NotBlank(),
                            'config' => [
                                'allowedContent' => true,
                                'extraAllowedContent' => '*[*](*){*}',
                                'fullPage' => true,
                                'enterMode' => 2,
                                'extraPlugins' => 'docprops',
                            ],
                        ],
                    ],
                ])
            ->end()
        ;
    }
}
