<?php

declare(strict_types=1);

namespace App\UI\Form\Extension;

use App\Application\Common\Service\FormSubmissionGuardService;
use App\UI\Form\AgentRequestRichSubmissionType;
use App\UI\Form\ActivationResendType;
use App\UI\Form\ChangePasswordType;
use App\UI\Form\ContactMessageType;
use App\UI\Form\ExternalResourceRequestSubmissionType;
use App\UI\Form\ExternalUserRegistrationType;
use App\UI\Form\PasswordResetRequestType;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

final class IdempotentSubmissionTypeExtension extends AbstractTypeExtension
{
    public static function getExtendedTypes(): iterable
    {
        return [
            ContactMessageType::class,
            ExternalResourceRequestSubmissionType::class,
            AgentRequestRichSubmissionType::class,
            ExternalUserRegistrationType::class,
            ChangePasswordType::class,
            ActivationResendType::class,
            PasswordResetRequestType::class,
        ];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add(FormSubmissionGuardService::FIELD_NAME, HiddenType::class, [
            'mapped' => false,
            'data' => Uuid::v7()->toRfc4122(),
            'constraints' => [new Assert\NotBlank(), new Assert\Uuid()],
        ]);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $controllers = trim((string) ($view->vars['attr']['data-controller'] ?? ''));
        $actions = trim((string) ($view->vars['attr']['data-action'] ?? ''));
        $view->vars['attr']['data-controller'] = trim($controllers.' submission-protection');
        $view->vars['attr']['data-action'] = trim($actions.' submit->submission-protection#submit');
    }
}
