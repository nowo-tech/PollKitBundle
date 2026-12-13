<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Ui;

use DateTimeImmutable;
use Nowo\PollKitBundle\Application\PollQueries;
use Nowo\PollKitBundle\Application\Read\PollDetails;
use Nowo\PollKitBundle\Application\Read\PollResults;
use Nowo\PollKitBundle\Domain\Enum\ChoiceMode;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Exception\PollKitException;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\Ballot;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\RelativeTimeInterface;
use Nowo\PollKitBundle\Infrastructure\Symfony\Form\BallotType;
use Nowo\PollKitBundle\Infrastructure\Symfony\Form\FormProfile;
use Nowo\PollKitBundle\Infrastructure\Symfony\Form\PollActionType;
use Nowo\UiKitBundle\View\Action;
use Nowo\UiKitBundle\View\Confirm;
use Nowo\UiKitBundle\View\Label;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function count;
use function in_array;
use function is_string;
use function max;
use function preg_match;
use function round;
use function str_contains;
use function str_starts_with;

use const DATE_ATOM;

/**
 * Shared view data of the pages and the Twig component (contract sections 12.1 / 12.2): the poll card (question,
 * state, close date, options with the viewer's choices, results rows as the policy allows, voter names only for
 * `voters: public` polls the viewer may see), the ballot form and the actions the viewer may run. It only reads what
 * {@see PollQueries} returned, so the results policy is never re-decided in a template. Stateless.
 */
