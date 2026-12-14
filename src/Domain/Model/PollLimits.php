<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Model;

/**
 * Deploy-time limits (`nowo_poll_kit.limits`, contract section 14).
 */
final readonly class PollLimits
{
    /**
     * @param int $maxOptions options per poll (2..50, default 20)
     * @param int $maxPollsPerSubject polls per subject (soft cap, default 100)
     * @param int $questionMax characters of a question (default 300)
     * @param int $labelMax characters of a text option (default 200)
     * @param int $descriptionMax characters of a description (default 2000)
     */
    public function __construct(
        public int $maxOptions = 20,
        public int $maxPollsPerSubject = 100,
        public int $questionMax = 300,
        public int $labelMax = 200,
        public int $descriptionMax = 2000,
    ) {
    }
}
