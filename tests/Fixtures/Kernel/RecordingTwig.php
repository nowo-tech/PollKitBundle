<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Fixtures\Kernel;

use Twig\Environment;
use Twig\TemplateWrapper;

use function count;

/**
 * Test-only: the pages' Twig with a record of every rendered template and context (feature `record_pages`), so the
 * page contract test renders the exact contexts the controller builds.
 */
final class RecordingTwig extends Environment
{
    /** @var list<array{template: string, context: array<string, mixed>}> */
    private array $pages = [];

    public function __construct(private readonly Environment $inner)
    {
        parent::__construct($inner->getLoader());
    }

    /**
     * Forgets the recorded pages.
     */
    public function clear(): void
    {
        $this->pages = [];
    }

    /**
     * The last rendered template and context, null when nothing was rendered since {@see self::clear()}.
     *
     * @return array{template: string, context: array<string, mixed>}|null
     */
    public function last(): ?array
    {
        return $this->pages === [] ? null : $this->pages[count($this->pages) - 1];
    }

    /**
     * @param string|TemplateWrapper $name
     * @param array<string, mixed> $context
     */
    public function render($name, array $context = []): string
    {
        $this->pages[] = ['template' => $name instanceof TemplateWrapper ? $name->getTemplateName() : $name, 'context' => $context];

        return $this->inner->render($name, $context);
    }
}
