<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Application\Common\Service\FormSubmissionGuardService;
use App\Application\Common\Service\SubmissionConfirmationStore;
use App\Application\Notification\MailNotificationService;
use App\Domain\Access\Entity\User;
use App\Infrastructure\Logging\AuditLogger;
use App\Infrastructure\Repository\UserRepository;
use App\UI\Form\ActivationResendType;
use App\UI\Form\Model\AccountEmailData;
use App\UI\Form\Model\ResetPasswordData;
use App\UI\Form\PasswordResetRequestType;
use App\UI\Form\ResetPasswordType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

final class AccountRecoveryController extends AbstractController
{
    public function __construct(
        #[Autowire('%app.security.password_min_length%')]
        private readonly int $passwordMinLength,
    ) {
    }

    #[Route('/mot-de-passe-oublie', name: 'app_password_reset_request', methods: ['GET', 'POST'])]
    public function requestPasswordReset(
        Request $request,
        UserRepository $users,
        EntityManagerInterface $entityManager,
        MailNotificationService $notifications,
        FormSubmissionGuardService $submissionGuard,
        SubmissionConfirmationStore $confirmationStore,
    ): Response {
        return $this->handleEmailAction(
            request: $request,
            formType: PasswordResetRequestType::class,
            scope: 'password_reset_request',
            title: 'Mot de passe oublié',
            introduction: 'Saisissez l’adresse email de votre compte externe.',
            submitLabel: 'Recevoir un lien de récupération',
            users: $users,
            entityManager: $entityManager,
            notifications: $notifications,
            submissionGuard: $submissionGuard,
            confirmationStore: $confirmationStore,
            activation: false,
        );
    }

    #[Route('/inscription/renvoyer-activation', name: 'app_activation_resend', methods: ['GET', 'POST'])]
    public function resendActivation(
        Request $request,
        UserRepository $users,
        EntityManagerInterface $entityManager,
        MailNotificationService $notifications,
        FormSubmissionGuardService $submissionGuard,
        SubmissionConfirmationStore $confirmationStore,
    ): Response {
        return $this->handleEmailAction(
            request: $request,
            formType: ActivationResendType::class,
            scope: 'activation_resend',
            title: 'Renvoyer le lien d’activation',
            introduction: 'Saisissez l’adresse email utilisée lors de votre inscription.',
            submitLabel: 'Demander un nouveau lien',
            users: $users,
            entityManager: $entityManager,
            notifications: $notifications,
            submissionGuard: $submissionGuard,
            confirmationStore: $confirmationStore,
            activation: true,
        );
    }

