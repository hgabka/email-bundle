<?php

namespace Hgabka\EmailBundle\Controller;

use Hgabka\EmailBundle\Entity\EmailLayout;
use Hgabka\EmailBundle\Helper\MailBuilder;
use Hgabka\EmailBundle\Helper\TemplatePreview;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use RuntimeException;
use Sonata\AdminBundle\Controller\CRUDController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @extends CRUDController<EmailLayout>
 */
class EmailLayoutAdminController extends CRUDController
{
    /**
     * EmailLayoutAdminController constructor.
     */
    public function __construct(protected MailBuilder $mailBuilder)
    {
    }

    /**
     * The layout as the editor has it on the screen (the posted values, nothing is saved), around a sample text.
     *
     * Body: {"locale": "hu", "translations": {"hu": {"contentHtml": "..."}}}
     *
     * @throws BadRequestHttpException
     * @throws InvalidArgumentException
     * @throws NotFoundHttpException
     * @throws RuntimeException
     */
    public function previewAction(Request $request, TemplatePreview $preview, HgabkaUtils $utils): JsonResponse
    {
        if (!$request->isXmlHttpRequest()) {
            throw $this->createNotFoundException();
        }
        $this->admin->checkAccess('edit');

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            throw new BadRequestHttpException('Invalid JSON');
        }

        $locales = $utils->getAvailableLocales();
        $locale = is_string($data['locale'] ?? null) && in_array($data['locale'], $locales, true) ? $data['locale'] : $utils->getDefaultLocale();

        $layout = $preview->createLayout(is_array($data['translations'] ?? null) ? $data['translations'] : []);

        $response = new JsonResponse($preview->previewLayout($layout, $locale) + ['locales' => $locales, 'localeNames' => $preview->localeNames($locales, $request->getLocale())]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    protected function preList(Request $request): ?Response
    {
        if (!$this->mailBuilder->layoutsEditable()) {
            return $this->redirectToRoute('sonata_admin_dashboard');
        }

        return null;
    }

    protected function preCreate(Request $request, object $object): ?Response
    {
        if (!$this->mailBuilder->layoutsEditable()) {
            return $this->redirectToRoute('sonata_admin_dashboard');
        }

        return null;
    }

    protected function preEdit(Request $request, object $object): ?Response
    {
        if (!$this->mailBuilder->layoutsEditable()) {
            return $this->redirectToRoute('sonata_admin_dashboard');
        }

        return null;
    }

    protected function preDelete(Request $request, object $object): ?Response
    {
        if (!$this->mailBuilder->layoutsEditable()) {
            return $this->redirectToRoute('sonata_admin_dashboard');
        }

        return null;
    }

    protected function preShow(Request $request, object $object): ?Response
    {
        if (!$this->mailBuilder->layoutsEditable()) {
            return $this->redirectToRoute('sonata_admin_dashboard');
        }

        return null;
    }
}
