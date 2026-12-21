<?php

declare(strict_types=1);

namespace App\UI\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminRoute(path: '/catalogue/objets', name: 'catalog_object')]
#[IsGranted('ROLE_ADMIN')]
final class CatalogObjectCrudController extends DataSourceCrudController
{
    protected function isObjectLibrary(): bool
    {
        return true;
    }
}
