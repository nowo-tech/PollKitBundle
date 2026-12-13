<?php

declare(strict_types=1);

namespace App\Command;

use App\Poll\DemoPlans;
use DateTimeImmutable;
use DateTimeZone;
use Nowo\PollKitBundle\Application\Command\CreatePoll;
use Nowo\PollKitBundle\Application\PollOperations;
use Nowo\PollKitBundle\Application\PollQueries;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Demo fixtures: one text poll ("Where do we eat?", multiple choice, results after the vote) and one date poll ("Which
 * day do we leave?", single choice, results after the close) on the plan `demo.plan:weekend-trip`, created through
 * PollOperations as the organiser (the role checker grants Create to ROLE_ADMIN). Idempotent: nothing is created when
 * the plan already has polls.
 */
#[AsCommand(name: 'app:demo:fixtures', description: 'Create the demo polls (one text poll, one date poll) when the demo plan has none')]
final class DemoFixturesCommand extends Command
{
    /**
     * Builds the command.
     */
    public function __construct(
        private readonly PollOperations $operations,
        private readonly PollQueries $queries,
        private readonly DemoPlans $plans,
        private readonly TokenStorageInterface $tokens,
        #[Autowire(service: 'security.user.provider.concrete.demo_users')]
        private readonly UserProviderInterface $users,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // The operations check access for the actor: act as the organiser (its security user in the token storage,
        // the same user the web pages would see), on the console channel.
        $organiser = $this->users->loadUserByIdentifier('organiser');
        $this->tokens->setToken(new UsernamePasswordToken($organiser, 'main', $organiser->getRoles()));
        try {
            $actor   = new ActorRef('organiser', Channel::Console);
            $subject = $this->plans->subject(DemoPlans::FIXTURE_PLAN);
            if ($this->queries->listForSubject($subject, $actor, null, 1)->items !== []) {
                $output->writeln('Demo polls already exist on ' . $subject->key() . ': nothing to do.');

                return Command::SUCCESS;
            }

            $zone  = new DateTimeZone('Europe/Madrid');
            $today = new DateTimeImmutable('today', $zone);
            $this->operations->create(new CreatePoll(
                subject: $subject,
                question: 'Where do we eat?',
                options: [OptionInput::text('Seafood by the harbour'), OptionInput::text('Paella on the beach'), OptionInput::text('Tapas in the old town')],
                kind: OptionKind::Text,
                choice: ChoiceRule::multiple(1, 2),
                description: 'Pick up to two places.',
                resultsVisibility: ResultsVisibility::AfterVote,
                voterVisibility: VoterVisibility::Public,
                closesAt: $today->modify('+14 days 20:00'),
            ), $actor);
            $this->operations->create(new CreatePoll(
                subject: $subject,
                question: 'Which day do we leave?',
                options: [
                    OptionInput::date($today->modify('next saturday')->format('Y-m-d')),
                    OptionInput::date($today->modify('next saturday +7 days')->format('Y-m-d')),
                    OptionInput::date($today->modify('next saturday +14 days')->format('Y-m-d')),
                ],
                kind: OptionKind::Date,
                choice: ChoiceRule::single(),
                description: 'Results are shown once the organiser closes the poll.',
                resultsVisibility: ResultsVisibility::AfterClose,
                voterVisibility: VoterVisibility::Public,
                closesAt: $today->modify('+7 days 20:00'),
            ), $actor);
            $output->writeln('Created a text poll and a date poll on ' . $subject->key() . '.');

            return Command::SUCCESS;
        } finally {
            $this->tokens->setToken(null);
        }
    }
}
