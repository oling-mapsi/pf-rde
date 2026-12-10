<?php

declare(strict_types=1);

namespace App\UI\EventSubscriber;

use App\Application\Security\PersistentRateLimiter;
use App\Application\Security\SecurityConfigurationService;
use App\Domain\Access\Entity\User;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class SecurityRateLimitSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly PersistentRateLimiter $limiter,
        private readonly SecurityConfigurationService $configuration,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => [
            ['onLoginRequest', 12],
            ['onKernelRequest', 0],
        ]];
    }

    public function onLoginRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if ($event->isMainRequest() && $request->isMethod('POST') && $request->attributes->getString('_route') === 'app_login') {
            $this->applyLimit($event, 'login');
        }
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->isMethod('POST')) {
            return;
        }
        $route = (string) $request->attributes->get('_route');
        if ($route === 'app_login') {
            return;
        }
        $scope = $this->scope($route);
        if ($scope === null) {
            return;
        }

        $this->applyLimit($event, $scope);
    }

    private function applyLimit(RequestEvent $event, string $scope): void
    {
        $request = $event->getRequest();
        $route = $request->attributes->getString('_route');

        $limit = $this->configuration->limit($scope);
        $window = $this->configuration->rateLimitWindowSeconds();
        $primary = $this->limiter->consume($scope, $this->primaryIdentifier($route, $request), $limit, $window);
        $network = $this->limiter->consume(
            $scope.'_network',
            $request->getClientIp() ?: 'unknown',
            max(50, $limit * 10),
            $window,
        );
        if ($primary->allowed && $network->allowed) {
            return;
        }

        $retryAfter = max($primary->retryAfter, $network->retryAfter);
        $message = 'Trop de tentatives ont été effectuées. Réessayez dans quelques minutes.';
        if ($request->isXmlHttpRequest()) {
            $response = new JsonResponse(['ok' => false, 'errors' => [$message]], 429);
        } else {
            $request->getSession()->getFlashBag()->add('error', $message);
            $response = new RedirectResponse($this->urlGenerator->generate($route), 303);
        }
        $response->headers->set('Retry-After', (string) $retryAfter);
        $event->setResponse($response);
    }

    private function scope(string $route): ?string
    {
        return match ($route) {
            'app_contact' => 'contact',
            'app_resource_request_public' => $this->tokenStorage->getToken()?->getUser() instanceof User
                ? 'authenticated_request'
                : 'public_request',
            'extranet_request_new', 'agent_request_new' => 'authenticated_request',
            'app_register_external' => 'registration',
            'app_activation_resend', 'app_password_reset_request' => 'account_action',
            'app_login' => 'login',
            default => null,
        };
    }

    private function primaryIdentifier(string $route, Request $request): string
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        if ($user instanceof User) {
            return 'user:'.(string) $user->getUuid();
        }
        $payload = $request->request->all();
        $email = match ($route) {
            'app_login' => $payload['email'] ?? '',
            'app_contact' => $payload['contact_message']['email'] ?? '',
            'app_resource_request_public' => $payload['external_resource_request_submission']['email'] ?? '',
            'app_register_external' => $payload['external_user_registration']['email'] ?? '',
            'app_activation_resend' => $payload['activation_resend']['email'] ?? '',
            'app_password_reset_request' => $payload['password_reset_request']['email'] ?? '',
            default => '',
        };
        $email = strtolower(trim(is_string($email) ? $email : ''));
        if ($email !== '') {
            return 'email:'.$email;
        }
        $session = $request->getSession();
        if (!$session->isStarted()) {
            $session->start();
        }

        return 'session:'.hash('sha256', $session->getId());
    }
}
