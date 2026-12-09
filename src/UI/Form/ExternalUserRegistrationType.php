<?php

declare(strict_types=1);

namespace App\UI\Form;

use App\UI\Form\Model\ExternalUserRegistrationData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class ExternalUserRegistrationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('accountType', ChoiceType::class, [
                'label' => 'Vous créez ce compte en tant que',
                'choices' => [
                    'Professionnel' => ExternalUserRegistrationData::ACCOUNT_TYPE_PROFESSIONAL,
                    'Usager' => ExternalUserRegistrationData::ACCOUNT_TYPE_USAGER,
                ],
                'expanded' => true,
                'placeholder' => false,
                'row_attr' => [
                    'class' => 'registration-account-type',
                ],
                'choice_attr' => static fn (): array => [
                    'data-external-registration-target' => 'accountType',
                    'data-action' => 'external-registration#refresh',
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'Choisissez Professionnel ou Usager.'),
                ],
            ])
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
                'label' => 'Société / organisme',
                'required' => false,
                'empty_data' => '',
                'help' => 'Renseigné automatiquement après vérification du SIRET.',
                'constraints' => [
                    new Assert\Length(max: 180),
                ],
                'attr' => [
                    'data-external-registration-target' => 'organizationName',
                ],
            ])
            ->add('companySiret', TextType::class, [
                'label' => 'SIRET',
                'required' => false,
                'empty_data' => '',
                'help' => 'Saisissez les 14 chiffres : les informations de la société seront récupérées dans SIRENE.',
                'attr' => [
                    'inputmode' => 'numeric',
                    'autocomplete' => 'off',
                    'maxlength' => 14,
                    'data-external-registration-target' => 'siret',
                    'data-action' => 'input->external-registration#scheduleLookup',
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
                'attr' => [
                    'data-external-registration-target' => 'postalAddress',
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
                'help' => "Finalité : créer, activer, administrer et sécuriser votre compte externe et vous permettre d’accéder aux services privés du portail.<br>Données traitées : identité, coordonnées, adresse, motif de création, données de connexion et, pour un professionnel uniquement, organisme et SIRET.<br>Durée de conservation : pendant la durée d’utilisation du compte, puis au maximum 3 ans après sa fermeture ou sa désactivation, sous réserve des obligations légales applicables.<br>Destinataires : seuls les services et agents habilités de Routes de Guadeloupe ainsi que les prestataires techniques autorisés, dans la limite de leurs missions.<br>Droits : accès, rectification, effacement, limitation, opposition et réclamation auprès de la CNIL, dans les conditions prévues par la réglementation applicable.<br>Contact DPO : via le <a href=\"/contact\">formulaire de contact</a> en précisant « DPO » dans l’objet, et informations complémentaires dans la <a href=\"/politique-confidentialite\">politique de confidentialité</a>.",
                'help_html' => true,
                'row_attr' => [
                    'class' => 'form-row--consent',
                ],
                'constraints' => [
                    new Assert\IsTrue(message: 'Vous devez prendre connaissance de ces informations pour créer le compte.'),
                ],
            ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();
            $form = $event->getForm();

            if (!$data instanceof ExternalUserRegistrationData
                || $data->accountType !== ExternalUserRegistrationData::ACCOUNT_TYPE_PROFESSIONAL) {
                return;
            }

            $normalizedSiret = preg_replace('/\D+/', '', $data->companySiret) ?? '';
            if ($normalizedSiret === '') {
                $form->get('companySiret')->addError(new FormError('Le SIRET est obligatoire pour un professionnel.'));
            } elseif (!preg_match('/^\d{14}$/', $normalizedSiret)) {
                $form->get('companySiret')->addError(new FormError('Le SIRET doit contenir exactement 14 chiffres.'));
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ExternalUserRegistrationData::class,
            'csrf_protection' => true,
        ]);
    }
}
