<?php

declare(strict_types=1);

namespace App\UI\Controller\Admin;

use App\Application\Security\SecurityConfigurationService;
use App\Domain\Access\Entity\User;
use App\Infrastructure\Logging\AuditLogger;
use App\UI\Form\SecuritySettingsType;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class SecuritySettingsController extends AbstractController
{
    #[Route('/admin/parametres/securite-formulaires', name: 'admin_security_settings', methods: ['GET', 'POST'])]
    public function __invoke(
        Request $request,
        SecurityConfigurationService $configuration,
        EntityManagerInterface $entityManager,
        AdminUrlGenerator $adminUrlGenerator,
        AuditLogger $auditLogger,
    ): Response {
        if ($request->isMethod('GET') && !$request->query->has('routeName')) {
            return $this->redirect($this->settingsUrl($adminUrlGenerator));
        }

        $settings = $configuration->settings();
        $form = $this->createForm(SecuritySettingsType::class, $settings, [
            'action' => $this->settingsUrl($adminUrlGenerator),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($settings->getId() === null) {
                $entityManager->persist($settings);
            }
            $auditLogger->log(
                action: 'security.settings.updated',
                resourceType: 'security_settings',
                resourceIdentifier: (string) $settings->getUuid(),
                actor: $this->getUser() instanceof User ? $this->getUser() : null,
                context: ['captcha_effective' => $configuration->isCaptchaEnabled($settings), 'rate_limit_effective' => $configuration->isRateLimitEnabled($settings)],
            );
            $entityManager->flush();
            $this->addFlash('success', 'Les paramètres de sécurité ont été enregistrés.');

            return $this->redirect($this->settingsUrl($adminUrlGenerator));
        }

        return $this->render('admin/security_settings.html.twig', [
            'settingsForm' => $form,
            'effective' => $configuration->effectiveConfiguration($settings),
        ]);
    }

    private function settingsUrl(AdminUrlGenerator $generator): string
    {
        return $generator->unsetAll()->setRoute('admin_security_settings')->generateUrl();
    }
}
