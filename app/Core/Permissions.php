<?php

namespace App\Core;

/**
 * Rôles fins (Phase 4) — remplace le modèle binaire dirigeant/employé.
 * ---------------------------------------------------------------------
 * 6 rôles, comme dans la V1 de référence : Propriétaire, Admin
 * d'organisation, Achats, Commercial, Finance, Lecture seule.
 *
 * Ce fichier centralise les règles pour que tout contrôleur (et toute vue)
 * pose la même question de la même façon : Permissions::can($user, ...).
 * Rien ici ne touche à l'isolation par filiale (Filiale::userCanAccess) —
 * c'est un axe séparé et orthogonal : un rôle donne des droits sur des
 * *actions*, la filiale donne accès à un *périmètre* de données.
 */
class Permissions
{
    public const ROLES = [
        'proprietaire' => 'Propriétaire',
        'admin_organisation' => "Admin d'organisation",
        'achats' => 'Achats',
        'commercial' => 'Commercial',
        'finance' => 'Finance',
        'lecture_seule' => 'Lecture seule',
    ];

    /** Rôles qui voient toutes les filiales de leur organisation (comme l'ancien "dirigeant"). */
    private const ROLES_TOUTES_FILIALES = ['proprietaire', 'admin_organisation'];

    /** Filiales/Utilisateurs : administration de l'organisation elle-même. */
    private const ROLES_ADMIN = ['proprietaire', 'admin_organisation'];

    /** Paramètres de calcul (taux, marge/TVA par défaut) : administratif + finance. */
    private const ROLES_PARAMETRES = ['proprietaire', 'admin_organisation', 'finance'];

    /**
     * Marge (marge_pourcentage / marge_montant sur une cotation) : donnée
     * sensible, mais que Achats et Commercial doivent voir pour coter le
     * client ensemble (confirmé par Marie Laure le 03/10 après discussion
     * avec l'entreprise cliente — ce sont les Achats qui fixent la marge,
     * au moment de coter le client juste après avoir validé l'offre
     * fournisseur, en synergie avec le Commercial). Voir ROLES_MODIFIER_MARGES
     * ci-dessous pour qui peut la *saisir*.
     */
    private const ROLES_MARGES = ['proprietaire', 'admin_organisation', 'finance', 'achats', 'commercial'];

    /**
     * Qui peut *toujours* saisir/modifier la marge (montant d'achat, % de
     * marge) sur une cotation, quelle que soit la filiale — Achats la fixe
     * normalement, Propriétaire/Admin/Finance supervisent.
     *
     * Le Commercial n'est PAS dans cette liste fixe : par défaut il voit la
     * marge (ROLES_MARGES) sans pouvoir la modifier, mais ce verrou est
     * configurable par filiale (paramètre `commercial_peut_modifier_marge`,
     * décoché par défaut) — décision du 03/10 révisée le même jour : "ne
     * verrouille pas la marge au commercial, laisse le choix au dirigeant
     * ou à l'admin de verrouiller ça". Voir canModifierMarge() ci-dessous.
     */
    private const ROLES_MODIFIER_MARGES = ['proprietaire', 'admin_organisation', 'finance', 'achats'];

    /** Décision au Comparateur ("Retenir cette offre" / "Revenir sur une décision"). */
    private const ROLES_VALIDATION_OFFRES = ['proprietaire', 'achats'];

    /**
     * Création/modification d'une Cotation (prix client) : Commercial et
     * Achats travaillent en synergie sur ce module (décision du 03/10) —
     * Achats y fixe la marge, Commercial gère le reste (client, conditions).
     */
    private const ROLES_GESTION_COTATIONS = ['proprietaire', 'admin_organisation', 'commercial', 'finance', 'achats'];

    /**
     * [07/10, module Clients] Données financières d'un client (cotations
     * acceptées, facturé, encaissé, reste à encaisser) et export de la liste
     * des clients : réservés aux rôles qui gèrent la relation commerciale ou
     * la finance. Les autres rôles ne voient pas l'onglet Finances.
     */
    private const ROLES_CLIENTS_FINANCE = ['proprietaire', 'admin_organisation', 'finance', 'commercial'];

    /** Module Fournisseurs (07/10) : onglet Finances et export de la liste. */
    private const ROLES_FOURNISSEURS_FINANCE = ['proprietaire', 'admin_organisation', 'finance', 'achats'];

