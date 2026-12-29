<?php

namespace Hgabka\EmailBundle\Tests\Helper;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Hgabka\EmailBundle\Helper\QueueManager;
use Hgabka\EmailBundle\Helper\RecipientManager;
use Hgabka\EmailBundle\Logger\MessageLogger;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\RouterInterface;

/**
 * @coversNothing
 */
class QueueManagerLogTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(Registry::class)) {
            $this->markTestSkipped('doctrine/doctrine-bundle is not installed in the bundle itself.');
        }
    }

    public function testEnabledLoggingWritesAndReportsSuccess(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info')->with('sending');

        $this->assertTrue($this->manager(true, $logger)->log('sending'));
    }

    public function testDisabledLoggingIsSkippedUnlessForced(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info')->with('forced');
        $manager = $this->manager(false, $logger);

        $this->assertFalse($manager->log('skipped'));
        $this->assertTrue($manager->log('forced', true));
    }

    private function manager(bool $loggingEnabled, LoggerInterface $logger): QueueManager
    {
        $messageLogger = $this->createStub(MessageLogger::class);
        $messageLogger->method('getLogger')->willReturn($logger);

        return new QueueManager(
            $this->createStub(Registry::class),
            $this->createStub(MailerInterface::class),
            $messageLogger,
            $this->createStub(RecipientManager::class),
            $this->createStub(RouterInterface::class),
            $this->createStub(HgabkaUtils::class),
            [],
            3,
            10,
            $loggingEnabled,
            30,
            null,
            null,
        );
    }
}
