<?php

declare(strict_types=1);

namespace App\Domain\Content;

final class LegalPageCatalog
{
    /**
     * @return list<array{slug: string, title: string, legalType: string, summary: string|null, content: string}>
     */
    public static function pages(): array
    {
        return [
            [
                'slug' => 'mentions-legales',
                'title' => 'Mentions légales',
                'legalType' => 'legal_mentions',
                'summary' => null,
                'content' => <<<'HTML'
<p>Le portail SIG de Routes de Guadeloupe est un service public numérique de consultation, de diffusion et de valorisation de données géographiques, cartographiques et documentaires liées au réseau routier guadeloupéen.</p>
<h2>Éditeur</h2>
<p><strong>Syndicat mixte de gestion, d’entretien et d’exploitation des Routes de Guadeloupe</strong><br>Voie principale de Jarry - BP 2126<br>97122 Baie-Mahault - Guadeloupe<br>Téléphone : 05 90 38 07 07<br>Courriel : <a href="mailto:contact@routesdeguadeloupe.fr">contact@routesdeguadeloupe.fr</a><br>Site institutionnel : <a href="https://www.routesdeguadeloupe.fr/" rel="noopener" target="_blank">www.routesdeguadeloupe.fr</a></p>
<h2>Responsable de la publication</h2>
<p>Le responsable de la publication est le représentant légal du Syndicat mixte Routes de Guadeloupe.</p>
<h2>Hébergement</h2>
<p>Le portail, sa base de données et ses fichiers applicatifs sont hébergés en France par <strong>OVH SAS</strong>, société par actions simplifiée au capital de 50 000 000 €, immatriculée au RCS de Lille Métropole sous le numéro 424 761 419, dont le siège social est situé 2 rue Kellermann, 59100 Roubaix, France.</p>
<p>La région d’hébergement déclarée pour Routes de Guadeloupe est <strong>Gravelines (GRA), France</strong>.</p>
<h2>Conception et réalisation</h2>
<p>Ce site web a été réalisé par <strong>Oling Management et Technologies</strong>, Baie-Mahault, Guadeloupe.</p>
<h2>Propriété intellectuelle et réutilisation</h2>
<p>La structure du portail, les textes, photographies, éléments graphiques, cartes, bases documentaires, logos, icônes et logiciels sont protégés par les règles applicables à la propriété intellectuelle. Sauf mention ou licence contraire, leur reproduction, représentation, adaptation, extraction ou réutilisation, totale ou partielle, nécessite une autorisation préalable.</p>
<p>Les jeux de données ou documents expressément diffusés en open data restent soumis à la licence indiquée sur leur fiche, notamment aux obligations d’attribution, de mention de la source et de respect de l’intégrité des données.</p>
<h2>Responsabilité</h2>
<p>Routes de Guadeloupe veille à l’exactitude et à l’actualisation des informations publiées. Celles-ci sont néanmoins fournies à titre informatif et peuvent être incomplètes, évoluer ou comporter des erreurs. Elles ne remplacent pas une validation opérationnelle, technique, réglementaire ou juridique.</p>
<p>Routes de Guadeloupe ne saurait être tenue responsable d’un dommage résultant de l’usage ou de l’interprétation du portail, d’une indisponibilité temporaire, d’un incident extérieur à son contrôle ou du contenu d’un site tiers.</p>
<h2>Liens hypertextes</h2>
<p>Les liens vers des sites tiers sont fournis à titre pratique. Routes de Guadeloupe n’exerce aucun contrôle sur leur disponibilité, leur sécurité, leur contenu ou leur politique de confidentialité.</p>
<h2>Données personnelles, cookies et accessibilité</h2>
<p>Les conditions de traitement des données personnelles sont détaillées dans la <a href="/politique-confidentialite">politique de confidentialité</a>. Les traceurs sont décrits dans la <a href="/cookies">politique de cookies</a>. Toute difficulté d’accès peut être signalée depuis le <a href="/contact">formulaire de contact</a>.</p>
<h2>Droit applicable</h2>
<p>Le portail est soumis au droit français. Sous réserve des règles d’ordre public, tout litige relève des juridictions françaises compétentes.</p>
<p><small>Dernière mise à jour : 9 décembre 2026.</small></p>
HTML,
            ],
            [
                'slug' => 'politique-confidentialite',
                'title' => 'Politique de confidentialité',
                'legalType' => 'privacy',
                'summary' => null,
                'content' => <<<'HTML'
<p>La présente politique explique comment Routes de Guadeloupe traite les données personnelles des visiteurs, usagers, demandeurs professionnels, partenaires et agents utilisant le portail SIG.</p>
<div class="pf-callout pf-callout--muted"><p><strong>Information provisoire.</strong> Les finalités, bases légales et durées ci-dessous correspondent aux fonctionnalités actuellement présentes sur la plateforme. Elles doivent être rapprochées du registre des traitements de Routes de Guadeloupe, les éléments signalés comme « durée-cible » constituent des hypothèses conservatoires à valider par la DPO.</p></div>
<h2>Responsable du traitement</h2>
<p>Le responsable du traitement est le <strong>Syndicat mixte de gestion, d’entretien et d’exploitation des Routes de Guadeloupe</strong>, Voie principale de Jarry - BP 2126, 97122 Baie-Mahault, Guadeloupe.</p>
<p>Pour contacter Routes de Guadeloupe ou sa DPO, utilisez le <a href="/contact">formulaire de contact</a> en indiquant « DPO » dans l’objet, ou écrivez à <a href="mailto:contact@routesdeguadeloupe.fr">contact@routesdeguadeloupe.fr</a>.</p>
<h2>Origine et caractère obligatoire des données</h2>
<p>Les données proviennent principalement de la personne concernée, de son compte ou de l’authentification Microsoft 365 pour les agents. Le SIRET peut être vérifié auprès du répertoire SIRENE de l’INSEE. Les données techniques sont générées lors de l’utilisation du portail.</p>
<p>Les champs marqués comme obligatoires sont nécessaires pour créer un compte, authentifier l’utilisateur ou instruire une demande. Sans ces données, le service demandé ne peut pas être fourni. Les champs non marqués sont facultatifs. Il est demandé de ne transmettre ni donnée sensible ni information sans rapport avec la demande.</p>
<h2>Traitements mis en œuvre</h2>
<div class="pf-table-scroll" tabindex="0" role="region" aria-label="Tableau des traitements de données personnelles">
<table class="pf-table pf-table--compact pf-table--striped">
<thead><tr><th>Traitement et finalité</th><th>Données principales</th><th>Base légale proposée</th><th>Destinataires</th><th>Durée</th></tr></thead>
<tbody>
<tr><td><strong>Demandes de cartes et de données</strong><br>Recevoir, instruire, répondre et suivre la demande.</td><td>Type de demandeur, identité, courriel, téléphone selon le profil, organisme, SIRET, commune, objet, message, besoins cartographiques et formats.</td><td>Mission d’intérêt public, consentement lorsque le formulaire l’exige.</td><td>Agents habilités, responsables métiers et support technique.</td><td>Temps d’instruction puis 3 ans maximum après clôture.</td></tr>
<tr><td><strong>Formulaire de contact</strong><br>Répondre au message et assurer son suivi.</td><td>Nom, courriel, objet, message, consentement, date et statut.</td><td>Consentement, mission d’intérêt public selon l’objet.</td><td>Services compétents et support habilité.</td><td>Temps de traitement puis 3 ans maximum après le dernier échange.</td></tr>
<tr><td><strong>Compte externe professionnel ou usager</strong><br>Créer, vérifier, administrer et sécuriser le compte.</td><td>Type de compte, identité, courriel, adresse, motif, empreinte cryptographique du mot de passe, validation du courriel, rôles, connexions et acceptation de la notice, organisme, SIRET et site web uniquement pour un professionnel.</td><td>Mesures prises à la demande de l’utilisateur et mission d’intérêt public.</td><td>Administrateurs et support habilités, services publics SIRENE ou Annuaire des Entreprises pour la vérification du SIRET professionnel.</td><td>Durée du compte puis 3 ans maximum après clôture ou désactivation. Compte non confirmé : durée-cible de 30 jours.</td></tr>
<tr><td><strong>Comptes agents et authentification Microsoft 365</strong><br>Gérer les accès internes et les habilitations.</td><td>Identité professionnelle, courriel, identifiant SSO, rôles, état du compte et dernière connexion.</td><td>Mission d’intérêt public, intérêt légitime de sécurisation du système.</td><td>Administrateurs habilités et Microsoft en qualité de fournisseur d’identité.</td><td>Durée de l’habilitation puis durée-cible de 3 ans après désactivation.</td></tr>
<tr><td><strong>Demandes internes des agents</strong><br>Instruire les besoins cartographiques internes et conserver la traçabilité métier.</td><td>Agent, structure, courriel, téléphone, référence, urgence, objet, description, emprise géographique, formats et pièces jointes.</td><td>Mission d’intérêt public et obligations de gestion administrative.</td><td>Services instructeurs, encadrement et administrateurs habilités.</td><td>Durée-cible de 5 ans après clôture, pièces jointes incluses.</td></tr>
<tr><td><strong>Favoris et préférences de compte</strong><br>Personnaliser l’espace utilisateur.</td><td>Compte, ressources sélectionnées et date d’enregistrement.</td><td>Service demandé par l’utilisateur.</td><td>Utilisateur concerné et administrateurs habilités.</td><td>Jusqu’au retrait du favori ou à la fermeture du compte.</td></tr>
<tr><td><strong>Sécurité, journalisation et prévention des abus</strong><br>Protéger le portail, diagnostiquer les incidents et tracer les actions sensibles.</td><td>Identifiant de compte, action, ressource, adresse IP, navigateur, contexte technique, date et heure.</td><td>Intérêt légitime de sécurité, respect des obligations de sécurité.</td><td>Administrateurs techniques, personnes chargées de la sécurité et prestataires habilités.</td><td>Durée-cible de 12 mois, sauf incident ou obligation imposant une conservation plus longue.</td></tr>
<tr><td><strong>Sessions et authentification</strong><br>Maintenir la connexion et prévenir les attaques.</td><td>Identifiant de session, jetons de sécurité et préférence « se souvenir de moi ».</td><td>Nécessité technique et sécurité du service.</td><td>Application et administrateurs techniques habilités.</td><td>Session : durée de navigation, mémorisation de connexion : 7 jours.</td></tr>
<tr><td><strong>Préférences cookies et mesure d’audience</strong><br>Mémoriser les choix et, avec accord, mesurer l’usage.</td><td>Choix de consentement, date, identifiants techniques et données de navigation pseudonymisées.</td><td>Consentement pour les traceurs optionnels, nécessité technique pour mémoriser le choix.</td><td>Services habilités et, si activé, prestataire de mesure d’audience.</td><td>Choix conservé 6 mois, mesure d’audience : 13 mois maximum.</td></tr>
<tr><td><strong>Notifications électroniques</strong><br>Confirmer une inscription, notifier et répondre aux demandes.</td><td>Adresse de destination, contenu fonctionnel, date et état d’envoi.</td><td>Mesures demandées par l’utilisateur et mission d’intérêt public.</td><td>Services compétents et prestataire de messagerie.</td><td>Alignée sur la demande ou le compte, journaux techniques : durée-cible de 12 mois.</td></tr>
</tbody>
</table>
</div>
<p>Après suppression des systèmes actifs, certaines données peuvent subsister dans les sauvegardes pendant une <strong>durée-cible maximale de 30 jours</strong>, avec accès restreint et sans réutilisation courante. Ces durées-cibles ne valent pas preuve d’une purge automatisée : les modalités d’effacement doivent être confirmées dans le registre et la politique d’archivage.</p>
<h2>Destinataires et sous-traitants</h2>
<p>L’accès est limité aux agents et administrateurs habilités selon leurs fonctions. Peuvent également intervenir, dans la limite nécessaire : l’hébergeur OVHcloud, les prestataires de maintenance et de messagerie, Microsoft pour l’authentification SSO, les services publics SIRENE ou Annuaire des Entreprises pour la vérification du SIRET et les fournisseurs de services tiers effectivement activés.</p>
<p>Les données principales du portail sont hébergées par OVHcloud à <strong>Gravelines, France</strong>. Un service tiers, notamment Microsoft 365, peut impliquer un traitement dans un autre pays selon la configuration contractuelle du tenant. Tout transfert hors de l’Espace économique européen doit alors reposer sur un mécanisme conforme au RGPD, ce point doit être confirmé dans le registre des traitements.</p>
<h2>Sécurité</h2>
<p>La plateforme met en œuvre des mesures proportionnées : chiffrement HTTPS, contrôle des habilitations, mots de passe hachés, protection CSRF, journalisation des actions sensibles, mises à jour, sauvegardes et accès d’administration restreints. Aucun système n’offrant une sécurité absolue, tout incident est traité selon les procédures applicables.</p>
<h2>Vos droits</h2>
<p>Selon le traitement, vous pouvez exercer vos droits d’accès, de rectification, d’effacement, de limitation, d’opposition et, lorsqu’il s’applique, de portabilité. Vous pouvez retirer votre consentement à tout moment sans remettre en cause les opérations déjà réalisées. Certains droits peuvent être limités par une obligation légale ou par la mission d’intérêt public poursuivie.</p>
<p>Adressez votre demande via le <a href="/contact">formulaire de contact</a> avec l’objet « DPO », en précisant les informations nécessaires à votre identification. Une preuve d’identité peut être demandée uniquement en cas de doute raisonnable. Vous pouvez également introduire une réclamation auprès de la <a href="https://www.cnil.fr/fr/plaintes" rel="noopener" target="_blank">CNIL</a>.</p>
<h2>Mineurs et décisions automatisées</h2>
<p>Le portail n’est pas spécifiquement destiné aux mineurs et ne met pas en œuvre de décision produisant un effet juridique fondée exclusivement sur un traitement automatisé.</p>
<h2>Évolution de la politique</h2>
<p>Cette politique est mise à jour en cas d’évolution fonctionnelle, contractuelle ou réglementaire. La version publiée en ligne est celle applicable à la date de consultation.</p>
<p><small>Dernière mise à jour : 9 décembre 2026.</small></p>
HTML,
            ],
            [
                'slug' => 'politique-cookies',
                'title' => 'Politique de cookies',
                'legalType' => 'cookies',
                'summary' => null,
                'content' => <<<'HTML'
<p>Le portail utilise des cookies strictement nécessaires et, uniquement selon vos choix, des traceurs optionnels de mesure d’audience ou liés à des services tiers.</p>
<h2>Gestion de vos choix</h2>
<p>Le bandeau permet d’accepter, de refuser ou de personnaliser les catégories optionnelles avec le même niveau de simplicité. Vous pouvez retirer ou modifier votre accord à tout moment au moyen du lien « Gérer les cookies » présent en pied de page. Le refus n’empêche pas l’accès aux fonctions essentielles.</p>
<h2>Traceurs utilisés</h2>
<div class="pf-table-scroll" tabindex="0" role="region" aria-label="Tableau des cookies utilisés">
<table class="pf-table pf-table--compact pf-table--striped">
<thead><tr><th>Traceur</th><th>Catégorie</th><th>Finalité</th><th>Durée</th></tr></thead>
<tbody>
<tr><td>Cookie de session</td><td>Strictement nécessaire</td><td>Maintenir la session, l’authentification et la sécurité de la navigation.</td><td>Durée de la session.</td></tr>
<tr><td>REMEMBERME</td><td>Strictement nécessaire si demandé</td><td>Mémoriser la connexion lorsque l’utilisateur choisit cette option.</td><td>7 jours.</td></tr>
<tr><td>Cookie CSRF temporaire</td><td>Strictement nécessaire</td><td>Protéger les formulaires contre les soumissions frauduleuses.</td><td>Supprimé après la soumission ou à la fin de la session.</td></tr>
<tr><td>rdg_cookie_consent</td><td>Strictement nécessaire</td><td>Conserver le choix d’acceptation ou de refus et éviter de solliciter l’utilisateur à chaque visite.</td><td>180 jours (6 mois).</td></tr>
<tr><td>_pk_id*</td><td>Mesure d’audience Matomo, optionnelle</td><td>Distinguer de manière pseudonyme les visites pour produire des statistiques.</td><td>13 mois maximum.</td></tr>
<tr><td>_pk_ses* et traceurs Matomo de session</td><td>Mesure d’audience Matomo, optionnelle</td><td>Regrouper les actions d’une même visite.</td><td>30 minutes environ.</td></tr>
<tr><td>Traceurs de services tiers</td><td>Services externes, optionnels</td><td>Afficher ou activer un contenu externe effectivement intégré.</td><td>Durée indiquée par le service avant activation.</td></tr>
</tbody>
</table>
</div>
<p>À la date de mise à jour, la mesure d’audience Matomo est prévue par la plateforme mais n’est pas activée en production. En cas d’activation, aucun traceur optionnel n’est déposé avant consentement.</p>
<h2>Base légale</h2>
<p>Les cookies essentiels reposent sur la nécessité de fournir et sécuriser le service. Les cookies de mesure d’audience non exemptés et ceux de services tiers reposent sur votre consentement préalable.</p>
<h2>Paramétrage du navigateur</h2>
<p>Vous pouvez également supprimer ou bloquer les cookies dans votre navigateur. Le blocage des cookies strictement nécessaires peut empêcher l’authentification ou altérer certaines fonctions.</p>
<h2>Évolution de la politique</h2>
<p>La liste est actualisée lors de l’ajout, de la suppression ou de la modification d’un traceur. Les paramètres réels de production prévalent sur les fonctionnalités seulement prévues mais non activées.</p>
<p><small>Dernière mise à jour : 9 décembre 2026.</small></p>
HTML,
            ],
        ];
    }

    public static function content(string $slug): string
    {
        foreach (self::pages() as $page) {
            if ($page['slug'] === $slug) {
                return $page['content'];
            }
        }

        throw new \InvalidArgumentException(sprintf('Page légale inconnue : %s', $slug));
    }
}
