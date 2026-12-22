<?php

namespace Hgabka\EmailBundle\Helper;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\NonUniqueResultException;
use Hgabka\EmailBundle\Entity\MessageList;
use Hgabka\EmailBundle\Entity\MessageListSubscription;
use Hgabka\EmailBundle\Entity\MessageSubscriber;
use Hgabka\UtilsBundle\Doctrine\Hydrator\KeyValueHydrator;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;

use function is_array;

class SubscriptionManager
{
    protected ?bool $editableLists = null;

    /**
     * SubscriptionManager constructor.
     */
    public function __construct(
        protected Registry $doctrine,
        protected HgabkaUtils $hgabkaUtils,
        bool $editableLists,
        protected bool $useNames,
    ) {
        $this->editableLists = $editableLists;
    }

    /**
     * @param null|array<int|string, int|MessageList|string>|Collection<int, MessageList>|int|MessageList|string $lists
     *
     * @throws InvalidArgumentException
     * @throws NonUniqueResultException
     */
    public function addSubscriberToLists(MessageSubscriber $subscriber, Collection|array|MessageList|int|string|null $lists = null, bool $withFlush = true): void
    {
        $em = $this->doctrine->getManager();
        $subscrRepo = $em->getRepository(MessageListSubscription::class);
        foreach ($this->getListsFromParams($lists) as $list) {
            $existing = $subscrRepo->findForSubscriberAndList($subscriber, $list);
            if (!$existing) {
                $existing = new MessageListSubscription();
                $existing
                    ->setList($list)
                    ->setSubscriber($subscriber)
                ;

                $em->persist($existing);
            }
        }

        if ($withFlush) {
            $em->flush();
        }
    }

    /**
     * @throws InvalidArgumentException
     * @throws NonUniqueResultException
     */
    public function updateListSubscriptions(MessageSubscriber $subscriber, bool $withFlush = true): void
    {
        $lists = $subscriber->getLists();

        $em = $this->doctrine->getManager();
        $subscrRepo = $em->getRepository(MessageListSubscription::class);

        if (null !== $lists) {
            $qb = $subscrRepo
                ->createQueryBuilder('l')
                ->delete()
                ->where('l.subscriber = :subscr')
                ->setParameter('subscr', $subscriber)
            ;

            if (!$lists->isEmpty()) {
                $qb
                    ->andWhere('l.list NOT IN (:lists)')
                    ->setParameter('lists', $this->getListsFromParams($lists))
                ;
            }

            $qb
                ->getQuery()
                ->execute()
            ;
        }

        $this->addSubscriberToLists($subscriber, $lists, $withFlush);
    }

    /**
     * @return list<MessageList>
     */
    public function getListsForSubscriber(MessageSubscriber $subscriber): array
    {
        return
            $this
                ->doctrine
                ->getRepository(MessageList::class)
                ->createQueryBuilder('l')
                ->leftJoin('l.listSubscriptions', 'ls')
                ->where('ls.subscriber = :subscr')
                ->setParameter('subscr', $subscriber)
                ->groupBy('l.id')
                ->getQuery()
                ->getResult()
        ;
    }

    /**
     * @param null|array<int|string, int|MessageList|string>|Collection<int, MessageList>|int|MessageList|string $lists
     *
     * @throws InvalidArgumentException
     * @throws NonUniqueResultException
     * @throws ServiceCircularReferenceException
     */
    public function createSubscription(string $email, ?string $name = null, ?string $locale = null, Collection|array|MessageList|int|string|null $lists = null): void
    {
        $em = $this->doctrine->getManager();
        $existing = $em->getRepository(MessageSubscriber::class)->findOneBy(['email' => $email]);
        if (!$existing) {
            $existing = new MessageSubscriber();
            $existing
                ->setName($this->useNames ? $name : null)
                ->setEmail($email)
                ->setLocale($locale ?? $this->hgabkaUtils->getCurrentLocale())
            ;

            $em->persist($existing);
        }

        $this->addSubscriberToLists($existing, $lists);
    }

    /**
     * @param null|array<int|string, int|MessageList|string>|Collection<int, MessageList>|int|MessageList|string $lists
     *
     * @throws InvalidArgumentException
     * @throws NonUniqueResultException
     */
    public function deleteSubscription(string $email, Collection|array|MessageList|int|string|null $lists = null): void
    {
        $em = $this->doctrine->getManager();
        $existing = $em->getRepository(MessageSubscriber::class)->findOneBy(['email' => $email]);

        if (!$existing) {
            return;
        }

        if (null === $lists) {
            $em->remove($existing);
            $em->flush();

            return;
        }
        $subscrRepo = $em->getRepository(MessageListSubscription::class);

        foreach ($this->getListsFromParams($lists) as $list) {
            $subscr = $subscrRepo->findForSubscriberAndList($existing, $list);
            if (null !== $subscr) {
                $em->remove($subscr);
            }
        }

        $em->flush();
    }

