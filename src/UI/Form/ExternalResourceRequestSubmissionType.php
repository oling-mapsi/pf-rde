<?php

declare(strict_types=1);

namespace App\UI\Form;

use App\Domain\Access\Entity\ExternalResourceRequest;
use App\UI\Form\Model\ResourceRequestSubmissionData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class ExternalResourceRequestSubmissionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isPublicContext = $options['submission_context'] === 'public';
        $showRequesterType = $options['show_requester_type'];

        if ($showRequesterType) {
            $builder->add('requesterType', ChoiceType::class, [
                'label' => 'Type de demandeur',
                'empty_data' => '',
                'choices' => [
                    'Usager' => ExternalResourceRequest::REQUESTER_TYPE_USAGER,
                    'Professionnel' => ExternalResourceRequest::REQUESTER_TYPE_PROFESSIONAL,
                ],
                'expanded' => true,
                'placeholder' => false,
                'row_attr' => [
                    'class' => 'registration-account-type',
                    'data-public-required-group' => 'Sélectionnez un profil.',
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'Choisissez Usager ou Professionnel.'),
                ],
                'choice_attr' => static fn (): array => [
                    'data-request-submission-target' => 'requesterType',
                    'data-action' => 'request-submission#refresh',
                ],
            ]);
        }

        $builder
            ->add('lastName', TextType::class, [
                'label' => 'Nom',
                'empty_data' => '',
                'constraints' => [
                    new Assert\NotBlank(message: 'Ce champ est obligatoire.'),
                    new Assert\Length(max: 120, maxMessage: 'Ce champ ne doit pas dépasser {{ limit }} caractères.'),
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
            ->add('email', EmailType::class, [
                'label' => 'Courriel',
                'empty_data' => '',
                'constraints' => [
                    new Assert\NotBlank(message: 'Ce champ est obligatoire.'),
                    new Assert\Email(message: 'Saisissez une adresse e-mail valide.'),
                ],
            ]);

        if ($isPublicContext) {
            $builder->add('emailConfirmation', EmailType::class, [
                'label' => 'Confirmation du courriel',
                'empty_data' => '',
                'attr' => [
                    'data-match-name' => 'email',
                    'data-match-message' => 'La confirmation du courriel doit être identique.',
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'Ce champ est obligatoire.'),
                    new Assert\Email(message: 'Saisissez une adresse e-mail valide.'),
                ],
            ]);
        }

        if ($showRequesterType || $options['requester_type'] === ExternalResourceRequest::REQUESTER_TYPE_PROFESSIONAL) {
            $builder
                ->add('phoneNumber', TextType::class, [
                    'label' => 'Téléphone',
                    'required' => false,
                    'empty_data' => '',
                    'attr' => [
                        'data-optional-for-professional' => '',
                    ],
                    'constraints' => [
                        new Assert\Length(max: 32, maxMessage: 'Le numéro ne doit pas dépasser {{ limit }} caractères.'),
                    ],
                    'row_attr' => [
                        'data-request-submission-target' => 'professionalField',
                    ],
                ])
                ->add('organizationName', TextType::class, [
                    'label' => "Nom de l'organisme",
                    'required' => false,
                    'empty_data' => '',
                    'constraints' => [
                        new Assert\Length(max: 180, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.'),
                    ],
                    'row_attr' => [
                        'data-request-submission-target' => 'professionalField',
                    ],
                ])
                ->add('companySiret', TextType::class, [
                    'label' => 'Numéro SIRET',
                    'disabled' => $options['known_siret'],
                    'required' => false,
                    'attr' => [
                        'inputmode' => 'numeric',
                        'maxlength' => 14,
                        'pattern' => '\\d{14}',
                    ],
                    'row_attr' => [
                        'data-request-submission-target' => 'professionalField',
                    ],
                ]);
        }

        $builder
            ->add('postalCode', TextType::class, [
                'label' => 'Code postal',
                'empty_data' => '',
                'constraints' => [
                    new Assert\NotBlank(message: 'Ce champ est obligatoire.'),
                    new Assert\Length(max: 20, maxMessage: 'Le code postal ne doit pas dépasser {{ limit }} caractères.'),
                ],
            ])
            ->add('city', TextType::class, [
                'label' => 'Ville',
                'empty_data' => '',
                'constraints' => [
                    new Assert\NotBlank(message: 'Ce champ est obligatoire.'),
                    new Assert\Length(max: 120, maxMessage: 'La ville ne doit pas dépasser {{ limit }} caractères.'),
                ],
            ])
            ->add('subject', TextType::class, [
                'label' => 'Objet / intitulé de la demande',
                'empty_data' => '',
                'constraints' => [
                    new Assert\NotBlank(message: 'Ce champ est obligatoire.'),
                    new Assert\Length(max: 180, maxMessage: "L’objet ne doit pas dépasser {{ limit }} caractères."),
                ],
            ])
            ->add('requestKinds', ChoiceType::class, [
                'label' => 'Type de demande',
                'choices' => [
                    'Carte' => ExternalResourceRequest::REQUEST_KIND_MAP,
                    'Données' => ExternalResourceRequest::REQUEST_KIND_DATA,
                ],
                'expanded' => true,
                'multiple' => true,
                'constraints' => [
                    new Assert\Count(min: 1, minMessage: 'Sélectionnez au moins un type de demande.'),
                ],
                'row_attr' => [
                    'data-public-required-group' => 'Sélectionnez au moins un type de demande.',
                ],
                'choice_attr' => static fn (): array => [
                    'data-action' => 'request-submission#refresh',
                    'data-request-submission-target' => 'requestKindInput',
                ],
            ])
            ->add('networkTypes', ChoiceType::class, [
                'label' => 'Type de réseau',
                'choices' => [
                    'Route Nationale' => 'Route Nationale',
                    'Route Départementale' => 'Route Départementale',
                ],
                'expanded' => true,
                'multiple' => true,
                'constraints' => [
                    new Assert\Count(min: 1, minMessage: 'Sélectionnez au moins un type de réseau.'),
                ],
                'row_attr' => [
                    'data-public-required-group' => 'Sélectionnez au moins un type de réseau.',
                ],
            ])
            ->add('message', TextareaType::class, [
                'label' => 'Description de la demande',
                'empty_data' => '',
                'constraints' => [
                    new Assert\Sequentially([
                        new Assert\NotBlank(message: 'Ce champ est obligatoire.'),
                        new Assert\Length(
                            min: 10,
                            max: 5000,
                            minMessage: 'La description doit contenir au moins {{ limit }} caractères.',
                            maxMessage: 'La description ne doit pas dépasser {{ limit }} caractères.',
                        ),
                    ]),
                ],
                'attr' => ['rows' => 7, 'minlength' => 10, 'maxlength' => 5000],
            ])
            ->add('additionalInformation', TextareaType::class, [
                'label' => 'Information complémentaire',
                'required' => false,
                'empty_data' => '',
                'constraints' => [
                    new Assert\Length(max: 3000, maxMessage: 'Ce champ ne doit pas dépasser {{ limit }} caractères.'),
                ],
                'attr' => ['rows' => 4],
            ])
            ->add('deliveryDestination', ChoiceType::class, [
                'label' => 'Destinataire de la production',
                'choices' => [
                    'Usage interne à la collectivité ou à la structure' => ExternalResourceRequest::DELIVERY_DESTINATION_INTERNAL,
                    'Diffusion à un destinataire externe' => ExternalResourceRequest::DELIVERY_DESTINATION_EXTERNAL,
                ],
                'expanded' => true,
                'constraints' => [new Assert\NotBlank(message: 'Choisissez le destinataire de la production.')],
            ])
            ->add('dataFormats', ChoiceType::class, [
                'label' => 'Format souhaité pour les données',
                'choices' => [
                    'CSV' => 'CSV',
                    'SHP' => 'SHP',
                    'JSON' => 'JSON',
                    'GeoJSON' => 'GeoJSON',
                    'KML' => 'KML',
                    'Autre' => 'Autre',
                ],
                'expanded' => true,
                'multiple' => true,
                'required' => false,
                'row_attr' => [
                    'data-request-submission-target' => 'dataSection',
                    'data-public-required-group' => 'Sélectionnez au moins un format de données.',
                ],
            ])
            ->add('projectionSystem', ChoiceType::class, [
                'label' => 'Système de projection',
                'required' => false,
                'placeholder' => 'Sélectionner',
                'choices' => [
                    'RGAF09' => 'RGAF09',
                    'WGS84' => 'WGS84',
                    'RGF93' => 'RGF93',
                    'Autre' => 'Autre',
                ],
                'row_attr' => [
                    'data-request-submission-target' => 'dataSection',
                ],
            ])
            ->add('mapFormats', ChoiceType::class, [
                'label' => 'Format souhaité pour la carte',
                'choices' => [
                    'A4' => 'A4',
                    'A3' => 'A3',
                    'A0' => 'A0',
                    'PDF numérique' => 'PDF numérique',
                ],
                'expanded' => true,
                'multiple' => true,
                'required' => false,
                'row_attr' => [
                    'data-request-submission-target' => 'mapSection',
                    'data-public-required-group' => 'Sélectionnez au moins un format de carte.',
                ],
            ])
            ->add('mapScale', ChoiceType::class, [
                'label' => 'Échelle souhaitée',
                'required' => false,
                'placeholder' => 'Sélectionner',
                'choices' => [
                    '1/25 000' => '1/25 000',
                    '1/50 000' => '1/50 000',
                    '1/100 000' => '1/100 000',
                    'Libre' => 'Libre',
                ],
                'row_attr' => [
                    'data-request-submission-target' => 'mapSection',
                ],
            ])
            ->add('privacyConsent', CheckboxType::class, [
                'label' => "Je consens au traitement de mes donnees pour l'instruction et le suivi de ma demande de carte ou de donnees.",
                'help' => "Finalite : enregistrer, instruire, suivre et archiver votre demande de carte ou de donnees, ainsi que vous recontacter pour toute precision utile a son traitement.<br>Donnees traitees : identite, coordonnees, informations de structure professionnelle le cas echeant et contenu detaille de la demande.<br>Duree de conservation : pendant le temps necessaire a l'instruction du dossier, puis au maximum 3 ans apres sa cloture pour assurer le suivi administratif et la tracabilite des echanges.<br>Destinataires : seuls les services et agents habilites de Routes de Guadeloupe intervenant dans le traitement de la demande.<br>Droits : acces, rectification, effacement, limitation, opposition et reclamation aupres de la CNIL, dans les conditions prevues par la reglementation applicable.<br>Contact DPO : via le <a href=\"/contact\">formulaire de contact</a> en precisant \"DPO\" dans l'objet de votre demande, ainsi que via les informations figurant dans la <a href=\"/politique-confidentialite\">politique de confidentialite</a>.",
                'help_html' => true,
                'row_attr' => [
                    'class' => 'form-row--consent',
                ],
            ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($isPublicContext): void {
            $data = $event->getData();
            $form = $event->getForm();

            if (!$data instanceof ResourceRequestSubmissionData) {
                return;
            }

            $isProfessional = $data->requesterType === ExternalResourceRequest::REQUESTER_TYPE_PROFESSIONAL;
            $wantsData = \in_array(ExternalResourceRequest::REQUEST_KIND_DATA, $data->requestKinds, true);
            $wantsMap = \in_array(ExternalResourceRequest::REQUEST_KIND_MAP, $data->requestKinds, true);

            if ($isPublicContext && strtolower(trim($data->email)) !== strtolower(trim($data->emailConfirmation))) {
                $form->get('emailConfirmation')->addError(new FormError('La confirmation du courriel doit être identique.'));
            }

            if ($isProfessional) {
                foreach (['organizationName', 'companySiret'] as $fieldName) {
                    $value = trim((string) $data->{$fieldName});
                    if ($value === '') {
                        $form->get($fieldName)->addError(new FormError('Ce champ est obligatoire pour un professionnel.'));
                    }
                }
            }

            $normalizedSiret = preg_replace('/\D+/', '', (string) $data->companySiret);
            if ($isProfessional && $normalizedSiret !== '' && !preg_match('/^\d{14}$/', $normalizedSiret)) {
                $form->get('companySiret')->addError(new FormError('Le SIRET doit contenir exactement 14 chiffres.'));
            }

            if ($wantsData && $data->dataFormats === []) {
                $form->get('dataFormats')->addError(new FormError('Sélectionnez au moins un format de données.'));
            }

            if ($wantsMap && $data->mapFormats === []) {
                $form->get('mapFormats')->addError(new FormError('Sélectionnez au moins un format de carte.'));
            }

            if (!$data->privacyConsent) {
                $form->get('privacyConsent')->addError(new FormError('Le consentement est requis pour transmettre la demande.'));
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ResourceRequestSubmissionData::class,
            'csrf_protection' => true,
            'submission_context' => 'public',
            'show_requester_type' => true,
            'requester_type' => ExternalResourceRequest::REQUESTER_TYPE_USAGER,
            'known_siret' => false,
        ]);

        $resolver->setAllowedValues('submission_context', ['public', 'professional']);
        $resolver->setAllowedTypes('show_requester_type', 'bool');
    }
}
