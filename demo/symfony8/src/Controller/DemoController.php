<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\LoginType;
use App\Poll\DemoPlans;
use App\Poll\DemoVoterDirectory;
use LogicException;
use Nowo\UiKitBundle\View\AuthPage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * Demo pages: the overview (plans, profiles, console commands), one host page per plan that embeds PollKit's
 * <twig:NowoPollKit:SubjectPolls> component, and the form login. The poll pages themselves are the bundle's (/polls).
 */
final class DemoController extends AbstractController
{
    /**
     * Builds the controller.
     */
    public function __construct(private readonly DemoPlans $plans)
    {
    }

    #[Route('/', name: 'demo_home', methods: ['GET'])]
    public function home(Request $request): Response
    {
        return $this->render('demo/home.html.twig', [
            'plans'    => $this->plans->all(),
            'kind'     => DemoPlans::KIND,
            'profiles' => DemoVoterDirectory::NAMES,
            'worker'   => $request->server->has('FRANKENPHP_WORKER'),
        ]);
    }

    #[Route('/plans/{id}', name: 'demo_plan', requirements: ['id' => '[a-z0-9-]{1,64}'], methods: ['GET'])]
    public function plan(string $id): Response
    {
        $plan = $this->plans->find($id);
        if ($plan === null) {
            throw new NotFoundHttpException('Unknown plan.');
        }

        return $this->render('demo/plan.html.twig', [
            'id'      => $id,
            'plan'    => $plan,
            'kind'    => DemoPlans::KIND,
            'subject' => $this->plans->subject($id)->key(),
        ]);
    }

    #[Route('/login', name: 'demo_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $auth): Response
    {
        $form  = $this->createForm(LoginType::class, null, [
            'action'        => $this->generateUrl('demo_login'),
            'last_username' => $auth->getLastUsername(),
            'target_path'   => $this->generateUrl('demo_home'),
        ]);
        $error = $auth->getLastAuthenticationError();

        return $this->render('@NowoUiKit/page/auth.html.twig', ['page' => new AuthPage(
            'Sign in',
            $form->createView(),
            'Demo users: organiser (ROLE_ADMIN: creates and manages polls), member and member2 (ROLE_USER: vote). Password "demo".',
            'Poll Kit demo',
            $error !== null ? 'The username or password is incorrect.' : null,
            'Sign in',
            formAttributes: ['data-turbo' => 'false', 'data-testid' => 'login-form'],
            documentTitle: 'Sign in',
        )], new Response(status: $error !== null ? 401 : 200));
    }

    #[Route('/logout', name: 'demo_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new LogicException('Handled by the firewall.');
    }
}
