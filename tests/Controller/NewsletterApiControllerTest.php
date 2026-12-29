<?php

namespace Hgabka\EmailBundle\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\EmailBundle\Controller\NewsletterApiController;
use Hgabka\EmailBundle\Helper\SubscriptionManager;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * @coversNothing
 */
class NewsletterApiControllerTest extends TestCase
{
    public function testSubscribing(): void
    {
        $manager = $this->createMock(SubscriptionManager::class);
        $manager->expects($this->once())->method('createSubscription')->with('a@example.com', 'A', 'hu', null);

        $response = $this->controller($manager)->subscribe($this->post(['email' => ' a@example.com ', 'name' => 'A']));

        $this->assertSame(202, $response->getStatusCode());
    }

    public function testTheHoneypotIsAnsweredButNotSubscribed(): void
    {
        $manager = $this->createMock(SubscriptionManager::class);
        $manager->expects($this->never())->method('createSubscription');

        $response = $this->controller($manager)->subscribe($this->post(['email' => 'a@example.com', 'website' => 'spam']));

        $this->assertSame(202, $response->getStatusCode());
    }

    public function testAnInvalidAddressIsRefused(): void
    {
        $this->expectException(BadRequestHttpException::class);

        $this->controller()->subscribe($this->post(['email' => 'nope']));
    }

    public function testAFormPostIsRefused(): void
    {
        $this->expectException(UnsupportedMediaTypeHttpException::class);

        $this->controller()->subscribe(Request::create('/', 'POST', ['email' => 'a@example.com']));
    }

    public function testTheRequestsOfAnAddressAreLimited(): void
    {
        $controller = $this->controller();
        $controller->subscribe($this->post(['email' => 'a@example.com']));

        $this->expectException(TooManyRequestsHttpException::class);

        $controller->subscribe($this->post(['email' => 'b@example.com']));
    }

    public function testWithoutALimiterNothingIsWritten(): void
    {
        $this->expectException(LogicException::class);

        new NewsletterApiController($this->createStub(SubscriptionManager::class), $this->createStub(EntityManagerInterface::class), $this->createStub(HgabkaUtils::class))->subscribe($this->post(['email' => 'a@example.com']));
    }

    private function controller(?SubscriptionManager $manager = null): NewsletterApiController
    {
        $utils = $this->createStub(HgabkaUtils::class);
        $utils->method('getAvailableLocales')->willReturn(['hu']);
        $utils->method('getDefaultLocale')->willReturn('hu');
        $limiter = new RateLimiterFactory(['id' => 'test', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 hour'], new InMemoryStorage());

        return new NewsletterApiController($manager ?? $this->createStub(SubscriptionManager::class), $this->createStub(EntityManagerInterface::class), $utils, true, $limiter);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function post(array $data): Request
    {
        return Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode($data));
    }
}