    /**
     * @throws InvalidArgumentException
     */
    public function generateSubscriberToken(MessageSubscriber $subscriber): void
    {
        if (!empty($subscriber->getToken())) {
            return;
        }
        $sku = md5(microtime());
        $repo = $this->doctrine->getManager()->getRepository(MessageSubscriber::class);

        while (null !== $repo->findOneBy(['token' => $sku])) {
            $sku = md5(microtime());
        }

        $subscriber->setToken($sku);
    }

    public function isEditableLists(): bool
    {
        return $this->editableLists;
    }

    public function setEditableLists(?bool $editableLists): static
    {
        $this->editableLists = $editableLists;

        return $this;
    }

    public function isUseNames(): bool
    {
        return $this->useNames;
    }

    /**
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     *
     * @return array<string, int|string>
     */
    public function getListChoices(): array
    {
        return
            $this
                ->doctrine
                ->getRepository(MessageList::class)
                ->createQueryBuilder('l')
                ->leftJoin('l.translations', 'lt', 'WITH', 'lt.locale = :locale')
                ->setParameter('locale', $this->hgabkaUtils->getCurrentLocale())
                ->orderBy('lt.name')
                ->select('lt.name, l.id')
                ->getQuery()
                ->getResult(KeyValueHydrator::HYDRATOR_NAME)
        ;
    }

    /**
     * @param null|array<int|string, int|string>|Collection<int, int|string>|int|string $listIds
     *
     * @throws NonUniqueResultException
     *
     * @return list<MessageSubscriber>
     */
    public function getSubscribers(Collection|array|int|string|null $listIds = null): array
    {
        if (empty($listIds)) {
            $defList = $this->doctrine->getRepository(MessageList::class)->getDefaultList();
            $listIds = [$defList->getId()];
        }

        return
            $this
                ->doctrine
                ->getRepository(MessageSubscriber::class)
                ->createQueryBuilder('s')
                ->leftJoin('s.listSubscriptions', 'ls')
                ->leftJoin('ls.list', 'l')
                ->where('l.id IN (:listids)')
                ->setParameter('listids', $listIds)
                ->groupBy('s.id')
                ->getQuery()
                ->getResult()
        ;
    }

    public function getSubscriber(int|string|null $id): ?MessageSubscriber
    {
        if (empty($id)) {
            return null;
        }

        return $this->doctrine->getRepository(MessageSubscriber::class)->find($id);
    }

    /**
     * @throws InvalidArgumentException
     * @throws NonUniqueResultException
     */
    public function getDefaultList(): ?MessageList
    {
        $em = $this->doctrine->getManager();
        $repo = $em->getRepository(MessageList::class);

        return $repo->getDefaultList();
    }

    /**
     * @param null|array<int|string, int|MessageList|string>|Collection<int, mixed>|int|MessageList|string $lists
     *
     * @throws InvalidArgumentException
     * @throws NonUniqueResultException
     *
     * @return array<int|string, MessageList>|Collection<int, MessageList>
     */
    protected function getListsFromParams(Collection|array|MessageList|int|string|null $lists): Collection|array
    {
        if ($lists instanceof Collection) {
            foreach ($lists as $list) {
                if (!$list instanceof MessageList) {
                    $lists->removeElement($list);
                }
            }

            return $lists;
        }

        $em = $this->doctrine->getManager();
        $repo = $em->getRepository(MessageList::class);

        if (null === $lists || !$this->editableLists) {
            $lists = [
                $repo->getDefaultList(),
            ];
        }

        if (is_array($lists) && empty($lists)) {
            return [];
        }

        if (is_int($lists) || (is_string($lists) && ctype_digit($lists))) {
            $lists = [
                $repo->find($lists),
            ];
        }
        if (!is_array($lists)) {
            $lists = [$lists];
        }

        $result = [];
        foreach ($lists as $list) {
            if (is_int($list) || (is_string($list) && ctype_digit($list))) {
                $list = $repo->find($list);
            }

            if ($list instanceof MessageList) {
                $result[] = $list;
            }
        }

        return $result;
    }
}
