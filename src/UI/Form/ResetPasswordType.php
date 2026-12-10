<?php

declare(strict_types=1);

namespace App\UI\Form;

use App\UI\Form\Model\ResetPasswordData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class ResetPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $minimum = max(8, (int) $options['password_min_length']);
        $builder->add('newPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'empty_data' => '',
            'invalid_message' => 'Les deux mots de passe ne correspondent pas.',
            'first_options' => ['label' => 'Nouveau mot de passe', 'attr' => ['autocomplete' => 'new-password', 'minlength' => $minimum]],
            'second_options' => ['label' => 'Confirmer le nouveau mot de passe', 'attr' => ['autocomplete' => 'new-password', 'minlength' => $minimum]],
            'constraints' => [
                new Assert\NotBlank(),
                new Assert\Length(min: $minimum, max: 4096, minMessage: sprintf('Le mot de passe doit contenir au moins %d caractères.', $minimum)),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ResetPasswordData::class, 'password_min_length' => 12]);
        $resolver->setAllowedTypes('password_min_length', 'int');
    }
}
