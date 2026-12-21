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
use Sonata\AdminBundle\Controller\CRUDController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Service\Attribute\Required;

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
     */
    public function previewAction(Request $request, TemplatePreview $preview, HgabkaUtils $utils, int|string $id): JsonResponse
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

        $locales = $utils->getAvailableLocales();
        $locale = is_string($data['locale'] ?? null) && in_array($data['locale'], $locales, true) ? $data['locale'] : $utils->getDefaultLocale();

        $layoutId = $data['layout'] ?? null;
        $layout = is_scalar($layoutId) && '' !== (string) $layoutId ? $this->doctrine->getRepository(EmailLayout::class)->find((int) $layoutId) : null;

        $transient = $preview->createTemplate((string) $template->getType(), $layout, is_array($data['translations'] ?? null) ? $data['translations'] : []);

        try {
            $result = $preview->previewTemplate($transient, $locale);
        } catch (InvalidArgumentException $e) {
            return $this->noStore(new JsonResponse(['error' => $e->getMessage()], 422));
        }

        return $this->noStore(new JsonResponse($result + ['locales' => $locales]));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
