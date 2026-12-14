<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Command;

use Nowo\PollKitBundle\Application\PollOperations;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function sprintf;

/**
 * `nowo:poll-kit:close-due` (contract section 12.5): closes the open polls whose close date passed, sets `closedAt`
 * and dispatches `PollClosedEvent` (reason `due`). Run it from cron or the Scheduler; votes never depend on it (they
 * check the clock). Console channel; an `access_check` listener may deny. Exit 0, 1 denied.
 */
#[AsCommand(name: 'nowo:poll-kit:close-due', description: 'Close the polls whose close date has passed')]
final class CloseDueCommand extends Command
{
    /**
     * Builds the command.
     */
    public function __construct(private readonly PollOperations $operations)
    {
        parent::__construct();
    }

    /**
     * {@inheritDoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        // The console channel is trusted: a listener may skip polls, the call itself is never refused.
        $closed = $this->operations->closeDue(ActorRef::system(Channel::Console));
        $io->success(sprintf('%d poll(s) closed.', $closed));

        return Command::SUCCESS;
    }
}
