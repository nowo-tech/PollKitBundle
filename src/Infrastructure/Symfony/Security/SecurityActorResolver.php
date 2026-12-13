<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Symfony\Security;

use Nowo\PollKitBundle\Domain\Enum\Channel;
use Nowo\PollKitBundle\Domain\Exception\InvalidValueException;
use Nowo\PollKitBundle\Domain\Model\ActorRef;
use Nowo\PollKitBundle\Domain\Port\PollActorResolverInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The default actor: the security user identifier on the web channel (read on every call), or null without a user.
 * An identifier that is not exact text (REQ-SEC-006) gives no actor. DDD hosts map their account id instead.
 */
final readonly class SecurityActorResolver implements PollActorResolverInterface
{
    /**
     * Builds the resolver.
     */
    public function __construct(private ?TokenStorageInterface $tokens = null)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function current(): ?ActorRef
    {
        $identifier = $this->tokens?->getToken()?->getUserIdentifier();
        if ($identifier === null || $identifier === '') {
            return null;
        }
        try {
            return new ActorRef($identifier, Channel::Web);
        } catch (InvalidValueException) {
            return null;
        }
    }
}
