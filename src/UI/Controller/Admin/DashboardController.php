<?php

declare(strict_types=1);

namespace App\UI\Controller\Admin;

use App\Application\Request\Service\RequestStatisticsService;
use App\Domain\Access\Entity\User;
use App\Infrastructure\Repository\HomepageContentRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Asset;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[AdminDashboard(routePath: '/admin', routeName: 'admin_dashboard')]
final class DashboardController extends AbstractDashboardController
{
    private const REQUEST_SEARCH_LISTS = [
        'admin_dashboard_agent_request_index' => 'Rechercher une demande interne',
        'admin_dashboard_external_resource_request_index' => 'Rechercher une demande externe',
    ];

    private const ADMIN_SEARCH_LISTS = [
        'admin_dashboard_data_source_index' => 'Rechercher une fiche du catalogue',
        'admin_dashboard_catalog_object_index' => 'Rechercher un objet de données',
        'admin_dashboard_data_category_index' => 'Rechercher une catégorie de ressources',
        'admin_dashboard_map_theme_index' => 'Rechercher un thème cartothèque',
        'admin_dashboard_contact_message_index' => 'Rechercher un message de contact',
    ];

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    public function index(): Response
    {
        $lists = self::REQUEST_SEARCH_LISTS + ($this->isGranted('ROLE_ADMIN') ? self::ADMIN_SEARCH_LISTS : []);
        $parameters = $this->requestStack->getCurrentRequest()?->query;
        $query = trim($parameters?->getString('query') ?? '');

        if ($query !== '') {
            $list = $parameters?->getString('list') ?? '';
            if (!isset($lists[$list])) {
                throw $this->createNotFoundException();
            }

            return $this->redirectToRoute($list, ['query' => $query]);
        }

        return $this->render('admin/dashboard.html.twig', ['searchLists' => $lists]);
    }

    #[Route('/admin/design/couleurs', name: 'admin_design_colors', methods: ['GET'])]
    public function designColors(
        HomepageContentRepository $homepageContentRepository,
        AdminUrlGenerator $adminUrlGenerator,
    ): RedirectResponse {
        $homepage = $homepageContentRepository->findEditableHomepage();

        $url = $adminUrlGenerator
            ->unsetAll()
            ->setController(SiteColorSettingsCrudController::class)
            ->setAction($homepage->getId() === null ? Action::NEW : Action::EDIT);

        if ($homepage->getId() !== null) {
            $url->setEntityId($homepage->getId());
        }

        return $this->redirect($url->generateUrl());
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Routes de Guadeloupe - Portail SIG');
    }

    public function configureAssets(): Assets
    {
        return Assets::new()
            ->addCssFile(Asset::new('/admin-assets/admin-standard.css?v=5'));
    }

    #[Route('/admin/demandes/statistiques', name: 'admin_request_statistics', methods: ['GET'])]
    public function requestStatistics(
        Request $request,
        RequestStatisticsService $statistics,
        AdminUrlGenerator $adminUrlGenerator,
    ): Response
    {
        if (!$request->query->has('routeName')) {
            return $this->redirect($adminUrlGenerator->unsetAll()->setRoute('admin_request_statistics')->generateUrl());
        }

        $actor = $this->getUser();

        return $this->render('admin/request_statistics.html.twig', [
            'report' => $statistics->report($actor instanceof User ? $actor->getId() : null),
        ]);
    }

    public function configureMenuItems(): iterable
    {
        $isAdmin = $this->isGranted('ROLE_ADMIN');

        yield MenuItem::linkToUrl('Retour au site', 'fa fa-home', $this->generateUrl('app_home'));
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-chart-line');
        yield MenuItem::section('Demandes');
        yield MenuItem::linkTo(AgentRequestCrudController::class, 'Demandes internes', 'fa fa-clipboard-list');
        yield MenuItem::linkTo(ExternalResourceRequestCrudController::class, 'Demandes externes', 'fa fa-inbox');
        yield MenuItem::linkTo(ContactMessageCrudController::class, 'Messages contact', 'fa fa-envelope')->setPermission('ROLE_ADMIN');
        yield MenuItem::linkToRoute('Statistiques des demandes', 'fa fa-chart-column', 'admin_request_statistics');

        if ($isAdmin) {
            yield MenuItem::section('Catalogue SIG');
            yield MenuItem::linkTo(DataSourceCrudController::class, 'Fiches du catalogue', 'fa fa-file-lines');
            yield MenuItem::linkTo(CatalogObjectCrudController::class, 'Objets de données', 'fa fa-database');
            yield MenuItem::linkTo(DataCategoryCrudController::class, 'Catégories de ressources', 'fa fa-folder-tree');
            yield MenuItem::linkTo(MapThemeCrudController::class, 'Thèmes cartothèque', 'fa fa-tags');

            yield MenuItem::section('Configuration');
            yield MenuItem::subMenu('Contenus', 'fa fa-file-lines')->setSubItems([
                MenuItem::linkToRoute('Page d’accueil · Hero et sections', 'fa fa-layer-group', 'admin_homepage_builder'),
                MenuItem::linkTo(PageCrudController::class, 'Pages', 'fa fa-file-lines'),
                MenuItem::linkTo(NewsCrudController::class, 'Actualités', 'fa fa-newspaper'),
            ]);

            yield MenuItem::subMenu('Design', 'fa fa-palette')->setSubItems([
                MenuItem::linkToRoute('Couleurs du site', 'fa fa-palette', 'admin_design_colors'),
            ]);

            yield MenuItem::subMenu('Paramètres', 'fa fa-gear')->setSubItems([
                MenuItem::linkToRoute('Messagerie et notifications', 'fa fa-paper-plane', 'admin_mail_settings'),
                MenuItem::linkToRoute('Sécurité des formulaires', 'fa fa-shield-halved', 'admin_security_settings'),
            ]);

            yield MenuItem::subMenu('Accès', 'fa fa-users')->setSubItems([
                MenuItem::linkTo(UserCrudController::class, 'Utilisateurs', 'fa fa-users'),
            ]);
        }
    }
}
