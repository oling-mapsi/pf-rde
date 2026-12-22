<?php

declare(strict_types=1);

namespace App\UI\Form;

use App\Application\Notification\MailConfigurationService;
use App\Domain\Notification\Entity\MailSettings;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class MailSettingsType extends AbstractType
{
    public function __construct(private readonly MailConfigurationService $configuration)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $recipientConstraint = new Assert\Callback(function (mixed $value, ExecutionContextInterface $context): void {
            try {
                $this->configuration->parseRecipients(is_string($value) ? $value : null);
            } catch (\Throwable) {
                $context->buildViolation('Saisissez des adresses email valides, séparées par une virgule ou un retour à la ligne.')->addViolation();
            }
        });

        $builder
            ->add('enabled', CheckboxType::class, ['label' => 'Activer la messagerie', 'required' => false])
            ->add('fromEmail', EmailType::class, ['label' => 'Adresse d’expédition', 'required' => false])
            ->add('fromName', TextType::class, ['label' => 'Nom de l’expéditeur', 'required' => false, 'constraints' => [new Assert\Length(max: 180)]])
            ->add('replyToEmail', EmailType::class, ['label' => 'Adresse Reply-To', 'required' => false])
            ->add('sigRecipients', TextareaType::class, ['label' => 'Boîte SIG commune', 'required' => false, 'constraints' => [$recipientConstraint]])
            ->add('publicRequestRecipients', TextareaType::class, ['label' => 'Demandes publiques', 'required' => false, 'constraints' => [$recipientConstraint]])
            ->add('agentRequestRecipients', TextareaType::class, ['label' => 'Demandes agents', 'required' => false, 'constraints' => [$recipientConstraint]])
            ->add('partnerRequestRecipients', TextareaType::class, ['label' => 'Demandes partenaires', 'required' => false, 'constraints' => [$recipientConstraint]])
            ->add('contactRecipients', TextareaType::class, ['label' => 'Messages de contact', 'required' => false, 'constraints' => [$recipientConstraint]])
            ->add('adminRecipients', TextareaType::class, ['label' => 'Notifications administratives', 'required' => false, 'constraints' => [$recipientConstraint]])
            ->add('contactAcknowledgementEnabled', CheckboxType::class, ['label' => 'Accusé de réception des contacts', 'required' => false])
            ->add('requestAcknowledgementsEnabled', CheckboxType::class, ['label' => 'Accusés de réception des demandes', 'required' => false])
            ->add('requestResponseDelayHours', IntegerType::class, [
                'label' => 'Délai de réponse annoncé (heures ouvrées)',
                'empty_data' => (string) MailSettings::DEFAULT_REQUEST_RESPONSE_DELAY_HOURS,
                'constraints' => [new Assert\Range(min: 1, max: 2147483647)],
                'help' => 'Délai de réponse du service. La production des cartes et des données suit son propre calendrier.',
            ])
            ->add('requestResponseDelayVisible', CheckboxType::class, [
                'label' => 'Afficher le délai de réponse dans les accusés de réception',
                'required' => false,
                'help' => 'À activer après validation du délai par Routes de Guadeloupe.',
            ])
            ->add('serviceNotificationsEnabled', CheckboxType::class, ['label' => 'Notifications aux services destinataires', 'required' => false])
            ->add('statusNotificationsEnabled', CheckboxType::class, ['label' => 'Notifications de suivi des demandes', 'required' => false])
            ->add('registrationAdminNotificationEnabled', CheckboxType::class, ['label' => 'Notification administrative des inscriptions', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => MailSettings::class, 'csrf_protection' => true]);
    }
}
