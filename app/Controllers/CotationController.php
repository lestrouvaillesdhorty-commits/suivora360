<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Cotation;
use App\Models\CotationItem;
use App\Models\Demande;
use App\Models\Dossier;
use App\Models\Offre;

class CotationController
{
    public function create(array $params): void
    {
        if (!Auth::canGererCotations()) {
            http_response_code(403);
            View::render('errors/403');
            return;
        }
        $user = Auth::user();
        $dossier = Dossier::find((int) $params['id']);
        if (!$dossier || !Dossier::userCanAccess($user, $dossier)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }
        Dossier::refuserSiAnnule($dossier);

        $demande = Demande::find((int) $dossier['demande_id']);
        $clients = Client::allForFiliale((int) $dossier['filiale_id']);
        $offresRetenues = Offre::retenuesForDossier((int) $dossier['id']);
        $offreRetenue = $offresRetenues[0] ?? null;
        $fraisCommuns = \App\Models\DossierFraisCommuns::forDossier((int) $dossier['id']);
        $etatTaux = \App\Models\DossierTauxChange::etat($dossier, $offresRetenues, $fraisCommuns);
        $calcAchat = \App\Models\DossierFraisCommuns::calculer($offresRetenues, $fraisCommuns, array_filter(array_map(fn($d) => $d['taux'], $etatTaux['devises'])));
        // Plusieurs fournisseurs retenus ou frais communs : le coût de chaque article porte sa part des frais.
        $modeGroupe = count($offresRetenues) > 1 || $calcAchat['total_communs'] > 0
            || (bool) array_filter($offresRetenues, fn($o) => \App\Models\OffreItem::retenuesDe((int) $o['id']) !== []);

        // [ajouté 06/10, étape 3] ?version_de=<cotationId> : nouvelle version
        // pré-remplie à partir de la cotation indiquée (doit appartenir au
        // même dossier et ne pas être déjà remplacée).
        $cotationPrecedente = null;
        $itemsPrecedents = [];
        $versionDe = (int) ($_GET['version_de'] ?? 0);
        if ($versionDe > 0) {
            $candidate = Cotation::find($versionDe);
            if ($candidate && (int) $candidate['dossier_id'] === (int) $dossier['id'] && $candidate['statut'] !== 'remplacee') {
                $cotationPrecedente = $candidate;
                $itemsPrecedents = CotationItem::forCotation((int) $candidate['id']);
            }
        }

        // Nouvelle cotation : articles repris de l'offre retenue (prix d'achat unitaires en repère),
        // sinon des articles de la demande.
        $depuisOffre = false;
        if (!$cotationPrecedente) {
            foreach ($offresRetenues as $oR) {
                if (!isset($calcAchat['offres'][(int) $oR['id']])) {
                    continue; // devise différente : non additionnée (signalée à l'écran)
                }
                $lignesOffre = \App\Models\OffreItem::retenuesDe((int) $oR['id']) ?: \App\Models\OffreItem::forOffre((int) $oR['id']);
                $sommeMontants = 0.0;
                foreach ($lignesOffre as $oi) {
                    $sommeMontants += (float) ($oi['montant'] ?? 0);
                }
                // Toujours : chaque article porte sa part des frais (même avec une seule offre), pour que la somme des lignes = le total du devis.
                $tOffre = (float) ($calcAchat['offres'][(int) $oR['id']]['taux'] ?? 1);
                $extra = (float) $calcAchat['offres'][(int) $oR['id']]['frais_propres'] + (float) $calcAchat['offres'][(int) $oR['id']]['part_communs'];
                foreach ($lignesOffre as $oi) {
                    $cout = $oi['prix_unitaire'] !== null ? round((float) $oi['prix_unitaire'] * $tOffre, 4) : null;
                    if ($extra > 0.004 && $sommeMontants > 0 && (float) ($oi['montant'] ?? 0) > 0 && (float) $oi['quantite'] > 0) {
                        $cout = round((float) $oi['prix_unitaire'] * $tOffre + $extra * ((float) $oi['montant'] / $sommeMontants) / (float) $oi['quantite'], 4);
                    }
                    $itemsPrecedents[] = ['designation' => $oi['designation'], 'quantite' => $oi['quantite'], 'unite' => (string) ($oi['unite'] ?? ''), 'prix_unitaire' => $oi['prix_unitaire'], 'cout' => $cout,
                        'conditionnement' => $oi['conditionnement'] ?? '', 'reference' => $oi['reference'] ?? '', 'marque' => $oi['marque'] ?? '', 'caracteristiques' => $oi['caracteristiques'] ?? ''];
                }
            }
            if ($itemsPrecedents) {
                $depuisOffre = !empty($itemsPrecedents);
            }
            if (empty($itemsPrecedents) && $demande) {
                foreach (\App\Models\DemandeArticle::forDemande((int) $demande['id']) as $da) {
                    $itemsPrecedents[] = ['designation' => $da['designation'], 'quantite' => $da['quantite'], 'unite' => (string) ($da['unite'] ?? ''), 'prix_unitaire' => null,
                        'conditionnement' => $da['conditionnement'] ?? '', 'reference' => $da['reference'] ?? '', 'marque' => $da['marque'] ?? '', 'caracteristiques' => $da['caracteristiques'] ?? ''];
                }
            }
        }

        // Taux de change proposé (offre → devise du client) à partir des paramètres de la filiale.
        $param = \App\Models\Parametres::forFiliale((int) $dossier['filiale_id']);
        View::render('cotations/create', [
            'tauxEurFcfa' => (float) ($param['taux_eur_fcfa'] ?? 655.957),
            'tvaDefaut' => (float) ($param['tva_defaut_pourcentage'] ?? 20),
            'margeDefaut' => (float) ($param['marge_defaut_pourcentage'] ?? 0),
            'depuisOffre' => $depuisOffre,
            'dossier' => $dossier,
            'demande' => $demande,
            'clients' => $clients,
            'offreRetenue' => $offreRetenue,
            'offresRetenues' => $offresRetenues,
            'calcAchat' => $calcAchat,
            'etatTaux' => $etatTaux,
            'modeGroupe' => $modeGroupe,
            'cotationPrecedente' => $cotationPrecedente,
            'itemsPrecedents' => $itemsPrecedents,
        ]);
    }

