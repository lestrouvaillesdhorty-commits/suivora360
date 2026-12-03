<?php

namespace App\Models;

use App\Core\Database;

class Dossier
{
    public const ETAPES = ['qualifie', 'sourcing', 'cotation', 'commande', 'livraison', 'cloture'];

    public const ETAPES_LABELS = [
        'qualifie' => 'Qualifié',
        'sourcing' => 'Sourcing',
        'cotation' => 'Cotation',
        'commande' => 'Commande',
        'livraison' => 'Livraison',
        'cloture' => 'Clôturé',
    ];

    /**
     * Type de dossier (section 9 de la feuille de route, verrouillé 29/09) :
     * discriminant qui active/masque des champs additionnels sur Offre/Commande
     * et adapte le vocabulaire affiché (voir libelleFournisseur()) — ne change
     * jamais la forme du pipeline (Consultation → Offres → Comparateur →
     * Cotation → Commande), identique pour les 4 types.
     */
    public const TYPES = ['achat_sourcing', 'transport_logistique', 'prestation_entreprise', 'autre'];

    public const TYPES_LABELS = [
        'achat_sourcing' => 'Achat / Sourcing',
        'transport_logistique' => 'Transport / Logistique',
        'prestation_entreprise' => 'Prestation entreprise',
        'autre' => 'Autre',
    ];

    /**
     * Déduction automatique du type de dossier à partir de l'Activité de la
     * demande d'origine (mapping verrouillé 29/09) — reste modifiable
     * manuellement après coup si le cas déborde du mapping.
     */
    public const ACTIVITE_TO_TYPE = [
        'Sourcing et approvisionnement' => 'achat_sourcing',
        'Import' => 'achat_sourcing',
        'Export' => 'achat_sourcing',
        'Négoce international' => 'achat_sourcing',
        'Transport et logistique' => 'transport_logistique',
        'Dédouanement et transit' => 'transport_logistique',
        'Représentation commerciale' => 'prestation_entreprise',
        'Prestation de service' => 'prestation_entreprise',
        'Autre' => 'autre',
    ];

    public static function deduireType(?string $activite): string
    {
        $type = self::ACTIVITE_TO_TYPE[$activite ?? ''] ?? null;
        if ($type === null && $activite) {
            $comme = Activite::comme($activite);
            $type = $comme !== null ? (self::ACTIVITE_TO_TYPE[$comme] ?? null) : null;
        }
        return $type ?? 'autre';
    }

    /**
     * Vocabulaire adaptatif : une seule fonction centralisée pour le mot
     * utilisé à la place de "Fournisseur" selon le type de dossier (même
     * esprit que ETAPES_LABELS) — chaque vue l'appelle au lieu d'écrire le
     * mot en dur.
     */
    public static function libelleFournisseur(?string $type): string
    {
        return match ($type) {
            'transport_logistique' => 'Transitaire',
            'prestation_entreprise' => 'Prestataire',
            default => 'Fournisseur',
        };
    }

    /**
     * [ajouté 06/10, report de la maquette Dossiers] Onglets de la fiche
     * Dossier — voir DossierController::show().
     */
    public const ONGLETS = ['synthese', 'besoin', 'achats', 'cotations', 'execution', 'documents', 'suivi', 'messages', 'equipe'];

    /**
     * [ajouté 06/10, report de la maquette Dossiers, cahier des charges
     * section 9] Sous-type d'un dossier "Prestation entreprise" — n'existe
     * pas pour les 3 autres types de dossier. Discriminant purement
     * d'affichage (comme TYPES ci-dessus) : adapte seulement les 2 champs
     * de mesure de l'onglet Exécution (voir TYPES_PRESTATION_CHAMPS), sans
     * jamais changer le parcours (évaluation → chiffrage → cotation →
     * accord client → intervention → clôturé, identique pour tous les
     * types de prestation). La case "Visite terrain nécessaire" (colonne
     * visite_terrain_necessaire) est volontairement indépendante de ce
     * type : c'est une case à cocher manuelle, jamais déduite ou
     * pré-cochée différemment selon le type_prestation — point validé
     * explicitement par Marie Laure le 06/10 ("pas une règle automatique
     * figée par type dans le code"). Proposé à Marie Laure et validé le
     * 06/10 avant codage (voir modules-verrouilles.md section 2).
     */
    public const TYPES_PRESTATION = ['phytosanitaire', 'maintenance', 'nettoyage', 'installation', 'autre'];

