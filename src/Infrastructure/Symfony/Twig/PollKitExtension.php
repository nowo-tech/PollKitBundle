<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Twig;

use Nowo\PollKitBundle\Application\PollQueries;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;
use Nowo\PollKitBundle\Domain\Exception\PollKitException;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\PollView;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\PollActorResolverInterface;
use Nowo\PollKitBundle\Infrastructure\Symfony\Security\PollPermissionSubject;
use Nowo\PollKitBundle\Infrastructure\Symfony\Ui\PollViewBuilder;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

use function is_string;
use function max;
use function min;

/**
 * The Twig entry points of a standard host (contract section 12.1):
 *
 * - `nowo_poll_kit_poll(subject, pollId)`: the poll card (question, options, own ballot, results per policy, close
 *   date, actions) — also `<twig:NowoPollKit:Poll>` when symfony/ux-twig-component is installed;
 * - `nowo_poll_kit_subject_polls(subject, limit = 5)`: the newest polls of a subject as cards, with "all polls" and
 *   "new poll" links — also `<twig:NowoPollKit:SubjectPolls>`;
 * - `nowo_poll_kit_permission(subject, poll = null)`: the subject of `is_granted('POLL_*', …)`.
 *
 * `subject` is a `SubjectRef` or a `kind:id` key. An unknown, invisible or malformed poll / subject renders nothing (no
 * error page inside a host page, nothing to probe). Voting and actions need the pages' routes (`ui.enabled`); without
 * them the card is read-only. Stateless: the request and the actor are read on every call.
 */
final class PollKitExtension
{
    /**
     * Builds the extension.
     */
    public function __construct(
        private readonly PollQueries $queries,
        private readonly PollViewBuilder $views,
        private readonly PollActorResolverInterface $actors,
        private readonly RequestStack $requests,
        private readonly bool $allowUnauthenticated = false,
    ) {
    }

    /**
     * The card of one poll of the subject, or '' when it cannot be shown.
     */
    #[AsTwigFunction(name: 'nowo_poll_kit_poll', needsEnvironment: true, isSafe: ['html'])]
    public function poll(Environment $twig, SubjectRef|string $subject, PollId|string $poll): string
    {
        $actor = $this->actor();
        if (!$actor instanceof ActorRef) {
            return '';
        }
        try {
            $ref     = $subject instanceof SubjectRef ? $subject : SubjectRef::fromKey($subject);
            $details = $this->queries->show($poll instanceof PollId ? $poll : new PollId($poll), $actor);
        } catch (PollKitException|InvalidValueException) {
            return '';
        }
        if (!$details->poll->subject->equals($ref)) {
            return '';
        }

        return $twig->render('@NowoPollKitBundle/component/poll.html.twig', $this->views->card($details, $actor, $this->locale(), $this->returnTo()));
    }

    /**
     * The newest polls of a subject as cards, or '' when the subject cannot be shown.
     */
    #[AsTwigFunction(name: 'nowo_poll_kit_subject_polls', needsEnvironment: true, isSafe: ['html'])]
    public function subjectPolls(Environment $twig, SubjectRef|string $subject, int $limit = 5): string
    {
        $actor = $this->actor();
        if (!$actor instanceof ActorRef) {
            return '';
        }
        try {
            $ref  = $subject instanceof SubjectRef ? $subject : SubjectRef::fromKey($subject);
            $page = $this->queries->listForSubject($ref, $actor, null, max(1, min(20, $limit)));
        } catch (PollKitException|InvalidValueException) {
            return '';
        }
        $cards    = [];
        $returnTo = $this->returnTo();
        foreach ($page->items as $item) {
            try {
                $cards[] = $this->views->card($this->queries->show($item->poll->id, $actor), $actor, $this->locale(), $returnTo);
            } catch (PollKitException) {
                continue;
            }
        }
        $routes = $this->views->routesEnabled();

        return $twig->render('@NowoPollKitBundle/component/subject_polls.html.twig', [
            'subject'    => $ref->key(),
            'label'      => $page->subject->label,
            'cards'      => $cards,
            'list_url'   => $routes ? $this->views->url(PollViewBuilder::ROUTE_LIST, $ref) : null,
            'create_url' => $routes && $page->canCreate ? $this->views->url(PollViewBuilder::ROUTE_CREATE, $ref) : null,
            'more'       => $page->next !== null,
        ]);
    }

    /**
     * The voter subject of `is_granted('POLL_*', …)`.
     */
    #[AsTwigFunction(name: 'nowo_poll_kit_permission')]
    public function permission(SubjectRef|string $subject, ?PollView $poll = null): PollPermissionSubject
    {
        return new PollPermissionSubject($subject instanceof SubjectRef ? $subject : SubjectRef::fromKey($subject), $poll);
    }

    /**
     * The viewer, or an anonymous reader when `allow_unauthenticated`, else null.
     */
    private function actor(): ?ActorRef
    {
        $actor = $this->actors->current();
        if ($actor instanceof ActorRef) {
            return $actor;
        }

        return $this->allowUnauthenticated ? ActorRef::system(Channel::Web) : null;
    }

    /**
     * The request locale (default `en`).
     */
    private function locale(): string
    {
        return $this->requests->getCurrentRequest()?->getLocale() ?? 'en';
    }

    /**
     * The current page as the `return_to` of the card's POSTs.
     */
    private function returnTo(): ?string
    {
        $uri = $this->requests->getCurrentRequest()?->getRequestUri();

        return is_string($uri) ? PollViewBuilder::safeReturn($uri) : null;
    }
}
