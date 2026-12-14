<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Application\Read;

use Nowo\PollKitBundle\Domain\Model\Ballot;
use Nowo\PollKitBundle\Domain\Model\Poll;
use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\ResolvedSubject;

/**
 * Everything one viewer may see of a poll (`PollQueries::show()`, first consumer app `GET …/polls/{pollId}`): the poll,
 * the resolved subject, the viewer's own ballot, the results only when the policy lets this viewer see them, and what
 * the viewer may do. `hasBallots` is only filled for managers (it decides which edits are allowed).
 */
final readonly class PollDetails
{
    /**
     * Builds the details.
     */
    public function __construct(
        public Poll $poll,
        public PollView $view,
        public ResolvedSubject $subject,
        public ?Ballot $myBallot,
        public ?PollResults $results,
        public bool $acceptsBallots,
        public bool $canVote,
        public bool $canManage,
        public bool $canViewVoters,
        public bool $hasBallots,
    ) {
    }
}