final readonly class PollViewBuilder
{
    /** Route names. */
    public const ROUTE_LIST = 'nowo_poll_kit_list';

    public const ROUTE_CREATE = 'nowo_poll_kit_create';

    public const ROUTE_SHOW = 'nowo_poll_kit_show';

    public const ROUTE_EDIT = 'nowo_poll_kit_edit';

    public const ROUTE_VOTE = 'nowo_poll_kit_vote';

    public const ROUTE_ACTION = 'nowo_poll_kit_action';

    /** POST actions of the action route. */
    public const ACTIONS = ['withdraw', 'open', 'close', 'reopen', 'reset', 'delete'];

    /** Voter names listed per option on a card. */
    private const VOTER_NAMES = 50;

    /**
     * Builds the view builder.
     *
     * @param bool $routes whether the pages' routes exist (`ui.enabled`): without them the card is read-only
     */
    public function __construct(
        private PollQueries $queries,
        private FormFactoryInterface $forms,
        private UrlGeneratorInterface $urls,
        private RelativeTimeInterface $relative,
        private bool $routes = true,
    ) {
    }

    /**
     * Whether the pages' routes exist.
     */
    public function routesEnabled(): bool
    {
        return $this->routes;
    }

    /**
     * The card of a poll for the viewer.
     *
     * @return array{poll: array<string, mixed>, ballot_form: FormView|null, actions: list<Action>}
     */
    public function card(PollDetails $details, ActorRef $actor, string $locale, ?string $returnTo = null): array
    {
        $poll     = $details->poll;
        $mine     = $details->myBallot instanceof Ballot ? $details->myBallot : null;
        $timezone = $poll->timezone;
        $status   = $details->view->status;
        $options  = [];
        foreach ($poll->options as $option) {
            $options[] = ['id' => $option->id->value, 'label' => DateLabels::option($option, $timezone, $locale), 'mine' => $mine?->holds($option->id) ?? false];
        }
        $results = null;
        if ($details->results instanceof PollResults) {
            $rows = [];
            foreach ($details->results->rows as $row) {
                $names = null;
                $more  = 0;
                if ($details->canViewVoters && $row->votes > 0) {
                    try {
                        $page  = $this->queries->votersFor($poll->id, $row->option->id, $actor, null, self::VOTER_NAMES);
                        $names = [];
                        foreach ($page->voters as $voter) {
                            $names[] = isset($page->names[$voter->id]) ? $page->names[$voter->id]->name : '';
                        }
                        $more = max(0, $row->votes - count($names));
                    } catch (PollKitException) {
                        $names = null;
                        $more  = 0;
                    }
                }
                $rows[] = [
                    'id'      => $row->option->id->value,
                    'label'   => DateLabels::option($row->option, $timezone, $locale),
                    'votes'   => $row->votes,
                    'percent' => (int) round($row->percent),
                    'leader'  => $row->leader,
                    'voters'  => $names,
                    'more'    => $more,
                ];
            }
            $results = ['ballots' => $details->results->tally->ballots, 'final' => $details->results->tally->final, 'rows' => $rows];
        }

        $card = [
            'id'                 => $poll->id->value,
            'subject'            => $poll->subject->key(),
            'question'           => $poll->question,
            'description'        => $poll->description,
            'status'             => $status->value,
            'tone'               => self::tone($status),
            'kind'               => $poll->optionKind->value,
            'multiple'           => $poll->choice->mode === ChoiceMode::Multiple,
            'min'                => $poll->choice->min,
            'max'                => $poll->choice->max,
            'timezone'           => $timezone,
            'closes_at'          => $poll->closesAt instanceof DateTimeImmutable ? DateLabels::instant($poll->closesAt, $timezone, $locale) : null,
            'closes_at_iso'      => $poll->closesAt?->format(DATE_ATOM),
            'closes_relative'    => $poll->closesAt instanceof DateTimeImmutable && $status !== PollStatus::Closed ? $this->relative->format($poll->closesAt, $locale) : '',
            'closed_at'          => $poll->closedAt instanceof DateTimeImmutable ? DateLabels::instant($poll->closedAt, $timezone, $locale) : null,
            'options'            => $options,
            'voted'              => $mine instanceof Ballot,
            'accepts'            => $details->acceptsBallots,
            'can_vote'           => $details->canVote,
            'can_manage'         => $details->canManage,
            'results'            => $results,
            'results_visibility' => $poll->resultsVisibility->value,
            'voters_hidden'      => $poll->voterVisibility === VoterVisibility::Hidden,
            'show_url'           => $this->routes ? $this->url(self::ROUTE_SHOW, $poll->subject, ['poll' => $poll->id->value]) : null,
        ];
        $form = null;
        if ($this->routes && $details->canVote) {
            $form = $this->ballotForm($details, $locale, $returnTo)->createView();
        }

        return ['poll' => $card, 'ballot_form' => $form, 'actions' => $this->actions($details, $returnTo)];
    }

    /**
     * The ballot form of a poll (also used to handle the POST).
     *
     * @return FormInterface<mixed>
     */
    public function ballotForm(PollDetails $details, string $locale, ?string $returnTo = null): FormInterface
    {
        $poll    = $details->poll;
        $choices = [];
        foreach ($poll->options as $option) {
            $choices[DateLabels::option($option, $poll->timezone, $locale)] = $option->id->value;
        }
        $mine = [];
        foreach ($details->myBallot instanceof Ballot ? $details->myBallot->choices : [] as $choice) {
            $mine[] = $choice->value;
        }
        $multiple = $poll->choice->mode === ChoiceMode::Multiple;
        $query    = $returnTo !== null ? ['return_to' => $returnTo] : [];

        return $this->forms->createNamed('poll_kit_ballot_' . $poll->id->value, BallotType::class, ['choices' => $multiple ? $mine : ($mine[0] ?? null)], [
            'options'  => $choices,
            'multiple' => $multiple,
            'legend'   => $poll->question,
            'action'   => $this->routes ? $this->url(self::ROUTE_VOTE, $poll->subject, ['poll' => $poll->id->value], $query) : '',
            'method'   => 'POST',
        ]);
    }

    /**
     * A nameless form of a POST action (one per button): CSRF token and the poll version the page shows.
     *
     * @return FormInterface<mixed>
     */
    public function actionForm(?int $version = null): FormInterface
    {
        return $this->forms->createNamed('', PollActionType::class, $version !== null ? ['version' => (string) $version] : null);
    }

    /**
     * The actions the viewer may run on the card (withdraw; for managers edit, open, close, reopen, reset, delete).
     *
     * @return list<Action>
     */
    public function actions(PollDetails $details, ?string $returnTo = null): array
    {
        if (!$this->routes) {
            return [];
        }
        $poll    = $details->poll;
        $status  = $details->view->status;
        $id      = $poll->id->value;
        $actions = [];
        if ($details->myBallot instanceof Ballot && $details->acceptsBallots && $details->canVote) {
            $actions[] = $this->post('withdraw', $details, 'poll_kit.action.withdraw', 'secondary', $returnTo, new Confirm($this->label('poll_kit.confirm.withdraw_title'), $this->label('poll_kit.confirm.withdraw'), $this->label('poll_kit.action.withdraw'), 'danger'));
        }
        if (!$details->canManage) {
            return $actions;
        }
        $actions[] = new Action('edit', $this->label('poll_kit.action.edit'), $this->url(self::ROUTE_EDIT, $poll->subject, ['poll' => $id]), attributes: ['data-testid' => 'poll-kit-edit']);
        if ($status === PollStatus::Draft) {
            $actions[] = $this->post('open', $details, 'poll_kit.action.open', 'primary', $returnTo);
        }
        if ($status === PollStatus::Open) {
            $actions[] = $this->post('close', $details, 'poll_kit.action.close', 'secondary', $returnTo, new Confirm($this->label('poll_kit.confirm.close_title'), $this->label('poll_kit.confirm.close'), $this->label('poll_kit.action.close'), 'primary'));
        }
        if ($status === PollStatus::Closed) {
            $actions[] = $this->post('reopen', $details, 'poll_kit.action.reopen', 'secondary', $returnTo);
        }
        if ($details->hasBallots) {
            $actions[] = $this->post('reset', $details, 'poll_kit.action.reset', 'danger', $returnTo, new Confirm($this->label('poll_kit.confirm.reset_title'), $this->label('poll_kit.confirm.reset'), $this->label('poll_kit.action.reset')));
        }
        $actions[] = $this->post('delete', $details, 'poll_kit.action.delete', 'danger', null, new Confirm($this->label('poll_kit.confirm.delete_title'), $this->label('poll_kit.confirm.delete'), $this->label('poll_kit.action.delete')));

        return $actions;
    }

    /**
     * A URL of a page of the subject.
     *
     * @param array<string, string> $params
     * @param array<string, string> $query
     */
    public function url(string $route, SubjectRef $subject, array $params = [], array $query = []): string
    {
        return $this->urls->generate($route, ['kind' => $subject->kind, 'id' => $subject->id] + $params + $query);
    }

    /**
     * The `return_to` of a request when it is a same-origin path (`/…`, not `//…`, no backslash or scheme), else null.
     */
    public static function safeReturn(mixed $value): ?string
    {
        if (!is_string($value) || !str_starts_with($value, '/') || str_starts_with($value, '//') || str_contains($value, '\\') || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            return null;
        }

        return $value;
    }

    /**
     * Whether a value is a POST action name.
     */
    public static function isAction(string $action): bool
    {
        return in_array($action, self::ACTIONS, true);
    }

    /**
     * The UiKit tone of a status.
     */
    public static function tone(PollStatus $status): string
    {
        return match ($status) {
            PollStatus::Open   => 'success',
            PollStatus::Draft  => 'info',
            PollStatus::Closed => 'neutral',
        };
    }

    /**
     * A POST action button with its own CSRF form.
     */
    private function post(string $action, PollDetails $details, string $label, string $variant, ?string $returnTo, ?Confirm $confirm = null): Action
    {
        $query = $returnTo !== null ? ['return_to' => $returnTo] : [];

        return new Action(
            in_array($action, ['delete', 'reset', 'withdraw'], true) ? 'delete' : 'custom',
            $this->label($label),
            $this->url(self::ROUTE_ACTION, $details->poll->subject, ['poll' => $details->poll->id->value, 'action' => $action], $query),
            method: 'POST',
            confirm: $confirm,
            variant: $variant,
            attributes: ['data-testid' => 'poll-kit-' . $action],
            form: $this->actionForm($details->poll->version)->createView(),
        );
    }

    /**
     * A label of the bundle domain.
     */
    private function label(string $key): Label
    {
        return new Label($key, FormProfile::DOMAIN);
    }
}
