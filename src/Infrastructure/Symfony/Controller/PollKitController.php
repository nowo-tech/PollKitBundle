<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Controller;

use DateTimeImmutable;
use Nowo\PollKitBundle\Application\Command\CreatePoll;
use Nowo\PollKitBundle\Application\Command\EditPoll;
use Nowo\PollKitBundle\Application\PollAccess;
use Nowo\PollKitBundle\Application\PollKitSettings;
use Nowo\PollKitBundle\Application\PollOperations;
use Nowo\PollKitBundle\Application\PollQueries;
use Nowo\PollKitBundle\Application\Read\PollDetails;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Enum\ChoiceMode;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Enum\PollAction;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\PollKitBundle\Domain\Exception\InvalidPollException;
use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;
use Nowo\PollKitBundle\Domain\Exception\PollKitException;
use Nowo\PollKitBundle\Domain\Exception\PollNotFoundException;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\PollActorResolverInterface;
use Nowo\PollKitBundle\Infrastructure\Symfony\Form\FormProfile;
use Nowo\PollKitBundle\Infrastructure\Symfony\Form\PollType;
use Nowo\PollKitBundle\Infrastructure\Symfony\Ui\DateLabels;
use Nowo\PollKitBundle\Infrastructure\Symfony\Ui\OptionLines;
use Nowo\PollKitBundle\Infrastructure\Symfony\Ui\PollViewBuilder;
use Nowo\TransactionContract\ConcurrencyConflict;
use Nowo\UiKitBundle\View\Action;
use Nowo\UiKitBundle\View\Column;
use Nowo\UiKitBundle\View\Confirm;
use Nowo\UiKitBundle\View\ConfirmPage;
use Nowo\UiKitBundle\View\Crumb;
use Nowo\UiKitBundle\View\EmptyState;
use Nowo\UiKitBundle\View\FormPage;
use Nowo\UiKitBundle\View\Label;
use Nowo\UiKitBundle\View\ListPage;
use Nowo\UiKitBundle\View\PageHeader;
use Nowo\UiKitBundle\View\PageStatus;
use Nowo\UiKitBundle\View\ShowPage;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException as SecurityAccessDenied;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

use function array_values;
use function count;
use function ctype_digit;
use function in_array;
use function is_array;
use function is_int;
use function is_numeric;
use function is_string;
use function max;
use function str_starts_with;
use function strstr;

/**
 * The opt-in pages (contract section 12.2; REQ-UI-001 / 002 / 003): a subject's polls (UiKit ListPage, keyset
 * "older" link), create and edit (FormPage, FormKit forms), the poll page (ShowPage with the card), the vote POST and
 * the POST actions (withdraw, open, close, reopen, reset, delete) with a GET confirmation page for browsers without
 * JavaScript.
 *
 * Every action starts with the guard: no user ⇒ the firewall's entry point (302 / 401) unless
 * `allow_unauthenticated` (read pages only); unknown or invisible subject / poll, or a poll under another subject ⇒
 * 404; action denied ⇒ 403. Every POST is a FormKit form with the `nowo_poll_kit` CSRF token; after a POST the page
 * redirects (303) to `return_to` when it is a same-origin path, else to the poll. Messages are static translations,
 * never a submitted value. Stateless (worker safe).
 */
