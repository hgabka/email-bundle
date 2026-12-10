<?php

namespace Hgabka\EmailBundle\Controller;

use Doctrine\Common\Collections\ArrayCollection;
use Hgabka\EmailBundle\Admin\SubscriberAdmin;
use Hgabka\EmailBundle\Entity\MessageSubscriber;
use Sonata\AdminBundle\Controller\CRUDController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @extends CRUDController<MessageSubscriber>
 */
class SubscriberAdminController extends CRUDController
{
    protected function preEdit(Request $request, object $object): ?Response
    {
        /** @var SubscriberAdmin $admin */
        $admin = $this->admin;
        $object->setLists(new ArrayCollection($admin->getManager()->getListsForSubscriber($object)));

        return parent::preEdit($request, $object);
    }
}
