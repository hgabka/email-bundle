<?php

namespace Hgabka\EmailBundle\Controller;

use Doctrine\ORM\NonUniqueResultException;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\EmailBundle\Entity\Attachment;
use Hgabka\EmailBundle\Entity\Message;
use Hgabka\EmailBundle\Enum\MessageStatusEnum;
use Hgabka\EmailBundle\Form\MessageMailType;
use Hgabka\EmailBundle\Form\MessageRecipientsType;
use Hgabka\EmailBundle\Form\MessageSendType;
use Hgabka\EmailBundle\Helper\MailBuilder;
use Hgabka\EmailBundle\Helper\MessageSender;
use Hgabka\EmailBundle\Helper\RecipientManager;
use Hgabka\EmailBundle\Helper\TemplatePreview;
use Hgabka\EmailBundle\Recipient\GeneralMessageRecipientType;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Hgabka\UtilsBundle\Helper\RequestHelper;
use JsonException;
use LogicException;
use Sonata\AdminBundle\Controller\CRUDController;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\Form\Exception\InvalidArgumentException;
use Symfony\Component\Form\Exception\OutOfBoundsException;
use Symfony\Component\Form\Exception\RuntimeException;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Contracts\Service\Attribute\Required;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends CRUDController<Message>
 */
class MessageAdminController extends CRUDController
{
    protected ManagerRegistry $doctrine;

    protected FormFactoryInterface $formFactory;

    protected TranslatorInterface $translator;

    #[Required]
    public function setDoctrine(ManagerRegistry $doctrine): self
    {
        $this->doctrine = $doctrine;

        return $this;
    }

    #[Required]
    public function setFormFactory(FormFactoryInterface $formFactory): self
    {
        $this->formFactory = $formFactory;

        return $this;
    }

    #[Required]
    public function setTranslator(TranslatorInterface $translator): self
    {
        $this->translator = $translator;

        return $this;
    }

    /**
     * @throws InvalidArgumentException
     * @throws InvalidOptionsException
     * @throws NotFoundHttpException
     * @throws OutOfBoundsException
     * @throws \InvalidArgumentException
     * @throws BadRequestException
     */
    public function addRecipientAction(Request $request, RecipientManager $recipientManager): JsonResponse
    {
        if (!$request->isXmlHttpRequest()) {
            throw $this->createNotFoundException();
        }
        $fieldName = RequestHelper::get($request, 'fieldType') . 'Data';

        $type = RequestHelper::get($request, 'type');
        $recType = $recipientManager->getMessageRecipientType($type);

        $builder = $this
            ->formFactory
            ->createNamedBuilder(RequestHelper::get($request, 'name'))
            ->add($fieldName, MessageRecipientsType::class, [
                'admin' => $this->admin,
                'recipients_type' => RequestHelper::get($request, 'fieldtype'),
            ])
        ;

        $key = uniqid('regtype_');
        $builder->get($fieldName)->add($recipientManager->createMessageRecipientTypeFormBuilder($key, $type));

        $form = $builder->getForm();
        $template = $recType->getFormTemplate() ?: '@HgabkaEmail/Admin/recipient_type_form.html.twig';

        $html = $this->renderView($template, [
            'child' => $form->get($fieldName)->get($key)->createView(),
            'key' => $key,
            'ajax' => true,
        ]);

        return new JsonResponse([
            'html' => $html,
        ]);
    }

    /**
     * @throws BadRequestException
     */
    public function renderUsableVarsAction(Request $request): NotFoundHttpException|Response
    {
        if (!$request->isXmlHttpRequest()) {
            return $this->createNotFoundException();
        }

        parse_str($request->request->getString('data'), $data);
        $toData = $data[$request->request->getString('name')]['toData'] ?? [];

        $message = new Message()->setToData($toData);

        return $this->render('@HgabkaEmail/Admin/Message/render_usable_vars.html.twig', [
            'message' => $message,
        ]);
    }

