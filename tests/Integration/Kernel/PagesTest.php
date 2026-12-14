<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Kernel;

use Nowo\PollKitBundle\Application\Command\CreatePoll;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Enum\OptionKind;
use Nowo\PollKitBundle\Domain\Enum\PollStatus;
use Nowo\PollKitBundle\Domain\Enum\ResultsVisibility;
use Nowo\PollKitBundle\Domain\Enum\VoterVisibility;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\ChoiceRule;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Infrastructure\Symfony\Controller\PollKitController;
use Nowo\PollKitBundle\Tests\Fixtures\Host\AccessListener;
use Nowo\PollKitBundle\Tests\Support\TestDatabase;
use Nowo\TransactionContract\ConcurrencyConflict;
use Nowo\TransactionContract\TransientFailureKind;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function rawurlencode;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function strtoupper;
use function strtr;

/**
 * The opt-in pages over HTTP with the role checker (standard host): the status matrix per profile (401 / 403 / 404 /
 * 200), create, vote, change, withdraw, manager actions through the confirm page, stale versions, CSRF, rate limit and
 * the voter policy in the HTML (REQ-UI-002, REQ-SEC-005).
 */
final class PagesTest extends KernelTestCase
{
    private const BASE = '/polls/app.plan/plan-1';

    private SubjectRef $subject;

    protected function setUp(): void
    {
        $this->subject = new SubjectRef('app.plan', 'plan-1');
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, bool> $features
     */
    private function start(array $config = [], array $features = []): void
    {
        $this->boot($config, ['ui' => true] + $features);
    }

    private function client(?string $user): KernelBrowser
    {
        self::assertNotNull($this->kernel);
        $client = $this->kernel->getContainer()->get('test.client');
        self::assertInstanceOf(KernelBrowser::class, $client);
        $client->setServerParameters($user === null ? [] : ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => 'x']);
        $client->followRedirects(false);
        $client->disableReboot();

        return $client;
    }

    private function listener(): AccessListener
    {
        $listener = $this->container()->get('test.access_listener');
        self::assertInstanceOf(AccessListener::class, $listener);

        return $listener;
    }

    /**
     * A poll created by `owner` through the PHP API (host code acting for the owner).
     *
     * @param list<string> $labels
     */
    private function poll(array $labels = ['Pizza', 'Sushi'], ResultsVisibility $results = ResultsVisibility::Always, VoterVisibility $voters = VoterVisibility::Public, ?ChoiceRule $choice = null, bool $draft = false, ?SubjectRef $subject = null): PollId
    {
        $inputs = [];
        foreach ($labels as $label) {
            $inputs[] = OptionInput::text($label);
        }
        $this->listener()->grant = ['owner'];
        $id                      = $this->operations()->create(new CreatePoll($subject ?? $this->subject, 'Where do we eat?', $inputs, OptionKind::Text, $choice, resultsVisibility: $results, voterVisibility: $voters, draft: $draft), new ActorRef('owner', Channel::Host));
        $this->listener()->grant = [];

        return $id;
    }

    private function pollStatus(PollId $id): PollStatus
    {
        $this->listener()->grant = ['owner'];
        $status                  = $this->queries()->show($id, new ActorRef('owner', Channel::Host))->poll->status;
        $this->listener()->grant = [];

        return $status;
    }

    private function ballots(PollId $id): int
    {
        return TestDatabase::int($this->connection()->fetchOne('SELECT COUNT(*) FROM nowo_poll_ballot WHERE poll_id = ?', [$id->value]));
    }