    /**
     * Transport d'une réservation d'expédition du dossier : « facturé à part » ajoute une ligne Transport (HT et total augmentés),
     * « inclus » garde le prix et mémorise le coût imputé pour réduire la marge. Sans effet si le module expéditions est absent.
     */
    private function appliquerTransport(array $dossier, array &$items): void
    {
        $mode = (string) ($_POST['transport_mode'] ?? '');
        $_POST['transport_mode'] = '';
        if (!in_array($mode, ['inclus', 'a_part'], true) || !class_exists(\App\Models\Expedition::class) || !\App\Models\Expedition::disponible()) {
            return;
        }
        $rid = (int) ($_POST['transport_reservation_id'] ?? 0);
        $res = $rid ? \App\Models\Expedition::findReservation($rid) : null;
        if (!$res || (int) $res['dossier_id'] !== (int) $dossier['id']) {
            return;
        }
        $exp = \App\Models\Expedition::find((int) $res['expedition_id']);
        if (!$exp) {
            return;
        }
        $bilan = \App\Models\Expedition::bilan($exp);
        $cout = (float) ($bilan['lignes'][$rid]['cout'] ?? 0);
        $prix = (float) $res['prix_vente'];
        // Devise du devis : le transport (calculé dans la devise de l'expédition) est converti pour s'additionner au devis.
        $deviseDevis = strtoupper(trim((string) ($_POST['devise'] ?? ''))) ?: (string) $exp['devise'];
        $deviseExp = (string) $exp['devise'];
        [$cout, $tauxCout] = \App\Models\Expedition::convertir($cout, $deviseExp, $deviseDevis, $dossier);
        [$prix, $tauxPrix] = \App\Models\Expedition::convertir($prix, $deviseExp, $deviseDevis, $dossier);
        if ($tauxPrix === null) {
            // Sans taux, on n'ajoute pas un montant d'une autre devise au devis : le transport est ignoré.
            View::flash('erreur', 'Transport non ajouté : aucun taux de change ' . $deviseExp . ' → ' . $deviseDevis . ". Renseignez le taux dans le dossier (frais et taux de change), puis recréez le devis.");
            return;
        } elseif ($deviseDevis !== strtoupper($deviseExp)) {
            View::flash('succes', 'Transport converti de ' . $deviseExp . ' en ' . $deviseDevis . ' au taux de ' . rtrim(rtrim(number_format($tauxPrix, 6, ',', ''), '0'), ',') . '.');
        }
        $_POST['transport_mode'] = $mode;
        $_POST['transport_reservation_id'] = $rid;
        $_POST['transport_devise'] = $deviseDevis;
        if ($mode === 'inclus') {
            $_POST['transport_cout'] = $cout;
            return;
        }
        $_POST['transport_prix'] = $prix;
        $_POST['transport_cout'] = $cout; // coût réel du transport : sert à calculer la marge du transport
        $items[] = ['designation' => 'Transport ' . $exp['origine'] . ' → ' . $exp['destination'] . ' (' . $exp['reference'] . ')', 'quantite' => 1, 'unite' => 'forfait', 'prix_unitaire' => $prix,
            'conditionnement' => '', 'reference' => '', 'marque' => '', 'caracteristiques' => '', 'remise_pct' => ''];
        $tva = (float) str_replace(',', '.', (string) ($_POST['tva_taux'] ?? 0));
        $ht = (float) str_replace(',', '.', (string) ($_POST['montant_ht'] ?? 0));
        $tot = (float) str_replace(',', '.', (string) ($_POST['montant_total'] ?? 0));
        if (($_POST['montant_ht'] ?? '') !== '') {
            $_POST['montant_ht'] = round($ht + $prix, 2);
        }
        $_POST['montant_total'] = round($tot + $prix * (1 + $tva / 100), 2);
    }

