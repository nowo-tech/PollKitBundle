<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Command;

use Nowo\PollKitBundle\Application\PollOperations;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\VoterRef;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function is_string;
use function sprintf;

/**
 * `nowo:poll-kit:voter:forget <voterId>` (GDPR erasure, Q-PK-9): deletes the voter's ballots in open polls and
 * replaces the voter id with a random tombstone in closed polls (final counts stay). Asks unless `--yes`. Console
 * channel; an `access_check` listener may deny. Exit 0, 1 declined / denied, 2 invalid id.
 */
#[AsCommand(name: 'nowo:poll-kit:voter:forget', description: 'Erase a voter from every poll')]
final class VoterForgetCommand extends Command
{
    /** Exit code when an `access_check` listener kept part of the voter's data (the erasure is not complete). */
    public const EXIT_INCOMPLETE = 3;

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
    protected function configure(): void
    {
        $this
            ->addArgument('voter', InputArgument::REQUIRED, 'Voter id (exact)')
            ->addOption('yes', 'y', InputOption::VALUE_NONE, 'Do not ask');
    }

    /**
     * {@inheritDoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $id = $input->getArgument('voter');
        try {
            $voter = new VoterRef(is_string($id) ? $id : '');
        } catch (InvalidValueException) {
            $io->error('Invalid voter id.');

            return Command::INVALID;
        }
        if ($input->getOption('yes') !== true && (!$input->isInteractive() || !$io->confirm('Erase this voter from every poll?', false))) {
            $io->warning('Nothing changed.');

            return Command::FAILURE;
        }
        // The console channel is trusted: a listener may skip polls, the call itself is never refused.
        $result  = $this->operations->forgetVoter($voter, ActorRef::system(Channel::Console));
        $summary = sprintf('%d ballot(s) deleted, %d ballot(s) anonymised, %d poll creator(s) anonymised, %d item(s) skipped (access denied).', $result->deleted, $result->tombstoned, $result->creatorForgotten, $result->skipped);
        if ($result->skipped > 0) {
            // The erasure is incomplete: an access_check listener kept some polls. A distinct exit code for schedulers.
            $io->warning($summary . ' The erasure is not complete.');

            return self::EXIT_INCOMPLETE;
        }
        $io->success($summary);

        return Command::SUCCESS;
    }
}
