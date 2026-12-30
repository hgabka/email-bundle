<?php

namespace Hgabka\EmailBundle\Command;

use Hgabka\EmailBundle\Helper\MessageSender;
use Hgabka\UtilsBundle\Attribute\AsCronJob;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

#[AsCommand(name: 'hgabka:email:send-emails', description: 'Sends emails in queue', hidden: false)]
// Off by default: the projects handle the queues differently (a timer of their own, a worker). The project turns it on.
#[AsCronJob(schedule: '* * * * *', enabled: false, description: 'hg_email.cron.send_emails', title: 'hg_email.cron.send_emails_title')]
class SendEmailsCommand extends Command
{
    public function __construct(protected readonly MessageSender $messageSender)
    {
        parent::__construct();
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function configure(): void
    {
        $this
            ->setHelp('Sends out emails from the queue')
            ->addOption(
                'limit',
                'l',
                InputOption::VALUE_REQUIRED,
                'Maximum how many messages should be sent?',
                10
            )
        ;
    }

    /**
     * @throws InvalidArgumentException
     * @throws TransportExceptionInterface
     * @throws \InvalidArgumentException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $time_start = microtime(true);

        $output->writeln('Sending starts...');

        $this->send($input->getOption('limit'), $output);

        $output->writeln('Sending done');
        $time_end = microtime(true);
        $time = $time_end - $time_start;
        $output->writeln("Execution time: $time seconds");

        return Command::SUCCESS;
    }

    /**
     * @throws TransportExceptionInterface
     * @throws \InvalidArgumentException
     */
    protected function send(?int $limit, OutputInterface $output): void
    {
        $output->writeln('Sending messages...');

        $result = $this
            ->messageSender
            ->sendEmailQueue($limit)
        ;
        $output->writeln(sprintf(
            'Total [%d] message(s) / success [%d] / failed [%d]',
            $result['total'],
            $result['sent'],
            $result['fail']
        ));
    }
}