    public function store(array $params): void
    {
        if (!Auth::canGererCotations()) {
            http_response_code(403);
            View::render('errors/403');
            return;
        }
        if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
            header('Location: /index.php?r=dossiers/' . $params['id']);
            exit;
        }

        $user = Auth::user();
        $dossier = Dossier::find((int) $params['id']);
        if (!$dossier || !Dossier::userCanAccess($user, $dossier)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }
        Dossier::refuserSiAnnule($dossier);

        // Client de la même filiale ; offre du même dossier (isolation entre entreprises).
        if (!\App\Core\Tenant::clientDeFiliale($_POST['client_id'] ?? 0, (int) $dossier['filiale_id'])) {
            View::flash('erreur', 'Veuillez sélectionner un client.');
            header('Location: /index.php?r=dossiers/' . $dossier['id'] . '/cotations/nouvelle');
            exit;
        }

        $items = [];
        $designations = $_POST['item_designation'] ?? [];
        foreach ($designations as $i => $designation) {
            $items[] = [
                'est_note' => (($_POST['item_type'][$i] ?? 'article') === 'note') ? 1 : 0,
                'designation' => trim($designation),
                'quantite' => $_POST['item_quantite'][$i] ?? null,
                'unite' => $_POST['item_unite'][$i] ?? '',
                'prix_unitaire' => $_POST['item_prix_unitaire'][$i] ?? null,
                'conditionnement' => $_POST['item_conditionnement'][$i] ?? '',
                'reference' => $_POST['item_reference'][$i] ?? '',
                'marque' => $_POST['item_marque'][$i] ?? '',
                'caracteristiques' => $_POST['item_caracteristiques'][$i] ?? '',
                'remise_pct' => $_POST['item_remise'][$i] ?? '',
            ];
        }

        $this->appliquerTransport($dossier, $items);

        $cotationPrecedente = null;
        $precedenteId = (int) ($_POST['cotation_precedente_id'] ?? 0);
        if ($precedenteId > 0) {
            $candidate = Cotation::find($precedenteId);
            if ($candidate && (int) $candidate['dossier_id'] === (int) $dossier['id'] && $candidate['statut'] !== 'remplacee') {
                $cotationPrecedente = $candidate;
            }
        }

