<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Kernel;

use Doctrine\ORM\EntityManagerInterface;
use Nowo\AuditKitBundle\ActionLog\ActionLogRecorderInterface;
use Nowo\PollKitBundle\Application\Command\CreatePoll;
use Nowo\PollKitBundle\Bridge\AuditKit\AuditKitPollAuditSink;
use Nowo\PollKitBundle\Bridge\RelativeTime\RelativeTimeBridge;
use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\PollKitBundle\Domain\Exception\PollNotFoundException;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Model\OptionInput;
use Nowo\PollKitBundle\Domain\Model\SubjectRef;
use Nowo\PollKitBundle\Domain\Port\PollAccessCheckerInterface;
use Nowo\PollKitBundle\Domain\Port\PollAuditSinkInterface;
use Nowo\PollKitBundle\Domain\Port\RelativeTimeInterface;
use Nowo\PollKitBundle\Infrastructure\Symfony\Security\DenyAllPollAccessChecker;
use Nowo\PollKitBundle\Tests\Fixtures\Host\AccessListener;
use Nowo\PollKitBundle\Tests\Fixtures\Host\PlanAccessChecker;
use Nowo\PollKitBundle\Tests\Support\TestDatabase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RouterInterface;
use Throwable;

/**
 * The bundle in real kernels (REQ-ARCH-001 standard and DDD hosts): defaults, deny by default, the build errors, the
 * bridges, the mapping registration and the pages' routes (no match without ui.enabled).
 */
final class WiringTest extends KernelTestCase
{
    public function testDefaultsDenyEverything(): void
    {
        $this->boot(['security' => ['access_checker' => null]]);
        self::assertInstanceOf(DenyAllPollAccessChecker::class, $this->container()->get(PollAccessCheckerInterface::class));
        try {
            $this->operations()->create(new CreatePoll(new SubjectRef('app.plan', 'plan-1'), 'Q?', [OptionInput::text('A'), OptionInput::text('B')]), new ActorRef('owner', Channel::Web));
            self::fail('deny by default');
        } catch (PollNotFoundException) {
        }
        $router = $this->container()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $this->expectException(ResourceNotFoundException::class);
        $router->match('/polls/app.plan/plan-1');
    }

    public function testUiWithoutCheckerFailsTheBuild(): void
    {
        self::assertStringContainsString('access_checker', $this->bootFailure(['security' => ['access_checker' => null]], ['ui' => true]));
    }

    public function testUiWithoutCsrfFailsTheBuild(): void
    {
        self::assertStringContainsString('CSRF', $this->bootFailure([], ['ui' => true, 'no_csrf' => true]));
    }

    public function testInvalidConfigurationIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->boot(['security' => ['roles' => ['vote' => ['USER']]]], [], 'standard', false);
    }

    public function testDddHostUsesItsCheckerConnectionAndXmlMapping(): void
    {
        $this->boot([], [], 'ddd');
        self::assertInstanceOf(PlanAccessChecker::class, $this->container()->get(PollAccessCheckerInterface::class));
        $owner = new ActorRef('owner', Channel::Host);
        $id    = $this->operations()->create(new CreatePoll(new SubjectRef('app.plan', 'plan-1'), 'Where?', [OptionInput::text('A'), OptionInput::text('B')]), $owner);
        $alice = new ActorRef('alice', Channel::Host);
        $poll  = $this->queries()->show($id, $alice)->poll;
        $this->operations()->vote($id, [$poll->options[0]->id], $alice);
        try {
            $this->operations()->close($id, $alice);
            self::fail('members do not manage');
        } catch (AccessDeniedException) {
        }
        try {
            $this->queries()->show($id, new ActorRef('mallory', Channel::Host));
            self::fail('strangers see nothing');
        } catch (PollNotFoundException) {
        }
        try {
            $this->operations()->create(new CreatePoll(new SubjectRef('app.plan', 'gone'), 'Q?', [OptionInput::text('A'), OptionInput::text('B')]), $owner);
            self::fail('unknown subject');
        } catch (PollNotFoundException) {
        }
        self::assertSame(1, TestDatabase::int($this->connection()->fetchOne('SELECT COUNT(*) FROM nowo_poll_ballot')));
    }

    public function testMappingOnTheDefaultEntityManagerOrNone(): void
    {
        $this->boot(['doctrine' => ['entity_manager' => null]], [], 'ddd', false);
        $default = $this->container()->get('doctrine.orm.default_entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $default);
        self::assertNotEmpty($default->getMetadataFactory()->getAllMetadata());

        $this->boot(['doctrine' => ['register_mapping' => false]], [], 'standard', false);
        $manager = $this->container()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $manager);
        self::assertSame([], $manager->getMetadataFactory()->getAllMetadata());
    }

    public function testCachePoolAndPrefix(): void
    {
        $this->boot(['results' => ['cache_pool' => 'cache.app', 'cache_ttl' => 10], 'table_prefix' => 'acme_']);
        $this->listener()->grant = ['owner', 'alice'];
        $alice                   = new ActorRef('alice', Channel::Host);
        $id                      = $this->operations()->create(new CreatePoll(new SubjectRef('app.plan', 'plan-1'), 'Q?', [OptionInput::text('A'), OptionInput::text('B')]), new ActorRef('owner', Channel::Host));
        $this->operations()->vote($id, [$this->queries()->show($id, $alice)->poll->options[0]->id], $alice);
        self::assertSame(1, $this->queries()->results($id, $alice)->tally->ballots);
        $this->connection()->executeStatement('DELETE FROM acme_poll_choice');
        self::assertSame(1, $this->queries()->results($id, $alice)->tally->ballots, 'served from the configured pool');
    }

    public function testAuditKitAndRelativeTimeBridges(): void
    {
        $this->boot([], ['auditkit' => true, 'twig' => true, 'security' => true]);
        $recorder = $this->createMock(ActionLogRecorderInterface::class);
        $recorder->expects(self::once())->method('recordAndFlush')->with('poll_kit.poll.create');
        self::assertNotNull($this->kernel);
        $this->kernel->getContainer()->set(ActionLogRecorderInterface::class, $recorder);
        self::assertInstanceOf(AuditKitPollAuditSink::class, $this->container()->get(PollAuditSinkInterface::class));
        self::assertInstanceOf(RelativeTimeBridge::class, $this->container()->get(RelativeTimeInterface::class));
        $this->listener()->grant = ['owner'];
        $this->operations()->create(new CreatePoll(new SubjectRef('app.plan', 'plan-1'), 'Q?', [OptionInput::text('A'), OptionInput::text('B')]), new ActorRef('owner', Channel::Host));
    }

    private function listener(): AccessListener
    {
        $listener = $this->container()->get('test.access_listener');
        self::assertInstanceOf(AccessListener::class, $listener);

        return $listener;
    }

    /**
     * The message of the failed build.
     *
     * @param array<string, mixed> $config
     * @param array<string, bool> $features
     */
    private function bootFailure(array $config, array $features): string
    {
        try {
            $this->boot($config, $features, 'standard', false);
        } catch (Throwable $e) {
            $this->kernel = null;

            return $e->getMessage();
        }
        self::fail('the build should fail');
    }
}
