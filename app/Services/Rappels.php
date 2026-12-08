<?php

namespace App\Services;

use App\Core\Database;
use App\Models\Notification;

/**
 * [08/10] Rappels automatiques sans tâche planifiée : à la connexion / au chargement des pages
 * (au plus une fois par heure et par session), on notifie le responsable d'un dossier actif
 * dont l'échéance est dépassée (rappel au plus tous les 7 jours) ou tombe aujourd'hui / demain
 * (une seule fois). Ne lève jamais d'exception.
 */
class Rappels
{
    public static function pourUtilisateur(array $user, bool $force = false): void
    {
        try {
            if (!$force) {
                if (($_SESSION['rappels_ts'] ?? 0) > time() - 3600) {
                    return;
                }
                $_SESSION['rappels_ts'] = time();
            }

            $pdo = Database::connection();
            $stmt = $pdo->prepare(
                "SELECT id, filiale_id, reference, objet, echeance FROM dossiers
                 WHERE statut = 'actif' AND responsable_id = ? AND echeance IS NOT NULL AND echeance <= ? LIMIT 50"
            );
            $stmt->execute([(int) $user['id'], date('Y-m-d', strtotime('+1 day'))]);
            $aujourdhui = date('Y-m-d');
            foreach ($stmt->fetchAll() as $d) {
                $lien = '/index.php?r=dossiers/' . $d['id'];
                $libelle = $d['reference'] . ' — ' . $d['objet'];
                if ($d['echeance'] < $aujourdhui) {
                    if (Notification::existeRecente((int) $user['id'], 'dossier_en_retard', 'dossier', (int) $d['id'], 7)) {
                        continue;
                    }
                    $jours = (int) floor((strtotime($aujourdhui) - strtotime($d['echeance'])) / 86400);
                    Notification::notifier($user, (int) $d['filiale_id'], 'dossier_en_retard', 'Dossier en retard',
                        $libelle . ' : échéance dépassée de ' . $jours . ' jour' . ($jours > 1 ? 's' : '') . '.', $lien, 'dossier', (int) $d['id']);
                } else {
                    if (Notification::existeRecente((int) $user['id'], 'dossier_echeance_proche', 'dossier', (int) $d['id'], 3)) {
                        continue;
                    }
                    $quand = $d['echeance'] === $aujourdhui ? "aujourd'hui" : 'demain';
                    Notification::notifier($user, (int) $d['filiale_id'], 'dossier_echeance_proche', 'Échéance proche',
                        $libelle . ' : échéance ' . $quand . ' (' . date('d/m/Y', strtotime($d['echeance'])) . ').', $lien, 'dossier', (int) $d['id']);
                }
            }
        } catch (\Throwable $e) {
            // best-effort
        }
        self::autresRappels($user);
    }

    /**
     * Rappels commerciaux : relance de commande à faire, cotation envoyée sans réponse, consultation fournisseur
     * sans réponse. Pour les dossiers actifs dont l'utilisateur est responsable ; chaque rappel au plus tous les 5 jours.
     */
    private static function autresRappels(array $user): void
    {
        $pdo = Database::connection();
        $uid = (int) $user['id'];
        $aujourdhui = date('Y-m-d');
        $regles = [
            [
                'type' => 'commande_relance', 'entite' => 'commande', 'titre' => 'Relance à faire',
                'sql' => "SELECT c.id, c.filiale_id, d.id AS dossier_id, d.reference, c.prochaine_action AS detail FROM commandes c
                          JOIN dossiers d ON d.id = c.dossier_id
                          WHERE d.statut = 'actif' AND d.responsable_id = ? AND c.statut = 'en_cours' AND c.date_relance IS NOT NULL AND c.date_relance <= ? LIMIT 30",
                'param' => $aujourdhui,
                'texte' => fn ($r) => $r['reference'] . ' : relance de la commande prévue' . (!empty($r['detail']) ? ' (' . $r['detail'] . ')' : '') . '.',
            ],
            [
                'type' => 'cotation_sans_reponse', 'entite' => 'cotation', 'titre' => 'Cotation sans réponse',
                'sql' => "SELECT q.id, q.filiale_id, d.id AS dossier_id, d.reference, q.reference AS ref_q FROM cotations q
                          JOIN dossiers d ON d.id = q.dossier_id
                          WHERE d.statut = 'actif' AND d.responsable_id = ? AND q.statut = 'envoyee' AND q.updated_at <= ? LIMIT 30",
                'param' => date('Y-m-d H:i:s', strtotime('-7 days')),
                'texte' => fn ($r) => $r['reference'] . ' : la cotation ' . $r['ref_q'] . ' est envoyée depuis plus de 7 jours sans réponse du client. Pensez à le relancer.',
            ],
            [
                'type' => 'consultation_sans_reponse', 'entite' => 'consultation', 'titre' => 'Fournisseur sans réponse',
                'sql' => "SELECT k.id, k.filiale_id, d.id AS dossier_id, d.reference, k.reference AS ref_k FROM consultations_fournisseur k
                          JOIN dossiers d ON d.id = k.dossier_id
                          WHERE d.statut = 'actif' AND d.responsable_id = ? AND k.statut IN ('envoyee','relance')
                            AND ((k.date_relance IS NOT NULL AND k.date_relance <= ?) OR (k.date_relance IS NULL AND k.date_envoi IS NOT NULL AND k.date_envoi <= ?)) LIMIT 30",
                'param' => $aujourdhui,
                'param2' => date('Y-m-d', strtotime('-5 days')),
                'texte' => fn ($r) => $r['reference'] . ' : la consultation ' . $r['ref_k'] . " n'a pas reçu de réponse du fournisseur. À relancer.",
            ],
        ];
        foreach ($regles as $rg) {
            try {
                $st = $pdo->prepare($rg['sql']);
                $params = [$uid, $rg['param']];
                if (isset($rg['param2'])) {
                    $params[] = $rg['param2'];
                }
                $st->execute($params);
                foreach ($st->fetchAll() as $r) {
                    if (Notification::existeRecente($uid, $rg['type'], $rg['entite'], (int) $r['id'], 5)) {
                        continue;
                    }
                    Notification::notifier($user, (int) $r['filiale_id'], $rg['type'], $rg['titre'], ($rg['texte'])($r),
                        '/index.php?r=dossiers/' . $r['dossier_id'], $rg['entite'], (int) $r['id']);
                }
            } catch (\Throwable $e) {
                // best-effort : une règle en échec n'empêche pas les autres
            }
        }
    }

    /**
     * Tâche planifiée (cron) : génère les rappels (cloche + e-mail) pour tous les utilisateurs actifs,
     * même quand personne n'ouvre l'application. Retourne le nombre d'utilisateurs traités.
     */
    public static function pourTous(): int
    {
        $n = 0;
        try {
            $users = Database::connection()->query('SELECT id, nom, email, organisation_id FROM utilisateurs WHERE actif = 1')->fetchAll();
            foreach ($users as $u) {
                self::pourUtilisateur($u, true);
                $n++;
            }
        } catch (\Throwable $e) {
            // best-effort
        }
        return $n;
    }
}