        // Le coût d'achat est saisi dans la devise de l'offre : on le convertit au taux choisi dans la devise du devis.
        $origine = (string) ($_POST['achat_origine'] ?? '');
        $taux = (float) str_replace(',', '.', (string) ($_POST['taux_change'] ?? ''));
        if ($origine !== '') {
            $_POST['montant_achat'] = round((float) $origine * ($taux > 0 ? $taux : 1), 2);
        }
        $_POST['offre_id'] = \App\Core\Tenant::offreDuDossier($_POST['offre_id'] ?? 0, (int) $dossier['id']);
        $cotationId = Cotation::create((int) $dossier['id'], (int) $dossier['filiale_id'], $_POST, $items, $cotationPrecedente);
        if (Dossier::rouvrirSiPerdu((int) $dossier['id'])) {
            AuditLog::log((int) $dossier['filiale_id'], (int) $user['id'], 'dossier_rouvert', 'dossier', (int) $dossier['id'], 'Nouvelle cotation');
        }

        AuditLog::log((int) $dossier['filiale_id'], (int) $user['id'], $cotationPrecedente ? 'revision_cotation' : 'creation_cotation', 'cotation', $cotationId);
        View::flash('succes', $cotationPrecedente ? 'Nouvelle version de la cotation créée.' : 'Cotation créée.');
        header('Location: /index.php?r=cotations/' . $cotationId);
        exit;
    }

    public function show(array $params): void
    {
        $user = Auth::user();
        $cotation = Cotation::findWithDetails((int) $params['id']);
        if (!$cotation || !Cotation::userCanAccess($user, $cotation)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }

        $items = CotationItem::forCotation((int) $cotation['id']);
        View::render('cotations/show', [
            'cotation' => $cotation,
            'items' => $items,
        ]);
    }

    public function updateStatut(array $params): void
    {
        if (!Auth::canGererCotations()) {
            http_response_code(403);
            View::render('errors/403');
            return;
        }
        if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
            header('Location: /index.php?r=cotations/' . $params['id']);
            exit;
        }

        $user = Auth::user();
        $cotation = Cotation::find((int) $params['id']);
        if (!$cotation || !Cotation::userCanAccess($user, $cotation)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }

        // [ajouté 06/10, étape 3] Une version remplacée est figée ("conservée
        // pour historique, non modifiable" — maquette) ; "remplacee" n'est
        // jamais choisi à la main.
        $nouveauStatut = $_POST['statut'] ?? '';
        if ($cotation['statut'] === 'remplacee' || !array_key_exists($nouveauStatut, Cotation::statutsManuels())) {
            View::flash('erreur', 'Statut non modifiable pour cette cotation.');
            header('Location: /index.php?r=cotations/' . $cotation['id']);
            exit;
        }

        $motifPerte = (string) ($_POST['motif_perte'] ?? '');
        if ($nouveauStatut === 'refusee' && Cotation::colonnesPerte() && !\App\Models\MotifPerte::valide((int) $cotation['filiale_id'], $motifPerte)) {
            View::flash('erreur', 'Indiquez le motif du refus avant d\'enregistrer ce statut.');
            header('Location: /index.php?r=cotations/' . $cotation['id']);
            exit;
        }
        Cotation::updateStatut((int) $cotation['id'], $nouveauStatut);
        if ($nouveauStatut === 'refusee') {
            Cotation::enregistrerPerte((int) $cotation['id'], $motifPerte, (string) ($_POST['motif_perte_detail'] ?? ''));
            // Plus aucune cotation en jeu : le dossier est perdu (il sort des dossiers actifs et des retards).
            if (!Dossier::aCotationEnJeu((int) $cotation['dossier_id']) && Dossier::marquerPerdu((int) $cotation['dossier_id'])) {
                AuditLog::log((int) $cotation['filiale_id'], (int) $user['id'], 'dossier_perdu', 'dossier', (int) $cotation['dossier_id'], 'Cotation refusée');
                View::flash('succes', 'Dossier passé en « perdu ». Il se rouvre si le client revient (nouvelle cotation ou cotation rouverte).');
            }
        } elseif (Dossier::rouvrirSiPerdu((int) $cotation['dossier_id'])) {
            AuditLog::log((int) $cotation['filiale_id'], (int) $user['id'], 'dossier_rouvert', 'dossier', (int) $cotation['dossier_id'], 'Cotation rouverte');
            View::flash('succes', 'Dossier rouvert : le client est revenu.');
        }
        if ($nouveauStatut === 'acceptee') {
            Dossier::avancerA((int) $cotation['dossier_id'], 'commande'); // parcours guidé : cotation acceptée → étape Commande
        }
        AuditLog::log((int) $cotation['filiale_id'], (int) $user['id'], 'changement_statut_cotation', 'cotation', $cotation['id'], $_POST['statut'] ?? '');
        View::flash('succes', 'Statut de la cotation mis à jour.');
        // [ajouté 06/10, étape 3] Les boutons de l'onglet Cotations client
        // renvoient ici avec retour=dossier pour revenir sur l'onglet.
        if (($_POST['retour'] ?? '') === 'dossier') {
            header('Location: /index.php?r=dossiers/' . $cotation['dossier_id'] . '&onglet=cotations');
        } else {
            header('Location: /index.php?r=cotations/' . $cotation['id']);
        }
        exit;
    }

    /** Charge la cotation et vérifie l'accès ; renvoie null (et écrit le 404) sinon. */
    private function cotationAccessible(array $params): ?array
    {
        $cotation = Cotation::findWithDetails((int) $params['id']);
        if (!$cotation || !Cotation::userCanAccess(Auth::user(), $cotation)) {
            http_response_code(404);
            View::render('errors/404');
            return null;
        }
        return $cotation;
    }

    private function donneesDevis(array $cotation): array
    {
        $client = Client::find((int) $cotation['client_id']) ?: [];
        $filiale = \App\Models\Filiale::find((int) $cotation['filiale_id']) ?: [];
        $info = \App\Models\EntrepriseInfo::forFiliale((int) $cotation['filiale_id']);
        $emetteur = ['nom' => trim((string) ($info['raison_sociale'] ?? '')) ?: (string) ($filiale['nom'] ?? '')] + $info;
        return [CotationItem::forCotation((int) $cotation['id']), $client, $emetteur];
    }

    /** Document « devis » imprimable (même contenu que le PDF). */
    public function apercu(array $params): void
    {
        $cotation = $this->cotationAccessible($params);
        if (!$cotation) {
            return;
        }
        [$items, $client, $emetteur] = $this->donneesDevis($cotation);
        View::renderPlain('cotations/apercu', [
            'cotation' => $cotation, 'items' => $items, 'client' => $client, 'emetteur' => $emetteur,
            'totaux' => \App\Services\DevisPdf::totaux($cotation),
            'logoUri' => \App\Models\EntrepriseInfo::logoDataUri($emetteur),
            'photos' => \App\Services\PhotoProduit::urisDevis($cotation),
        ]);
    }

    public function pdf(array $params): void
    {
        $cotation = $this->cotationAccessible($params);
        if (!$cotation) {
            return;
        }
        [$items, $client, $emetteur] = $this->donneesDevis($cotation);
        \App\Services\RecapPdf::sortir(\App\Services\DevisPdf::generer($cotation, $items, $emetteur, $client), \App\Services\DevisPdf::nomFichier($cotation));
    }

    /** Page « Envoyer le devis » : vérifier, télécharger / partager le PDF, message WhatsApp ou e-mail, puis marquer comme envoyée. */
    public function envoyer(array $params): void
    {
        $cotation = $this->cotationAccessible($params);
        if (!$cotation) {
            return;
        }
        $user = Auth::user();
        [$items, $client, $emetteur] = $this->donneesDevis($cotation);
        $prenom = '';
        $saluts = ['fr' => 'Bonjour', 'en' => 'Hello'];
        $nomClient = trim((string) ($client['nom'] ?? ''));
        $variantes = [];
        $modeRelance = !empty($_GET['relance']) && $cotation['statut'] === 'envoyee';
        foreach (['fr', 'en'] as $lg) {
            $variantes[$lg] = $modeRelance
                ? \App\Services\MessageRelanceDevis::construire($cotation, $emetteur['nom'], $lg, $saluts[$lg], (string) ($user['nom'] ?? ''))
                : \App\Services\MessageDevis::construire($cotation, $items, $emetteur['nom'], $lg, $saluts[$lg], (string) ($user['nom'] ?? ''));
        }
        $domaineUser = strtolower(substr(strrchr((string) ($user['email'] ?? ''), '@') ?: '', 1));
        $messagerie = 'mailto';
        if (in_array($domaineUser, ['gmail.com', 'googlemail.com'], true)) {
            $messagerie = 'gmail';
        } elseif (in_array($domaineUser, ['outlook.com', 'outlook.fr', 'hotmail.com', 'hotmail.fr', 'live.com', 'live.fr', 'msn.com'], true)) {
            $messagerie = 'outlook';
        }
        View::render('cotations/envoyer', [
            'cotation' => $cotation, 'client' => $client, 'variantes' => $variantes, 'messagerie' => $messagerie,
            'emailClient' => trim((string) ($client['email'] ?? '')),
            'telephoneClient' => preg_replace('/[^0-9]/', '', (string) ($client['telephone'] ?? '')),
            'nomFichier' => \App\Services\DevisPdf::nomFichier($cotation),
            'modeRelance' => $modeRelance,
        ]);
    }

    /** « J'ai relancé le client » : note la relance dans l'historique et repart pour 7 jours de délai avant le prochain rappel. */
    public function marquerRelancee(array $params): void
    {
        if (!Auth::canGererCotations()) {
            http_response_code(403);
            View::render('errors/403');
            return;
        }
        $cotation = $this->cotationAccessible($params);
        if (!$cotation) {
            return;
        }
        if (Auth::verifyCsrf($_POST['csrf_token'] ?? null) && $cotation['statut'] === 'envoyee') {
            \App\Core\Database::connection()->prepare('UPDATE cotations SET updated_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), (int) $cotation['id']]);
            AuditLog::log((int) $cotation['filiale_id'], (int) Auth::user()['id'], 'relance_cotation', 'cotation', (int) $cotation['id'], (string) ($_POST['canal'] ?? ''));
            View::flash('succes', 'Relance du devis ' . $cotation['reference'] . ' notée. Prochain rappel dans 7 jours.');
        }
        header('Location: /index.php?r=cotations/' . (int) $cotation['id']);
        exit;
    }

    public function marquerEnvoyee(array $params): void
    {
        if (!Auth::canGererCotations()) {
            http_response_code(403);
            View::render('errors/403');
            return;
        }
        $cotation = $this->cotationAccessible($params);
        if (!$cotation) {
            return;
        }
        if (Auth::verifyCsrf($_POST['csrf_token'] ?? null) && in_array($cotation['statut'], ['brouillon', 'envoyee'], true)) {
            if ($cotation['statut'] === 'brouillon') {
                Cotation::updateStatut((int) $cotation['id'], 'envoyee');
                AuditLog::log((int) $cotation['filiale_id'], (int) Auth::user()['id'], 'envoi_cotation', 'cotation', (int) $cotation['id'], (string) ($_POST['canal'] ?? ''));
            }
            if (empty($_POST['ajax'])) {
                View::flash('succes', 'Devis ' . $cotation['reference'] . ' marqué comme envoyé.');
            }
        }
        if (!empty($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true]);
            exit;
        }
        header('Location: /index.php?r=cotations/' . (int) $cotation['id']);
        exit;
    }

    /** Marque le transport facturé à part comme encaissé (ou annule). */
    public function transportPaye(array $params): void
    {
        if (!Auth::canGererCotations()) {
            http_response_code(403);
            View::render('errors/403');
            return;
        }
        $cotation = $this->cotationAccessible($params);
        if (!$cotation) {
            return;
        }
        if (Auth::verifyCsrf($_POST['csrf_token'] ?? null) && ($cotation['transport_mode'] ?? '') === 'a_part' && \App\Core\Schema::colonne('cotations', 'transport_paye_le')) {
            $date = ($_POST['action'] ?? '') === 'annuler' ? null : (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['date'] ?? '')) ? $_POST['date'] : date('Y-m-d'));
            \App\Core\Database::connection()->prepare('UPDATE cotations SET transport_paye_le = ? WHERE id = ?')->execute([$date, (int) $cotation['id']]);
            if (!empty($cotation['transport_reservation_id'])) { \App\Models\Expedition::marquerReservationPayee((int) $cotation['transport_reservation_id'], $date); }
            AuditLog::log((int) $cotation['filiale_id'], (int) Auth::user()['id'], 'transport_encaisse', 'cotation', (int) $cotation['id'], $date ?? 'annulé');
            View::flash('succes', $date ? 'Transport marqué comme encaissé.' : 'Encaissement du transport annulé.');
        }
        header('Location: /index.php?r=cotations/' . (int) $cotation['id']);
        exit;
    }
}
