<?php

declare(strict_types=1);

namespace App\UI\Form\Type;

use App\Application\Security\LocalCaptchaService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class LocalCaptchaType extends AbstractType
{
    public function __construct(private readonly LocalCaptchaService $captcha)
    {
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $challenge = $this->captcha->create($options['captcha_scope']);
        $view->vars['value'] = $challenge['token'];
        $view->vars['captcha_enabled'] = $challenge['enabled'];
        $view->vars['captcha_salt'] = $challenge['salt'];
        $view->vars['captcha_difficulty'] = $challenge['difficulty'];
        $view->vars['captcha_expires_at'] = $challenge['expiresAt'];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'mapped' => false,
            'required' => false,
            'label' => false,
            'error_bubbling' => false,
            'captcha_scope' => null,
        ]);
        $resolver->setRequired('captcha_scope');
        $resolver->setAllowedTypes('captcha_scope', 'string');
    }

    public function getParent(): string
    {
        return HiddenType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'local_captcha';
    }
}
