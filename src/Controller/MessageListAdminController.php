<?php

namespace Hgabka\EmailBundle\Controller;

use Hgabka\EmailBundle\Entity\MessageList;
use Hgabka\EmailBundle\Helper\SubscriptionManager;
use Sonata\AdminBundle\Controller\CRUDController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @extends CRUDController<MessageList>
 */
class MessageListAdminController extends CRUDController
{
    /**
     * MessageListAdminController constructor.
     */
    public function __construct(protected SubscriptionManager $subscriptionManager)
    {
    }

    protected function preList(Request $request): ?Response
    {
        if (!$this->subscriptionManager->isEditableLists()) {
            return $this->redirectToRoute('sonata_admin_dashboard');
        }

        return null;
    }

    protected function preCreate(Request $request, object $object): ?Response
    {
        if (!$this->subscriptionManager->isEditableLists()) {
            return $this->redirectToRoute('sonata_admin_dashboard');
        }

        return null;
    }

    protected function preEdit(Request $request, object $object): ?Response
    {
        if (!$this->subscriptionManager->isEditableLists()) {
            return $this->redirectToRoute('sonata_admin_dashboard');
        }

        return null;
    }

    protected function preDelete(Request $request, object $object): ?Response
    {
        if (!$this->subscriptionManager->isEditableLists()) {
            return $this->redirectToRoute('sonata_admin_dashboard');
        }

        return null;
    }

    protected function preShow(Request $request, object $object): ?Response
    {
        if (!$this->subscriptionManager->isEditableLists()) {
            return $this->redirectToRoute('sonata_admin_dashboard');
        }

        return null;
    }
}