final readonly class PollKitController
{
    /**
     * Builds the controller.
     */
    public function __construct(
        private PollOperations $operations,
        private PollQueries $queries,
        private PollAccess $access,
        private PollActorResolverInterface $actors,
        private PollViewBuilder $views,
        private PollKitSettings $settings,
        private Environment $twig,
        private FormFactoryInterface $forms,
        private UiOptions $options,
        private ?TranslatorInterface $translator = null,
        private ?RateLimiterFactoryInterface $voteLimiter = null,
    ) {
    }

    /**
     * `GET {prefix}/{kind}/{id}`: the subject's polls, newest first.
     */
    public function list(Request $request, string $kind, string $id): Response
    {
        return $this->handle(function () use ($request, $kind, $id): Response {
            $actor   = $this->actor(true);
            $subject = $this->subject($kind, $id);
            $before  = $request->query->get('before');
            $page    = $this->queries->listForSubject($subject, $actor, is_string($before) ? $before : null);
            $rows    = [];
            foreach ($page->items as $item) {
                $poll                   = $item->poll;
                $rows[$poll->id->value] = [
                    'question'  => $poll->question,
                    'href'      => $this->views->url(PollViewBuilder::ROUTE_SHOW, $subject, ['poll' => $poll->id->value]),
                    'status'    => $item->status->value,
                    'tone'      => PollViewBuilder::tone($item->status),
                    'closes_at' => $poll->closesAt !== null ? DateLabels::instant($poll->closesAt, $poll->timezone, $request->getLocale()) : null,
                    'voted'     => $item->voted,
                ];
            }
            $actions = [];
            if ($page->canCreate) {
                $actions[] = new Action('create', $this->label('poll_kit.action.create'), $this->views->url(PollViewBuilder::ROUTE_CREATE, $subject), variant: 'primary', attributes: ['data-testid' => 'poll-kit-create']);
            }

            return $this->render('@NowoPollKitBundle/list.html.twig', [
                'page' => new ListPage(
                    new PageHeader($this->label('poll_kit.ui.list.title'), $page->subject->label, $actions, $this->crumbs($page->subject->label, $page->subject->url)),
                    [
                        new Column('question', $this->label('poll_kit.ui.list.question'), required: true),
                        new Column('status', $this->label('poll_kit.ui.list.status')),
                        new Column('closes_at', $this->label('poll_kit.ui.list.closes_at'), priority: 2),
                        new Column('voted', $this->label('poll_kit.ui.list.voted'), priority: 2),
                    ],
                    $rows,
                    rowActions: static fn (mixed $row, int|string $key): array => [new Action('view', null, is_array($row) && is_string($row['href'] ?? null) ? $row['href'] : null)],
                    empty: new EmptyState($this->label('poll_kit.ui.list.empty_title'), $this->label('poll_kit.ui.list.empty')),
                    caption: $this->label('poll_kit.ui.list.caption'),
                    bundle: FormProfile::DOMAIN,
                    layout: $this->options->layout,
                    attributes: ['data-testid' => 'poll-kit-list'],
                ),
                'next' => $page->next !== null ? $this->views->url(PollViewBuilder::ROUTE_LIST, $subject, [], ['before' => $page->next]) : null,
            ]);
        });
    }

    /**
     * `GET|POST {prefix}/{kind}/{id}/new`: the create form (`Create` on the subject).
     */
    public function create(Request $request, string $kind, string $id): Response
    {
        return $this->handle(function () use ($request, $kind, $id): Response {
            $actor    = $this->actor(false);
            $subject  = $this->subject($kind, $id);
            $resolved = $this->access->require($actor, PollAction::Create, $subject);
            $timezone = $resolved->timezone ?? $this->options->defaultTimezone;
            $form     = $this->forms->create(PollType::class, [
                'option_kind'        => OptionKind::Text->value,
                'timezone'           => $timezone,
                'mode'               => ChoiceMode::Single->value,
                'results_visibility' => $this->settings->defaultResults->value,
                'voter_visibility'   => $this->settings->defaultVoters->value,
                'draft'              => false,
            ], ['timezone' => $timezone]);
            $form->handleRequest($request);
            $status = Response::HTTP_OK;
            if ($form->isSubmitted()) {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                if ($form->isValid()) {
                    $data = $this->data($form);
                    try {
                        $kindValue = OptionKind::tryFrom($this->text($data, 'option_kind')) ?? OptionKind::Text;
                        $options   = OptionLines::parse($kindValue, $this->text($data, 'options'));
                        $pollId    = $this->operations->create(new CreatePoll(
                            $subject,
                            $this->text($data, 'question'),
                            $options,
                            $kindValue,
                            $this->choiceRule($data, count($options)),
                            $this->text($data, 'description'),
                            $this->text($data, 'timezone'),
                            ResultsVisibility::tryFrom($this->text($data, 'results_visibility')),
                            VoterVisibility::tryFrom($this->text($data, 'voter_visibility')),
                            null,
                            $data['closes_at'] instanceof DateTimeImmutable ? $data['closes_at'] : null,
                            ($data['draft'] ?? false) === true,
                        ), $actor);
                        $this->flash($request, 'success', 'poll_kit.flash.created');

                        return new RedirectResponse($this->views->url(PollViewBuilder::ROUTE_SHOW, $subject, ['poll' => $pollId->value]), Response::HTTP_SEE_OTHER);
                    } catch (InvalidPollException $e) {
                        $this->formErrors($form, $e);
                    }
                }
            }

            return $this->render('@NowoPollKitBundle/form.html.twig', ['page' => new FormPage(
                new PageHeader($this->label('poll_kit.ui.create.title'), $resolved->label, [], $this->crumbs($resolved->label, $this->views->url(PollViewBuilder::ROUTE_LIST, $subject))),
                $form->createView(),
                $this->label('poll_kit.action.create'),
                $this->views->url(PollViewBuilder::ROUTE_LIST, $subject),
                bundle: FormProfile::DOMAIN,
                layout: $this->options->layout,
                attributes: ['data-testid' => 'poll-kit-create-page'],
            )], $status);
        });
    }

    /**
     * `GET {prefix}/{kind}/{id}/{poll}`: the poll page.
     */
    public function show(Request $request, string $kind, string $id, string $poll): Response
    {
        return $this->handle(function () use ($request, $kind, $id, $poll): Response {
            $actor   = $this->actor(true);
            $details = $this->details($kind, $id, $poll, $actor);
            $card    = $this->views->card($details, $actor, $request->getLocale(), $request->getRequestUri());

            return $this->render('@NowoPollKitBundle/show.html.twig', [
                'page' => new ShowPage(
                    new PageHeader(
                        $details->poll->question,
                        null,
                        [],
                        $this->crumbs($details->subject->label, $this->views->url(PollViewBuilder::ROUTE_LIST, $details->poll->subject)),
                        status: new PageStatus($this->label('poll_kit.status.' . $details->view->status->value), PollViewBuilder::tone($details->view->status)),
                    ),
                    bundle: FormProfile::DOMAIN,
                    layout: $this->options->layout,
                    attributes: ['data-testid' => 'poll-kit-show', 'data-status' => $details->view->status->value],
                ),
                'card' => $card,
            ]);
        });
    }

    /**
     * `GET|POST {prefix}/{kind}/{id}/{poll}/edit`: the edit form (`Manage`; Q-PK-5 rules after the first ballot).
     */
    public function edit(Request $request, string $kind, string $id, string $poll): Response
    {
        return $this->handle(function () use ($request, $kind, $id, $poll): Response {
            $actor   = $this->actor(false);
            $details = $this->details($kind, $id, $poll, $actor);
            if (!$details->canManage) {
                throw new AccessDeniedException();
            }
            $current  = $details->poll;
            $locked   = $details->hasBallots;
            $timezone = $current->timezone ?? $this->options->defaultTimezone;
            $form     = $this->forms->create(PollType::class, [
                'question'           => $current->question,
                'description'        => $current->description,
                'options'            => OptionLines::format($current->options, $current->timezone),
                'mode'               => $current->choice->mode->value,
                'max_choices'        => $current->choice->mode === ChoiceMode::Multiple ? $current->choice->max : null,
                'results_visibility' => $current->resultsVisibility->value,
                'voter_visibility'   => $current->voterVisibility->value,
                'closes_at'          => $current->closesAt,
                'version'            => (string) $current->version,
                'add_options'        => '',
            ], ['edit' => true, 'locked' => $locked, 'timezone' => $timezone]);
            $form->handleRequest($request);
            $status = Response::HTTP_OK;
            $show   = $this->views->url(PollViewBuilder::ROUTE_SHOW, $current->subject, ['poll' => $current->id->value]);
            if ($form->isSubmitted()) {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                if ($form->isValid()) {
                    $data    = $this->data($form);
                    $version = $this->text($data, 'version');
                    $options = $locked ? null : OptionLines::parse($current->optionKind, $this->text($data, 'options'));
                    try {
                        $this->operations->edit(new EditPoll(
                            $current->id,
                            $this->text($data, 'question'),
                            $this->text($data, 'description'),
                            $data['closes_at'] instanceof DateTimeImmutable ? $data['closes_at'] : null,
                            ResultsVisibility::tryFrom($this->text($data, 'results_visibility')) ?? $current->resultsVisibility,
                            VoterVisibility::tryFrom($this->text($data, 'voter_visibility')) ?? $current->voterVisibility,
                            $options === null ? null : $this->choiceRule($data, count($options)),
                            $options,
                            OptionLines::parse($current->optionKind, $this->text($data, 'add_options')),
                            is_numeric($version) ? (int) $version : null,
                        ), $actor);
                        $this->flash($request, 'success', 'poll_kit.flash.saved');

                        return new RedirectResponse($show, Response::HTTP_SEE_OTHER);
                    } catch (InvalidPollException $e) {
                        $this->formErrors($form, $e);
                    } catch (PollKitException $e) {
                        if ($e instanceof PollNotFoundException || $e instanceof AccessDeniedException) {
                            throw $e;
                        }
                        $form->addError(new FormError($this->trans($e->messageKey())));
                        $status = Response::HTTP_CONFLICT;
                    }
                }
            }

            return $this->render('@NowoPollKitBundle/form.html.twig', ['page' => new FormPage(
                new PageHeader($this->label('poll_kit.ui.edit.title'), $current->question, [], $this->crumbs($details->subject->label, $this->views->url(PollViewBuilder::ROUTE_LIST, $current->subject))),
                $form->createView(),
                $this->label('poll_kit.action.save'),
                $show,
                bundle: FormProfile::DOMAIN,
                layout: $this->options->layout,
                attributes: ['data-testid' => 'poll-kit-edit-page', 'data-locked' => $locked ? 'true' : 'false'],
            )], $status);
        });
    }

    /**
     * `POST {prefix}/{kind}/{id}/{poll}/vote`: casts or replaces the viewer's ballot, then back to `return_to`.
     */
    public function vote(Request $request, string $kind, string $id, string $poll): Response
    {
        return $this->handle(function () use ($request, $kind, $id, $poll): Response {
            $actor   = $this->actor(false);
            $details = $this->details($kind, $id, $poll, $actor);
            $back    = $this->back($request, $details);
            if ($this->voteLimiter instanceof RateLimiterFactoryInterface && !$this->voteLimiter->create('poll_kit_vote.' . $actor->id)->consume()->isAccepted()) {
                $this->flash($request, 'error', 'poll_kit.flash.too_many');

                return new RedirectResponse($back, Response::HTTP_SEE_OTHER);
            }
            $form = $this->views->ballotForm($details, $request->getLocale());
            $form->handleRequest($request);
            if (!$form->isSubmitted() || !$form->isValid()) {
                $this->flash($request, 'error', 'poll_kit.flash.invalid');

                return new RedirectResponse($back, Response::HTTP_SEE_OTHER);
            }
            $choices = $this->data($form)['choices'] ?? [];
            $choices = is_array($choices) ? array_values($choices) : [$choices];
            $list    = [];
            foreach ($choices as $choice) {
                if (is_string($choice)) {
                    $list[] = $choice;
                }
            }
            try {
                $receipt = $this->operations->vote($details->poll->id, $list, $actor);
                $this->flash($request, 'success', $receipt->changed ? 'poll_kit.flash.voted' : 'poll_kit.flash.unchanged');
            } catch (PollKitException $e) {
                if ($e instanceof PollNotFoundException || $e instanceof AccessDeniedException) {
                    throw $e;
                }
                $this->flash($request, 'error', $e->messageKey());
            }

            return new RedirectResponse($back, Response::HTTP_SEE_OTHER);
        });
    }

    /**
     * `GET|POST {prefix}/{kind}/{id}/{poll}/{action}`: the confirmation page (GET) or the action (POST).
     */
    public function action(Request $request, string $kind, string $id, string $poll, string $action): Response
    {
        return $this->handle(function () use ($request, $kind, $id, $poll, $action): Response {
            if (!PollViewBuilder::isAction($action)) {
                throw new PollNotFoundException();
            }
            $actor   = $this->actor(false);
            $details = $this->details($kind, $id, $poll, $actor);
            if ($action === 'withdraw' ? !$details->canVote : !$details->canManage) {
                throw new AccessDeniedException();
            }
            $back = $this->back($request, $details);
            if ($request->isMethod('GET')) {
                return $this->confirmPage($request, $details, $action, $back);
            }
            $form = $this->views->actionForm();
            $form->handleRequest($request);
            if (!$form->isSubmitted() || !$form->isValid()) {
                $this->flash($request, 'error', 'poll_kit.flash.invalid');

                return new RedirectResponse($back, Response::HTTP_SEE_OTHER);
            }
            $pollId  = $details->poll->id;
            $data    = $form->getData();
            $posted  = is_array($data) && is_string($data['version'] ?? null) ? $data['version'] : '';
            $version = ctype_digit($posted) ? (int) $posted : $details->poll->version;
            try {
                match ($action) {
                    'withdraw' => $this->operations->withdraw($pollId, $actor),
                    'open'     => $this->operations->open($pollId, $actor, $version),
                    'close'    => $this->operations->close($pollId, $actor, $version),
                    'reopen'   => $this->operations->reopen($pollId, $actor, null, $version),
                    'reset'    => $this->operations->resetBallots($pollId, $actor, $version),
                    default    => $this->operations->delete($pollId, $actor, $version),
                };
                $this->flash($request, 'success', 'poll_kit.flash.' . $action);
            } catch (PollKitException $e) {
                if ($e instanceof PollNotFoundException || $e instanceof AccessDeniedException) {
                    throw $e;
                }
                $this->flash($request, 'error', $e->messageKey());
            }
            if ($action === 'delete') {
                return new RedirectResponse($this->views->url(PollViewBuilder::ROUTE_LIST, $details->poll->subject), Response::HTTP_SEE_OTHER);
            }

            return new RedirectResponse($back, Response::HTTP_SEE_OTHER);
        });
    }

    /**
     * The confirmation page of a POST action (no-JavaScript path of the UiKit confirm dialog).
     */
    private function confirmPage(Request $request, PollDetails $details, string $action, string $back): Response
    {
        $query = PollViewBuilder::safeReturn($request->query->get('return_to'));
        $url   = $this->views->url(PollViewBuilder::ROUTE_ACTION, $details->poll->subject, ['poll' => $details->poll->id->value, 'action' => $action], $query !== null ? ['return_to' => $query] : []);
        $title = $this->label('poll_kit.confirm.' . $action . '_title');

        return $this->render('@NowoUiKitBundle/page/confirm.html.twig', ['page' => new ConfirmPage(
            new PageHeader($title, $details->poll->question),
            new Confirm($title, $this->label('poll_kit.confirm.' . $action), $this->label('poll_kit.action.' . $action), in_array($action, ['open', 'reopen', 'close'], true) ? 'primary' : 'danger'),
            new Action('custom', $this->label('poll_kit.action.' . $action), $url, method: 'POST', attributes: ['data-testid' => 'poll-kit-confirm-' . $action], form: $this->views->actionForm($details->poll->version)->createView()),
            $back,
            FormProfile::DOMAIN,
            $this->options->layout,
            ['data-testid' => 'poll-kit-confirm'],
        )]);
    }

    /**
     * The poll of the route for the viewer, under the route's subject (else not found).
     *
     * @throws PollKitException
     */
    private function details(string $kind, string $id, string $poll, ActorRef $actor): PollDetails
    {
        $subject = $this->subject($kind, $id);
        $details = $this->queries->show(new PollId($poll), $actor);
        if (!$details->poll->subject->equals($subject)) {
            throw new PollNotFoundException();
        }

        return $details;
    }

    /**
     * The subject of the route.
     *
     * @throws InvalidValueException
     */
    private function subject(string $kind, string $id): SubjectRef
    {
        return new SubjectRef($kind, $id);
    }

    /**
     * The viewer: the actor resolver's, else (read pages with `allow_unauthenticated`) an anonymous web actor, else
     * the firewall's entry point.
     *
     * @throws SecurityAccessDenied
     */
    private function actor(bool $read): ActorRef
    {
        $actor = $this->actors->current();
        if ($actor instanceof ActorRef) {
            return $actor;
        }
        if ($read && $this->options->allowUnauthenticated) {
            return ActorRef::system(Channel::Web);
        }

        // The firewall turns this into its entry point: the login page (302) or 401.
        throw new SecurityAccessDenied();
    }

    /**
     * Runs a page and maps the bundle failures to HTTP answers (unknown / invisible ⇒ 404, denied ⇒ 403, conflict ⇒
     * 409).
     *
     * @param callable(): Response $page
     */
    private function handle(callable $page): Response
    {
        try {
            return $page();
        } catch (PollNotFoundException|InvalidValueException $e) {
            throw new NotFoundHttpException('Not found.', $e);
        } catch (AccessDeniedException $e) {
            throw new AccessDeniedHttpException('Forbidden.', $e);
        } catch (ConcurrencyConflict $e) {
            // CONFLICT_002: an attempt had already committed, so a blind retry may repeat it (the page must be reloaded).
            $code = $e->committed ? 'CONFLICT_002' : 'CONFLICT_001';

            return new Response($this->trans('poll_kit.error.' . $code), Response::HTTP_CONFLICT, ['Retry-After' => (string) $e->retryAfterSeconds(), 'X-Conflict-Code' => $code, 'Cache-Control' => 'no-store, private']);
        }
    }

    /**
     * Where a POST goes back to: a same-origin `return_to`, else the poll page.
     */
    private function back(Request $request, PollDetails $details): string
    {
        return PollViewBuilder::safeReturn($request->query->get('return_to'))
            ?? $this->views->url(PollViewBuilder::ROUTE_SHOW, $details->poll->subject, ['poll' => $details->poll->id->value]);
    }

    /**
     * The choice rule of the form (single, or multiple with an optional maximum; no maximum = every answer).
     *
     * @param array<string, mixed> $data
     */
    private function choiceRule(array $data, int $options): ChoiceRule
    {
        if (($data['mode'] ?? null) !== ChoiceMode::Multiple->value) {
            return ChoiceRule::single();
        }
        $max = $data['max_choices'] ?? null;

        return ChoiceRule::multiple(1, is_int($max) ? $max : max(1, $options));
    }

    /**
     * Maps the domain's field errors to the form's fields (else the form root).
     *
     * @param FormInterface<mixed> $form
     */
    private function formErrors(FormInterface $form, InvalidPollException $e): void
    {
        foreach ($e->errors as $field => $key) {
            $name = strstr($field, '.', true);
            $name = $name === false ? $field : $name;
            $name = match (true) {
                $name === 'opens_at', $name === 'closes_at' => 'closes_at',
                $name === 'choice'                          => 'max_choices',
                str_starts_with($name, 'add_options')       => 'add_options',
                default                                     => $name,
            };
            $target = $form->has($name) ? $form->get($name) : $form;
            $target->addError(new FormError($this->trans($key)));
        }
    }

    /**
     * The submitted data as an array.
     *
     * @param FormInterface<mixed> $form
     *
     * @return array<string, mixed>
     */
    private function data(FormInterface $form): array
    {
        $data   = $form->getData();
        $result = [];
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $result[(string) $key] = $value;
            }
        }

        return $result;
    }

    /**
     * A string field of the data ('' when missing).
     *
     * @param array<string, mixed> $data
     */
    private function text(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * Crumbs: the subject (its page when the resolver gave a URL), then the current page.
     *
     * @return list<Crumb>
     */
    private function crumbs(string $label, ?string $href): array
    {
        return [new Crumb($label, $href)];
    }

    /**
     * Adds a translated flash message when the request has a session.
     */
    private function flash(Request $request, string $type, string $key): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $this->trans($key));
        }
    }

    /**
     * Renders a template, never cached.
     *
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, int $status = Response::HTTP_OK): Response
    {
        return new Response($this->twig->render($template, $context), $status, ['Cache-Control' => 'no-store, private']);
    }

    /**
     * A label of the bundle domain.
     */
    private function label(string $key): Label
    {
        return new Label($key, FormProfile::DOMAIN);
    }

    /**
     * A translated message of the bundle domain (the key itself without a translator).
     */
    private function trans(string $key): string
    {
        return $this->translator?->trans($key, [], FormProfile::DOMAIN) ?? $key;
    }
}
