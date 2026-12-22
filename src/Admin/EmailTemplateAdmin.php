<?php

namespace Hgabka\EmailBundle\Admin;

use A2lix\TranslationFormBundle\Form\Type\TranslationsType;
use Hgabka\EmailBundle\Entity\Attachment;
use Hgabka\EmailBundle\Entity\EmailLayout;
use Hgabka\EmailBundle\Entity\EmailTemplate;
use Hgabka\EmailBundle\Entity\EmailTemplateTranslation;
use Hgabka\EmailBundle\Form\AttachmentType;
use Hgabka\EmailBundle\Form\EmailTemplateRecipientsType;
use Hgabka\EmailBundle\Helper\MailBuilder;
use Hgabka\EmailBundle\Helper\RecipientManager;
use Hgabka\EmailBundle\Helper\TemplateTypeManager;
use Hgabka\UtilsBundle\Form\Type\StaticControlType;
use Hgabka\UtilsBundle\Form\WysiwygType;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Sonata\AdminBundle\Admin\AbstractAdmin;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Datagrid\ProxyQueryInterface;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\AdminBundle\Form\Type\CollectionType;
use Sonata\AdminBundle\Route\RouteCollectionInterface;
use Sonata\DoctrineORMAdminBundle\Datagrid\ProxyQuery;
use Sonata\DoctrineORMAdminBundle\Model\ModelManager;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractAdmin<EmailTemplate>
 */
class EmailTemplateAdmin extends AbstractAdmin
{
    private ?MailBuilder $builder = null;

    private ?TemplateTypeManager $templateTypeManager = null;

    public function setBuilder(MailBuilder $builder): void
    {
        $this->builder = $builder;
    }

    public function setTemplateTypeManager(TemplateTypeManager $templateTypeManager): void
    {
        $this->templateTypeManager = $templateTypeManager;
    }

    public function generateBaseRoutePattern(bool $isChildAdmin = false): string
    {
        return 'email-template';
    }

    public function prePersist(object $object): void
    {
        /** @var ModelManager<EmailTemplate> $modelManager */
        $modelManager = $this->getModelManager();
        $em = $modelManager->getEntityManager($object);

        foreach ($object->getTranslations() as $trans) {
            $attRepo = $em->getRepository(Attachment::class);
            foreach ($attRepo->getByTemplate($trans->getTranslatable(), $trans->getLocale()) as $att) {
                $em->remove($att);
            }
            foreach ($trans->getAttachments() as $att) {
                $att
                    ->setType(EmailTemplate::class)
                    ->setOwnerId($object->getId())
                    ->setLocale($trans->getLocale())
                ;
                $em->persist($att);
            }
        }
    }

    public function preUpdate($object): void
    {
        /** @var ModelManager<EmailTemplate> $modelManager */
        $modelManager = $this->getModelManager();
        $em = $modelManager->getEntityManager($object);
        foreach ($object->getTranslations() as $trans) {
            $attRepo = $em->getRepository(Attachment::class);
            foreach ($attRepo->getByTemplate($trans->getTranslatable(), $trans->getLocale()) as $att) {
                $em->remove($att);
            }
            foreach ($trans->getAttachments() as $att) {
                $att
                    ->setType(EmailTemplate::class)
                    ->setOwnerId($object->getId())
                    ->setLocale($trans->getLocale())
                ;
                $em->persist($att);
            }
        }
    }

    /**
     * @throws RuntimeException
     */
    public function toString(object $object): string
    {
        $type = $object->getType();

        return $type ? $this->templateTypeManager->getTitleByType($type) : (string) $object->getComment();
    }

    protected function configureBatchActions(array $actions): array
    {
        return [];
    }

