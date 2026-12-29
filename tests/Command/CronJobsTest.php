<?php

namespace Hgabka\EmailBundle\Tests\Command;

use Hgabka\EmailBundle\Command\SendEmailsCommand;
use Hgabka\EmailBundle\Command\SendMessagesCommand;
use Hgabka\UtilsBundle\Attribute\AsCronJob;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The queues are declared as jobs of the cron bundle but are not run unless the project turns them on: the
 * projects handle them in their own ways (a timer, a worker), and a second sender would send every mail twice.
 *
 * @coversNothing
 */
class CronJobsTest extends TestCase
{
    public function testTheQueuesAreEveryMinuteJobsThatAreOffByDefault(): void
    {
        foreach ([SendEmailsCommand::class, SendMessagesCommand::class] as $class) {
            $jobs = array_map(static fn ($attribute): AsCronJob => $attribute->newInstance(), new ReflectionClass($class)->getAttributes(AsCronJob::class));

            $this->assertCount(1, $jobs, $class);
            $this->assertSame('* * * * *', $jobs[0]->schedule, $class);
            $this->assertFalse($jobs[0]->enabled, $class . ' is off until the project says otherwise');
        }
    }
}