    /**
     * @throws LogicException
     * @throws NotFoundHttpException
     * @throws \Symfony\Component\Form\Exception\LogicException
     * @throws JsonException
     * @throws NonUniqueResultException
     */
    public function prepareAction(Request $request, MessageSender $sender, int|string $id): Response
    {
        $existingObject = $this->admin->getObject($id);

        if (!$existingObject) {
            throw $this->createNotFoundException(sprintf('unable to find the object with id: %s', $id));
        }

        if (!$existingObject->isPrepareable()) {
            $this->addFlash(
                'sonata_flash_error',
                $this->trans('hg_email.messages.not_prepareable')
            );

            return $this->redirectToList();
        }

        $this->admin->checkAccess('prepare', $existingObject);

        $form = $this->createForm(MessageSendType::class, $existingObject);

        $form->handleRequest($request);
        if ($form->isSubmitted()) {
            if ($form->isValid()) {
                $this->doctrine->getManager()->flush();
                $sender->prepareMessage($existingObject);
                $this->addFlash(
                    'sonata_flash_success',
                    $this->trans('hg_email.messages.prepare_success')
                );

                return $this->redirectToList();
            }
            $this->addFlash(
                'sonata_flash_error',
                $this->trans('hg_email.messages.prepare_error')
            );
        }
        $formView = $form->createView();
        $this->setFormTheme($formView, $this->admin->getFormTheme());

        return $this->render('@HgabkaEmail/Admin/Message/prepare.html.twig', [
            'action' => 'prepare',
            'form' => $formView,
            'object' => $existingObject,
            'objectId' => $this->admin->getNormalizedIdentifier($existingObject),
        ]);
    }

    /**
     * @throws LogicException
     * @throws NotFoundHttpException
     */
    public function unprepareAction(MessageSender $sender, int|string $id): RedirectResponse
    {
        $existingObject = $this->admin->getObject($id);

        if (!$existingObject) {
            throw $this->createNotFoundException(sprintf('unable to find the object with id: %s', $id));
        }

        if (!$existingObject->isUnprepareable()) {
            $this->addFlash(
                'sonata_flash_error',
                $this->trans('hg_email.messages.not_unprepareable')
            );

            return $this->redirectToList();
        }

        $this->admin->checkAccess('prepare', $existingObject);

        $sender->unPrepareMessage($existingObject);
        $this->addFlash(
            'sonata_flash_success',
            $this->trans('hg_email.messages.unprepare_success')
        );

        return $this->redirectToList();
    }

    /**
     * @param mixed $id
     *
     * @throws TransportExceptionInterface
     * @throws LogicException
     * @throws NotFoundHttpException
     * @throws RuntimeException
     * @throws \Symfony\Component\Form\Exception\LogicException
     * @throws \RuntimeException
     */
    public function testmailAction(Request $request, MailBuilder $mailBuilder, RecipientManager $recipientManager, HgabkaUtils $hgabkaUtils, MailerInterface $mailer, $id): Response
    {
        $existingObject = $this->admin->getObject($id);

        if (!$existingObject) {
            throw $this->createNotFoundException(sprintf('unable to find the object with id: %s', $id));
        }
        $this->admin->checkAccess('list');

        $form = $this->createForm(MessageMailType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted()) {
            if ($form->isValid()) {
                $email = $form->getData()['email'];
                $locale = $form->getData()['locale'] ?? $hgabkaUtils->getDefaultLocale();
                $recType = $recipientManager->getMessageRecipientType(GeneralMessageRecipientType::class);
                $recType->setParams([
                    'name' => 'XXX',
                    'email' => $email,
                    'locale' => $locale,
                ]);
                // there is no queue, so the variables made of it (the unsubscribe address) would be empty
                $params = ['final_vars' => $mailBuilder->getMessagePreviewVars($existingObject, $locale)];

                ['mail' => $message] = $mailBuilder
                                ->createMessageMail($existingObject, new Address($email, 'XXX'), $locale, false, $params, $recType);

                $mailer->send($message);
                $this->addFlash(
                    'sonata_flash_success',
                    $this->trans('hg_email.messages.testmail_success')
                );

                return $this->redirectToList();
            }
            $this->addFlash(
                'sonata_flash_error',
                $this->trans('hg_email.messages.testmail_error')
            );
        }

        $formView = $form->createView();
        $this->setFormTheme($formView, $this->admin->getFormTheme());

        return $this->render('@HgabkaEmail/Admin/Message/testmail.html.twig', [
            'form' => $formView,
            'object' => $existingObject,
            'action' => 'testmail',
        ]);
    }

