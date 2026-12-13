<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Command;

use Nowo\PollKitBundle\Application\PollOperations;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;
use Nowo\PollKitBundle\Domain\Exception\PollKitException;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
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
 * `nowo:poll-kit:purge-subject <kind> <id>` (contract section 12.5): deletes every poll of a subject with its options,
 * ballots and choices, in chunks (retention, or the subject was deleted). Asks unless `--yes`. Console channel; an
 * `access_check` listener may deny. Exit 0, 1 declined / denied, 2 invalid subject.
 */
#[AsCommand(name: 'nowo:poll-kit:purge-subject', description: 'Delete every poll of a subject')]
final class PurgeSubjectCommand extends Command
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
    protected function configure(): void
    {
        $this
            ->addArgument('kind', InputArgument::REQUIRED, 'Subject kind (e.g. quedamos.plan)')
            ->addArgument('id', InputArgument::REQUIRED, 'Subject id')
            ->addOption('yes', 'y', InputOption::VALUE_NONE, 'Do not ask');
    }

    /**
     * {@inheritDoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io   = new SymfonyStyle($input, $output);
        $kind = $input->getArgument('kind');
        $id   = $input->getArgument('id');
        try {
            $subject = new SubjectRef(is_string($kind) ? $kind : '', is_string($id) ? $id : '');
        } catch (InvalidValueException) {
            $io->error('Invalid subject.');

            return Command::INVALID;
        }
        if ($input->getOption('yes') !== true && (!$input->isInteractive() || !$io->confirm('Delete every poll of this subject?', false))) {
            $io->warning('Nothing changed.');

            return Command::FAILURE;
        }
        try {
            $result = $this->operations->purgeSubject($subject, ActorRef::system(Channel::Console));
        } catch (PollKitException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        $io->success(sprintf('%d poll(s) and %d ballot(s) deleted.', $result->polls, $result->ballots));

        return Command::SUCCESS;
    }
}
