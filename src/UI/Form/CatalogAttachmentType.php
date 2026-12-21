<?php

declare(strict_types=1);

namespace App\UI\Form;

use App\Domain\Access\VisibilityScope;
use App\Domain\Cartography\Entity\CatalogAttachment;
use App\Domain\Cartography\Entity\DataSource;
use App\Infrastructure\Repository\DataSourceRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CatalogAttachmentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $entry = $options['entry'];
        $attachment = $options['data'];
        $isInteractive = $entry->getLinkedInteractiveMap() !== null;
        $usages = CatalogAttachment::USAGES;
        if (!$isInteractive) {
            unset($usages[CatalogAttachment::LAYER]);
        }

        $builder
            ->add('source', EntityType::class, [
                'class' => DataSource::class,
                'label' => 'Objet de données',
                'placeholder' => 'Rechercher par titre ou par type',
                'attr' => ['data-ea-widget' => 'ea-autocomplete', 'data-catalog-object' => ''],
                'query_builder' => static fn (DataSourceRepository $repository) => $repository->createQueryBuilder('s')
                    ->leftJoin('s.serviceEndpoint', 'endpoint')->addSelect('endpoint')
                    ->where('s.id != :entry')->setParameter('entry', $entry->getId())->orderBy('s.title', 'ASC'),
                'choice_attr' => static fn (DataSource $source): array => [
                    'data-usages' => implode(' ', $attachment->availableUsages($source)),
                ],
                'choice_label' => static fn (DataSource $source): string => sprintf(
                    '%s · %s · %s%s',
                    $source->getTitle(),
                    $source->getSourceTypeLabel(),
                    VisibilityScope::LABELS[$source->getVisibilityScope()] ?? $source->getVisibilityScope(),
                    $source->getStatus() === 'published' ? '' : ' · hors publication',
                ),
            ])
            ->add('usage', ChoiceType::class, [
                'label' => 'Usage dans la fiche',
                'choices' => array_flip($usages),
                'attr' => ['data-catalog-usage' => ''],
            ])
            ->add('position', IntegerType::class, [
                'label' => 'Ordre d’affichage',
                'attr' => ['min' => 0],
                'help' => 'Les éléments sont affichés dans l’ordre croissant.',
            ]);

        if ($isInteractive) {
            $builder
                ->add('layerName', TextType::class, [
                    'label' => 'Nom technique de la couche',
                    'required' => false,
                    'empty_data' => '',
                    'row_attr' => ['data-layer-options' => ''],
                    'help' => 'Utilisez le nom déclaré dans le GetCapabilities du service.',
                ])
                ->add('visibleByDefault', CheckboxType::class, [
                    'label' => 'Activer la couche à l’ouverture de la carte',
                    'required' => false,
                    'row_attr' => ['data-layer-options' => ''],
                ]);
        }

        $builder->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event): void {
            $attachment = $event->getData();
            if ($attachment instanceof CatalogAttachment && $attachment->usage !== CatalogAttachment::LAYER) {
                $attachment->layerName = '';
                $attachment->visibleByDefault = true;
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CatalogAttachment::class]);
        $resolver->setRequired('entry');
        $resolver->setAllowedTypes('entry', DataSource::class);
    }
}
