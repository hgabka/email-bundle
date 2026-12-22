<?php

namespace Hgabka\EmailBundle\Controller;

use Doctrine\Persistence\ManagerRegistry;
use Hgabka\EmailBundle\Entity\EmailLayout;
use Hgabka\EmailBundle\Entity\EmailTemplate;
use Hgabka\EmailBundle\Form\EmailTemplateRecipientsType;
use Hgabka\EmailBundle\Helper\RecipientManager;
use Hgabka\EmailBundle\Helper\TemplatePreview;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Hgabka\UtilsBundle\Helper\RequestHelper;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Sonata\AdminBundle\Controller\CRUDController;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\Form\Exception\OutOfBoundsException;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;

use const FILTER_VALIDATE_EMAIL;

/**
 * @extends CRUDController<EmailTemplate>
 */
class EmailTemplateAdminController extends CRUDController
{
    protected FormFactoryInterface $formFactory;

    protected ManagerRegistry $doctrine;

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

    /**
     * @throws BadRequestException
     * @throws InvalidArgumentException
     * @throws InvalidOptionsException
     * @throws OutOfBoundsException
     * @throws \Symfony\Component\Form\Exception\InvalidArgumentException
     */
    public function addRecipientAction(Request $request, RecipientManager $recipientManager): NotFoundHttpException|JsonResponse
    {
        if (!$request->isXmlHttpRequest()) {
            return $this->createNotFoundException();
        }
        $id = $request->query->get($this->admin->getIdParameter());
        $existingObject = $this->admin->getObject($id);

        $this->admin->setSubject($existingObject);
        $fieldName = RequestHelper::get($request, 'fieldType') . 'Data';

        $type = RequestHelper::get($request, 'type');
        $builder = $this
            ->formFactory
            ->createNamedBuilder(RequestHelper::get($request, 'name'))
            ->add($fieldName, EmailTemplateRecipientsType::class, [
                'admin' => $this->admin,
                'template_type' => $this->admin->getSubject()->getType(),
                'recipients_type' => RequestHelper::get($request, 'fieldtype'),
            ])
        ;

        $key = uniqid('regtype_');
        $builder->get($fieldName)->add($recipientManager->createTemplateRecipientTypeFormBuilder($key, $type));

        $form = $builder->getForm();

        $html = $this->renderView('@HgabkaEmail/Admin/recipient_type_form.html.twig', [
            'child' => $form->get($fieldName)->get($key)->createView(),
            'key' => $key,
            'ajax' => true,
        ]);

        return new JsonResponse([
            'html' => $html,
        ]);
    }

    /**
     * The mail of the template as the editor has it on the screen (the posted values, nothing is saved).
     *
     * Body: {"locale": "hu", "layout": 3, "translations": {"hu": {"subject": "...", "contentHtml": "..."}}}
     *
     * @throws InvalidArgumentException
     * @throws BadRequestHttpException
     * @throws NotFoundHttpException
     * @throws RuntimeException
     */
    public function previewAction(Request $request, TemplatePreview $preview, HgabkaUtils $utils, int|string $id): JsonResponse
    {
        [$transient, $locale] = $this->postedTemplate($request, $preview, $utils, $id);

        try {
            $result = $preview->previewTemplate($transient, $locale);
        } catch (InvalidArgumentException $e) {
            return $this->noStore(new JsonResponse(['error' => $e->getMessage()], 422));
        }

        $locales = $utils->getAvailableLocales();

        return $this->noStore(new JsonResponse($result + ['locales' => $locales, 'localeNames' => $preview->localeNames($locales, $request->getLocale())]));
    }

    /**
     * Sends the mail of the template, with sample data, to one address (a test of the look in a real mail client).
     *
     * Body: like the preview, plus {"email": "editor@example.com"}
     *
     * @throws InvalidArgumentException
     * @throws BadRequestHttpException
     * @throws NotFoundHttpException
     * @throws RuntimeException
     */
    public function previewTestmailAction(Request $request, TemplatePreview $preview, HgabkaUtils $utils, MailerInterface $mailer, LoggerInterface $logger, int|string $id): JsonResponse
    {
        [$transient, $locale, $data] = $this->postedTemplate($request, $preview, $utils, $id);

        $email = is_string($data['email'] ?? null) ? trim($data['email']) : '';
        if (false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->noStore(new JsonResponse(['error' => $this->trans('hg_email.preview.invalid_email')], 422));
        }

        try {
            $mail = $preview->createTestMail($transient, $locale, new Address($email), $this->trans('hg_email.preview.test_prefix', [], null, $locale));
        } catch (InvalidArgumentException $e) {
            return $this->noStore(new JsonResponse(['error' => $e->getMessage()], 422));
        }

        try {
            $mailer->send($mail);
        } catch (Throwable $e) {
            // the transport, or the message bus around it: the editor gets a short message, the log the cause
            $logger->error('The test mail of an email template could not be sent: ' . $e->getMessage());

            return $this->noStore(new JsonResponse(['error' => $this->trans('hg_email.messages.testmail_error')], 502));
        }

        return $this->noStore(new JsonResponse(['sent' => true, 'message' => $this->trans('hg_email.preview.test_sent', ['%email%' => $email])]));
    }

    /**
     * The template (not persisted) of the posted values, the locale and the whole body of a preview request.
     *
     * @throws BadRequestHttpException
     * @throws NotFoundHttpException
     * @throws ParameterNotFoundException
     * @throws RuntimeException
     *
     * @return array{EmailTemplate, string, array<mixed>}
     */
    private function postedTemplate(Request $request, TemplatePreview $preview, HgabkaUtils $utils, int|string $id): array
    {
        if (!$request->isXmlHttpRequest()) {
            throw $this->createNotFoundException();
        }

        $template = $this->admin->getObject($id);
        if (!$template instanceof EmailTemplate) {
            throw $this->createNotFoundException(sprintf('unable to find the object with id: %s', $id));
        }
        $this->admin->checkAccess('edit', $template);

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            throw new BadRequestHttpException('Invalid JSON');
        }

        $locale = is_string($data['locale'] ?? null) && in_array($data['locale'], $utils->getAvailableLocales(), true) ? $data['locale'] : $utils->getDefaultLocale();

        $layoutId = $data['layout'] ?? null;
        $layout = is_scalar($layoutId) && '' !== (string) $layoutId ? $this->doctrine->getRepository(EmailLayout::class)->find((int) $layoutId) : null;

        $transient = $preview->createTemplate((string) $template->getType(), $layout, is_array($data['translations'] ?? null) ? $data['translations'] : []);

        return [$transient, $locale, $data];
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
