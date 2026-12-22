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
                'empty_data' => '',
                'choices' => [
                    'Usager' => ExternalUserRegistrationData::ACCOUNT_TYPE_USAGER,
                    'Professionnel' => ExternalUserRegistrationData::ACCOUNT_TYPE_PROFESSIONAL,
                ],
                'expanded' => true,
                'placeholder' => false,
                'row_attr' => [
                    'class' => 'registration-account-type',
                    'data-public-required-group' => 'Sélectionnez un profil.',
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
                'empty_data' => '',
                'constraints' => [
                    new Assert\NotBlank(message: 'Ce champ est obligatoire.'),
                    new Assert\Length(max: 120, maxMessage: 'Ce champ ne doit pas dépasser {{ limit }} caractères.'),
                ],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'Nom',
                'empty_data' => '',
                'constraints' => [
                    new Assert\NotBlank(message: 'Ce champ est obligatoire.'),
                    new Assert\Length(max: 120, maxMessage: 'Ce champ ne doit pas dépasser {{ limit }} caractères.'),
                ],
            ])
            ->add('organizationName', TextType::class, [
                'label' => 'Société / organisme',
                'required' => false,
                'empty_data' => '',
                'help' => 'Renseigné automatiquement après vérification du SIRET.',
                'constraints' => [
                    new Assert\Length(max: 180, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.'),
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
                    'pattern' => '\\d{14}',
                    'data-external-registration-target' => 'siret',
                    'data-action' => 'input->external-registration#scheduleLookup',
                ],
            ])
            ->add('websiteUrl', TextType::class, [
                'label' => 'Site web (optionnel)',
                'required' => false,
                'constraints' => [
                    new Assert\Length(max: 512, maxMessage: "L’adresse ne doit pas dépasser {{ limit }} caractères."),
                    new Assert\Url(message: 'Saisissez une adresse web valide.', protocols: ['http', 'https'], requireTld: false),
                ],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'empty_data' => '',
                'constraints' => [
                    new Assert\NotBlank(message: 'Ce champ est obligatoire.'),
                    new Assert\Email(message: 'Saisissez une adresse e-mail valide.'),
                ],
            ])
            ->add('postalAddress', TextareaType::class, [
                'label' => 'Adresse professionnelle',
                'required' => false,
                'empty_data' => '',
                'constraints' => [
                    new Assert\Length(max: 255, maxMessage: "L’adresse ne doit pas dépasser {{ limit }} caractères."),
                ],
                'attr' => [
                    'data-external-registration-target' => 'postalAddress',
                ],
            ])
            ->add('postalCode', TextType::class, [
                'label' => 'Code postal',
                'required' => false,
                'empty_data' => '',
                'attr' => ['inputmode' => 'numeric', 'autocomplete' => 'postal-code', 'maxlength' => 5, 'pattern' => '[0-9]{5}'],
            ])
            ->add('accountRequestReason', TextareaType::class, [
                'label' => 'Pourquoi souhaitez-vous créer ce compte ?',
                'empty_data' => '',
                'constraints' => [
                    new Assert\Sequentially([
                        new Assert\NotBlank(message: 'Ce champ est obligatoire.'),
                        new Assert\Length(
                            min: 20,
                            max: 2000,
                            minMessage: 'Précisez votre besoin en au moins {{ limit }} caractères.',
                            maxMessage: 'Ce champ ne doit pas dépasser {{ limit }} caractères.',
                        ),
                    ]),
                ],
                'attr' => ['minlength' => 20, 'maxlength' => 2000],
            ])
            ->add('password', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => 'Les mots de passe ne correspondent pas.',
                'first_options' => [
                    'label' => 'Mot de passe',
                    'empty_data' => '',
                    'attr' => ['minlength' => 12],
                ],
                'second_options' => [
                    'label' => 'Confirmer le mot de passe',
                    'empty_data' => '',
                    'attr' => [
                        'minlength' => 12,
                        'data-match-name' => 'first',
                        'data-match-message' => 'Les mots de passe doivent être identiques.',
                    ],
                ],
                'constraints' => [
                    new Assert\Sequentially([
                        new Assert\NotBlank(message: 'Ce champ est obligatoire.'),
                        new Assert\Length(
                            min: 12,
                            max: 4096,
                            minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.',
                            maxMessage: 'Le mot de passe est trop long.',
                        ),
                    ]),
                ],
            ])
            ->add('privacyNoticeAccepted', CheckboxType::class, [
                'label' => "J’ai pris connaissance des informations relatives au traitement de mes données personnelles.",
                'help' => "Finalité : créer, activer, administrer et sécuriser votre compte externe et vous permettre d’accéder aux services privés du portail.<br>Données traitées : identité, coordonnées, motif de création, données de connexion, code postal pour un usager ou adresse, organisme et SIRET pour un professionnel.<br>Durée de conservation : pendant la durée d’utilisation du compte, puis au maximum 3 ans après sa fermeture ou sa désactivation, sous réserve des obligations légales applicables.<br>Destinataires : seuls les services et agents habilités de Routes de Guadeloupe ainsi que les prestataires techniques autorisés, dans la limite de leurs missions.<br>Droits : accès, rectification, effacement, limitation, opposition et réclamation auprès de la CNIL, dans les conditions prévues par la réglementation applicable.<br>Contact DPO : via le <a href=\"/contact\">formulaire de contact</a> en précisant « DPO » dans l’objet, et informations complémentaires dans la <a href=\"/politique-confidentialite\">politique de confidentialité</a>.",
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

            if (!$data instanceof ExternalUserRegistrationData) {
                return;
            }

            if ($data->accountType === ExternalUserRegistrationData::ACCOUNT_TYPE_USAGER) {
                if (!preg_match('/^[0-9]{5}$/D', $data->postalCode)) {
                    $form->get('postalCode')->addError(new FormError('Saisissez un code postal à 5 chiffres.'));
                }

                return;
            }

            if ($data->accountType !== ExternalUserRegistrationData::ACCOUNT_TYPE_PROFESSIONAL) {
                return;
            }

            if (trim($data->postalAddress) === '') {
                $form->get('postalAddress')->addError(new FormError('Ce champ est obligatoire.'));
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
