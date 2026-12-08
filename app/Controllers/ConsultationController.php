<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use App\Models\AuditLog;
use App\Models\ConsultationFournisseur;
use App\Models\ConsultationPartage;
use App\Models\Dossier;
use App\Models\DossierPieceJointe;
use App\Models\Fournisseur;
use App\Models\Offre;

class ConsultationController
{
    public function create(array $params): void
    {
        $user = Auth::user();
        $dossier = Dossier::find((int) $params['id']);
        if (!$dossier || !Dossier::userCanAccess($user, $dossier)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }
        Dossier::refuserSiAnnule($dossier);

        $fournisseurs = Fournisseur::allForFiliale((int) $dossier['filiale_id']);
        $demande = !empty($dossier['demande_id']) ? \App\Models\Demande::find((int) $dossier['demande_id']) : null;
        View::render('consultations/create', [
            'dossier' => $dossier,
            'apercuArticles' => $demande ? \App\Models\DemandeArticle::forDemande((int) $demande['id']) : [],
            'apercuDetails' => $demande ? \App\Models\Demande::detailsTransmissibles($demande, true) : [],
            'apercuDemande' => $demande,
            'fournisseurs' => $fournisseurs,
            'fournisseurPreselection' => (int) ($_GET['fournisseur_id'] ?? 0),
        ]);
    }

    public function store(array $params): void
    {
        Auth::requireWrite();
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

        $filialeId = (int) $dossier['filiale_id'];
        $source = array_key_exists($_POST['source_type'] ?? '', Offre::SOURCES) ? $_POST['source_type'] : '';
        $lien = trim($_POST['source_url'] ?? '');
        if ($lien !== '' && !preg_match('#^https?://#i', $lien)) {
            $lien = '';
        }
        $noteSource = '';
        if ($source !== '') {
            $noteSource = 'Source : ' . Offre::SOURCES[$source] . ($lien !== '' ? ' — ' . $lien : '');
        } elseif ($lien !== '') {
            $noteSource = 'Lien : ' . $lien;
        }

        // Autres vendeurs (un par ligne) : fiches minimales « à qualifier ».
        $noms = [];
        foreach (preg_split('/\R/', (string) ($_POST['autres_vendeurs'] ?? '')) as $ligne) {
            $ligne = trim($ligne);
            if ($ligne !== '' && count($noms) < 20) {
                $noms[] = mb_substr($ligne, 0, 150);
            }
        }

        // Le fournisseur choisi doit appartenir à la même filiale que le dossier (isolation entre entreprises).
        $fournisseurIds = [];
        if (\App\Core\Tenant::fournisseurDeFiliale($_POST['fournisseur_id'] ?? 0, $filialeId)) {
            $fournisseurIds[] = (int) $_POST['fournisseur_id'];
        }
        if (!$fournisseurIds && !$noms) {
            View::flash('erreur', 'Veuillez sélectionner un fournisseur ou indiquer au moins un vendeur.');
            header('Location: /index.php?r=dossiers/' . $dossier['id'] . '/consultations/nouvelle');
            exit;
        }
        // [13/10] Articles de la demande choisis pour ces fournisseurs ; tous cochés (ou aucune case) = tous.
        $articlesIds = null;
        if (ConsultationFournisseur::colonneArticles() && !empty($dossier['demande_id']) && isset($_POST['articles_choix'])) {
            $tous = array_map(static fn($a) => (int) $a['id'], \App\Models\DemandeArticle::forDemande((int) $dossier['demande_id']));
            $choisis = array_values(array_intersect($tous, array_map('intval', (array) ($_POST['articles'] ?? []))));
            if ($tous && !$choisis) {
                View::flash('erreur', 'Cochez au moins un article à envoyer au fournisseur.');
                header('Location: /index.php?r=dossiers/' . $dossier['id'] . '/consultations/nouvelle');
                exit;
            }
            if ($choisis && count($choisis) < count($tous)) {
                $articlesIds = $choisis;
            }
        }
        foreach ($noms as $nom) {
            $fid = Fournisseur::create([
                'filiale_id' => $filialeId,
                'nom' => $nom,
                'site_web' => $source === 'web' ? $lien : '',
                'origine_contact' => $source !== '' ? 'Consultation : ' . Offre::SOURCES[$source] : 'Consultation',
            ]);
            AuditLog::log($filialeId, (int) $user['id'], 'creation_fournisseur', 'fournisseur', $fid, $nom);
            $fournisseurIds[] = $fid;
        }

        $donnees = $_POST;
        $donnees['articles_ids'] = $articlesIds;
        $donnees['notes'] = trim(($noteSource !== '' ? $noteSource . "\n" : '') . trim($_POST['notes'] ?? ''));
        $dernier = 0;
        foreach ($fournisseurIds as $fid) {
            $donnees['fournisseur_id'] = $fid;
            $dernier = ConsultationFournisseur::create((int) $dossier['id'], $filialeId, $donnees, (int) $user['id']);
            AuditLog::log($filialeId, (int) $user['id'], 'creation_consultation', 'consultation_fournisseur', $dernier);
        }

        $n = count($fournisseurIds);
        View::flash('succes', ($n > 1 ? $n . ' consultations enregistrées' : 'Consultation enregistrée') . ' — pas encore envoyée : précisez la livraison et les informations demandées, puis envoyez-la.');
        // On reste sur la consultation créée (ou, pour plusieurs vendeurs, sur la liste des consultations du dossier) :
        // elle ne « disparaît » plus, et on peut la modifier ou l'envoyer tout de suite.
        if ($n === 1 && $dernier > 0) {
            header('Location: /index.php?r=consultations/' . $dernier . (ConsultationFournisseur::prepaDisponible() ? '/modifier' : ''));
        } else {
            header('Location: /index.php?r=dossiers/' . $dossier['id'] . '&onglet=achats&sous=consultations');
        }
        exit;
    }

