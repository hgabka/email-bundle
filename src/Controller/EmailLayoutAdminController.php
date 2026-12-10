<?php

namespace Hgabka\EmailBundle\Controller;

use Hgabka\EmailBundle\Entity\EmailLayout;
use Hgabka\EmailBundle\Helper\MailBuilder;
use Sonata\AdminBundle\Controller\CRUDController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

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
