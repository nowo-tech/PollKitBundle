<?php

declare(strict_types=1);

namespace Nowo\PollKitBundle\Tests\Integration\Kernel;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * A host page that embeds the Twig functions and components (tests only): `?poll=<id>` renders one poll, else the
 * subject's polls; `?component=1` uses the UX components.
 */
final class HostPageController
{
    public function __construct(private readonly Environment $twig)
    {
    }

    public function __invoke(Request $request, string $kind, string $id): Response
    {
        $template = $this->twig->createTemplate(<<<'TWIG'
            <main><span id="can-create">{{ is_granted('POLL_CREATE', nowo_poll_kit_permission(subject)) ? 'yes' : 'no' }}</span>{% if component %}{% if poll %}<twig:NowoPollKit:Poll subject="{{ subject }}" poll="{{ poll }}" />{% else %}<twig:NowoPollKit:SubjectPolls subject="{{ subject }}" :limit="3" />{% endif %}{% elseif poll %}{{ nowo_poll_kit_poll(subject, poll) }}{% else %}{{ nowo_poll_kit_subject_polls(subject) }}{% endif %}</main>
            TWIG);

        return new Response($template->render([
            'subject'   => $kind . ':' . $id,
            'poll'      => $request->query->get('poll'),
            'component' => $request->query->has('component'),
        ]));
    }
}