    private function consultationModifiable(array $params): ?array
    {
        Auth::requireWrite();
        $user = Auth::user();
        $consultation = ConsultationFournisseur::findWithDetails((int) $params['id']);
        if (!$consultation || !ConsultationFournisseur::userCanAccess($user, $consultation)) {
            http_response_code(404);
            View::render('errors/404');
            return null;
        }
        if ($consultation['statut'] !== 'a_envoyer') {
            View::flash('erreur', "Cette consultation a déjà été envoyée : elle ne peut plus être modifiée (le fournisseur a déjà reçu son contenu).");
            header('Location: /index.php?r=consultations/' . (int) $consultation['id']);
            exit;
        }
        return $consultation;
    }

    public function edit(array $params): void
    {
        $consultation = $this->consultationModifiable($params);
        if ($consultation === null) {
            return;
        }
        $dossier = Dossier::find((int) $consultation['dossier_id']);
        $demande = !empty($dossier['demande_id']) ? \App\Models\Demande::find((int) $dossier['demande_id']) : null;
        DossierPieceJointe::importerDepuisDemande((int) $dossier['id'], $demande ? (int) $demande['id'] : null, (int) Auth::user()['id']);
        View::render('consultations/edit', [
            'pieces' => DossierPieceJointe::forDossier((int) $dossier['id']),
            'consultation' => $consultation,
            'dossier' => $dossier,
            'fournisseurs' => Fournisseur::allForFiliale((int) $dossier['filiale_id']),
            'articlesDemande' => $demande ? \App\Models\DemandeArticle::forDemande((int) $demande['id']) : [],
            'articlesIds' => ConsultationFournisseur::articlesIds($consultation),
            'demande' => $demande,
        ]);
    }

