<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Audit;

use DateTimeImmutable;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;

use function gmdate;

/**
 * One audit entry (contract section 11.3, Q-PK-10): poll lifecycle and manager actions (`poll.create`, `poll.edit`,
 * `poll.open`, `poll.close`, `poll.reopen`, `poll.delete`, `poll.reset`, `ballot.withdraw_for`, `subject.copy`,
 * `subject.purge`, `voter.forget`; `ballot.cast` / `ballot.withdraw` only with `audit.ballots`). The context holds ids
 * and counts only: never a question, a label or the id of a forgotten voter.
 */
final readonly class PollAuditRecord
{
    /**
     * @param array<string, bool|int|string> $context
     */
    public function __construct(
        public string $action,
        public ActorRef $actor,
        public ?SubjectRef $subject,
        public ?PollId $pollId,
        public array $context,
        public DateTimeImmutable $at,
    ) {
    }

    /**
     * Flat context for a log line or an action log: action, actor, channel, subject, poll and the counts.
     *
     * @return array<string, bool|int|string|null>
     */
    public function toArray(): array
    {
        return [
            'action'  => $this->action,
            'actor'   => $this->actor->id,
            'channel' => $this->actor->channel->value,
            'subject' => $this->subject?->key(),
            'poll'    => $this->pollId?->value,
            'at'      => gmdate('Y-m-d\TH:i:s\Z', $this->at->getTimestamp()),
        ] + $this->context;
    }
}
