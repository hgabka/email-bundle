<?php

namespace Hgabka\EmailBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\EmailBundle\Entity\MessageList;
use Hgabka\EmailBundle\Entity\MessageListSubscription;
use Hgabka\EmailBundle\Entity\MessageSubscriber;
use Hgabka\EmailBundle\Helper\SubscriptionManager;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use LogicException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

use const FILTER_VALIDATE_EMAIL;

/**
 * Subscribing to and unsubscribing from the newsletters from a headless frontend.
 *
 * Opt-in: import "@HgabkaEmailBundle/Resources/config/routing_api.yaml" with the prefix you want (e.g. /api/v1).
 * Writing needs symfony/rate-limiter (hgabka_email.api.rate_limit): anybody can call these. There is no confirmation
 * e-mail (double opt-in), like in the Symfony form of a project calling SubscriptionManager. The answers do not tell
 * whether an address was known.
 */
#[AsController]
readonly class NewsletterApiController
{
    private const int MAX_LENGTH = 255;

    public function __construct(
        private SubscriptionManager $manager,
        private EntityManagerInterface $em,
        private HgabkaUtils $utils,
        private bool $enabled = true,
        private ?RateLimiterFactoryInterface $limiter = null,
    ) {
    }

    /**
     * The lists a visitor may choose from: {locale, lists: [{id, name, default}]}.
     *
     * @throws NotFoundHttpException
     */
    #[Route('/newsletter/lists/{locale}', name: 'hgabka_email_api_lists', options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['GET'])]
    public function lists(Request $request, string $locale): JsonResponse
    {
        $this->assertEnabled();
        if (!in_array($locale, $this->utils->getAvailableLocales(), true)) {
            throw new NotFoundHttpException('Locale not enabled: ' . $locale);
        }
        $request->setLocale($locale);

        $lists = [];
        foreach ($this->em->getRepository(MessageList::class)->findBy(['isPublic' => true], ['id' => 'ASC']) as $list) {
            $lists[] = ['id' => $list->getId(), 'name' => $list->getName($locale), 'default' => (bool) $list->getisDefault()];
        }

        return new JsonResponse(['locale' => $locale, 'lists' => $lists]);
    }

    /**
     * JSON body: {"email", "name"?, "locale"?, "lists"?: [id], "website"?}. "website" is a honeypot: a form keeps it
     * hidden and empty. The lists count only with hgabka_email.editable_lists; without them the default list.
     *
     * @throws BadRequestHttpException
     * @throws LogicException
     * @throws NotFoundHttpException
     * @throws TooManyRequestsHttpException
     * @throws UnsupportedMediaTypeHttpException
     */
    #[Route('/newsletter/subscribe', name: 'hgabka_email_api_subscribe', options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['POST'])]
    public function subscribe(Request $request): JsonResponse
    {
        $data = $this->read($request);
        if ('' !== ($data['website'] ?? '')) {
            return $this->accepted();
        }

        $email = is_string($data['email'] ?? null) ? trim($data['email']) : '';
        if (strlen($email) > self::MAX_LENGTH || false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new BadRequestHttpException('Invalid e-mail address');
        }
        $name = is_string($data['name'] ?? null) ? mb_substr(trim($data['name']), 0, self::MAX_LENGTH) : '';
        $locale = $data['locale'] ?? $this->utils->getDefaultLocale();
        if (!is_string($locale) || !in_array($locale, $this->utils->getAvailableLocales(), true)) {
            throw new BadRequestHttpException('Locale not enabled');
        }

        $lists = null;
        if (isset($data['lists']) && $this->manager->isEditableLists()) {
            if (!is_array($data['lists'])) {
                throw new BadRequestHttpException('"lists" is an array of list ids');
            }
            $lists = [];
            foreach ($data['lists'] as $id) {
                $list = is_int($id) ? $this->em->getRepository(MessageList::class)->find($id) : null;
                // only what the visitor is offered
                if (null === $list || !$list->getIsPublic()) {
                    throw new BadRequestHttpException('Unknown list');
                }
                $lists[] = $list;
            }
        }

        $this->manager->createSubscription($email, '' === $name ? null : $name, $locale, $lists);

        return $this->accepted();
    }

    /**
     * JSON body: {"token", "list"?: id}. The token is the one of the unsubscribe links; without "list" the subscriber is
     * removed from everything.
     *
     * @throws BadRequestHttpException
     * @throws LogicException
     * @throws NotFoundHttpException
     * @throws TooManyRequestsHttpException
     * @throws UnsupportedMediaTypeHttpException
     */
    #[Route('/newsletter/unsubscribe', name: 'hgabka_email_api_unsubscribe', options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['POST'])]
    public function unsubscribe(Request $request): JsonResponse
    {
        $data = $this->read($request);
        $token = $data['token'] ?? null;
        if (!is_string($token) || '' === $token) {
            throw new BadRequestHttpException('The "token" is missing');
        }

        $subscriber = $this->em->getRepository(MessageSubscriber::class)->findOneBy(['token' => $token]);
        if (null !== $subscriber) {
            if (!isset($data['list'])) {
                $this->em->remove($subscriber);
                $this->em->flush();
            } else {
                $list = is_int($data['list']) ? $this->em->getRepository(MessageList::class)->find($data['list']) : null;
                $subscription = null === $list ? null : $this->em->getRepository(MessageListSubscription::class)->findForSubscriberAndList($subscriber, $list);
                if (null !== $subscription) {
                    $this->em->remove($subscription);
                    $this->em->flush();
                }
            }
        }

        return $this->accepted();
    }

    /**
     * @throws NotFoundHttpException
     */
    private function assertEnabled(): void
    {
        if (!$this->enabled) {
            throw new NotFoundHttpException('Subscriptions are turned off');
        }
    }

    /**
     * JSON only: a form of a foreign site cannot send it without the browser asking first (CORS).
     *
     * @throws BadRequestHttpException
     * @throws LogicException
     * @throws NotFoundHttpException
     * @throws TooManyRequestsHttpException
     * @throws UnsupportedMediaTypeHttpException
     *
     * @return array<string, mixed>
     */
    private function read(Request $request): array
    {
        $this->assertEnabled();
        if (null === $this->limiter) {
            throw new LogicException('The newsletter API needs a rate limiter: composer require symfony/rate-limiter');
        }
        if ('json' !== $request->getContentTypeFormat()) {
            throw new UnsupportedMediaTypeHttpException('Send application/json');
        }

        $limit = $this->limiter->create((string) $request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()), 'Too many requests');
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            throw new BadRequestHttpException('Invalid JSON');
        }

        return $data;
    }

    private function accepted(): JsonResponse
    {
        return new JsonResponse(['status' => 'accepted'], JsonResponse::HTTP_ACCEPTED);
    }
}