    /**
     * @return iterable<string, array{?string, string, int}>
     */
    public static function matrix(): iterable
    {
        yield 'anonymous list' => [null, '', 401];
        yield 'anonymous show' => [null, '/{poll}', 401];
        yield 'owner list' => ['owner', '', 200];
        yield 'owner show' => ['owner', '/{poll}', 200];
        yield 'owner create page' => ['owner', '/new', 200];
        yield 'owner edit page' => ['owner', '/{poll}/edit', 200];
        yield 'owner confirm close' => ['owner', '/{poll}/close', 200];
        yield 'alice list' => ['alice', '', 200];
        yield 'alice show' => ['alice', '/{poll}', 200];
        yield 'alice create page' => ['alice', '/new', 403];
        yield 'alice edit page' => ['alice', '/{poll}/edit', 403];
        yield 'alice confirm close' => ['alice', '/{poll}/close', 403];
        yield 'alice confirm withdraw' => ['alice', '/{poll}/withdraw', 200];
        yield 'carol list (no view role)' => ['carol', '', 404];
        yield 'carol show' => ['carol', '/{poll}', 404];
        yield 'unknown action' => ['owner', '/{poll}/explode', 404];
        yield 'unknown poll' => ['owner', '/01a2c3d4-0000-7000-8000-000000000000', 404];
        yield 'look-alike poll id' => ['owner', '/{POLL}', 404];
        yield 'vote page is POST only' => ['alice', '/{poll}/vote', 405];
    }

