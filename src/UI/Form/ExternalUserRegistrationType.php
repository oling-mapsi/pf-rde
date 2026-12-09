<?php

declare(strict_types=1);

namespace App\UI\Form;

use App\UI\Form\Model\ExternalUserRegistrationData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class ExternalUserRegistrationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, [
                'label' => 'Prénom',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(max: 120),
                ],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'Nom',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(max: 120),
                ],
            ])
            ->add('organizationName', TextType::class, [
                'label' => 'Société',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(max: 180),
                ],
            ])
            ->add('companySiret', TextType::class, [
                'label' => 'SIRET',
                'help' => '14 chiffres. Vérifié automatiquement dans la base SIRENE.',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Regex(pattern: '/^\d{14}$/', message: 'Le SIRET doit contenir exactement 14 chiffres.'),
                ],
            ])
            ->add('websiteUrl', TextType::class, [
                'label' => 'Site web (optionnel)',
                'required' => false,
                'constraints' => [
                    new Assert\Length(max: 512),
                    new Assert\Url(protocols: ['http', 'https'], requireTld: false),
                ],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Email(),
                ],
            ])
            ->add('postalAddress', TextareaType::class, [
                'label' => 'Adresse',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(max: 255),
                ],
            ])
            ->add('accountRequestReason', TextareaType::class, [
                'label' => 'Pourquoi souhaitez-vous créer ce compte ?',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(min: 20, max: 2000),
                ],
            ])
            ->add('password', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => 'Les mots de passe ne correspondent pas.',
                'first_options' => [
                    'label' => 'Mot de passe',
                ],
                'second_options' => [
                    'label' => 'Confirmer le mot de passe',
                ],
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(min: 12, max: 4096),
                ],
            ])
            ->add('privacyNoticeAccepted', CheckboxType::class, [
                'label' => "J’ai pris connaissance des informations relatives au traitement de mes données personnelles.",
                'help' => "Finalité : créer, activer, administrer et sécuriser votre compte professionnel, vérifier votre structure et vous permettre d’accéder aux services privés du portail.<br>Données traitées : identité, coordonnées, organisme, SIRET, adresse, motif de création du compte et données de connexion.<br>Durée de conservation : pendant la durée d’utilisation du compte, puis au maximum 3 ans après sa fermeture ou sa désactivation, sous réserve des obligations légales applicables.<br>Destinataires : seuls les services et agents habilités de Routes de Guadeloupe ainsi que les prestataires techniques autorisés, dans la limite de leurs missions.<br>Droits : accès, rectification, effacement, limitation, opposition et réclamation auprès de la CNIL, dans les conditions prévues par la réglementation applicable.<br>Contact DPO : via le <a href=\"/contact\">formulaire de contact</a> en précisant « DPO » dans l’objet, et informations complémentaires dans la <a href=\"/politique-confidentialite\">politique de confidentialité</a>.",
                'help_html' => true,
                'row_attr' => [
                    'class' => 'form-row--consent',
                ],
                'constraints' => [
                    new Assert\IsTrue(message: 'Vous devez prendre connaissance de ces informations pour créer le compte.'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ExternalUserRegistrationData::class,
            'csrf_protection' => true,
        ]);
    }
}