    /**
     * @param ProxyQuery<EmailTemplate> $query
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    protected function configureQuery(ProxyQueryInterface $query): ProxyQueryInterface
    {
        $this->templateTypeManager->getTemplateTypeEntities(true);
        $types = $this->templateTypeManager->getTemplateTypeClasses(true);

        $alias = current($query->getRootAliases());

        $query->leftJoin(EmailTemplateTranslation::class, 'et', 'WITH', 'et.id = ' . $alias . '.id AND et.locale = :curlang')->setParameter('curlang', $this->getRequest()->getLocale());

        $orx = $query->expr()->orX();
        $orx->add($alias . '.type IS NULL');

        if (!empty($types)) {
            $orx->add($query->expr()->in($alias . '.type', $types));
        }

        $query->andWhere($orx);
        $query->orderBy('et.comment');

        return $query;
    }

    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        $collection->clearExcept(['edit', 'list', 'delete']);
        $collection->add('add_recipient', 'addRecipient');
        $collection->add('preview', $this->getRouterIdParameter() . '/preview', [], [], [], '', [], ['POST']);
        $collection->add('preview_testmail', $this->getRouterIdParameter() . '/preview-testmail', [], [], [], '', [], ['POST']);
    }

    /**
     * @throws LogicException
     */
    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->add('comment', null, [
                'label' => 'hg_email.label.comment',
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
     * @throws InvalidArgumentException
     * @throws LogicException
     */
    protected function configureFormFields(FormMapper $form): void
    {
        $type = $this->templateTypeManager->getTemplateType($this->getSubject()->getType());
        $transFields = [
            'comment' => [
                'child_type' => TextType::class,
                'label' => 'hg_email.label.comment',
                'required' => true,
                'constraints' => new NotBlank(),
            ],
        ];

        if ($type->isSenderEditable()) {
            $transFields = array_merge($transFields, [
                'fromName' => [
                    'child_type' => TextType::class,
                    'label' => 'hg_email.label.from_name',
                    'help' => $this->getTranslator()->trans('hg_email.help.from_name', ['%current%' => $this->builder->getDefaultFromName()]),
                    'required' => false,
                ],
                'fromEmail' => [
                    'child_type' => TextType::class,
                    'label' => 'hg_email.label.from_email',
                    'help' => $this->getTranslator()->trans('hg_email.help.from_email', ['%current%' => $this->builder->getDefaultFromEmail()]),
                    'required' => false,
                    'constraints' => new Email(),
                ],
            ]);
        }

        $transFields = array_merge($transFields, [
            'subject' => [
                'child_type' => TextType::class,
                'label' => 'hg_email.label.subject',
                'required' => false,
            ],
            'contentText' => [
                'child_type' => TextareaType::class,
                'label' => 'hg_email.label.content_text',
                'required' => false,
                'attr' => [
                    'rows' => 10,
                ],
            ],
            'contentHtml' => [
                'child_type' => WysiwygType::class,
                'label' => 'hg_email.label.content_html',
                'required' => false,
            ],
            'attachments' => [
                'child_type' => CollectionType::class,
                'label' => false,
                'entry_type' => AttachmentType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'delete_empty' => true,
                'required' => true,
                'attr' => [
                    'nested_form' => true,
                    'nested_sortable' => false,
                ],
            ],
        ]);
        $options = [
            'label' => false,
            'translatable_class' => EmailTemplate::class,
            'children_excluded' => '*',
            'children' => $transFields,
            'required' => false,
        ];

        $form
            ->tab('hg_email.tab.general')
                ->with('hg_email.form_block.general')
        ;
        if ($this->builder->layoutsEditable()) {
            $form
                ->add('layout', EntityType::class, [
                    'label' => 'hg_email.label.layout',
                    'required' => false,
                    'class' => EmailLayout::class,
                    'placeholder' => $this->getTranslator()->trans('hg_email.placeholder.email_layout'),
                ])
            ;
        }
        $form
                   ->add('translations', TranslationsType::class, $options)
                ->end()
        ;
        if ($type->isSenderEditable()) {
            $form
                ->with('hg_email.form_block.from_data')
                ->end()
            ;
        } else {
            $form
                ->with('hg_email.form_block.from_data_static')
                    ->add('fromText', StaticControlType::class, [
                        'label' => false,
                        'html' => '
                            <div class="panel-group">
                                <div class="panel panel-default">
                                    <div class="panel-heading">
                                        <h4 class="panel-title">
                                            <a>
                                                 ' . $this->getTranslator()->trans($type->getSenderText()) . '
                                            </a>
                                         </h4>
                                     </div>

                                </div>
                            </div>',
                        'mapped' => false,
                    ])
                ->end()
            ;
        }
        if ($type->isToEditable()) {
            $form
                ->with('hg_email.form_block.to_data')
                    ->add('toData', EmailTemplateRecipientsType::class, [
                        'label' => false,
                        'template_type' => $this->getSubject()->getType(),
                        'admin' => $this,
                        'recipients_type' => RecipientManager::RECIPIENT_TYPE_TO,
                    ])
                ->end()
            ;
        }

        if ($type->isCcEditable() || !empty($type->getDefaultCc())) {
            $form
                ->with('hg_email.form_block.cc_data')
                    ->add('ccData', EmailTemplateRecipientsType::class, [
                        'label' => false,
                        'template_type' => $this->getSubject()->getType(),
                        'admin' => $this,
                        'recipients_type' => RecipientManager::RECIPIENT_TYPE_CC,
                    ])
                ->end()
            ;
        }
        if ($type->isBccEditable() || !empty($type->getDefaultBcc())) {
            $form
                ->with('hg_email.form_block.bcc_data')
                    ->add('bccData', EmailTemplateRecipientsType::class, [
                        'label' => false,
                        'template_type' => $this->getSubject()->getType(),
                        'admin' => $this,
                        'recipients_type' => RecipientManager::RECIPIENT_TYPE_BCC,
                    ])
                ->end()
            ;
        }
        $form
            ->end()
            ->tab('hg_email.tab.content', ['description' => true])
                ->with('hg_email.form_block.content')
                 ->end()
            ->end()
            ->tab('hg_email.tab.attachments')
                ->with('hg_email.form_block.attachments')
                 ->end()
            ->end()
        ;
    }
}
