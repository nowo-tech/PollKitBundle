<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Infrastructure\Support;

use Nowo\PollKitBundle\Domain\Model\PollId;
use Nowo\PollKitBundle\Domain\Model\Tally;
use Nowo\PollKitBundle\Domain\Port\TallyCacheInterface;
use Psr\Cache\CacheItemPoolInterface;

use function is_array;
use function str_replace;

/**
 * The optional tally cache (`results.cache_pool`, Q-PK-3) on a host PSR-6 pool (shared by every worker; nothing in
 * process memory): one item per poll holding the poll version and the counts, a short TTL (`results.cache_ttl`,
 * default 5 s) and an eviction after every committed ballot or manager change.
 */
final readonly class Psr6TallyCache implements TallyCacheInterface
{
    /**
     * @param int $ttl seconds an entry lives
     */
    public function __construct(private CacheItemPoolInterface $pool, private int $ttl = 5)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function get(PollId $poll, int $version): ?Tally
    {
        $item  = $this->pool->getItem($this->key($poll));
        $value = $item->isHit() ? $item->get() : null;
        if (!is_array($value) || ($value['version'] ?? null) !== $version || !($value['tally'] ?? null) instanceof Tally) {
            return null;
        }

        return $value['tally'];
    }

    /**
     * {@inheritDoc}
     */
    public function put(Tally $tally, int $version): void
    {
        $item = $this->pool->getItem($this->key($tally->pollId));
        $item->set(['version' => $version, 'tally' => $tally]);
        $item->expiresAfter($this->ttl);
        $this->pool->save($item);
    }

    /**
     * {@inheritDoc}
     */
    public function forget(PollId $poll): void
    {
        $this->pool->deleteItem($this->key($poll));
    }

    /**
     * The cache key (PSR-6 reserved characters avoided).
     */
    private function key(PollId $poll): string
    {
        return 'nowo_poll_kit.tally.' . str_replace('-', '', $poll->value);
    }
}
