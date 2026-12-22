<?php

declare(strict_types=1);

namespace App\UI\Controller\Admin;

use App\Application\Content\Service\SiteDesignTokenService;
use App\Domain\Content\Entity\Page;
use EasyCorp\Bundle\EasyAdminBundle\Config\Asset;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\SlugField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class PageCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly AssetMapperInterface $assetMapper,
        private readonly SiteDesignTokenService $siteDesignTokenService,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Page::class;
    }

    public function configureAssets(Assets $assets): Assets
    {
        return $assets
            ->addJsFile(Asset::new('/vendor/tinymce/tinymce.min.js')->onlyOnForms())
            ->addCssFile(Asset::new('/admin-assets/page-rich-text.css?v=5')->onlyOnForms())
            ->addJsFile(Asset::new('/admin-assets/page-rich-text.js?v=6')->onlyOnForms()->defer());
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('title');
        yield SlugField::new('slug')->setTargetFieldName('title');
        yield TextareaField::new('summary')->hideOnIndex();
        $content = TextareaField::new('content')
            ->hideOnIndex()
            ->setColumns(12)
            ->setNumOfRows(24)
            ->setHelp('Choisissez une largeur de consultation pour vérifier la mise en page pendant la rédaction.')
            ->setFormTypeOption('attr.data-rich-text-library-url', $this->generateUrl('admin_page_content_image_library'))
            ->setFormTypeOption('attr.data-rich-text-upload-url', $this->generateUrl('admin_page_content_image_upload'))
            ->setFormTypeOption('attr.data-rich-text-upload-token', (string) $this->csrfTokenManager->getToken('page_content_image_upload'))
            ->setFormTypeOption('attr.data-admin-rich-text', 'site');
        if (in_array($pageName, [Crud::PAGE_NEW, Crud::PAGE_EDIT], true)) {
            $content
                ->setFormTypeOption('attr.data-rich-text-public-css', $this->assetMapper->getPublicPath('styles/app.css'))
                ->setFormTypeOption('attr.data-rich-text-public-design', json_encode($this->siteDesignTokenService->buildGlobalStyles(), JSON_THROW_ON_ERROR));
        }
        yield $content;
        yield TextField::new('status');
        yield TextField::new('legalType')->hideOnIndex();
        yield BooleanField::new('systemPage');
        yield DateTimeField::new('publishedAt')->hideOnIndex();
    }
}
