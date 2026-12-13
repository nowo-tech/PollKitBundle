<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Domain\Enum;

/**
 * Single choice (exactly one option) or multiple choice (`min..max` options).
 */
enum ChoiceMode: string
{
    case Single   = 'single';
    case Multiple = 'multiple';
}
