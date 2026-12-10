<?php

declare(strict_types=1);

namespace App\UI\Form;

use App\Domain\Security\Entity\SecuritySettings;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class SecuritySettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $positiveLimit = [new Assert\Range(min: 1, max: 1000)];
        $builder
            ->add('captchaEnabled', CheckboxType::class, ['label' => 'Activer le CAPTCHA local', 'required' => false])
            ->add('rateLimitEnabled', CheckboxType::class, ['label' => 'Activer la limitation de fréquence', 'required' => false])
            ->add('captchaTtlSeconds', IntegerType::class, ['label' => 'Validité d’un challenge (secondes)', 'constraints' => [new Assert\Range(min: 60, max: 3600)]])
            ->add('rateLimitWindowMinutes', IntegerType::class, ['label' => 'Fenêtre de limitation (minutes)', 'constraints' => [new Assert\Range(min: 1, max: 1440)]])
            ->add('contactLimit', IntegerType::class, ['label' => 'Contacts par fenêtre', 'constraints' => $positiveLimit])
            ->add('publicRequestLimit', IntegerType::class, ['label' => 'Demandes publiques par fenêtre', 'constraints' => $positiveLimit])
            ->add('authenticatedRequestLimit', IntegerType::class, ['label' => 'Demandes authentifiées par fenêtre', 'constraints' => $positiveLimit])
            ->add('registrationLimit', IntegerType::class, ['label' => 'Inscriptions par fenêtre', 'constraints' => $positiveLimit])
            ->add('accountActionLimit', IntegerType::class, ['label' => 'Renvois et récupérations par fenêtre', 'constraints' => $positiveLimit])
            ->add('loginLimit', IntegerType::class, ['label' => 'Tentatives de connexion par fenêtre', 'constraints' => $positiveLimit])
            ->add('activationTtlHours', IntegerType::class, ['label' => 'Validité du lien d’activation (heures)', 'constraints' => [new Assert\Range(min: 1, max: 168)]])
            ->add('passwordResetTtlMinutes', IntegerType::class, ['label' => 'Validité du lien de récupération (minutes)', 'constraints' => [new Assert\Range(min: 15, max: 1440)]])
            ->add('publicDeliveryTtlHours', IntegerType::class, ['label' => 'Validité du lien de remise publique (heures)', 'constraints' => [new Assert\Range(min: 1, max: 720)]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SecuritySettings::class, 'csrf_protection' => true]);
    }
}
