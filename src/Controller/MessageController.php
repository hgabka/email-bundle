<?php

namespace Hgabka\EmailBundle\Controller;

use Doctrine\ORM\NonUniqueResultException;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\EmailBundle\Entity\MessageList;
use Hgabka\EmailBundle\Entity\MessageListSubscription;
use Hgabka\EmailBundle\Entity\MessageQueue;
use Hgabka\EmailBundle\Entity\MessageSubscriber;
use Hgabka\EmailBundle\Helper\MailBuilder;
use Hgabka\EmailBundle\Helper\RecipientManager;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Attribute\Route;

class MessageController extends AbstractController
{
    /**
     * The webversion action.
     *
     * @throws InvalidArgumentException
     * @throws NotFoundHttpException
     * @throws RuntimeException
     */
    #[Route('/{id}/webversion/{hash}', name: 'hgabka_email_message_webversion', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function webversionAction(MailBuilder $mailBuilder, RecipientManager $recipientManager, ManagerRegistry $doctrine, int $id, string $hash): Response
    {
        /** @var null|MessageQueue $queue */
        $queue = $doctrine->getRepository(MessageQueue::class)->find($id);
        if (!$queue || $queue->getHash() !== $hash) {
            throw $this->createNotFoundException('Invalid message');
        }
        $toName = $queue->getToName();
        $toEmail = $queue->getToEmail();

        $to = empty($toName) ? new Address($toEmail) : new Address($toEmail, $toName);
        $params = json_decode($queue->getParameters(), true);

        if (!isset($params['type'])) {
            throw $this->createNotFoundException('Invalid message');
        }
        $recType = $recipientManager->getMessageRecipientType($params['type']);
        if (!$recType) {
            throw $this->createNotFoundException('Invalid message');
        }
        $recType->setParams($params['typeParams'] ?? []);
        if (!isset($params['vars'])) {
            $params['vars'] = [];
        }

        ['bodyHtml' => $bodyHtml] = $mailBuilder->createMessageMail($queue->getMessage(), $to, $queue->getLocale(), true, $params, $recType, false, true, $queue);

        return new Response($bodyHtml);
    }

    /**
     * The unsubscribe action.
     *
     * @throws BadRequestException
     * @throws NotFoundHttpException
     * @throws NonUniqueResultException
     */
    #[Route('/unsubscribe/{token}', name: 'hgabka_email_message_unsubscribe')]
    public function unsubscribeAction(Request $request, ManagerRegistry $doctrine, string $token): Response
    {
        $em = $doctrine->getManager();

        $subscr = $em
            ->getRepository(MessageSubscriber::class)
            ->findOneBy(['token' => $token])
        ;

        if (!$subscr) {
            throw $this->createNotFoundException('Missing subscriber');
        }

        if ($request->query->has('list_id')) {
            $list = $em
                ->getRepository(MessageList::class)
                ->findOneById($request->query->get('list_id'))
            ;

            if ($list) {
                $sub = $em
                    ->getRepository(MessageListSubscription::class)
                    ->findForSubscriberAndList($subscr, $list)
                ;

                if ($sub) {
                    $em->remove($sub);
                    $em->flush();
                }
            }
        } else {
            $em->remove($subscr);
            $em->flush();
        }

        return $this->render('@HgabkaEmail/Message/unsubscribe.html.twig');
    }
}
