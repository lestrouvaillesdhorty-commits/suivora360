<?php

namespace App\Services;

/** Messages de relance (texte brut, français / anglais) : fournisseur sans réponse et rappel de paiement du transport. */
class MessagesRelance
{
    public static function fournisseur(array $consultation, string $dossierRef, string $lang, string $signature): array
    {
        $en = $lang === 'en';
        $L = fn(string $fr, string $an) => $en ? $an : $fr;
        $m = [$L('Bonjour,', 'Hello,'), ''];
        $m[] = $L('Je reviens vers vous au sujet de notre demande de prix ', 'I am following up on our request for quotation ') . ($consultation['reference'] ?? '')
            . ($dossierRef !== '' ? ' (' . $L('dossier ', 'file ') . $dossierRef . ')' : '')
            . (!empty($consultation['date_envoi']) ? $L(', envoyée le ', ', sent on ') . date('d/m/Y', strtotime($consultation['date_envoi'])) : '') . '.';
        $lignes = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($consultation['articles_demandes'] ?? '')) ?: [])));
        if ($lignes) {
            $m[] = '';
            $m[] = $L('Articles concernés :', 'Items concerned:');
            foreach (array_slice($lignes, 0, 8) as $l) {
                $m[] = '- ' . $l;
            }
            if (count($lignes) > 8) {
                $m[] = '- …';
            }
        }
        $m[] = '';
        $m[] = $L('Pouvez-vous nous indiquer où en est votre offre et nous la transmettre dès que possible ?', 'Could you let us know where your offer stands and send it to us as soon as possible?');
        $m[] = $L('Merci d\'avance.', 'Thank you in advance.');
        $m[] = $L('Cordialement,', 'Best regards,');
        $m[] = $signature;
        return ['sujet' => $L('Relance — demande de prix ', 'Follow-up — request for quotation ') . ($consultation['reference'] ?? ''), 'corps' => implode("\n", $m)];
    }

    public static function paiementTransport(array $exp, array $resa, string $lang, string $signature): array
    {
        $en = $lang === 'en';
        $L = fn(string $fr, string $an) => $en ? $an : $fr;
        $client = trim((string) (($resa['client_nom_lie'] ?? '') ?: ($resa['client_nom'] ?? '')));
        $montant = number_format((float) $resa['prix_vente'], 2, ',', ' ') . ' ' . ($exp['devise'] ?? '');
        $m = [$client !== '' ? $L('Bonjour ', 'Hello ') . $client . ',' : $L('Bonjour,', 'Hello,'), ''];
        $desc = trim((string) ($resa['description'] ?? ''));
        $m[] = $L('Votre colis', 'Your parcel') . ($desc !== '' ? ' (' . $desc . ')' : '') . $L(' de l\'expédition ', ' from shipment ') . ($exp['reference'] ?? '')
            . (!empty($exp['date_arrivee']) ? $L(' est arrivé le ', ' arrived on ') . date('d/m/Y', strtotime($exp['date_arrivee'])) : $L(' est arrivé.', ' has arrived.')) . (!empty($exp['date_arrivee']) ? '.' : '');
        $m[] = $L('Le transport reste à régler : ', 'The transport fee is still to be paid: ') . $montant . '.';
        $m[] = '';
        $m[] = $L('Pouvez-vous nous confirmer votre règlement ? Nous vous remettrons ensuite le colis.', 'Could you please confirm your payment? We will then hand over your parcel.');
        $m[] = $L('Merci d\'avance.', 'Thank you in advance.');
        $m[] = $L('Cordialement,', 'Best regards,');
        $m[] = $signature;
        return ['sujet' => $L('Transport à régler — expédition ', 'Transport fee due — shipment ') . ($exp['reference'] ?? ''), 'corps' => implode("\n", $m)];
    }
}