    #[Route('/mot-de-passe/reinitialiser/{token}', name: 'app_password_reset', methods: ['GET', 'POST'])]
    public function resetPassword(
        string $token,
        Request $request,
        UserRepository $users,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        AuditLogger $auditLogger,
    ): Response {
        $user = preg_match('/^[a-f0-9]{64}$/', $token) === 1
            ? $users->findOneByPasswordResetTokenHash(hash('sha256', $token))
            : null;
        $now = new \DateTimeImmutable();
        if (!$user instanceof User || !$this->isLocalAccount($user) || $user->getPasswordResetTokenExpiresAt() === null || $user->getPasswordResetTokenExpiresAt() <= $now) {
            if ($user instanceof User) {
                $user->setPasswordResetTokenHash(null)->setPasswordResetTokenExpiresAt(null);
                $entityManager->flush();
            }
            $this->addFlash('error', 'Ce lien de récupération est invalide, expiré ou déjà utilisé.');

            return $this->redirectToRoute('app_password_reset_request');
        }

        $data = new ResetPasswordData();
        $form = $this->createForm(ResetPasswordType::class, $data, [
            'password_min_length' => $this->passwordMinLength,
            'action' => $this->generateUrl('app_password_reset', ['token' => $token]),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $user
                ->setPassword($passwordHasher->hashPassword($user, $data->newPassword))
                ->setPasswordResetTokenHash(null)
                ->setPasswordResetTokenExpiresAt(null);
            $entityManager->flush();
            $auditLogger->log(
                action: 'user.password_reset',
                resourceType: 'user',
                resourceIdentifier: (string) $user->getUuid(),
                actor: $user,
                ipAddress: $request->getClientIp(),
                userAgent: $request->headers->get('User-Agent'),
                sensitive: true,
                flush: true,
            );
            $request->getSession()->migrate(true);
            $this->addFlash('success', 'Votre mot de passe a été modifié. Vous pouvez vous connecter.');

            return $this->redirectToRoute('app_login');
        }

        return $this->render('security/reset_password.html.twig', [
            'form' => $form,
            'passwordMinLength' => max(8, $this->passwordMinLength),
        ]);
    }

    /** @param class-string $formType */
    private function handleEmailAction(
        Request $request,
        string $formType,
        string $scope,
        string $title,
        string $introduction,
        string $submitLabel,
        UserRepository $users,
        EntityManagerInterface $entityManager,
        MailNotificationService $notifications,
        FormSubmissionGuardService $submissionGuard,
        SubmissionConfirmationStore $confirmationStore,
        bool $activation,
    ): Response {
        $data = new AccountEmailData();
        $form = $this->createForm($formType, $data);
        $form->handleRequest($request);
        $confirmation = $this->genericConfirmation($activation);

        if ($form->isSubmitted() && $form->isValid()) {
            $submissionToken = $submissionGuard->token($form);
            $claim = $submissionGuard->claim($scope, $submissionToken);
            if (!$claim->acquired && !$claim->completed) {
                $this->addFlash('info', 'Votre demande est déjà en cours de traitement.');

                return $this->redirectToRoute($request->attributes->getString('_route'));
            }
            if ($claim->acquired) {
                try {
                    $user = $users->findOneBy(['email' => strtolower(trim($data->email))]);
                    if ($user instanceof User && $this->isEligible($user, $activation)) {
                        if ($activation) {
                            $user->setEmailVerificationTokenHash(null)->setEmailVerificationTokenExpiresAt(null);
                            $queued = [$notifications->queueActivation($user, $submissionToken)];
                        } else {
                            $user->setPasswordResetTokenHash(null)->setPasswordResetTokenExpiresAt(null);
                            $queued = [$notifications->queuePasswordReset($user, $submissionToken)];
                        }
                        $entityManager->flush();
                        $notifications->dispatch($queued);
                    }
                    $submissionGuard->complete($scope, $submissionToken, 'accepted');
                } catch (\Throwable $exception) {
                    $submissionGuard->release($scope, $submissionToken);
                    throw $exception;
                }
            }
            $confirmationStore->put($request, $scope, $confirmation);

            return $this->redirectToRoute($request->attributes->getString('_route'));
        }

        return $this->render('security/account_email_action.html.twig', [
            'form' => $form,
            'title' => $title,
            'introduction' => $introduction,
            'submitLabel' => $submitLabel,
            'confirmation' => $confirmationStore->get($request, $scope),
        ]);
    }

    private function isEligible(User $user, bool $activation): bool
    {
        if (!$this->isLocalAccount($user)) {
            return false;
        }

        return $activation
            ? !$user->isActive() && !$user->isEmailVerified()
            : $user->isActive();
    }

    private function isLocalAccount(User $user): bool
    {
        return $user->getAuthProvider() === User::AUTH_PROVIDER_LOCAL
            && in_array($user->getUserType(), [User::TYPE_EXTERNAL, User::TYPE_EXTERNAL_USAGER, User::TYPE_ADMIN_EXTERNAL], true);
    }

    /** @return array<string, string|null> */
    private function genericConfirmation(bool $activation): array
    {
        return [
            'title' => 'Votre demande a bien été prise en compte',
            'message' => $activation
                ? 'Si un compte inactif correspond à cette adresse, un nouveau lien d’activation sera envoyé.'
                : 'Si un compte local éligible correspond à cette adresse, un lien de récupération sera envoyé.',
            'reference' => null,
            'nextStep' => 'Consultez votre messagerie et vos courriers indésirables.',
            'returnUrl' => $this->generateUrl('app_login'),
            'returnLabel' => 'Retour à la connexion',
            'newUrl' => null,
            'newLabel' => null,
        ];
    }
}
