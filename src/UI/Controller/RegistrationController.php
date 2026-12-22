<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Application\Access\Service\SireneSiretVerifier;
use App\Application\Common\Service\FormSubmissionGuardService;
use App\Application\Common\Service\SubmissionConfirmationStore;
use App\Application\Notification\MailNotificationService;
use App\Domain\Access\Entity\Role;
use App\Domain\Access\Entity\User;
use App\Domain\Notification\Entity\MailNotification;
use App\Infrastructure\Repository\RoleRepository;
use App\Infrastructure\Repository\UserRepository;
use App\UI\Form\ExternalUserRegistrationType;
use App\UI\Form\Model\ExternalUserRegistrationData;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    private const PRIVACY_NOTICE_VERSION = 'external-registration-v2';

    #[Route('/inscription', name: 'app_register_external', methods: ['GET', 'POST'])]
    public function registerExternal(
        Request $request,
        UserRepository $userRepository,
        RoleRepository $roleRepository,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager,
        SireneSiretVerifier $sireneSiretVerifier,
        FormSubmissionGuardService $submissionGuard,
        SubmissionConfirmationStore $confirmationStore,
        MailNotificationService $notificationService,
    ): Response {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_private_home');
        }

        $scope = 'external_registration';
        $data = new ExternalUserRegistrationData();
        $form = $this->createForm(ExternalUserRegistrationType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($userRepository->findOneBy(['email' => strtolower(trim($data->email))]) instanceof User) {
                $existingClaim = $submissionGuard->find($scope, $submissionGuard->token($form));
                if ($existingClaim?->completed) {
                    $confirmationStore->put(
                        $request,
                        $scope,
                        $this->registrationConfirmation($existingClaim->resultReference === 'email_accepted')
                    );

                    return $this->redirectToRoute('app_register_external');
                }
                $form->get('email')->addError(new FormError('Un compte existe déjà avec cet email.'));
            } else {
                $isProfessional = $data->accountType === ExternalUserRegistrationData::ACCOUNT_TYPE_PROFESSIONAL;
                $normalizedSiret = null;
                if ($isProfessional) {
                    $siretValidation = $sireneSiretVerifier->validate($data->companySiret);
                    if (!$siretValidation->valid) {
                        $form->get('companySiret')->addError(new FormError($siretValidation->errorMessage ?? 'SIRET invalide.'));

                        return $this->renderRegistration($form->createView(), null);
                    }
                    $normalizedSiret = $siretValidation->normalizedSiret;
                    $data->organizationName = $siretValidation->companyName ?? trim($data->organizationName);
                    if ($data->organizationName === '') {
                        $form->get('organizationName')->addError(new FormError(
                            'Le nom de la société n’a pas pu être récupéré. Renseignez-le manuellement.'
                        ));

                        return $this->renderRegistration($form->createView(), null);
                    }
                    if ($siretValidation->postalAddress !== null) {
                        $data->postalAddress = $siretValidation->postalAddress;
                    }
                } else {
                    $data->organizationName = '';
                    $data->companySiret = '';
                    $data->websiteUrl = null;
                }

                $token = $submissionGuard->token($form);
                $claim = $submissionGuard->claim($scope, $token);
                if (!$claim->acquired && !$claim->completed) {
                    $this->addFlash('info', 'Votre inscription est déjà en cours d’enregistrement.');

                    return $this->redirectToRoute('app_register_external');
                }
                if (!$claim->acquired) {
                    $confirmationStore->put(
                        $request,
                        $scope,
                        $this->registrationConfirmation($claim->resultReference === 'email_accepted')
                    );

                    return $this->redirectToRoute('app_register_external');
                }

                try {
                    $roleExternal = $roleRepository->findOneBy(['code' => 'ROLE_EXTERNAL']);
                    if (!$roleExternal instanceof Role) {
                        $roleExternal = (new Role('Externe enregistré', 'ROLE_EXTERNAL'))
                            ->setDescription('Accès à l’espace privé des comptes externes');
                        $entityManager->persist($roleExternal);
                    }

                    $displayName = trim(sprintf('%s %s', $data->firstName, $data->lastName));
                    $user = (new User())
                        ->setEmail($data->email)
                        ->setUserType($isProfessional ? User::TYPE_EXTERNAL : User::TYPE_EXTERNAL_USAGER)
                        ->setFirstName($data->firstName)
                        ->setLastName($data->lastName)
                        ->setOrganizationName($isProfessional ? $data->organizationName : null)
                        ->setCompanySiret($normalizedSiret)
                        ->setWebsiteUrl($isProfessional ? $data->websiteUrl : null)
                        ->setPostalAddress($isProfessional ? $data->postalAddress : $data->postalCode)
                        ->setAccountRequestReason($data->accountRequestReason)
                        ->setPrivacyNoticeAcceptedAt(new \DateTimeImmutable())
                        ->setPrivacyNoticeVersion(self::PRIVACY_NOTICE_VERSION)
                        ->setDisplayName($displayName !== '' ? $displayName : strtolower(trim($data->email)))
                        ->setAuthProvider(User::AUTH_PROVIDER_LOCAL)
                        ->setIsActive(false)
                        ->setEmailVerificationTokenHash(null)
                        ->setEmailVerificationTokenExpiresAt(null)
                        ->setEmailVerifiedAt(null)
                        ->addRole($roleExternal);
                    $user->setPassword($passwordHasher->hashPassword($user, $data->password));
                    $entityManager->persist($user);
                    $notifications = $notificationService->queueRegistration($user);
                    $activationNotification = $notifications[0];
                    $entityManager->flush();
                    $notificationService->dispatch($notifications);
                    $emailAccepted = $activationNotification->getStatus() === MailNotification::STATUS_ACCEPTED;
                    $confirmation = $this->registrationConfirmation($emailAccepted);
                    $confirmationStore->put($request, $scope, $confirmation);
                    $submissionGuard->complete($scope, $token, $emailAccepted ? 'email_accepted' : 'email_failed');
                } catch (\Throwable $exception) {
                    $submissionGuard->release($scope, $token);
                    throw $exception;
                }

                return $this->redirectToRoute('app_register_external');
            }
        }

        return $this->renderRegistration(
            $form->createView(),
            $confirmationStore->get($request, $scope)
        );
    }

    #[Route('/inscription/siret', name: 'app_register_external_siret_lookup', methods: ['GET'])]
    public function lookupSiret(Request $request, SireneSiretVerifier $sireneSiretVerifier): JsonResponse
    {
        $validation = $sireneSiretVerifier->validate((string) $request->query->get('siret', ''));
        if (!$validation->valid) {
            return $this->json([
                'ok' => false,
                'message' => $validation->errorMessage ?? 'SIRET invalide.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json([
            'ok' => true,
            'siret' => $validation->normalizedSiret,
            'organizationName' => $validation->companyName,
            'postalAddress' => $validation->postalAddress,
        ]);
    }

    #[Route('/inscription/confirmation/{token}', name: 'app_register_external_confirm', methods: ['GET'])]
    public function confirmEmail(string $token, UserRepository $userRepository, EntityManagerInterface $entityManager): Response
    {
        $token = trim($token);
        if ($token === '') {
            $this->addFlash('error', 'Lien de confirmation invalide.');

            return $this->redirectToRoute('app_login');
        }

        $user = $userRepository->findOneByEmailVerificationTokenHash(hash('sha256', $token));
        if (!$user instanceof User) {
            $this->addFlash('error', 'Le lien de confirmation est invalide ou a expiré.');

            return $this->redirectToRoute('app_login');
        }
        $expiresAt = $user->getEmailVerificationTokenExpiresAt();
        if ($expiresAt === null || $expiresAt <= new \DateTimeImmutable()) {
            $user->setEmailVerificationTokenHash(null)->setEmailVerificationTokenExpiresAt(null);
            $entityManager->flush();
            $this->addFlash('error', 'Le lien de confirmation a expiré. Demandez un nouveau lien.');

            return $this->redirectToRoute('app_activation_resend');
        }
        if ($user->isEmailVerified()) {
            $this->addFlash('info', 'Votre email est déjà confirmé. Vous pouvez vous connecter.');

            return $this->redirectToRoute('app_login');
        }

        $user
            ->setEmailVerifiedAt(new \DateTimeImmutable())
            ->setEmailVerificationTokenHash(null)
            ->setEmailVerificationTokenExpiresAt(null)
            ->setIsActive(true);
        $entityManager->flush();
        $this->addFlash('success', 'Votre compte est maintenant activé. Vous pouvez vous connecter.');

        return $this->redirectToRoute('app_login');
    }

    private function renderRegistration(FormView $form, ?array $confirmation): Response
    {
        return $this->render('security/register_external.html.twig', [
            'form' => $form,
            'confirmation' => $confirmation,
        ]);
    }

    /** @return array<string, string|null> */
    private function registrationConfirmation(bool $emailAccepted): array
    {
        return [
            'title' => 'Votre compte a été créé',
            'message' => $emailAccepted
                ? 'Votre compte reste inactif tant que vous n’avez pas utilisé le lien d’activation accepté par le service d’envoi.'
                : 'Votre compte reste inactif et le message d’activation n’a pas été accepté par le service d’envoi.',
            'reference' => null,
            'nextStep' => $emailAccepted
                ? 'Consultez votre messagerie pour activer le compte avant de vous connecter. La remise finale dépend du serveur destinataire.'
                : 'Contactez le support afin de demander l’activation du compte.',
            'returnUrl' => $emailAccepted ? $this->generateUrl('app_login') : $this->generateUrl('app_contact'),
            'returnLabel' => $emailAccepted ? 'Aller à la connexion' : 'Contacter le support',
            'newUrl' => null,
            'newLabel' => null,
        ];
    }
}
