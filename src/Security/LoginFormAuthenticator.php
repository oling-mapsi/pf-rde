<?php

declare(strict_types=1);

namespace App\Security;

use App\Domain\Access\Entity\User;
use App\Infrastructure\Repository\UserRepository;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

final class LoginFormAuthenticator extends AbstractLoginFormAuthenticator
{
    use TargetPathTrait;

    public const LOGIN_ROUTE = 'app_login';

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly UserRepository $userRepository,
    )
    {
    }

    public function authenticate(Request $request): Passport
    {
        $email = trim((string) $request->request->get('email', ''));
        $password = (string) $request->request->get('password', '');
        $csrfToken = (string) $request->request->get('_csrf_token', '');

        $request->getSession()->set('_security.last_username', $email);

        return new Passport(
            new UserBadge($email, function (string $userIdentifier) {
                $user = $this->userRepository->findActiveByEmail($userIdentifier);
                if ($user === null) {
                    throw new CustomUserMessageAuthenticationException('Compte inactif ou introuvable.');
                }
                if ($user->getAuthProvider() !== User::AUTH_PROVIDER_LOCAL) {
                    throw new CustomUserMessageAuthenticationException('Ce compte est géré via SSO. Utilisez le bouton de connexion Microsoft 365.');
                }

                return $user;
            }),
            new PasswordCredentials($password),
            [
                new CsrfTokenBadge('authenticate', $csrfToken),
                new RememberMeBadge(),
            ]
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        if ($targetPath = $this->getTargetPath($request->getSession(), $firewallName)) {
            if ($this->isAllowedTargetPath($targetPath, $token)) {
                return new RedirectResponse($targetPath);
            }

            $this->removeTargetPath($request->getSession(), $firewallName);
        }

        if (in_array('ROLE_AGENT', $token->getRoleNames(), true) || in_array('ROLE_MANAGER', $token->getRoleNames(), true)) {
            return new RedirectResponse($this->urlGenerator->generate('agent_dashboard'));
        }

        if (in_array('ROLE_EXTERNAL', $token->getRoleNames(), true)) {
            return new RedirectResponse($this->urlGenerator->generate('app_private_home'));
        }

        return new RedirectResponse($this->urlGenerator->generate('app_private_home'));
    }

    protected function getLoginUrl(Request $request): string
    {
        return $this->urlGenerator->generate(self::LOGIN_ROUTE);
    }

    private function isAllowedTargetPath(string $targetPath, TokenInterface $token): bool
    {
        $path = parse_url($targetPath, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return false;
        }

        $loginPath = $this->urlGenerator->generate(self::LOGIN_ROUTE);
        if ($path === $loginPath) {
            return false;
        }

        if (!str_starts_with($path, '/admin')) {
            return true;
        }

        $roles = $token->getRoleNames();
        if (in_array('ROLE_ADMIN', $roles, true)) {
            return true;
        }

        if (!in_array('ROLE_MANAGER', $roles, true)) {
            return false;
        }

        return str_starts_with($path, '/admin/agent-request')
            || str_starts_with($path, '/admin/external-resource-request')
            || str_starts_with($path, '/admin/demandes-cartes/pieces-jointes')
            || str_starts_with($path, '/admin/demandes/reponses/fichiers')
            || str_starts_with($path, '/admin/demandes/statistiques');
    }

}
