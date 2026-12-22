<?php

declare(strict_types=1);

namespace App\UI\Form;

use App\Application\Notification\ManagedMailTransport;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class MailTransportType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $writeOnly = ['required' => false, 'trim' => false, 'attr' => ['autocomplete' => 'new-password']];

        $builder
            ->add('mode', ChoiceType::class, [
                'label' => 'Type de transport',
                'choices' => [
                    'Transport du serveur (MAILER_DSN)' => ManagedMailTransport::ENVIRONMENT,
                    'Serveur SMTP / SMTPS' => ManagedMailTransport::SMTP,
                    'Microsoft 365 – Microsoft Graph' => ManagedMailTransport::GRAPH,
                ],
            ])
            ->add('timeout', IntegerType::class, ['label' => 'Délai maximal de connexion (secondes)', 'required' => false, 'constraints' => [new Assert\Range(min: 1, max: 30)]])
            ->add('dsn', PasswordType::class, ['label' => 'Importer un DSN SMTP ou SMTPS (facultatif)', 'constraints' => [new Assert\Length(max: 8192)]] + $writeOnly)
            ->add('host', TextType::class, ['label' => 'Serveur SMTP', 'required' => false, 'constraints' => [new Assert\Length(max: 253)]])
            ->add('port', IntegerType::class, ['label' => 'Port SMTP', 'required' => false, 'constraints' => [new Assert\Range(min: 1, max: 65535)]])
            ->add('encryption', ChoiceType::class, ['label' => 'Chiffrement SMTP', 'choices' => ['STARTTLS obligatoire' => 'starttls', 'TLS implicite (SMTPS)' => 'tls', 'Aucun (relais local uniquement)' => 'none']])
            ->add('username', TextType::class, ['label' => 'Identifiant SMTP', 'required' => false, 'constraints' => [new Assert\Length(max: 180)]])
            ->add('tenant', TextType::class, ['label' => 'ID d’annuaire Microsoft Entra (tenant)', 'required' => false, 'constraints' => [new Assert\Length(max: 36)]])
            ->add('client', TextType::class, ['label' => 'ID d’application Microsoft Entra (client)', 'required' => false, 'constraints' => [new Assert\Length(max: 36)]])
            ->add('mailbox', EmailType::class, ['label' => 'Adresse de la boîte d’envoi Microsoft 365', 'required' => false, 'constraints' => [new Assert\Email(), new Assert\Length(max: 180)]])
            ->add('password', PasswordType::class, ['label' => 'Mot de passe SMTP ou valeur du secret client Microsoft Entra', 'constraints' => [new Assert\Length(max: 4096)]] + $writeOnly);
    }
}
