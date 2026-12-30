<?php

declare(strict_types=1);

namespace App\UI\Form;

use App\Application\Request\Service\RequestResponseFilePolicy;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class RequestResponseUploadsType extends AbstractType
{
    private const MAX_FILES = 5;
    private const MAX_BATCH_BYTES = 40 * 1024 * 1024;

    public function getParent(): string
    {
        return FileType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $batchLimit = $this->batchLimit();
        $resolver->setDefaults([
            'multiple' => true,
            'required' => false,
            'attr' => [
                'accept' => implode(',', array_map(static fn (string $extension): string => '.'.$extension, RequestResponseFilePolicy::EXTENSIONS)),
            ],
            'constraints' => [
                new Assert\Count(max: self::MAX_FILES, maxMessage: 'Ajoutez au maximum {{ limit }} fichiers à la fois.'),
                new Assert\All([RequestResponseFilePolicy::constraint()]),
                new Assert\Callback(static function (array $files, ExecutionContextInterface $context) use ($batchLimit): void {
                    $bytes = 0;
                    foreach ($files as $file) {
                        if ($file instanceof UploadedFile && $file->isValid()) {
                            $bytes += $file->getSize();
                        }
                    }
                    if ($bytes > $batchLimit) {
                        $context->buildViolation('La taille totale des fichiers dépasse {{ limit }} Mo.')
                            ->setParameter('{{ limit }}', (string) round($batchLimit / 1024 ** 2, 1))
                            ->addViolation();
                    }
                }),
            ],
        ]);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['response_files'] = $form->getParent()?->getData()?->getResponseFiles();
        $view->vars['max_files'] = self::MAX_FILES;
        $view->vars['max_batch_bytes'] = $this->batchLimit();
        $view->vars['max_file_bytes'] = min(UploadedFile::getMaxFilesize(), $this->batchLimit(), RequestResponseFilePolicy::MAX_FILE_BYTES);
    }

    private function batchLimit(): int
    {
        $postLimit = ini_parse_quantity((string) ini_get('post_max_size'));

        return $postLimit > 0 ? min(self::MAX_BATCH_BYTES, max(1, $postLimit - 256 * 1024)) : self::MAX_BATCH_BYTES;
    }
}
