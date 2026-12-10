<?php

declare(strict_types=1);

namespace App\UI\Form\Extension;

use App\Application\Common\Service\FormSubmissionGuardService;
use App\Application\Security\LocalCaptchaService;
use App\UI\Form\ActivationResendType;
use App\UI\Form\AgentRequestRichSubmissionType;
use App\UI\Form\ContactMessageType;
use App\UI\Form\ExternalResourceRequestSubmissionType;
use App\UI\Form\ExternalUserRegistrationType;
use App\UI\Form\PasswordResetRequestType;
use App\UI\Form\Type\LocalCaptchaType;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;

final class CaptchaSubmissionTypeExtension extends AbstractTypeExtension
{
    public function __construct(private readonly LocalCaptchaService $captcha)
    {
    }

    public static function getExtendedTypes(): iterable
    {
        return [
            ContactMessageType::class,
            ExternalResourceRequestSubmissionType::class,
            AgentRequestRichSubmissionType::class,
            ExternalUserRegistrationType::class,
            ActivationResendType::class,
            PasswordResetRequestType::class,
        ];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $type = $builder->getType()->getInnerType()::class;
        $scope = match ($type) {
            ContactMessageType::class => 'contact',
            ExternalResourceRequestSubmissionType::class => ($options['submission_context'] ?? 'public') === 'public'
                ? 'public_request'
                : 'partner_request',
            AgentRequestRichSubmissionType::class => 'agent_request',
            ExternalUserRegistrationType::class => 'registration',
            ActivationResendType::class => 'activation_resend',
            PasswordResetRequestType::class => 'password_reset',
            default => throw new \LogicException('Formulaire CAPTCHA non pris en charge.'),
        };
        $builder->add('captcha', LocalCaptchaType::class, ['captcha_scope' => $scope]);
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($scope): void {
            $form = $event->getForm();
            $submissionToken = $form->has(FormSubmissionGuardService::FIELD_NAME)
                ? (string) $form->get(FormSubmissionGuardService::FIELD_NAME)->getData()
                : null;
            $error = $this->captcha->validate($scope, $form->get('captcha')->getData(), $submissionToken);
            if ($error !== null) {
                $form->get('captcha')->addError(new FormError($error));
            }
        });
    }
}
