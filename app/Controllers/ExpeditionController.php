<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use App\Models\AuditLog;
use App\Models\Dossier;
use App\Models\Expedition;
use App\Models\Filiale;

/** Expéditions (groupage / conteneur complet) et réservations des dossiers clients. */
class ExpeditionController
{
    private const LISTE = '/index.php?r=expeditions';

    private function numerique($v): ?float
    {
        $v = str_replace([' ', ','], ['', '.'], trim((string) $v));
        return $v === '' || !is_numeric($v) ? null : (float) $v;
    }

    private function entier($v): ?int
    {
        $n = $this->numerique($v);
        return $n === null ? null : (int) round($n);
    }

    private function charger(array $params, bool $ecriture = false): ?array
    {
        $user = Auth::user();
        $exp = Expedition::find((int) ($params['id'] ?? 0));
        if (!$exp || !Filiale::userCanAccess($user, (int) $exp['filiale_id'])) {
            http_response_code(404);
            View::render('errors/404');
            return null;
        }
        if ($ecriture) {
            Auth::requireWrite();
            if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
                View::flash('erreur', 'Session expirée, merci de réessayer.');
                header('Location: /index.php?r=expeditions/' . $exp['id']);
                exit;
            }
        }
        return $exp;
    }

    public function index(): void
    {
        $user = Auth::user();
        $statut = (string) ($_GET['statut'] ?? 'en_cours');
        View::render('expeditions/index', [
            'disponible' => Expedition::disponible(),
            'expeditions' => Expedition::disponible() ? Expedition::visibleFor($user, $statut) : [],
            'statut' => $statut,
            'voitMarges' => \App\Core\Permissions::canSeeMarges($user['role']),
        ]);
    }

    private function donneesTransitaires(array $user): array
    {
        $liste = \App\Models\TransitaireTarif::transitaires($user);
        return ['transitaires' => $liste, 'tarifsTransitaires' => \App\Models\TransitaireTarif::pourFormulaire(array_column($liste, 'id'))];
    }

    public function create(): void
    {
        Auth::requireWrite();
        $user = Auth::user();
        View::render('expeditions/form', ['exp' => null, 'filiales' => Filiale::visibleFor($user), 'erreur' => null] + $this->donneesTransitaires($user));
    }

    private function lireFormulaire(): array
    {
        return [
            'type' => isset(Expedition::TYPES[$_POST['type'] ?? '']) ? $_POST['type'] : 'groupage',
            'mode' => isset(Expedition::MODES[$_POST['mode'] ?? '']) ? $_POST['mode'] : 'maritime',
            'origine' => mb_substr(trim((string) ($_POST['origine'] ?? '')), 0, 120),
            'destination' => mb_substr(trim((string) ($_POST['destination'] ?? '')), 0, 120),
            'partenaire' => mb_substr(trim((string) ($_POST['partenaire'] ?? '')), 0, 150),
            'date_depart' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['date_depart'] ?? '')) ? $_POST['date_depart'] : '',
            'date_arrivee' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['date_arrivee'] ?? '')) ? $_POST['date_arrivee'] : '',
            'cloture_reservations' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['cloture_reservations'] ?? '')) ? $_POST['cloture_reservations'] : '',
            'capacite_volume' => ($v = $this->numerique($_POST['capacite_volume'] ?? '')) !== null ? $v : '',
            'capacite_poids' => ($v = $this->numerique($_POST['capacite_poids'] ?? '')) !== null ? $v : '',
            'cout_achat' => max(0, $this->numerique($_POST['cout_achat'] ?? '') ?? 0),
            'devise' => mb_substr(trim((string) ($_POST['devise'] ?? 'EUR')) ?: 'EUR', 0, 10),
            'numero_suivi' => mb_substr(trim((string) ($_POST['numero_suivi'] ?? '')), 0, 80),
            'notes' => trim((string) ($_POST['notes'] ?? '')),
            'mode_achat' => ($_POST['mode_achat'] ?? '') === 'tarif' ? 'tarif' : 'capacite',
            'tarif_achat_type' => isset(Expedition::TARIFS_ACHAT[$_POST['tarif_achat_type'] ?? '']) ? $_POST['tarif_achat_type'] : '',
            'tarif_achat' => ($v = $this->numerique($_POST['tarif_achat'] ?? '')) !== null ? max(0, $v) : '',
            'tarif_achat_alim_type' => isset(Expedition::TARIFS_ACHAT[$_POST['tarif_achat_alim_type'] ?? '']) ? $_POST['tarif_achat_alim_type'] : '',
            'tarif_achat_alim' => ($v = $this->numerique($_POST['tarif_achat_alim'] ?? '')) !== null ? max(0, $v) : '',
        ];
    }

    /** Transitaire choisi dans la liste (fournisseur de type Transitaire), et tarifs repris de sa fiche si le formulaire est vide. */
    private function appliquerTransitaire(array $d): array
    {
        $fid = (int) ($_POST['fournisseur_id'] ?? 0);
        $d['fournisseur_id'] = 0;
        $f = $fid ? \App\Models\Fournisseur::find($fid) : null;
        if (!$f || !\App\Models\Fournisseur::userCanAccess(Auth::user(), $f) || !in_array('transitaire', \App\Models\Fournisseur::typesDe($f), true)) {
            return $d;
        }
        $d['fournisseur_id'] = $fid;
        $d['partenaire'] = mb_substr((string) $f['nom'], 0, 150);
        $nonAlim = \App\Models\TransitaireTarif::trouver($fid, $d['mode'], 'non_alimentaire', $d['destination']);
        $alim = \App\Models\TransitaireTarif::trouver($fid, $d['mode'], 'alimentaire', $d['destination']);
        if ($d['tarif_achat'] === '' && $nonAlim) {
            $d['tarif_achat'] = (float) $nonAlim['montant'];
            $d['tarif_achat_type'] = $nonAlim['unite'];
        }
        if ($d['tarif_achat_alim'] === '' && $alim) {
            $d['tarif_achat_alim'] = (float) $alim['montant'];
            $d['tarif_achat_alim_type'] = $alim['unite'];
        }
        return $d;
    }

    public function store(): void
    {
        Auth::requireWrite();
        $user = Auth::user();
        if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
            View::flash('erreur', 'Session expirée, merci de réessayer.');
            header('Location: ' . self::LISTE);
            exit;
        }
        $filialeId = (int) ($_POST['filiale_id'] ?? 0);
        $d = $this->appliquerTransitaire($this->lireFormulaire());
        if (!$filialeId || !Filiale::userCanAccess($user, $filialeId) || !Expedition::disponible()) {
            View::flash('erreur', "Création impossible (accès à la filiale ou migrate_v58.php manquant).");
            header('Location: ' . self::LISTE);
            exit;
        }
        if ($d['origine'] === '' || $d['destination'] === '') {
            View::flash('erreur', "L'origine et la destination sont obligatoires.");
            header('Location: /index.php?r=expeditions/nouvelle');
            exit;
        }
        $d['filiale_id'] = $filialeId;
        $d['created_by'] = (int) $user['id'];
        $id = Expedition::create($d);
        Expedition::majTarif($id, $d);
        Expedition::definirSousActivite($id, (string) ($_POST['sous_activite'] ?? ''));
        \App\Models\DepartsPublics::enregistrerExpedition($id, $_POST);
        Expedition::definirTransitaire($id, (int) $d['fournisseur_id']);
        AuditLog::log($filialeId, (int) $user['id'], 'creation', 'expedition', $id, $d['origine'] . ' → ' . $d['destination']);
        View::flash('succes', 'Expédition créée.');
        header('Location: /index.php?r=expeditions/' . $id);
        exit;
    }

    public function show(array $params): void
    {
        $user = Auth::user();
        $exp = $this->charger($params);
        if (!$exp) {
            return;
        }
        $res = Expedition::reservations((int) $exp['id']);
        $dossiers = [];
        try {
            $dossiers = array_slice(Dossier::visibleFor($user, ['statut' => 'actif', 'filiale_id' => (int) $exp['filiale_id']]), 0, 200);
        } catch (\Throwable $e) {
        }
        $docs = [];
        try {
            \App\Models\ExpeditionDocument::synchroniser($exp, $res);
            $docs = \App\Models\ExpeditionDocument::parReservation($res);
        } catch (\Throwable $e) {
        }
        View::render('expeditions/show', [
            'typesProduit' => \App\Models\TypeProduit::actifs((int) $exp['filiale_id']),
            'exp' => $exp,
            'docs' => $docs,
            'reservations' => $res,
            'bilan' => Expedition::bilan($exp, $res),
            'dossiers' => $dossiers,
            'voitMarges' => \App\Core\Permissions::canSeeMarges($user['role']),
            'peutEcrire' => Auth::canWrite(),
        ]);
    }

    public function edit(array $params): void
    {
        Auth::requireWrite();
        $exp = $this->charger($params);
        if ($exp) {
            View::render('expeditions/form', ['exp' => $exp, 'filiales' => [], 'erreur' => null] + $this->donneesTransitaires(Auth::user()));
        }
    }

    public function update(array $params): void
    {
        $exp = $this->charger($params, true);
        if (!$exp) {
            return;
        }
        $d = $this->lireFormulaire();
        if (isset($_POST['fournisseur_id'])) {
            $d = $this->appliquerTransitaire($d);
        }
        if ($d['origine'] === '' || $d['destination'] === '') {
            View::flash('erreur', "L'origine et la destination sont obligatoires.");
            header('Location: /index.php?r=expeditions/' . $exp['id'] . '/modifier');
            exit;
        }
        Expedition::modifier((int) $exp['id'], $d);
        Expedition::majTarif((int) $exp['id'], $d);
        Expedition::definirSousActivite((int) $exp['id'], (string) ($_POST['sous_activite'] ?? ''));
        \App\Models\DepartsPublics::enregistrerExpedition((int) $exp['id'], $_POST);
        if (isset($_POST['fournisseur_id'])) {
            Expedition::definirTransitaire((int) $exp['id'], (int) ($d['fournisseur_id'] ?? 0));
        }
        AuditLog::log((int) $exp['filiale_id'], (int) Auth::user()['id'], 'modification', 'expedition', (int) $exp['id'], 'Expédition modifiée');
        View::flash('succes', 'Expédition enregistrée. Les prix déjà fixés des réservations ne changent pas.');
        header('Location: /index.php?r=expeditions/' . $exp['id']);
        exit;
    }

    public function statut(array $params): void
    {
        $exp = $this->charger($params, true);
        if (!$exp) {
            return;
        }
        $s = (string) ($_POST['statut'] ?? '');
        if (isset(Expedition::STATUTS[$s]) && !in_array($s, ['ouverte', 'cloturee'], true) && ($n = Expedition::nbAValider((int) $exp['id'])) > 0) {
            View::flash('erreur', $n . " réservation(s) à valider avec le client (hors format, alcool…) : validez-les ou retirez-les avant le départ.");
            header('Location: /index.php?r=expeditions/' . $exp['id']);
            exit;
        }
        if (isset(Expedition::STATUTS[$s])) {
            Expedition::changerStatut((int) $exp['id'], $s);
            AuditLog::log((int) $exp['filiale_id'], (int) Auth::user()['id'], 'statut_expedition', 'expedition', (int) $exp['id'], $exp['statut'] . ' → ' . $s);
            $nb = 0;
            try {
                $nb = Expedition::propager($exp, $s);
            } catch (\Throwable $e) {
                $nb = 0;
            }
            View::flash('succes', 'Statut : ' . Expedition::STATUTS[$s] . '.' . ($nb > 0 ? ' ' . $nb . ' dossier(s) lié(s) mis à jour.' : ''));
        }
        header('Location: /index.php?r=expeditions/' . $exp['id']);
        exit;
    }

    /** Ajoute une réservation, depuis la fiche expédition ou depuis un dossier (champ dossier_id). */
    public function reserver(array $params): void
    {
        $exp = $this->charger($params, true);
        if (!$exp) {
            return;
        }
        $user = Auth::user();
        $retour = !empty($_POST['retour_dossier']) ? '/index.php?r=dossiers/' . (int) $_POST['retour_dossier'] . '&onglet=execution' : '/index.php?r=expeditions/' . $exp['id'];
        if ($exp['statut'] !== 'ouverte') {
            View::flash('erreur', "Les réservations sont closes pour cette expédition.");
            header('Location: ' . $retour);
            exit;
        }
        if ($exp['type'] === 'conteneur_complet' && Expedition::reservations((int) $exp['id'])) {
            View::flash('erreur', "Un conteneur complet n'a qu'une seule réservation.");
            header('Location: ' . $retour);
            exit;
        }
        $dossierId = 0;
        $clientId = 0;
        $clientNom = trim((string) ($_POST['client_nom'] ?? ''));
        if (!empty($_POST['dossier_id'])) {
            $dos = Dossier::find((int) $_POST['dossier_id']);
            if ($dos && Dossier::userCanAccess($user, $dos) && (int) $dos['filiale_id'] === (int) $exp['filiale_id']) {
                $dossierId = (int) $dos['id'];
                $dm = \App\Models\Demande::find((int) $dos['demande_id']);
                $clientId = (int) ($dm['client_id'] ?? 0);
                if ($clientNom === '' && $clientId) {
                    $clientNom = (string) (\App\Models\Client::find($clientId)['nom'] ?? '');
                }
            }
        }
        if ($dossierId === 0 && $clientNom !== '' && empty($_POST['sans_dossier'])) {
            // Un dossier par client : créé automatiquement pour que l'activité apparaisse dans les dossiers et dans Pilotage.
            $dossierId = Expedition::dossierPourClient($exp, $clientNom, (int) $user['id'], trim((string) ($_POST['description'] ?? '')));
            if ($dossierId) {
                $clientId = (int) (\App\Models\Demande::find((int) (Dossier::find($dossierId)['demande_id'] ?? 0))['client_id'] ?? 0);
            }
        }
        if ($dossierId === 0 && $clientNom === '') {
            View::flash('erreur', 'Indiquez un dossier ou le nom du client.');
            header('Location: ' . $retour);
            exit;
        }
        $tarif = isset(Expedition::TARIFICATIONS[$_POST['tarification'] ?? '']) ? $_POST['tarification'] : 'forfait';
        $tarifPost = max(0, $this->numerique($_POST['tarif_unitaire'] ?? '') ?? 0);
        if ($tarifPost <= 0 && $tarif !== 'forfait' && \App\Models\TarifLogistique::disponible()) {
            // Tarif non saisi : on reprend celui de la grille (même sous-activité, destination et unité).
            $g = \App\Models\TarifLogistique::trouver((int) $exp['filiale_id'], Expedition::sousActivite($exp), (string) $exp['destination'], $tarif);
            if ($g && $g['devise'] === (in_array($exp['devise'], ['XAF', 'FCFA'], true) ? 'XAF' : $exp['devise'])) {
                $_POST['tarif_unitaire'] = (string) $g['tarif_vente'];
            }
        }
        $d = [
            'dossier_id' => $dossierId, 'client_id' => $clientId, 'client_nom' => mb_substr($clientNom, 0, 150),
            'type_marchandise' => isset(Expedition::MARCHANDISES[$_POST['type_marchandise'] ?? '']) ? $_POST['type_marchandise'] : 'non_alimentaire',
            'description' => mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 255),
            'volume' => $this->numerique($_POST['volume'] ?? ''), 'poids' => $this->numerique($_POST['poids'] ?? ''),
            'colis' => $this->entier($_POST['colis'] ?? ''), 'palettes' => $this->entier($_POST['palettes'] ?? ''),
            'tarification' => $tarif, 'tarif_unitaire' => max(0, $this->numerique($_POST['tarif_unitaire'] ?? '') ?? 0),
            'created_by' => (int) $user['id'],
            'supplement_cout' => max(0, $this->numerique($_POST['supplement_cout'] ?? '') ?? 0),
            'supplement_vente' => max(0, $this->numerique($_POST['supplement_vente'] ?? '') ?? 0),
            'supplement_motif' => trim((string) ($_POST['supplement_motif'] ?? '')),
            'cas_special' => isset(Expedition::CAS_SPECIAUX[$_POST['cas_special'] ?? '']) ? $_POST['cas_special'] : '',
        ];
        $typeId = (int) ($_POST['type_produit_id'] ?? 0);
        $t = $typeId ? \App\Models\TypeProduit::find($typeId) : null;
        if ($t && (int) $t['filiale_id'] === (int) $exp['filiale_id'] && (int) $t['actif'] === 1) {
            $d['type_produit_id'] = $typeId;
            $d['type_marchandise'] = $t['famille'];
        }
        $id = Expedition::ajouterReservation($exp, $d);
        AuditLog::log((int) $exp['filiale_id'], (int) $user['id'], 'reservation_expedition', 'expedition', (int) $exp['id'], ($clientNom ?: 'Dossier ' . $dossierId));
        $bilan = Expedition::bilan($exp);
        View::flash($bilan['surcharge'] ? 'erreur' : 'succes', $bilan['surcharge'] ? "Réservation ajoutée, mais la capacité de l'expédition est dépassée." : 'Réservation ajoutée.');
        header('Location: ' . $retour);
        exit;
    }

    public function modifierReservation(array $params): void
    {
        $exp = $this->charger($params, true);
        if (!$exp) {
            return;
        }
        $r = Expedition::findReservation((int) ($_POST['reservation_id'] ?? 0));
        if ($r && (int) $r['expedition_id'] === (int) $exp['id']) {
            Expedition::modifierReservation($r, [
                'volume' => $this->numerique($_POST['volume'] ?? ''), 'poids' => $this->numerique($_POST['poids'] ?? ''),
                'colis' => $this->entier($_POST['colis'] ?? ''), 'palettes' => $this->entier($_POST['palettes'] ?? ''),
                'poids_confirme' => !empty($_POST['poids_confirme']),
                'tarification' => $_POST['tarification'] ?? null, 'tarif_unitaire' => $this->numerique($_POST['tarif_unitaire'] ?? ''),
                'type_produit_id' => (($t = \App\Models\TypeProduit::find((int) ($_POST['type_produit_id'] ?? 0))) && (int) $t['filiale_id'] === (int) $exp['filiale_id']) ? (int) $t['id'] : 0,
            ]);
            AuditLog::log((int) $exp['filiale_id'], (int) Auth::user()['id'], 'reservation_modifiee', 'expedition', (int) $exp['id'], (string) ($r['client_nom'] ?: 'Dossier ' . $r['dossier_id']));
            View::flash('succes', 'Réservation mise à jour : prix et coût recalculés.');
        }
        header('Location: /index.php?r=expeditions/' . $exp['id']);
        exit;
    }

    public function validerReservation(array $params): void
    {
        $exp = $this->charger($params, true);
        if (!$exp) {
            return;
        }
        $r = Expedition::findReservation((int) ($_POST['reservation_id'] ?? 0));
        if ($r && (int) $r['expedition_id'] === (int) $exp['id']) {
            Expedition::validerReservation((int) $r['id']);
            AuditLog::log((int) $exp['filiale_id'], (int) Auth::user()['id'], 'reservation_validee_client', 'expedition', (int) $exp['id'], (string) ($r['client_nom'] ?: 'Dossier ' . $r['dossier_id']));
            View::flash('succes', 'Réservation validée avec le client.');
        }
        header('Location: /index.php?r=expeditions/' . $exp['id']);
        exit;
    }

    public function supprimer(array $params): void
    {
        $exp = $this->charger($params, true);
        if (!$exp) {
            return;
        }
        $nb = count(Expedition::reservations((int) $exp['id']));
        if ($nb > 0) {
            View::flash('erreur', 'Suppression impossible : retirez d\'abord les ' . $nb . ' réservation(s) de cette expédition.');
            header('Location: /index.php?r=expeditions/' . $exp['id']);
            exit;
        }
        Expedition::supprimer((int) $exp['id']);
        AuditLog::log((int) $exp['filiale_id'], (int) Auth::user()['id'], 'suppression', 'expedition', (int) $exp['id'], $exp['reference'] . ' · ' . $exp['origine'] . ' → ' . $exp['destination']);
        View::flash('succes', 'Expédition ' . $exp['reference'] . ' supprimée.');
        header('Location: ' . self::LISTE);
        exit;
    }

    /** Manifeste imprimable : liste des colis par client, sans aucun prix ni marge (à envoyer au transitaire). */
    public function manifeste(array $params): void
    {
        $exp = $this->charger($params);
        if (!$exp) {
            return;
        }
        $filiale = Filiale::find((int) $exp['filiale_id']);
        $info = \App\Models\EntrepriseInfo::forFiliale((int) $exp['filiale_id']);
        View::renderPlain('expeditions/manifeste', [
            'exp' => $exp,
            'reservations' => Expedition::reservations((int) $exp['id']),
            'filiale' => $filiale,
            'organisation' => \App\Models\Organisation::find((int) ($filiale['organisation_id'] ?? 0)),
            'info' => $info,
            'logoUri' => \App\Models\EntrepriseInfo::logoDataUri($info),
        ]);
    }

    /** Interrupteur « formalités gérées par le transitaire ». */
    public function formalites(array $params): void
    {
        $exp = $this->charger($params, true);
        if (!$exp) {
            return;
        }
        $transitaire = ($_POST['formalites_transitaire'] ?? '') === '1';
        \App\Models\ExpeditionDocument::definirFormalites((int) $exp['id'], $transitaire);
        AuditLog::log((int) $exp['filiale_id'], (int) Auth::user()['id'], 'modification', 'expedition', (int) $exp['id'], $transitaire ? 'Formalités gérées par le transitaire' : 'Documents à suivre dans Suivora360');
        View::flash('succes', $transitaire ? 'Formalités confiées au transitaire : aucun document demandé.' : 'Suivi des documents activé.');
        header('Location: /index.php?r=expeditions/' . $exp['id']);
        exit;
    }

    /** Met à jour l'état d'un document, ou en ajoute un. */
    public function document(array $params): void
    {
        $exp = $this->charger($params, true);
        if (!$exp) {
            return;
        }
        $r = Expedition::findReservation((int) ($_POST['reservation_id'] ?? 0));
        if ($r && (int) $r['expedition_id'] === (int) $exp['id']) {
            if (($_POST['action'] ?? '') === 'ajouter') {
                \App\Models\ExpeditionDocument::ajouterLibre((int) $r['id'], (string) ($_POST['libelle'] ?? ''));
            } else {
                \App\Models\ExpeditionDocument::maj((int) ($_POST['doc_id'] ?? 0), (int) $r['id'], (string) ($_POST['statut'] ?? ''), (string) ($_POST['note'] ?? ''));
            }
            View::flash('succes', 'Documents mis à jour.');
        }
        header('Location: /index.php?r=expeditions/' . $exp['id'] . '#docs');
        exit;
    }

    public function supprimerReservation(array $params): void
    {
        $exp = $this->charger($params, true);
        if (!$exp) {
            return;
        }
        $r = Expedition::findReservation((int) ($_POST['reservation_id'] ?? 0));
        if ($r && (int) $r['expedition_id'] === (int) $exp['id']) {
            Expedition::supprimerReservation((int) $r['id']);
            AuditLog::log((int) $exp['filiale_id'], (int) Auth::user()['id'], 'reservation_supprimee', 'expedition', (int) $exp['id'], (string) ($r['client_nom'] ?: 'Dossier ' . $r['dossier_id']));
            View::flash('succes', 'Réservation retirée.');
        }
        $retour = !empty($_POST['retour_dossier']) ? '/index.php?r=dossiers/' . (int) $_POST['retour_dossier'] . '&onglet=execution' : '/index.php?r=expeditions/' . $exp['id'];
        header('Location: ' . $retour);
        exit;
    }

    /** Marque une réservation comme encaissée (le client paie souvent à l'arrivée du colis) ou annule. */
    public function reservationPayee(array $params): void
    {
        $exp = $this->charger($params, true);
        if (!$exp) {
            return;
        }
        $r = Expedition::findReservation((int) ($_POST['reservation_id'] ?? 0));
        if ($r && (int) $r['expedition_id'] === (int) $exp['id']) {
            $date = ($_POST['action'] ?? '') === 'annuler' ? null : (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['date'] ?? '')) ? $_POST['date'] : date('Y-m-d'));
            Expedition::marquerReservationPayee((int) $r['id'], $date);
            AuditLog::log((int) $exp['filiale_id'], (int) Auth::user()['id'], 'reservation_encaissee', 'expedition', (int) $exp['id'], ($r['client_nom'] ?: 'Dossier ' . $r['dossier_id']) . ' : ' . ($date ?? 'annulé'));
            View::flash('succes', $date ? 'Paiement enregistré.' : 'Encaissement annulé.');
        }
        $retour = !empty($_POST['retour_dossier']) ? '/index.php?r=dossiers/' . (int) $_POST['retour_dossier'] . '&onglet=execution' : '/index.php?r=expeditions/' . $exp['id'];
        header('Location: ' . $retour);
        exit;
    }

    /** Rappel de paiement du transport au client d'une réservation (WhatsApp / e-mail, FR/EN). */
    public function rappelPaiement(array $params): void
    {
        $exp = $this->charger($params);
        if (!$exp) {
            return;
        }
        $r = Expedition::findReservation((int) ($params['rid'] ?? 0));
        if (!$r || (int) $r['expedition_id'] !== (int) $exp['id']) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }
        $user = Auth::user();
        $client = !empty($r['client_id']) ? (\App\Models\Client::find((int) $r['client_id']) ?: []) : [];
        $r['client_nom_lie'] = $client['nom'] ?? '';
        $nom = trim((string) ($client['nom'] ?? $r['client_nom'] ?? '')) ?: 'Client';
        $contacts = [['nom' => $nom, 'fonction' => '', 'email' => trim((string) ($client['email'] ?? '')), 'telephone' => trim((string) ($client['telephone'] ?? ''))]];
        $variantes = [];
        foreach (['fr', 'en'] as $lg) {
            $variantes[$lg] = \App\Services\MessagesRelance::paiementTransport($exp, $r, $lg, (string) ($user['nom'] ?? ''));
        }
        View::render('relances/message', [
            'titre' => 'Rappeler le paiement du transport',
            'sousTitre' => $nom . ' — expédition ' . $exp['reference'],
            'retourUrl' => '/index.php?r=expeditions/' . (int) $exp['id'],
            'retourLabel' => 'Retour à l\'expédition ' . $exp['reference'],
            'contacts' => $contacts, 'variantes' => $variantes, 'messagerie' => \App\Services\Messagerie::detecter($user),
            'formAction' => '/index.php?r=expeditions/' . (int) $exp['id'] . '/rappel-fait',
            'formLabel' => "J'ai envoyé le rappel — noter",
            'formAide' => "Le rappel est noté dans l'historique de l'expédition.",
            'formHidden' => ['reservation_id' => (int) $r['id']],
            'encaisser' => ['action' => '/index.php?r=expeditions/' . (int) $exp['id'] . '/reservation-payee', 'reservation_id' => (int) $r['id']],
        ]);
    }

    public function rappelFait(array $params): void
    {
        $exp = $this->charger($params, true);
        if (!$exp) {
            return;
        }
        $r = Expedition::findReservation((int) ($_POST['reservation_id'] ?? 0));
        if ($r && (int) $r['expedition_id'] === (int) $exp['id']) {
            AuditLog::log((int) $exp['filiale_id'], (int) Auth::user()['id'], 'rappel_paiement_transport', 'expedition', (int) $exp['id'], ($r['client_nom'] ?: 'Dossier ' . $r['dossier_id']) . ' : ' . (string) ($_POST['canal'] ?? ''));
            View::flash('succes', 'Rappel de paiement noté.');
        }
        header('Location: /index.php?r=expeditions/' . (int) $exp['id']);
        exit;
    }

    /** Prévient le client d'une réservation que son colis est parti (WhatsApp / e-mail, FR/EN). */
    public function departMessage(array $params): void
    {
        $exp = $this->charger($params);
        if (!$exp) {
            return;
        }
        $r = Expedition::findReservation((int) ($params['rid'] ?? 0));
        if (!$r || (int) $r['expedition_id'] !== (int) $exp['id']) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }
        $user = Auth::user();
        $client = !empty($r['client_id']) ? (\App\Models\Client::find((int) $r['client_id']) ?: []) : [];
        $r['client_nom_lie'] = $client['nom'] ?? '';
        $nom = trim((string) ($client['nom'] ?? $r['client_nom'] ?? '')) ?: 'Client';
        $contacts = [['nom' => $nom, 'fonction' => '', 'email' => trim((string) ($client['email'] ?? '')), 'telephone' => trim((string) ($client['telephone'] ?? ''))]];
        $variantes = [];
        foreach (['fr', 'en'] as $lg) {
            $variantes[$lg] = \App\Services\MessagesRelance::depart($exp, $r, $lg, (string) ($user['nom'] ?? ''));
        }
        View::render('relances/message', [
            'titre' => 'Prévenir du départ du colis',
            'sousTitre' => $nom . ' — expédition ' . $exp['reference'],
            'retourUrl' => '/index.php?r=expeditions/' . (int) $exp['id'],
            'retourLabel' => 'Retour à l\'expédition ' . $exp['reference'],
            'contacts' => $contacts, 'variantes' => $variantes, 'messagerie' => \App\Services\Messagerie::detecter($user),
            'formAction' => '/index.php?r=expeditions/' . (int) $exp['id'] . '/depart-fait',
            'formLabel' => "J'ai prévenu le client — noter",
            'formAide' => "Le message est noté dans l'historique de l'expédition.",
            'formHidden' => ['reservation_id' => (int) $r['id']],
            'encaisser' => null,
        ]);
    }

    public function departFait(array $params): void
    {
        $exp = $this->charger($params, true);
        if (!$exp) {
            return;
        }
        $r = Expedition::findReservation((int) ($_POST['reservation_id'] ?? 0));
        if ($r && (int) $r['expedition_id'] === (int) $exp['id']) {
            AuditLog::log((int) $exp['filiale_id'], (int) Auth::user()['id'], 'depart_client_prevenu', 'expedition', (int) $exp['id'], ($r['client_nom'] ?: 'Dossier ' . $r['dossier_id']) . ' : ' . (string) ($_POST['canal'] ?? ''));
            View::flash('succes', 'Message de départ noté.');
        }
        header('Location: /index.php?r=expeditions/' . (int) $exp['id']);
        exit;
    }
}