    public function update(array $params): void
    {
        $consultation = $this->consultationModifiable($params);
        if ($consultation === null) {
            return;
        }
        $retour = '/index.php?r=consultations/' . (int) $consultation['id'];
        if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
            View::flash('erreur', 'Session expirée, merci de réessayer.');
            header('Location: ' . $retour . '/modifier');
            exit;
        }
        $user = Auth::user();
        $dossier = Dossier::find((int) $consultation['dossier_id']);
        $fid = (int) $consultation['fournisseur_id'];
        if (\App\Core\Tenant::fournisseurDeFiliale($_POST['fournisseur_id'] ?? 0, (int) $dossier['filiale_id'])) {
            $fid = (int) $_POST['fournisseur_id'];
        }
        $articlesIds = null;
        if (!empty($dossier['demande_id']) && isset($_POST['articles_choix'])) {
            $tous = array_map(static fn($a) => (int) $a['id'], \App\Models\DemandeArticle::forDemande((int) $dossier['demande_id']));
            $choisis = array_values(array_intersect($tous, array_map('intval', (array) ($_POST['articles'] ?? []))));
            if ($tous && !$choisis) {
                View::flash('erreur', 'Cochez au moins un article à envoyer au fournisseur.');
                header('Location: ' . $retour . '/modifier');
                exit;
            }
            if ($choisis && count($choisis) < count($tous)) {
                $articlesIds = $choisis;
            }
        }
        ConsultationFournisseur::modifier((int) $consultation['id'], $fid, (string) ($_POST['articles_demandes'] ?? ''), (string) ($_POST['notes'] ?? ''), $articlesIds);
        ConsultationFournisseur::modifierPreparation((int) $consultation['id'], $_POST);
        AuditLog::log((int) $consultation['filiale_id'], (int) $user['id'], 'modification_consultation', 'consultation_fournisseur', (int) $consultation['id']);
        View::flash('succes', 'Consultation modifiée. Elle reste « À envoyer ».');
        header('Location: ' . $retour);
        exit;
    }

    /** Suppression d'une consultation sans offre reçue (erreur de saisie, essai…). */
    public function supprimer(array $params): void
    {
        Auth::requireWrite();
        $user = Auth::user();
        $consultation = ConsultationFournisseur::findWithDetails((int) $params['id']);
        if (!$consultation || !ConsultationFournisseur::userCanAccess($user, $consultation)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }
        $retourFiche = '/index.php?r=consultations/' . (int) $consultation['id'];
        if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
            View::flash('erreur', 'Session expirée, merci de réessayer.');
            header('Location: ' . $retourFiche);
            exit;
        }
        // Tant qu'elle n'est pas envoyée, toute personne autorisée à écrire peut la supprimer ; une fois envoyée, seul un administrateur.
        if ($consultation['statut'] !== 'a_envoyer' && !Auth::isAdmin()) {
            View::flash('erreur', "Cette consultation a déjà été envoyée : seul un administrateur peut la supprimer.");
            header('Location: ' . $retourFiche);
            exit;
        }
        if (!ConsultationFournisseur::supprimer((int) $consultation['id'])) {
            View::flash('erreur', "Cette consultation a donné lieu à des offres : elle fait partie de l'historique du dossier et ne peut pas être supprimée. Passez-la en « Sans réponse » si elle n'est plus d'actualité.");
            header('Location: ' . $retourFiche);
            exit;
        }
        AuditLog::log((int) $consultation['filiale_id'], (int) $user['id'], 'suppression_consultation', 'consultation_fournisseur', (int) $consultation['id'], $consultation['reference'] . ' — ' . $consultation['fournisseur_nom']);
        View::flash('succes', 'Consultation ' . $consultation['reference'] . ' supprimée.');
        header('Location: /index.php?r=dossiers/' . (int) $consultation['dossier_id'] . '&onglet=achats&sous=consultations');
        exit;
    }

    public function show(array $params): void
    {
        $user = Auth::user();
        $consultation = ConsultationFournisseur::findWithDetails((int) $params['id']);
        if (!$consultation || !ConsultationFournisseur::userCanAccess($user, $consultation)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }

        $offres = Offre::forConsultation((int) $consultation['id']);
        View::render('consultations/show', [
            'consultation' => $consultation,
            'offres' => $offres,
        ]);
    }

    public function updateStatut(array $params): void
    {
        Auth::requireWrite();
        if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
            header('Location: /index.php?r=consultations/' . $params['id']);
            exit;
        }

        $user = Auth::user();
        $consultation = ConsultationFournisseur::find((int) $params['id']);
        if (!$consultation || !ConsultationFournisseur::userCanAccess($user, $consultation)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }

        ConsultationFournisseur::updateStatut(
            (int) $consultation['id'],
            $_POST['statut'] ?? '',
            $_POST['date_relance'] ?? null,
            $_POST['canal_envoi'] ?? null
        );
        \App\Models\Dossier::synchroniserEtape((int) $consultation['dossier_id']);
        View::flash('succes', 'Statut de la consultation mis à jour.');
        header('Location: /index.php?r=consultations/' . $consultation['id']);
        exit;
    }

    /**
     * Parcours "Demander une offre" : formulaire de préparation du
     * récapitulatif (masquage client, pièces à partager, échéance, durée
     * du lien) avant de générer le lien sécurisé + le message WhatsApp.
     */
    /** Contacts joignables du fournisseur : contact principal de la fiche + contacts supplémentaires actifs. */
    private function contactsFournisseur(array $fournisseur): array
    {
        $liste = [];
        $nomPrincipal = trim(($fournisseur['contact_prenom'] ?? '') . ' ' . ($fournisseur['contact_nom'] ?? ''));
        if ($nomPrincipal !== '' || !empty($fournisseur['email']) || !empty($fournisseur['telephone'])) {
            $liste[] = [
                'cle' => 'p',
                'prenom' => trim((string) ($fournisseur['contact_prenom'] ?? '')),
                'nom' => $nomPrincipal !== '' ? $nomPrincipal : 'Contact principal',
                'fonction' => trim((string) ($fournisseur['fonction_contact'] ?? '')),
                'email' => trim((string) ($fournisseur['email'] ?? '')),
                'telephone' => trim((string) ($fournisseur['telephone'] ?? '')),
            ];
        }
        foreach (Fournisseur::contacts((int) $fournisseur['id']) as $c) {
            if ((int) ($c['actif'] ?? 1) !== 1) {
                continue;
            }
            $liste[] = [
                'cle' => 'c' . (int) $c['id'],
                'prenom' => trim((string) $c['prenom']),
                'nom' => trim($c['prenom'] . ' ' . $c['nom']) ?: 'Contact',
                'fonction' => trim((string) $c['fonction']),
                'email' => trim((string) $c['email']),
                'telephone' => trim((string) $c['telephone']),
            ];
        }
        return $liste;
    }

    private function consultationRelance(array $params): ?array
    {
        $user = Auth::user();
        $consultation = ConsultationFournisseur::findWithDetails((int) ($params['id'] ?? 0));
        if (!$consultation || !ConsultationFournisseur::userCanAccess($user, $consultation)) {
            http_response_code(404);
            View::render('errors/404');
            return null;
        }
        return $consultation;
    }

    /** Message de relance au fournisseur (WhatsApp / e-mail, FR/EN) pour une consultation sans réponse. */
    public function relancer(array $params): void
    {
        $consultation = $this->consultationRelance($params);
        if (!$consultation) {
            return;
        }
        $user = Auth::user();
        $fournisseur = Fournisseur::find((int) $consultation['fournisseur_id']) ?: [];
        $contacts = $fournisseur ? $this->contactsFournisseur($fournisseur) : [];
        if (!$contacts) {
            $contacts = [['cle' => 'p', 'prenom' => '', 'nom' => (string) $consultation['fournisseur_nom'], 'fonction' => '', 'email' => '', 'telephone' => '']];
        }
        $variantes = [];
        foreach (['fr', 'en'] as $lg) {
            $variantes[$lg] = \App\Services\MessagesRelance::fournisseur($consultation, (string) $consultation['dossier_reference'], $lg, (string) ($user['nom'] ?? ''));
        }
        View::render('relances/message', [
            'titre' => 'Relancer le fournisseur',
            'sousTitre' => $consultation['fournisseur_nom'] . ' — consultation ' . $consultation['reference'] . ' (dossier ' . $consultation['dossier_reference'] . ')',
            'retourUrl' => '/index.php?r=consultations/' . (int) $consultation['id'],
            'retourLabel' => 'Retour à la consultation ' . $consultation['reference'],
            'contacts' => $contacts, 'variantes' => $variantes, 'messagerie' => \App\Services\Messagerie::detecter($user),
            'formAction' => '/index.php?r=consultations/' . (int) $consultation['id'] . '/relancee',
            'formLabel' => "J'ai relancé le fournisseur — noter la relance",
            'formAide' => 'Le prochain rappel automatique est reporté de 5 jours.',
            'formHidden' => [], 'encaisser' => null,
        ]);
    }

    public function marquerRelancee(array $params): void
    {
        Auth::requireWrite();
        $consultation = $this->consultationRelance($params);
        if (!$consultation) {
            return;
        }
        if (Auth::verifyCsrf($_POST['csrf_token'] ?? null) && in_array($consultation['statut'], ['envoyee', 'relance'], true)) {
            ConsultationFournisseur::updateStatut((int) $consultation['id'], 'relance', date('Y-m-d', strtotime('+5 days')));
            AuditLog::log((int) $consultation['filiale_id'], (int) Auth::user()['id'], 'relance_consultation', 'consultation', (int) $consultation['id'], (string) ($_POST['canal'] ?? ''));
            View::flash('succes', 'Relance notée. Prochain rappel dans 5 jours.');
        }
        header('Location: /index.php?r=consultations/' . (int) $consultation['id']);
        exit;
    }

    public function preparerPartage(array $params): void
    {
        $user = Auth::user();
        $consultation = ConsultationFournisseur::findWithDetails((int) $params['id']);
        if (!$consultation || !ConsultationFournisseur::userCanAccess($user, $consultation)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }

        $dossier = Dossier::find((int) $consultation['dossier_id']);
        DossierPieceJointe::importerDepuisDemande((int) $dossier['id'], !empty($dossier['demande_id']) ? (int) $dossier['demande_id'] : null, (int) Auth::user()['id']);
        $pieces = DossierPieceJointe::forDossier((int) $dossier['id']);
        $partages = ConsultationPartage::forConsultation((int) $consultation['id']);
        $fournisseur = Fournisseur::find((int) $consultation['fournisseur_id']) ?: ['id' => (int) $consultation['fournisseur_id']];

        View::render('consultations/partage_preparer', [
            'consultation' => $consultation,
            'pieces' => $pieces,
            'partages' => $partages,
            'fournisseur' => $fournisseur,
            'contacts' => $this->contactsFournisseur($fournisseur),
        ]);
    }

    /** Aperçu du récapitulatif AVANT génération du lien (aucun enregistrement). */
    public function apercuAvantCreation(array $params): void
    {
        if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
            header('Location: /index.php?r=consultations/' . (int) $params['id'] . '/partages/nouvelle');
            exit;
        }
        $user = Auth::user();
        $consultation = ConsultationFournisseur::findWithDetails((int) $params['id']);
        if (!$consultation || !ConsultationFournisseur::userCanAccess($user, $consultation)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }
        $echeance = trim((string) ($_POST['echeance_reponse'] ?? ''));
        $partage = [
            'token' => '',
            'masquer_client' => !empty($_POST['masquer_client']) ? 1 : 0,
            'echeance_reponse' => $echeance !== '' ? $echeance : null,
            'pieces_ids' => json_encode(array_values(array_filter(array_map('intval', $_POST['pieces_ids'] ?? [])))),
        ];
        View::renderPlain('partages/public', PartagePublicController::donneesRecap($partage, $consultation, true));
    }

    /** Récapitulatif de la consultation (sans lien) : page + PDF. ?masquer_client=0 pour afficher le client. */
    private function chargerRecapConsultation(array $params): ?array
    {
        $user = Auth::user();
        $consultation = ConsultationFournisseur::findWithDetails((int) $params['id']);
        if (!$consultation || !ConsultationFournisseur::userCanAccess($user, $consultation)) {
            http_response_code(404);
            View::render('errors/404');
            return null;
        }
        $partage = ['token' => '', 'masquer_client' => (($_GET['masquer_client'] ?? '1') === '0') ? 0 : 1, 'echeance_reponse' => null, 'pieces_ids' => '[]'];
        return PartagePublicController::donneesRecap($partage, $consultation, true);
    }

    public function recapConsultation(array $params): void
    {
        $d = $this->chargerRecapConsultation($params);
        if ($d === null) {
            return;
        }
        $base = '/index.php?r=consultations/' . (int) $params['id'] . '/recap';
        $d['pdfUrl'] = $base . '/pdf&masquer_client=' . $d['partage']['masquer_client'];
        $d['basculeUrl'] = $base . '&masquer_client=' . ($d['partage']['masquer_client'] ? '0' : '1');
        View::renderPlain('partages/public', $d);
    }

    public function recapConsultationPdf(array $params): void
    {
        $d = $this->chargerRecapConsultation($params);
        if ($d === null) {
            return;
        }
        $lg = (($_GET['lang'] ?? '') === 'en') ? 'en' : 'fr';
        \App\Services\RecapPdf::sortir(\App\Services\RecapPdf::generer($d, $lg), \App\Services\RecapPdf::nomFichier($d['consultation'], $lg));
    }

    /** PDF d'un lien déjà généré (mêmes réglages que le lien : client masqué, pièces, échéance). */
    public function partagePdf(array $params): void
    {
        $user = Auth::user();
        $consultation = ConsultationFournisseur::findWithDetails((int) $params['id']);
        if (!$consultation || !ConsultationFournisseur::userCanAccess($user, $consultation)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }
        $partage = ConsultationPartage::find((int) $params['partageId']);
        if (!$partage || (int) $partage['consultation_id'] !== (int) $consultation['id']) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }
        $lg = (($_GET['lang'] ?? '') === 'en') ? 'en' : 'fr';
        \App\Services\RecapPdf::sortir(\App\Services\RecapPdf::generer(PartagePublicController::donneesRecap($partage, $consultation, true), $lg), \App\Services\RecapPdf::nomFichier($consultation, $lg));
    }

    /** Aperçu du récapitulatif d'un lien déjà généré (ne compte pas comme une consultation). */
    public function apercuPartage(array $params): void
    {
        $user = Auth::user();
        $consultation = ConsultationFournisseur::findWithDetails((int) $params['id']);
        if (!$consultation || !ConsultationFournisseur::userCanAccess($user, $consultation)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }
        $partage = ConsultationPartage::find((int) $params['partageId']);
        if (!$partage || (int) $partage['consultation_id'] !== (int) $consultation['id']) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }
        $d = PartagePublicController::donneesRecap($partage, $consultation, true);
        $d['pdfUrl'] = '/index.php?r=consultations/' . (int) $consultation['id'] . '/partages/' . (int) $partage['id'] . '/pdf';
        View::renderPlain('partages/public', $d);
    }

    public function creerPartage(array $params): void
    {
        Auth::requireWrite();
        if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
            header('Location: /index.php?r=consultations/' . $params['id']);
            exit;
        }

        $user = Auth::user();
        $consultation = ConsultationFournisseur::findWithDetails((int) $params['id']);
        if (!$consultation || !ConsultationFournisseur::userCanAccess($user, $consultation)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }

        // Destinataire (contact du fournisseur ou saisie libre) et canal : choisis ici, jamais devinés.
        $retourForm = '/index.php?r=consultations/' . (int) $consultation['id'] . '/partages/nouvelle';
        $fournisseur = Fournisseur::find((int) $consultation['fournisseur_id']) ?: ['id' => (int) $consultation['fournisseur_id']];
        $canal = (string) ($_POST['canal'] ?? '');
        if (!array_key_exists($canal, ConsultationFournisseur::CANAUX)) {
            View::flash('erreur', "Choisissez le canal d'envoi (e-mail, WhatsApp ou autre).");
            header('Location: ' . $retourForm);
            exit;
        }
        $choix = (string) ($_POST['contact'] ?? '');
        $dest = null;
        if ($choix === 'autre') {
            $dest = [
                'prenom' => '',
                'nom' => trim((string) ($_POST['dest_nom'] ?? '')),
                'email' => trim((string) ($_POST['dest_email'] ?? '')),
                'telephone' => trim((string) ($_POST['dest_telephone'] ?? '')),
            ];
            if (!empty($_POST['enregistrer_contact']) && ($dest['email'] !== '' || $dest['telephone'] !== '') && Fournisseur::schemaPret()) {
                Fournisseur::enregistrerContact((int) $fournisseur['id'], null, ['prenom' => '', 'nom' => $dest['nom'], 'fonction' => '', 'email' => $dest['email'], 'telephone' => $dest['telephone']]);
            }
        } else {
            foreach ($this->contactsFournisseur($fournisseur) as $c) {
                if ($c['cle'] === $choix) {
                    $dest = $c;
                    break;
                }
            }
        }
        if ($dest === null) {
            View::flash('erreur', "Choisissez le destinataire chez le fournisseur.");
            header('Location: ' . $retourForm);
            exit;
        }
        $partage = ConsultationPartage::create((int) $consultation['id'], $_POST, (int) $user['id']);
        $_SESSION['envoi_partage'][(int) $partage['id']] = ['canal' => $canal, 'dest' => $dest, 'auto' => true];
        AuditLog::log((int) $consultation['filiale_id'], (int) $user['id'], 'creation_partage_consultation', 'consultation_fournisseur', (int) $consultation['id'], $canal);

        header('Location: /index.php?r=consultations/' . $consultation['id'] . '/partages/' . $partage['id']);
        exit;
    }

    /**
     * Écran du lien généré : lien à copier, message WhatsApp prérempli, et
     * bouton "Marquer comme envoyé" — jamais marqué automatiquement.
     */
    public function afficherPartage(array $params): void
    {
        $user = Auth::user();
        $consultation = ConsultationFournisseur::findWithDetails((int) $params['id']);
        if (!$consultation || !ConsultationFournisseur::userCanAccess($user, $consultation)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }
        $partage = ConsultationPartage::find((int) $params['partageId']);
        if (!$partage || (int) $partage['consultation_id'] !== (int) $consultation['id']) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }

        $sansLien = ConsultationPartage::sansLien($partage);
        $lienPublic = $sansLien ? '' : self::urlPublique($partage['token']);
        $fournisseur = Fournisseur::find((int) $consultation['fournisseur_id']) ?: [];

        // Destinataire + canal choisis à l'étape précédente (sinon : contact principal de la fiche).
        $envoi = $_SESSION['envoi_partage'][(int) $partage['id']] ?? null;
        $contacts = $fournisseur ? $this->contactsFournisseur($fournisseur) : [];
        $dest = $envoi['dest'] ?? ($contacts[0] ?? ['prenom' => '', 'nom' => '', 'email' => trim((string) ($fournisseur['email'] ?? '')), 'telephone' => trim((string) ($fournisseur['telephone'] ?? ''))]);
        $canalChoisi = $envoi['canal'] ?? (($dest['email'] ?? '') !== '' ? 'email' : ((($dest['telephone'] ?? '') !== '') ? 'whatsapp' : 'autre'));
        $autoOuvrir = !empty($envoi['auto']) && ($canalChoisi === 'email' || $canalChoisi === 'whatsapp');
        if ($envoi) {
            unset($_SESSION['envoi_partage'][(int) $partage['id']]['auto']); // ouverture automatique une seule fois
        }
        // Messagerie principale déduite de l'adresse de l'utilisateur (Gmail, Outlook…), sinon application par défaut.
        $domaineUser = strtolower(substr(strrchr((string) ($user['email'] ?? ''), '@') ?: '', 1));
        $messagerie = 'mailto';
        if (in_array($domaineUser, ['gmail.com', 'googlemail.com'], true)) {
            $messagerie = 'gmail';
        } elseif (in_array($domaineUser, ['outlook.com', 'outlook.fr', 'hotmail.com', 'hotmail.fr', 'live.com', 'live.fr', 'msn.com'], true)) {
            $messagerie = 'outlook';
        } elseif (preg_match('/^yahoo\./', $domaineUser)) {
            $messagerie = 'yahoo';
        }
        $telephone = preg_replace('/[^0-9]/', '', (string) ($dest['telephone'] ?? ''));
        $salut = trim((string) ($dest['prenom'] ?? '')) !== '' ? 'Bonjour ' . $dest['prenom'] : (trim((string) ($dest['nom'] ?? '')) !== '' && ($dest['nom'] !== 'Contact principal') ? 'Bonjour ' . $dest['nom'] : 'Bonjour');
        $prenomOuNom = trim((string) ($dest['prenom'] ?? '')) !== '' ? $dest['prenom'] : ((trim((string) ($dest['nom'] ?? '')) !== '' && $dest['nom'] !== 'Contact principal') ? $dest['nom'] : '');
        $saluts = ['fr' => $prenomOuNom !== '' ? 'Bonjour ' . $prenomOuNom : 'Bonjour', 'en' => $prenomOuNom !== '' ? 'Hello ' . $prenomOuNom : 'Hello'];

        // Messages en texte brut (français / anglais, avec ou sans lien en ligne) — utilisés pour l'e-mail, WhatsApp et « Autre canal ».
        $recap = PartagePublicController::donneesRecap($partage, $consultation, true);
        $variantes = [];
        foreach (['fr', 'en'] as $lg) {
            foreach (['sans', 'avec'] as $lk) {
                $variantes[$lg . '_' . $lk] = \App\Services\MessageConsultation::construire($recap, $lg, ($lk === 'avec' && $lienPublic !== '') ? $lienPublic : null, $saluts[$lg], (string) ($user['nom'] ?? ''));
            }
        }
        // Le lien en ligne est un CHOIX : jamais ajouté automatiquement au message.
        $avecLien = false;
        $piecesEnLigne = !empty(ConsultationPartage::piecesIds($partage));
        $langue = 'fr';
        $vInit = $variantes[$langue . '_' . ($avecLien ? 'avec' : 'sans')];
        $message = $vInit['corps'];
        $emailFournisseur = trim((string) ($dest['email'] ?? ''));
        $sujetEmail = $vInit['sujet'];
        $corpsEmail = $vInit['corps'];

        // Pièces cochées (photos, documents) : proposées en pièces jointes au bouton « Partager » du téléphone.
        $piecesPartage = [];
        $idsPieces = ConsultationPartage::piecesIds($partage);
        if ($idsPieces) {
            foreach (DossierPieceJointe::forDossier((int) $consultation['dossier_id']) as $pj) {
                if (in_array((int) $pj['id'], $idsPieces, true)) {
                    $piecesPartage[] = [
                        'url' => '/index.php?r=dossiers/' . (int) $consultation['dossier_id'] . '/pieces/' . (int) $pj['id'] . '/telecharger',
                        'nom' => $pj['nom_original'],
                        'type' => $pj['type_mime'] ?: 'application/octet-stream',
                    ];
                }
            }
        }

        View::render('consultations/partage_lien', [
            'piecesPartage' => $piecesPartage,
            'consultation' => $consultation,
            'partage' => $partage,
            'lienPublic' => $lienPublic,
            'dest' => $dest,
            'canalChoisi' => $canalChoisi,
            'emailFournisseur' => $emailFournisseur,
            'sujetEmail' => $sujetEmail,
            'corpsEmail' => $corpsEmail,
            'mailServeurPret' => (string) \App\Core\Env::get('MAIL_FROM_ADDRESS', '') !== '',
            'lienWhatsapp' => $telephone !== '' ? ('https://wa.me/' . $telephone . '?text=' . rawurlencode($message)) : null,
            'lienWhatsappLibre' => 'https://wa.me/?text=' . rawurlencode($message),
            'messagerie' => $messagerie,
            'autoOuvrir' => $autoOuvrir,
            'messagePrepare' => $message,
            'variantes' => $variantes,
            'avecLienInit' => $avecLien,
            'piecesEnLigne' => $piecesEnLigne,
            'sansLien' => $sansLien,
            'telWa' => $telephone,
        ]);
    }

    /** [13/10] Envoi du lien par e-mail depuis le serveur (si MAIL_FROM_ADDRESS est configuré). */
    public function envoyerPartageEmail(array $params): void
    {
        Auth::requireWrite();
        $retour = '/index.php?r=consultations/' . (int) $params['id'] . '/partages/' . (int) $params['partageId'];
        if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
            header('Location: ' . $retour);
            exit;
        }
        $user = Auth::user();
        $consultation = ConsultationFournisseur::findWithDetails((int) $params['id']);
        if (!$consultation || !ConsultationFournisseur::userCanAccess($user, $consultation)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }
        $partage = ConsultationPartage::find((int) $params['partageId']);
        if (!$partage || (int) $partage['consultation_id'] !== (int) $consultation['id'] || !ConsultationPartage::estValide($partage)) {
            View::flash('erreur', "Ce lien n'est plus actif : générez-en un nouveau.");
            header('Location: ' . $retour);
            exit;
        }
        $destinataire = trim($_POST['destinataire'] ?? '');
        if (!filter_var($destinataire, FILTER_VALIDATE_EMAIL)) {
            View::flash('erreur', "Adresse e-mail du destinataire invalide.");
            header('Location: ' . $retour);
            exit;
        }
        $lien = self::urlPublique($partage['token']);
        $sujet = mb_substr(trim($_POST['sujet'] ?? ''), 0, 200);
        $corps = trim($_POST['corps'] ?? '');
        if ($sujet === '' || $corps === '') {
            View::flash('erreur', "L'objet et le message ne peuvent pas être vides.");
            header('Location: ' . $retour);
            exit;
        }
        $pieceJointe = null;
        if (!empty($_POST['joindre_pdf'])) {
            $recap = PartagePublicController::donneesRecap($partage, $consultation, true);
            $lg = (($_POST['langue'] ?? '') === 'en') ? 'en' : 'fr';
            $pieceJointe = ['nom' => \App\Services\RecapPdf::nomFichier($consultation, $lg), 'contenu' => \App\Services\RecapPdf::generer($recap, $lg), 'type' => 'application/pdf'];
        }
        if (!\App\Services\Mailer::envoyer($destinataire, $sujet, $corps, $user['email'] ?? null, $pieceJointe)) {
            View::flash('erreur', "L'envoi depuis Suivora n'a pas abouti (e-mail serveur non configuré ?). Utilisez « Ouvrir dans ma messagerie ».");
            header('Location: ' . $retour);
            exit;
        }
        ConsultationPartage::marquerEnvoye((int) $partage['id']);
        ConsultationFournisseur::marquerEnvoyee((int) $consultation['id'], 'email');
        AuditLog::log((int) $consultation['filiale_id'], (int) $user['id'], 'partage_envoye_email', 'consultation_fournisseur', (int) $consultation['id'], $destinataire);
        View::flash('succes', 'E-mail envoyé à ' . $destinataire . ($pieceJointe ? ' (récapitulatif PDF joint)' : '') . '. Les réponses arriveront sur votre adresse.');
        header('Location: ' . $retour);
        exit;
    }

    public function marquerPartageEnvoye(array $params): void
    {
        Auth::requireWrite();
        if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
            header('Location: /index.php?r=consultations/' . $params['id']);
            exit;
        }
        $user = Auth::user();
        $consultation = ConsultationFournisseur::find((int) $params['id']);
        if (!$consultation || !ConsultationFournisseur::userCanAccess($user, $consultation)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }
        $partage = ConsultationPartage::find((int) $params['partageId']);
        if ($partage && (int) $partage['consultation_id'] === (int) $consultation['id']) {
            $canal = (string) ($_POST['canal_envoi'] ?? '');
            if (!array_key_exists($canal, ConsultationFournisseur::CANAUX)) {
                View::flash('erreur', "Choisissez d'abord le canal utilisé (WhatsApp, e-mail ou autre).");
            } else {
                ConsultationPartage::marquerEnvoye((int) $partage['id']);
                ConsultationFournisseur::marquerEnvoyee((int) $consultation['id'], $canal);
                AuditLog::log((int) $consultation['filiale_id'], (int) $user['id'], 'partage_marque_envoye', 'consultation_fournisseur', (int) $consultation['id'], $canal);
                View::flash('succes', 'Consultation marquée comme envoyée (' . ConsultationFournisseur::CANAUX[$canal] . ').');
            }
        }
        header('Location: /index.php?r=consultations/' . $consultation['id'] . '/partages/' . $params['partageId']);
        exit;
    }

    public function revoquerPartage(array $params): void
    {
        Auth::requireWrite();
        if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
            header('Location: /index.php?r=consultations/' . $params['id']);
            exit;
        }
        $user = Auth::user();
        $consultation = ConsultationFournisseur::find((int) $params['id']);
        if (!$consultation || !ConsultationFournisseur::userCanAccess($user, $consultation)) {
            http_response_code(404);
            View::render('errors/404');
            return;
        }
        $partage = ConsultationPartage::find((int) $params['partageId']);
        if ($partage && (int) $partage['consultation_id'] === (int) $consultation['id']) {
            ConsultationPartage::revoquer((int) $partage['id']);
            AuditLog::log((int) $consultation['filiale_id'], (int) $user['id'], 'partage_revoque', 'consultation_fournisseur', (int) $consultation['id']);
            View::flash('succes', 'Lien révoqué : il n\'est plus accessible.');
        }
        header('Location: /index.php?r=consultations/' . $consultation['id']);
        exit;
    }

    private static function urlPublique(string $token): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $scheme . '://' . $host . '/index.php?r=partage-public/' . $token;
    }
}