    /**
     * The web version of the message in the admin: the mail around a toolbar with a language switch and the
     * header of the mail. "?locale=" is the language, "?raw=1" is the mail alone (as the action was before).
     *
     * @throws BadRequestException
     * @throws NotFoundHttpException
     * @throws \InvalidArgumentException
     * @throws ServiceCircularReferenceException
     * @throws \RuntimeException
     */
    public function webversionAction(Request $request, HgabkaUtils $utils, TemplatePreview $preview, int|string $id): Response
    {
        /** @var null|Message $existingObject */
        $existingObject = $this->admin->getObject($id);

        if (!$existingObject) {
            throw $this->createNotFoundException(sprintf('unable to find the object with id: %s', $id));
        }
        $this->admin->checkAccess('edit', $existingObject);

        // the languages the message has content in; the one asked for, else the one of the editor, else the first
        $locales = $preview->getMessageLocales($existingObject);
        $asked = (string) $request->query->get('locale', '');
        $current = (string) $utils->getCurrentLocale();
        $locale = in_array($asked, $locales, true) ? $asked : (in_array($current, $locales, true) ? $current : ($locales[0] ?? $current));

        $result = $preview->previewMessage($existingObject, $locale);

        if ($request->query->getBoolean('raw')) {
            return new Response($result['html']);
        }

        return $this->render('@HgabkaEmail/Admin/Message/webversion.html.twig', [
            'object' => $existingObject,
            'action' => 'webversion',
            'preview' => $result,
            'locales' => $locales,
            'localeNames' => $preview->localeNames($locales, $request->getLocale()),
        ]);
    }

    /**
     * @throws LogicException
     * @throws NotFoundHttpException
     * @throws \InvalidArgumentException
     * @throws ServiceCircularReferenceException
     * @throws \RuntimeException
     */
    public function copyAction(HgabkaUtils $utils, int|string $id): RedirectResponse
    {
        /** @var null|Message $existingObject */
        $existingObject = $this->admin->getObject($id);

        if (!$existingObject) {
            throw $this->createNotFoundException(sprintf('unable to find the object with id: %s', $id));
        }
        $this->admin->checkAccess('create');

        $arr = $utils->entityToArray($existingObject, 0);
        unset($arr['id'], $arr['createdAt'], $arr['updatedAt']);
        $arr['sendAt'] = null;
        $arr['status'] = MessageStatusEnum::STATUS_INIT;

        $message = new Message();
        $utils->entityFromArray($message, $arr);
        $message
            ->setSentMail(0)
            ->setSentFail(0)
            ->setSentSuccess(0)
        ;
        $em = $this->doctrine->getManager();
        foreach ($utils->getAvailableLocales() as $loc) {
            if (!empty($existingObject->translate($loc)->getName())) {
                $copyText = $this->translator->trans('hg_email.text.copy', [], 'messages', $loc);
                $message->translate($loc)->setSubject($existingObject->translate($loc)->getSubject());
                $message->translate($loc)->setContentText($existingObject->translate($loc)->getContentText());
                $message->translate($loc)->setContentHtml($existingObject->translate($loc)->getContentHtml());
                $message->translate($loc)->setName($existingObject->translate($loc)->getName() . ' - ' . $copyText);
            } else {
                $existingObject->translate($loc)->setName('dummy');
            }
        }

        $em->persist($message);
        $em->flush();

        $attachments = $em->getRepository(Attachment::class)->getByMessage($existingObject);
        foreach ($attachments as $attachment) {
            $attArr = $utils->entityToArray($attachment, 0);
            unset($attArr['id'], $attArr['ownerId'], $attArr['createdAt'], $attArr['updatedAt']);

            $newAttachment = new Attachment();
            $utils->entityFromArray($newAttachment, $attArr);

            $newAttachment
                ->setOwnerId($message->getId())
                ->setMedia($attachment->getMedia())
            ;

            $em->persist($newAttachment);
        }

        $em->flush();
        $this->addFlash(
            'sonata_flash_success',
            $this->trans('hg_email.messages.copy_success')
        );

        return $this->redirectToList();
    }

    /**
     * Redirect the user depend on this choice.
     *
     * @throws BadRequestException
     */
    protected function redirectTo(Request $request, object $object): RedirectResponse
    {
        if (null !== RequestHelper::get($request, 'btn_update_and_prepare')) {
            return $this->redirect($this->admin->generateObjectUrl('prepare', $object));
        }

        return parent::redirectTo($request, $object);
    }

    /**
     * @throws LogicException
     */
    protected function preEdit(Request $request, object $object): ?Response
    {
        if (!$object->isPrepareable()) {
            $this->addFlash(
                'sonata_flash_error',
                $this->trans('hg_email.messages.not_editable')
            );

            return $this->redirectToList();
        }

        return parent::preEdit($request, $object); // TODO: Change the autogenerated stub
    }
}