    public const TYPES_PRESTATION_LABELS = [
        'phytosanitaire' => 'Phytosanitaire',
        'maintenance' => 'Maintenance',
        'nettoyage' => 'Nettoyage',
        'installation' => 'Installation',
        'autre' => 'Autre',
    ];

    /**
     * Libellés des 2 champs de mesure adaptatifs selon le type de
     * prestation (le second est absent pour "autre", qui n'a qu'un champ
     * libre "Précisions") — validés par Marie Laure le 06/10. Stockage : 2
     * colonnes génériques (prestation_mesure_1/2) plutôt que des colonnes
     * dédiées par type, dans le même esprit minimal que
     * demandes.qualification_notes (voir section 1 de modules-verrouilles.md)
     * — point signalé comme "à affiner plus tard" par Marie Laure, pas figé
     * définitivement.
     */
    public const TYPES_PRESTATION_CHAMPS = [
        'phytosanitaire' => ['Surface à traiter', 'Type de nuisible / traitement'],
        'maintenance' => ["Équipement / installation concernée", "Fréquence d'entretien prévue"],
        'nettoyage' => ['Surface / zone à nettoyer', 'Nature de la salissure'],
        'installation' => ['Équipement à installer', 'Spécifications techniques'],
        'autre' => ['Précisions', null],
    ];

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM dossiers WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findByDemande(int $demandeId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM dossiers WHERE demande_id = ?');
        $stmt->execute([$demandeId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function visibleFor(array $user, array $filters = []): array
    {
        $filialeIds = Filiale::visibleIdsFor($user);
        if (empty($filialeIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($filialeIds), '?'));
        $sql = "SELECT d.*, f.nom AS filiale_nom,
                (SELECT c.nom FROM demandes dm INNER JOIN clients c ON c.id = dm.client_id WHERE dm.id = d.demande_id) AS client_nom
                FROM dossiers d
                INNER JOIN filiales f ON f.id = d.filiale_id
                WHERE d.filiale_id IN ($placeholders)" . \App\Models\ActiviteAcces::sqlDossier('d.id');
        $params = $filialeIds;

        // [07/10, refonte liste] filtres supplémentaires : type de dossier, filiale, « mes dossiers », « à clôturer » (actif à l'étape Livraison).
        if (!empty($filters['type_dossier'])) {
            $sql .= ' AND d.type_dossier = ?';
            $params[] = $filters['type_dossier'];
        }
        if (!empty($filters['filiale_id'])) {
            $sql .= ' AND d.filiale_id = ?';
            $params[] = (int) $filters['filiale_id'];
        }
        if (!empty($filters['mes_dossiers']) && !empty($user['id'])) {
            $sql .= ' AND d.responsable_id = ?';
            $params[] = (int) $user['id'];
        }
        if (!empty($filters['statut']) && $filters['statut'] === 'a_cloturer') {
            $sql .= " AND d.statut = 'actif' AND d.etape = 'livraison'";
        } elseif (!empty($filters['statut']) && $filters['statut'] === 'en_retard') {
            // "En retard" n'est pas une valeur stockée : un dossier actif dont
            // l'échéance est dépassée.
            $sql .= " AND d.statut = 'actif' AND d.echeance IS NOT NULL AND d.echeance < ?";
            $params[] = date('Y-m-d');
        } elseif (!empty($filters['statut']) && $filters['statut'] !== 'a_cloturer') {
            $sql .= ' AND d.statut = ?';
            $params[] = $filters['statut'];
        } elseif (empty($filters['inclure_annules'])) {
            // [08/10] Les dossiers annulés ne sont visibles que dans leur onglet « Annulés ».
            $sql .= " AND d.statut <> 'annule'";
        }
        if (!empty($filters['etape'])) {
            $sql .= ' AND d.etape = ?';
            $params[] = $filters['etape'];
        }
        if (!empty($filters['responsable_id'])) {
            $sql .= ' AND d.responsable_id = ?';
            $params[] = $filters['responsable_id'];
        }
        // [07/10, module Clients] Dossiers d'un client (via la demande d'origine) ou d'un ensemble de clients.
        if (!empty($filters['client_id'])) {
            $sql .= ' AND d.demande_id IN (SELECT id FROM demandes WHERE client_id = ?)';
            $params[] = (int) $filters['client_id'];
        }
        if (isset($filters['client_ids']) && is_array($filters['client_ids'])) {
            if (empty($filters['client_ids'])) {
                $sql .= ' AND 1 = 0';
            } else {
                $phc = implode(',', array_fill(0, count($filters['client_ids']), '?'));
                $sql .= " AND d.demande_id IN (SELECT id FROM demandes WHERE client_id IN ($phc))";
                foreach ($filters['client_ids'] as $cid) {
                    $params[] = (int) $cid;
                }
            }
        }
        if (!empty($filters['recherche'])) {
            $sql .= ' AND (d.reference LIKE ? OR d.objet LIKE ? OR d.demande_id IN (SELECT dm2.id FROM demandes dm2 INNER JOIN clients c2 ON c2.id = dm2.client_id WHERE c2.nom LIKE ?))';
            $like = '%' . $filters['recherche'] . '%';
            array_push($params, $like, $like, $like);
        }
        if (!empty($filters['date_debut'])) {
            $sql .= ' AND d.created_at >= ?';
            $params[] = $filters['date_debut'];
        }
        if (!empty($filters['date_fin'])) {
            $sql .= ' AND d.created_at <= ?';
            $params[] = $filters['date_fin'] . ' 23:59:59';
        }

        $sql .= ' ORDER BY d.created_at DESC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function userCanAccess(array $user, array $dossier): bool
    {
        return Filiale::userCanAccess($user, (int) $dossier['filiale_id']);
    }

    /**
     * Qualifie une demande : crée le dossier lié (1 demande = 1 dossier) et
     * fait passer la demande au statut "qualifiée". Opération transactionnelle
     * pour éviter l'état incohérent vu dans le prototype précédent (demande
     * qualifiée sans dossier créé).
     */
    public static function createFromDemande(int $demandeId, array $data): int
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $demande = Demande::find($demandeId);
            if (!$demande) {
                throw new \RuntimeException('Demande introuvable.');
            }
            if ($demande['statut'] !== 'qualifiee') {
                throw new \RuntimeException("La demande doit d'abord être qualifiée (voie Nouvelle demande ou Reprise) avant de créer un dossier.");
            }

            $existing = self::findByDemande($demandeId);
            if ($existing) {
                $pdo->rollBack();
                return (int) $existing['id'];
            }

            $filiale = Filiale::find((int) $demande['filiale_id']);
            $numero = Compteur::next((int) $filiale['organisation_id'], 'dossier');
            $reference = Compteur::formatReference('DOS', $numero);

            $typeDossier = $data['type_dossier'] ?? '';
            if (!in_array($typeDossier, self::TYPES, true)) {
                $typeDossier = self::deduireType($demande['activite'] ?? null);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO dossiers
                 (demande_id, filiale_id, reference, objet, etape, statut, type_dossier, responsable_id, priorite, echeance, notes, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $now = date('Y-m-d H:i:s');
            $stmt->execute([
                $demandeId,
                $demande['filiale_id'],
                $reference,
                $demande['objet'],
                'qualifie',
                'actif',
                $typeDossier,
                (\App\Core\Tenant::responsableDeFiliale($data['responsable_id'] ?? null, (int) $demande['filiale_id']) ?: $demande['responsable_id']),
                $data['priorite'] ?: $demande['priorite'],
                $data['echeance'] ?: $demande['echeance'],
                '',
                $now,
                $now,
            ]);
            $dossierId = (int) $pdo->lastInsertId();

            $update = $pdo->prepare("UPDATE demandes SET statut = 'qualifiee' WHERE id = ?");
            $update->execute([$demandeId]);

            $pdo->commit();
            return $dossierId;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    // ----- Dossier perdu : toutes les cotations sont refusées ; il se rouvre si le client revient -----

    public static function estPerdu(array $dossier): bool
    {
        return ($dossier['statut'] ?? '') === 'perdu';
    }

    /** Passe un dossier actif en « perdu » (vrai si le statut a changé). */
    public static function marquerPerdu(int $id): bool
    {
        $stmt = Database::connection()->prepare("UPDATE dossiers SET statut = 'perdu', updated_at = ? WHERE id = ? AND statut = 'actif'");
        $stmt->execute([date('Y-m-d H:i:s'), $id]);
        return $stmt->rowCount() > 0;
    }

    /** Rouvre un dossier perdu (le client est revenu) : redevient actif, à l'étape où il était. */
    public static function rouvrirSiPerdu(int $id): bool
    {
        $stmt = Database::connection()->prepare("UPDATE dossiers SET statut = 'actif', updated_at = ? WHERE id = ? AND statut = 'perdu'");
        $stmt->execute([date('Y-m-d H:i:s'), $id]);
        return $stmt->rowCount() > 0;
    }

    /** Reste-t-il une cotation encore en jeu (brouillon, envoyée, acceptée) sur ce dossier ? */
    public static function aCotationEnJeu(int $id): bool
    {
        $stmt = Database::connection()->prepare("SELECT COUNT(*) FROM cotations WHERE dossier_id = ? AND statut IN ('brouillon', 'envoyee', 'acceptee')");
        $stmt->execute([$id]);
        return (int) $stmt->fetchColumn() > 0;
    }

    // ----- [ajouté 08/10, demande de Marie Laure] Annulation d'un dossier (avec motif) -----

    public static function estAnnule(array $dossier): bool
    {
        return ($dossier['statut'] ?? '') === 'annule';
    }

    /** Les colonnes motif/date/auteur existent-elles (migration v26 passée) ? */
    public static function colonnesAnnulation(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                Database::connection()->query('SELECT annule_motif, annule_le, annule_par FROM dossiers LIMIT 1');
                $ok = true;
            } catch (\Throwable $e) {
                $ok = false;
            }
        }
        return $ok;
    }

    /** Raisons empêchant l'annulation (le dossier reste alors à clôturer, pas à annuler). */
    public static function obstaclesAnnulation(int $id): array
    {
        $obstacles = [];
        $stmt = Database::connection()->prepare("SELECT COUNT(*) FROM factures WHERE dossier_id = ? AND statut <> 'annulee'");
        $stmt->execute([$id]);
        $n = (int) $stmt->fetchColumn();
        if ($n > 0) {
            $obstacles[] = $n . ' facture(s) active(s) : annulez-les d\'abord dans le module Factures, ou clôturez le dossier.';
        }
        return $obstacles;
    }

    /** Éléments liés, pour avertir avant l'annulation. */
    public static function elementsLies(int $id): array
    {
        $pdo = Database::connection();
        $r = [];
        foreach (['consultations_fournisseur' => 'consultation(s)', 'cotations' => 'cotation(s)', 'commandes' => 'commande(s)', 'bons_commande_fournisseur' => 'bon(s) de commande fournisseur'] as $table => $lib) {
            try {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE dossier_id = ?");
                $stmt->execute([$id]);
                $n = (int) $stmt->fetchColumn();
                if ($n > 0) {
                    $r[] = $n . ' ' . $lib;
                }
            } catch (\Throwable $e) {
            }
        }
        return $r;
    }

    public static function annuler(int $id, string $motif, int $userId): void
    {
        $pdo = Database::connection();
        $now = date('Y-m-d H:i:s');
        if (self::colonnesAnnulation()) {
            $stmt = $pdo->prepare("UPDATE dossiers SET statut = 'annule', annule_motif = ?, annule_le = ?, annule_par = ?, updated_at = ? WHERE id = ?");
            $stmt->execute([$motif, $now, $userId, $now, $id]);
        } else {
            $stmt = $pdo->prepare("UPDATE dossiers SET statut = 'annule', updated_at = ? WHERE id = ?");
            $stmt->execute([$now, $id]);
        }
    }

    /** Remet le dossier dans l'état que son étape indique (clôturé si étape « clôturé », sinon actif). */
    public static function reactiver(int $id): void
    {
        $dossier = self::find($id);
        if (!$dossier || !self::estAnnule($dossier)) {
            return;
        }
        $statut = $dossier['etape'] === 'cloture' ? 'cloture' : 'actif';
        $pdo = Database::connection();
        $now = date('Y-m-d H:i:s');
        if (self::colonnesAnnulation()) {
            $stmt = $pdo->prepare('UPDATE dossiers SET statut = ?, annule_motif = NULL, annule_le = NULL, annule_par = NULL, updated_at = ? WHERE id = ?');
            $stmt->execute([$statut, $now, $id]);
        } else {
            $stmt = $pdo->prepare('UPDATE dossiers SET statut = ?, updated_at = ? WHERE id = ?');
            $stmt->execute([$statut, $now, $id]);
        }
    }

    /** Un dossier annulé est figé : refuse l'action et revient à la fiche. */
    public static function refuserSiAnnule(array $dossier): void
    {
        if (self::estAnnule($dossier)) {
            \App\Core\View::flash('erreur', 'Ce dossier est annulé : il est conservé pour l\'historique mais ne peut plus avancer. Réactivez-le d\'abord si nécessaire.');
            header('Location: /index.php?r=dossiers/' . (int) $dossier['id']);
            exit;
        }
    }

    public static function colonnesMotifCloture(): bool
    {
        return \App\Core\Schema::colonne('dossiers', 'motif_cloture') && MotifPerte::disponible();
    }

    /** Le dossier a-t-il une commande ? (sinon sa clôture est une perte : motif obligatoire) */
    public static function aCommande(int $id): bool
    {
        try {
            $st = Database::connection()->prepare('SELECT COUNT(*) FROM commandes WHERE dossier_id = ?');
            $st->execute([$id]);
            return (int) $st->fetchColumn() > 0;
        } catch (\Throwable $e) {
            return true;
        }
    }

    public static function enregistrerMotifCloture(int $id, int $filialeId, string $code, string $detail = ''): bool
    {
        if (!self::colonnesMotifCloture() || !MotifPerte::valide($filialeId, $code)) {
            return false;
        }
        Database::connection()->prepare('UPDATE dossiers SET motif_cloture = ?, motif_cloture_detail = ?, motif_cloture_le = COALESCE(motif_cloture_le, ?) WHERE id = ?')
            ->execute([$code, mb_substr(trim($detail), 0, 300) ?: null, date('Y-m-d H:i:s'), $id]);
        return true;
    }

    public static function updateEtape(int $id, string $etape): void
    {
        if (!in_array($etape, self::ETAPES, true)) {
            throw new \InvalidArgumentException('Étape invalide.');
        }
        $statut = $etape === 'cloture' ? 'cloture' : 'actif';
        $stmt = Database::connection()->prepare('UPDATE dossiers SET etape = ?, statut = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$etape, $statut, date('Y-m-d H:i:s'), $id]);
    }

    /**
     * Fait avancer le dossier à l'étape donnée, jamais en arrière (et jamais s'il est annulé ou clôturé).
     * Utilisé par les actions du parcours (consultation envoyée, offre retenue, cotation acceptée).
     * Renvoie true si l'étape a changé.
     */
    public static function avancerA(int $id, string $etape, ?int $userId = null): bool
    {
        $d = self::find($id);
        if (!$d || self::estAnnule($d) || $d['statut'] !== 'actif') {
            return false;
        }
        $actuel = array_search($d['etape'], self::ETAPES, true);
        $cible = array_search($etape, self::ETAPES, true);
        if ($cible === false || ($actuel !== false && $cible <= $actuel)) {
            return false;
        }
        self::updateEtape($id, $etape);
        \App\Models\AuditLog::log((int) $d['filiale_id'], (int) ($userId ?? (\App\Core\Auth::user()['id'] ?? 0)), 'etape_auto_dossier', 'dossier', $id, $etape);
        return true;
    }

    /**
     * Aligne l'étape du dossier sur l'état réel de la commande, dans les deux sens (Commande ⇄ Livraison).
     * Le dossier est « en Livraison » dès que l'expédition, le transitaire et le dédouanement sont terminés
     * (ou sans objet) ; si l'une de ces étapes est remise « à faire » ou « en cours », il revient en « Commande ».
     * Ne touche jamais un dossier clôturé ou annulé, ni les autres étapes. Renvoie true si l'étape a changé.
     */
    public static function aligneSurCommande(int $id): bool
    {
        try {
            $d = self::find($id);
            if (!$d || self::estAnnule($d) || $d['statut'] !== 'actif' || !in_array($d['etape'], ['commande', 'livraison'], true)) {
                return false;
            }
            $cmd = Commande::findByDossier($id);
            if (!$cmd) { return false; }
            $avantLivraison = true;
            foreach (Commande::steps((int) $cmd['id']) as $st) {
                if (in_array($st['libelle'], ['expedition', 'transitaire', 'douane'], true) && !in_array($st['statut'], ['termine', Commande::STATUT_INCLUS], true)) {
                    $avantLivraison = false;
                }
            }
            $cible = $avantLivraison ? 'livraison' : 'commande';
            if ($cible === $d['etape']) { return false; }
            self::updateEtape($id, $cible);
            \App\Models\AuditLog::log((int) $d['filiale_id'], (int) (\App\Core\Auth::user()['id'] ?? 0), 'etape_auto_dossier', 'dossier', $id, $cible);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Rattrape l'étape du dossier d'après ce qui a réellement été fait (jamais en arrière) :
     * une consultation envoyée → Sourcing ; une offre retenue ou une cotation envoyée → Cotation ;
     * une cotation acceptée ou une commande → Commande. Appelé à l'ouverture du dossier et quand
     * le statut d'une consultation change à la main. Renvoie true si l'étape a changé.
     */
    public static function synchroniserEtape(int $id): bool
    {
        try {
            $cible = null;
            foreach (ConsultationFournisseur::forDossier($id) as $c) {
                if (($c['statut'] ?? 'a_envoyer') !== 'a_envoyer') { $cible = 'sourcing'; break; }
            }
            if (Offre::retenueForDossier($id)) { $cible = 'cotation'; }
            $cot = Cotation::latestForDossier($id);
            if ($cot && in_array($cot['statut'], ['envoyee', 'acceptee'], true)) { $cible = 'cotation'; }
            if (($cot && $cot['statut'] === 'acceptee') || Commande::findByDossier($id)) { $cible = 'commande'; }
            return $cible !== null && self::avancerA($id, $cible);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Pourcentage d'avancement dans le pipeline du dossier (qualifié → ...
     * → clôturé), basé sur la position de l'étape courante dans ETAPES.
     * qualifié = 0 %, clôturé = 100 %, les étapes intermédiaires réparties
     * également entre les deux (demande de Marie Laure, 03/10 : voir en un
     * coup d'œil à quel niveau se situe chaque dossier).
     */
    public static function progression(string $etape): int
    {
        $index = array_search($etape, self::ETAPES, true);
        if ($index === false) {
            return 0;
        }
        $total = count(self::ETAPES) - 1;
        return $total > 0 ? (int) round($index / $total * 100) : 0;
    }

    /**
     * Liste complète des étapes avec leur état par rapport à l'étape
     * courante ('fait' / 'en_cours' / 'a_venir') — pour afficher un
     * mini-stepper listant toutes les étapes plutôt que seulement l'étape
     * en cours.
     */
    public static function etapesAvecStatut(string $etapeActuelle): array
    {
        $indexActuel = array_search($etapeActuelle, self::ETAPES, true);
        $result = [];
        foreach (self::ETAPES as $i => $etape) {
            if ($indexActuel === false) {
                $etat = 'a_venir';
            } elseif ($i < $indexActuel) {
                $etat = 'fait';
            } elseif ($i === $indexActuel) {
                $etat = 'en_cours';
            } else {
                $etat = 'a_venir';
            }
            $result[] = ['code' => $etape, 'label' => self::ETAPES_LABELS[$etape], 'etat' => $etat];
        }
        return $result;
    }

    public static function updateType(int $id, string $type): void
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Type de dossier invalide.');
        }
        $stmt = Database::connection()->prepare('UPDATE dossiers SET type_dossier = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$type, date('Y-m-d H:i:s'), $id]);
    }

    public static function updateNotes(int $id, string $notes): void
    {
        $stmt = Database::connection()->prepare('UPDATE dossiers SET notes = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$notes, date('Y-m-d H:i:s'), $id]);
    }

    /**
     * [ajouté 06/10, report de la maquette Dossiers] Onglet Exécution,
     * déclinaison Prestation entreprise — type de prestation, case "visite
     * terrain nécessaire" (jamais déduite automatiquement du type, voir
     * TYPES_PRESTATION_CHAMPS ci-dessus) et les 2 champs de mesure
     * adaptatifs. Volontairement permissif sur $typePrestation (pas
     * d'exception si vide/inconnu) : ce bloc ne s'affiche que sur un
     * dossier "Prestation entreprise", et un type non choisi reste un état
     * valide ("À préciser") plutôt qu'une erreur bloquante.
     */
    /**
     * [étendu 06/10, migrate_v16.php] $evaluation porte les champs de la
     * carte "Évaluation du besoin" de la maquette (site, technicien, délai
     * estimé, constat, contraintes d'intervention) — report fidèle demandé
     * par Marie Laure le 06/10, distinct des "contraintes" de qualification
     * de la Demande affichées sur l'onglet Besoin (voir migrate_v16.php).
     * Clés optionnelles, toutes nullables : 'site', 'technicien',
     * 'delai_estime', 'constat', 'contraintes'.
     */
    public static function updatePrestation(int $id, ?string $typePrestation, bool $visiteTerrainNecessaire, ?string $mesure1, ?string $mesure2, array $evaluation = []): void
    {
        if ($typePrestation !== null && !in_array($typePrestation, self::TYPES_PRESTATION, true)) {
            throw new \InvalidArgumentException('Type de prestation invalide.');
        }
        $stmt = Database::connection()->prepare(
            'UPDATE dossiers SET type_prestation = ?, visite_terrain_necessaire = ?, prestation_mesure_1 = ?, prestation_mesure_2 = ?,
             prestation_site = ?, prestation_technicien = ?, prestation_delai_estime = ?, prestation_constat = ?, prestation_contraintes = ?,
             updated_at = ? WHERE id = ?'
        );
        $stmt->execute([
            $typePrestation,
            $visiteTerrainNecessaire ? 1 : 0,
            $mesure1,
            $mesure2,
            $evaluation['site'] ?? null,
            $evaluation['technicien'] ?? null,
            $evaluation['delai_estime'] ?? null,
            $evaluation['constat'] ?? null,
            $evaluation['contraintes'] ?? null,
            date('Y-m-d H:i:s'),
            $id,
        ]);
    }

    /**
     * [ajouté 03/10] $filialeIds/$activite : filtres optionnels du switcher
     * Tableau de bord (voir DashboardController) — null = comportement
     * d'origine. L'Activité n'existe que sur la Demande d'origine, d'où la
     * jointure sur `demandes` dès que `$activite` est fourni.
     */
    public static function counts(array $user, ?array $filialeIds = null, ?string $activite = null): array
    {
        $filialeIds = $filialeIds ?? Filiale::visibleIdsFor($user);
        if (empty($filialeIds)) {
            return ['actifs' => 0, 'en_retard' => 0];
        }
        $placeholders = implode(',', array_fill(0, count($filialeIds), '?'));
        $join = $activite ? ' INNER JOIN demandes dm ON dm.id = d.demande_id' : '';
        $clauseActivite = ($activite ? ' AND dm.activite = ?' . Demande::sousFiltresSql('dm') : '') . \App\Models\ActiviteAcces::sqlDossier('d.id');

        $sql = "SELECT COUNT(*) FROM dossiers d$join WHERE d.statut = 'actif' AND d.filiale_id IN ($placeholders)$clauseActivite";
        $params = $activite ? array_merge($filialeIds, [$activite]) : $filialeIds;
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        $actifs = (int) $stmt->fetchColumn();

        $sql = "SELECT COUNT(*) FROM dossiers d$join
                WHERE d.statut = 'actif' AND d.echeance IS NOT NULL AND d.echeance < ?
                AND d.filiale_id IN ($placeholders)$clauseActivite";
        $params = array_merge([date('Y-m-d')], $filialeIds);
        if ($activite) {
            $params[] = $activite;
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        $enRetard = (int) $stmt->fetchColumn();

        return ['actifs' => $actifs, 'en_retard' => $enRetard];
    }

    /**
     * Dossiers actifs dont l'échéance arrive dans les prochains jours (pas
     * encore en retard) — bloc "échéances à venir" du tableau de bord.
     */
    /**
     * L'échéance interne du dossier suit la validité du devis en cours (brouillon ou envoyé) :
     * c'est la date avant laquelle le client doit répondre. Sans devis en cours ou sans validité, elle ne change pas.
     */
    public static function aligneEcheanceSurCotation(int $dossierId): bool
    {
        try {
            $pdo = Database::connection();
            $st = $pdo->prepare("SELECT MAX(validite_devis) FROM cotations WHERE dossier_id = ? AND statut IN ('brouillon', 'envoyee') AND validite_devis IS NOT NULL AND validite_devis != ''");
            $st->execute([$dossierId]);
            $v = $st->fetchColumn();
            if (!$v) {
                return false;
            }
            $up = $pdo->prepare("UPDATE dossiers SET echeance = ?, updated_at = ? WHERE id = ? AND statut = 'actif' AND (echeance IS NULL OR echeance != ?)");
            $up->execute([$v, date('Y-m-d H:i:s'), $dossierId, $v]);
            return $up->rowCount() > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function echeancesAVenirFor(array $user, int $jours = 7, int $limite = 8, ?array $filialeIds = null, ?string $activite = null): array
    {
        $filialeIds = $filialeIds ?? Filiale::visibleIdsFor($user);
        if (empty($filialeIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($filialeIds), '?'));
        $join = $activite ? ' INNER JOIN demandes dm ON dm.id = d.demande_id' : '';
        $sql = "SELECT d.* FROM dossiers d$join
                WHERE d.filiale_id IN ($placeholders)
                AND d.statut = 'actif'
                AND d.echeance IS NOT NULL AND d.echeance >= ? AND d.echeance <= ?" . \App\Models\ActiviteAcces::sqlDossier('d.id');
        $params = array_merge($filialeIds, [date('Y-m-d'), date('Y-m-d', strtotime('+' . $jours . ' days'))]);
        if ($activite) {
            $sql .= ' AND dm.activite = ?' . Demande::sousFiltresSql('dm');
            $params[] = $activite;
        }
        $sql .= ' ORDER BY d.echeance ASC LIMIT ' . (int) $limite;
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
