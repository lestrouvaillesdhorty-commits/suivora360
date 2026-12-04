<?php

namespace App\Models;

use App\Core\Database;

/**
 * Grille unique des tarifs logistique (par sous-activité, destination et unité). Chaque tarif est saisi
 * dans une seule devise ; l'autre est calculée au taux EUR/FCFA des paramètres. Avant migrate_v85.php :
 * disponible() = false et rien ne change.
 */
class TarifLogistique
{
    public const UNITES = ['m3' => 'm³', 'kg' => 'kg', 'colis' => 'par colis', 'palette' => 'par palette', 'forfait' => 'forfait'];
    public const DEVISES = ['EUR', 'XAF'];

    public static function disponible(): bool
    {
        try {
            Database::connection()->query('SELECT 1 FROM tarifs_logistique LIMIT 1');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function lignes(int $filialeId): array
    {
        if (!self::disponible()) {
            return [];
        }
        $st = Database::connection()->prepare('SELECT * FROM tarifs_logistique WHERE filiale_id = ? AND actif = 1 ORDER BY sous_activite, destination, unite');
        $st->execute([$filialeId]);
        return $st->fetchAll();
    }

    public static function ajouter(int $filialeId, string $sousActivite, string $destination, string $unite, string $devise, float $vente, ?float $achat): bool
    {
        $sousActivite = trim(mb_substr($sousActivite, 0, 120));
        if (!self::disponible() || $sousActivite === '' || $vente < 0 || !isset(self::UNITES[$unite]) || !in_array($devise, self::DEVISES, true)) {
            return false;
        }
        Database::connection()->prepare('INSERT INTO tarifs_logistique (filiale_id, sous_activite, destination, unite, devise, tarif_vente, cout_achat, actif, created_at) VALUES (?,?,?,?,?,?,?,1,?)')
            ->execute([$filialeId, $sousActivite, trim(mb_substr($destination, 0, 120)), $unite, $devise, $vente, $achat, date('Y-m-d H:i:s')]);
        return true;
    }

    public static function supprimer(int $filialeId, int $id): void
    {
        if (self::disponible()) {
            Database::connection()->prepare('UPDATE tarifs_logistique SET actif = 0 WHERE id = ? AND filiale_id = ?')->execute([$id, $filialeId]);
        }
    }

    /** Tarif correspondant (même sous-activité, destination et unité), le plus récent, ou null. */
    public static function trouver(int $filialeId, string $sousActivite, string $destination, string $unite): ?array
    {
        if (!self::disponible() || $sousActivite === '') {
            return null;
        }
        $st = Database::connection()->prepare('SELECT * FROM tarifs_logistique WHERE filiale_id = ? AND actif = 1 AND sous_activite = ? AND unite = ? AND LOWER(destination) = LOWER(?) ORDER BY id DESC LIMIT 1');
        $st->execute([$filialeId, $sousActivite, $unite, trim($destination)]);
        return $st->fetch() ?: null;
    }

    /** Équivalent dans l'autre devise au taux EUR/FCFA : [montant, devise]. */
    public static function equivalent(float $montant, string $devise, float $tauxEurFcfa): array
    {
        return $devise === 'EUR' ? [$montant * $tauxEurFcfa, 'FCFA'] : [$montant / max($tauxEurFcfa, 0.0001), 'EUR'];
    }
}