    #[DataProvider('matrix')]
    public function testStatusMatrix(?string $user, string $path, int $expected): void
    {
        $this->start();
        $id     = $this->poll();
        $client = $this->client($user);
        $client->request('GET', self::BASE . strtr($path, ['{poll}' => $id->value, '{POLL}' => strtoupper($id->value)]));
        self::assertSame($expected, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
    }

    public function testOtherSubjectsAndKindsAreNotFound(): void
    {
        $this->start(['allowed_subject_kinds' => ['app.plan']]);
        $id     = $this->poll();
        $client = $this->client('owner');
        $client->request('GET', '/polls/app.plan/plan-2/' . $id->value);
        self::assertSame(404, $client->getResponse()->getStatusCode(), 'a poll under another subject');
        $client->request('GET', '/polls/wiki.page/plan-1');
        self::assertSame(404, $client->getResponse()->getStatusCode(), 'a kind that is not allowed');
    }

    public function testCreateVoteChangeWithdraw(): void
    {
        $this->start();
        $owner   = $this->client('owner');
        $crawler = $owner->request('GET', self::BASE . '/new');
        $form    = $crawler->filter('form')->form();
        $owner->submit($form, [
            'poll_kit_poll[question]' => 'Which day?',
            'poll_kit_poll[options]'  => "Friday\nSaturday\n",
        ]);
        self::assertSame(303, $owner->getResponse()->getStatusCode(), (string) $owner->getResponse()->getContent());
        $location = (string) $owner->getResponse()->headers->get('Location');
        self::assertStringStartsWith(self::BASE . '/', $location);

        $alice = $this->client('alice');
        $page  = $alice->request('GET', $location);
        self::assertStringContainsString('Which day?', $page->filter('h1')->text());
        self::assertCount(0, $page->filter('[data-testid="poll-kit-actions"] [data-testid="poll-kit-close"]'), 'members see no manager actions');
        $vote = $page->filter('[data-testid="poll-kit-vote"]')->form();
        self::choose($vote, 1);
        $alice->submit($vote);
        self::assertSame(303, $alice->getResponse()->getStatusCode());
        $page = $alice->request('GET', $location);
        self::assertCount(1, $page->filter('[data-testid="poll-kit-voted"]'));
        self::assertStringContainsString('alice', $page->filter('[data-testid="poll-kit-voters"]')->text());

        $vote = $page->filter('[data-testid="poll-kit-vote"]')->form();
        self::choose($vote, 0);
        $alice->submit($vote);
        $page = $alice->request('GET', $location);
        $rows = $page->filter('[data-testid="poll-kit-result"]');
        self::assertSame('1', $rows->eq(0)->attr('data-votes'));
        self::assertSame('0', $rows->eq(1)->attr('data-votes'));

        $confirm = $alice->request('GET', $location . '/withdraw');
        $alice->submit($confirm->filter('main form.nowo-ui-action__form')->form());
        self::assertSame(303, $alice->getResponse()->getStatusCode());
        $page = $alice->request('GET', $location);
        self::assertCount(0, $page->filter('[data-testid="poll-kit-voted"]'));
    }

    public function testCreateFormErrorsAnswer422(): void
    {
        $this->start();
        $owner   = $this->client('owner');
        $crawler = $owner->request('GET', self::BASE . '/new');
        $owner->submit($crawler->filter('form')->form(), ['poll_kit_poll[question]' => 'Only one?', 'poll_kit_poll[options]' => 'Alone']);
        self::assertSame(422, $owner->getResponse()->getStatusCode());
    }

    public function testManagerActionsThroughTheConfirmPage(): void
    {
        $this->start();
        $id    = $this->poll(draft: true);
        $owner = $this->client('owner');
        foreach (['open' => PollStatus::Open, 'close' => PollStatus::Closed, 'reopen' => PollStatus::Open] as $action => $expected) {
            $confirm = $owner->request('GET', sprintf('%s/%s/%s', self::BASE, $id->value, $action));
            $owner->submit($confirm->filter('main form.nowo-ui-action__form')->form());
            self::assertSame(303, $owner->getResponse()->getStatusCode());
            self::assertSame($expected, $this->pollStatus($id), $action);
        }

        $this->vote($id, 'alice');
        $confirm = $owner->request('GET', sprintf('%s/%s/reset', self::BASE, $id->value));
        $owner->submit($confirm->filter('main form.nowo-ui-action__form')->form());
        self::assertSame(0, $this->ballots($id));

        $confirm = $owner->request('GET', sprintf('%s/%s/delete?return_to=%s', self::BASE, $id->value, rawurlencode(self::BASE)));
        $owner->submit($confirm->filter('main form.nowo-ui-action__form')->form());
        self::assertSame(self::BASE, $owner->getResponse()->headers->get('Location'));
        $owner->request('GET', self::BASE . '/' . $id->value);
        self::assertSame(404, $owner->getResponse()->getStatusCode());
    }

    public function testStalePageIsRefused(): void
    {
        $this->start();
        $id      = $this->poll();
        $owner   = $this->client('owner');
        $confirm = $owner->request('GET', sprintf('%s/%s/close', self::BASE, $id->value));
        $form    = $confirm->filter('main form.nowo-ui-action__form')->form();
        // Someone else edits the poll in between: the posted version is stale.
        $this->listener()->grant = ['owner'];
        $this->operations()->close($id, new ActorRef('owner', Channel::Host));
        $this->operations()->reopen($id, new ActorRef('owner', Channel::Host));
        $this->listener()->grant = [];
        $owner->submit($form);
        self::assertSame(303, $owner->getResponse()->getStatusCode());
        self::assertSame(PollStatus::Open, $this->pollStatus($id));
        $page = $owner->request('GET', self::BASE . '/' . $id->value);
        self::assertStringContainsString('changed', $page->text());
    }

    /**
     * QPA-8: a manager action whose posted version is missing or not a number is refused as stale (POLL_004), never
     * run against the current version.
     */
    public function testActionWithoutAValidVersionIsStale(): void
    {
        $this->start();
        $id    = $this->poll();
        $owner = $this->client('owner');
        foreach ([null, '', 'abc', '-1', '1.0'] as $posted) {
            $form = $owner->request('GET', sprintf('%s/%s/close', self::BASE, $id->value))->filter('main form.nowo-ui-action__form')->form();
            if ($posted === null) {
                $form->remove('version');
            } else {
                $field = $form->get('version');
                self::assertInstanceOf(FormField::class, $field);
                $field->setValue($posted);
            }
            $owner->submit($form);
            self::assertSame(303, $owner->getResponse()->getStatusCode());
            self::assertSame(PollStatus::Open, $this->pollStatus($id), 'version ' . ($posted ?? 'missing'));
            $page = $owner->request('GET', self::BASE . '/' . $id->value);
            self::assertStringContainsString('changed', $page->text(), 'version ' . ($posted ?? 'missing'));
        }
    }

    /**
     * QPA-8: the edit form refuses a missing or invalid version with the stale message (409), nothing saved.
     */
    public function testEditWithoutAValidVersionIsStale(): void
    {
        $this->start();
        $id    = $this->poll();
        $owner = $this->client('owner');
        foreach ([null, '', 'x1'] as $posted) {
            $form = $owner->request('GET', sprintf('%s/%s/edit', self::BASE, $id->value))->filter('form')->form();
            if ($posted === null) {
                $form->remove('poll_kit_poll[version]');
            } else {
                $field = $form->get('poll_kit_poll[version]');
                self::assertInstanceOf(FormField::class, $field);
                $field->setValue($posted);
            }
            $owner->submit($form, ['poll_kit_poll[question]' => 'Renamed?']);
            self::assertSame(409, $owner->getResponse()->getStatusCode(), 'version ' . ($posted ?? 'missing'));
            self::assertStringContainsString('changed', (string) $owner->getResponse()->getContent());
        }
        $show = $owner->request('GET', self::BASE . '/' . $id->value);
        self::assertStringNotContainsString('Renamed?', $show->filter('h1')->text());
    }

    /**
     * Owner decision: a draft is visible to the poll's managers only.
     */
    public function testDraftsAreForManagersOnly(): void
    {
        $this->start();
        $draft = $this->poll(draft: true);
        $open  = $this->poll();
        $owner = $this->client('owner');
        $owner->request('GET', self::BASE . '/' . $draft->value);
        self::assertSame(200, $owner->getResponse()->getStatusCode());
        $list = $owner->request('GET', self::BASE);
        self::assertCount(2, $list->filter('[data-testid="poll-kit-row"]'));

        $alice = $this->client('alice');
        // owner 2026-12-14: drafts managers-only
        $alice->request('GET', self::BASE . '/' . $draft->value);
        self::assertSame(404, $alice->getResponse()->getStatusCode(), 'members do not see a draft');
        $list = $alice->request('GET', self::BASE);
        $rows = $list->filter('[data-testid="poll-kit-row"]');
        self::assertCount(1, $rows, 'a draft is absent from a member\'s list');
        self::assertStringContainsString($open->value, (string) $rows->attr('href'));
    }

    public function testCsrfIsRequired(): void
    {
        $this->start();
        $id    = $this->poll();
        $owner = $this->client('owner');
        $owner->request('POST', sprintf('%s/%s/close', self::BASE, $id->value), ['_token' => 'forged', 'version' => '1']);
        self::assertSame(303, $owner->getResponse()->getStatusCode());
        self::assertSame(PollStatus::Open, $this->pollStatus($id));
        $owner->request('POST', sprintf('%s/%s/vote', self::BASE, $id->value), ['poll_kit_ballot_' . $id->value => ['choices' => 'x', '_token' => 'forged']]);
        self::assertSame(0, $this->ballots($id));
    }

    public function testHiddenVotersNeverReachTheHtml(): void
    {
        $this->start();
        $id = $this->poll(voters: VoterVisibility::Hidden);
        $this->vote($id, 'alice');
        $this->vote($id, 'bob');
        foreach (['owner', 'alice', 'bob'] as $user) {
            $client = $this->client($user);
            $html   = $client->request('GET', self::BASE . '/' . $id->value)->html();
            foreach (['alice', 'bob'] as $voter) {
                if ($voter !== $user) {
                    self::assertFalse(str_contains($html, $voter), sprintf('%s sees %s', $user, $voter));
                }
            }
        }
    }

    public function testResultsAfterVoteAreHiddenBeforeVoting(): void
    {
        $this->start();
        $id   = $this->poll(results: ResultsVisibility::AfterVote);
        $page = $this->client('bob')->request('GET', self::BASE . '/' . $id->value);
        self::assertCount(1, $page->filter('[data-testid="poll-kit-results-hidden"]'));
        self::assertCount(0, $page->filter('[data-testid="poll-kit-result"]'));
    }

    public function testVoteRateLimit(): void
    {
        $this->start([], ['rate_limit' => true]);
        $id    = $this->poll();
        $alice = $this->client('alice');
        $page  = $alice->request('GET', self::BASE . '/' . $id->value);
        $form  = $page->filter('[data-testid="poll-kit-vote"]')->form();
        self::choose($form, 0);
        $alice->submit($form);
        $page = $alice->request('GET', self::BASE . '/' . $id->value);
        $form = $page->filter('[data-testid="poll-kit-vote"]')->form();
        self::choose($form, 1);
        $alice->submit($form);
        $page = $alice->request('GET', self::BASE . '/' . $id->value);
        self::assertSame('1', $page->filter('[data-testid="poll-kit-result"]')->eq(0)->attr('data-votes'), 'the second vote was refused');
    }

    public function testEditPage(): void
    {
        $this->start();
        $id    = $this->poll();
        $owner = $this->client('owner');
        $page  = $owner->request('GET', sprintf('%s/%s/edit', self::BASE, $id->value));
        $owner->submit($page->filter('form')->form(), ['poll_kit_poll[question]' => 'Where do we really eat?']);
        self::assertSame(303, $owner->getResponse()->getStatusCode(), (string) $owner->getResponse()->getContent());
        $show = $owner->request('GET', self::BASE . '/' . $id->value);
        self::assertStringContainsString('Where do we really eat?', $show->filter('h1')->text());
    }

    public function testListPagination(): void
    {
        $this->start(['page_size' => 2]);
        $this->poll();
        $this->poll();
        $this->poll();
        $client = $this->client('alice');
        $list   = $client->request('GET', self::BASE);
        self::assertCount(2, $list->filter('[data-testid="poll-kit-row"]'));
        $older = $list->filter('[data-testid="poll-kit-older"]');
        self::assertCount(1, $older);
        $next = $client->click($older->link());
        self::assertCount(1, $next->filter('[data-testid="poll-kit-row"]'));
    }

    public function testUnknownActionCalledDirectlyIsNotFound(): void
    {
        $this->start();
        $id         = $this->poll();
        $controller = $this->container()->get(PollKitController::class);
        self::assertInstanceOf(PollKitController::class, $controller);
        $this->expectException(NotFoundHttpException::class);
        $controller->action(Request::create('/'), 'app.plan', 'plan-1', $id->value, 'explode');
    }

    public function testEditRefusals(): void
    {
        $this->start();
        $id    = $this->poll();
        $owner = $this->client('owner');
        $page  = $owner->request('GET', sprintf('%s/%s/edit', self::BASE, $id->value));
        $owner->submit($page->filter('form')->form(), ['poll_kit_poll[options]' => "Same\nSame"]);
        self::assertSame(422, $owner->getResponse()->getStatusCode(), 'duplicate options');

        $page                    = $owner->request('GET', sprintf('%s/%s/edit', self::BASE, $id->value));
        $form                    = $page->filter('form')->form();
        $this->listener()->grant = ['owner'];
        $this->operations()->close($id, new ActorRef('owner', Channel::Host));
        $this->listener()->grant = [];
        $owner->submit($form, ['poll_kit_poll[question]' => 'Too late?']);
        self::assertSame(409, $owner->getResponse()->getStatusCode(), 'stale version');
    }

    public function testVoteOnAPollClosedMeanwhile(): void
    {
        $this->start();
        $id    = $this->poll();
        $alice = $this->client('alice');
        $form  = $alice->request('GET', self::BASE . '/' . $id->value)->filter('[data-testid="poll-kit-vote"]')->form();
        self::choose($form, 0);
        $this->listener()->grant = ['owner'];
        $this->operations()->close($id, new ActorRef('owner', Channel::Host));
        $this->listener()->grant = [];
        $alice->submit($form);
        self::assertSame(303, $alice->getResponse()->getStatusCode());
        self::assertSame(0, $this->ballots($id));
    }

    public function testOperationRefusedAfterThePageCheck(): void
    {
        $this->start();
        $id      = $this->poll();
        $owner   = $this->client('owner');
        $confirm = $owner->request('GET', sprintf('%s/%s/close', self::BASE, $id->value));
        $form    = $confirm->filter('main form.nowo-ui-action__form')->form();
        $this->listener()->reset();
        $this->listener()->denyFrom = ['manage' => 2];
        $owner->submit($form);
        self::assertSame(403, $owner->getResponse()->getStatusCode());
        self::assertSame(PollStatus::Open, $this->pollStatus($id));
    }

    public function testEditAndVoteRefusedAfterThePageCheck(): void
    {
        $this->start();
        $id    = $this->poll();
        $owner = $this->client('owner');
        $form  = $owner->request('GET', sprintf('%s/%s/edit', self::BASE, $id->value))->filter('form')->form();
        $this->listener()->reset();
        $this->listener()->denyFrom = ['manage' => 2];
        $owner->submit($form, ['poll_kit_poll[question]' => 'Mine now?']);
        self::assertSame(403, $owner->getResponse()->getStatusCode());

        $this->listener()->denyFrom = [];
        $alice                      = $this->client('alice');
        $vote                       = $alice->request('GET', self::BASE . '/' . $id->value)->filter('[data-testid="poll-kit-vote"]')->form();
        self::choose($vote, 0);
        $this->listener()->reset();
        $this->listener()->denyFrom = ['vote' => 2];
        $alice->submit($vote);
        self::assertSame(403, $alice->getResponse()->getStatusCode());
        self::assertSame(0, $this->ballots($id));
    }

    public function testLockConflictsAnswer409(): void
    {
        $this->start();
        $id    = $this->poll();
        $owner = $this->client('owner');
        foreach ([false => 'CONFLICT_001', true => 'CONFLICT_002'] as $committed => $code) {
            $this->listener()->throw = new ConcurrencyConflict(3, TransientFailureKind::Deadlock, 2, new RuntimeException('deadlock'), (bool) $committed);
            $owner->request('GET', self::BASE . '/' . $id->value);
            self::assertSame(409, $owner->getResponse()->getStatusCode());
            self::assertSame($code, $owner->getResponse()->headers->get('X-Conflict-Code'));
            // QPA-7: only CONFLICT_001 invites a retry; CONFLICT_002 (already committed) must reload instead.
            self::assertSame($committed ? null : '2', $owner->getResponse()->headers->get('Retry-After'), $code);
        }
        $this->listener()->throw = null;
    }

    public function testAnonymousReadersWhenAllowed(): void
    {
        $this->start(['security' => ['allow_unauthenticated' => true]]);
        $this->poll();
        $this->listener()->grant = ['system'];
        $client                  = $this->client(null);
        $client->request('GET', self::BASE);
        self::assertSame(200, $client->getResponse()->getStatusCode());
        $client->request('GET', self::BASE . '/new');
        self::assertSame(401, $client->getResponse()->getStatusCode(), 'writing pages still need a user');
    }

    public function testCreateMultipleChoice(): void
    {
        $this->start();
        $owner = $this->client('owner');
        foreach (['2' => 2, '' => 3] as $max => $expected) {
            $crawler = $owner->request('GET', self::BASE . '/new');
            $owner->submit($crawler->filter('form')->form(), [
                'poll_kit_poll[question]'    => 'Which toppings?',
                'poll_kit_poll[options]'     => "Ham\nCheese\nOlives",
                'poll_kit_poll[mode]'        => 'multiple',
                'poll_kit_poll[max_choices]' => (string) $max,
            ]);
            self::assertSame(303, $owner->getResponse()->getStatusCode(), (string) $owner->getResponse()->getContent());
            $page = $owner->request('GET', (string) $owner->getResponse()->headers->get('Location'));
            self::assertCount(3, $page->filter('form[data-testid="poll-kit-ballot"] input[type="checkbox"]'));
            self::assertStringContainsString((string) $expected, $page->filter('[data-testid="poll-kit-meta"]')->text());
        }
    }

    /**
     * Alice (or another member) votes for the first option through the host API (web channel actor with a token-less
     * listener grant).
     */
    private function vote(PollId $id, string $voter): void
    {
        $this->listener()->grant = [$voter];
        $options                 = $this->queries()->show($id, new ActorRef($voter, Channel::Host))->poll->options;
        $this->operations()->vote($id, [$options[0]->id], new ActorRef($voter, Channel::Host));
        $this->listener()->grant = [];
    }

    /**
     * Picks the n-th option of the ballot form (radio buttons of a single-choice poll).
     */
    private static function choose(Form $form, int $index): void
    {
        foreach ($form->all() as $name => $field) {
            if ($field instanceof ChoiceFormField && str_ends_with($name, '[choices]')) {
                $value = $field->availableOptionValues()[$index] ?? null;
                self::assertIsString($value);
                $field->select($value);

                return;
            }
        }
        self::fail('no ballot choices');
    }
}