    /** Décision de qualification d'un fournisseur (la saisie de critères reste ouverte à tout rôle en écriture). */
    private const ROLES_QUALIFICATION_FOURNISSEUR = ['proprietaire', 'admin_organisation', 'achats'];

    /** [07/10] Bon de commande fournisseur : l'établir / le modifier / l'envoyer. Le consulter = rôles ayant accès aux finances fournisseur. */
    private const ROLES_BON_COMMANDE_FOURNISSEUR = ['proprietaire', 'admin_organisation', 'achats'];

    /**
     * Module Pilotage (analyse par période/activité/responsable) : expose la
     * valeur active et la marge prévisionnelle, données au même niveau de
     * sensibilité que la marge sur une Cotation — mêmes rôles que
     * ROLES_MARGES/ROLES_PARAMETRES.
     */
    private const ROLES_PILOTAGE = ['proprietaire', 'admin_organisation', 'finance'];

    public static function label(string $role): string
    {
        return self::ROLES[$role] ?? $role;
    }

    public static function isValidRole(string $role): bool
    {
        return array_key_exists($role, self::ROLES);
    }

    public static function seesAllFiliales(string $role): bool
    {
        return in_array($role, self::ROLES_TOUTES_FILIALES, true);
    }

    /** Voit toutes les filiales de l'entreprise : rôle Propriétaire/Admin, ou case « Voit tous les dossiers » cochée pour la personne (migrate_v88). */
    public static function voitToutPour(array $user): bool
    {
        return self::seesAllFiliales((string) ($user['role'] ?? '')) || !empty($user['voit_tout']);
    }

    public static function isAdmin(string $role): bool
    {
        return in_array($role, self::ROLES_ADMIN, true);
    }

    public static function canManageParametres(string $role): bool
    {
        return in_array($role, self::ROLES_PARAMETRES, true);
    }

    public static function canSeeMarges(string $role): bool
    {
        return in_array($role, self::ROLES_MARGES, true);
    }

    /**
     * $filialeAutoriseCommercial vient du paramètre par filiale
     * `commercial_peut_modifier_marge` (voir Parametres::DEFAUTS) — seul le
     * rôle Commercial est concerné par ce toggle, les autres rôles de
     * ROLES_MODIFIER_MARGES restent toujours autorisés.
     */
    public static function canModifierMarge(string $role, bool $filialeAutoriseCommercial = false): bool
    {
        if (in_array($role, self::ROLES_MODIFIER_MARGES, true)) {
            return true;
        }
        return $role === 'commercial' && $filialeAutoriseCommercial;
    }

    public static function canValiderOffres(string $role): bool
    {
        return AccesModules::permission('valider_offres', $role, self::ROLES_VALIDATION_OFFRES);
    }

    public static function canGererCotations(string $role): bool
    {
        return in_array($role, self::ROLES_GESTION_COTATIONS, true);
    }

    public static function canVoirFinancesClient(string $role): bool
    {
        return in_array($role, self::ROLES_CLIENTS_FINANCE, true);
    }

    public static function canVoirFinancesFournisseur(string $role): bool
    {
        return in_array($role, self::ROLES_FOURNISSEURS_FINANCE, true);
    }

    public static function canGererBonCommandeFournisseur(string $role): bool
    {
        return AccesModules::permission('bon_commande_fournisseur', $role, self::ROLES_BON_COMMANDE_FOURNISSEUR);
    }

    public static function canQualifierFournisseur(string $role): bool
    {
        return AccesModules::permission('qualifier_fournisseur', $role, self::ROLES_QUALIFICATION_FOURNISSEUR);
    }

    public static function canVoirPilotage(string $role): bool
    {
        return in_array($role, self::ROLES_PILOTAGE, true);
    }

    /**
     * Lecture seule : jamais de création/modification/suppression/validation,
     * nulle part dans l'application — seule règle transversale à tous les
     * domaines qui n'ont pas de restriction plus spécifique ci-dessus.
     */
    public static function canWrite(string $role): bool
    {
        return $role !== 'lecture_seule';
    }

    /**
     * Seul un Propriétaire peut créer ou promouvoir un autre Propriétaire —
     * empêche un Admin d'organisation de s'auto-élever au rôle le plus haut.
     */
    public static function canAssignRole(string $assignerRole, string $targetRole): bool
    {
        if ($targetRole === 'proprietaire') {
            return $assignerRole === 'proprietaire';
        }
        return self::isAdmin($assignerRole);
    }
}
