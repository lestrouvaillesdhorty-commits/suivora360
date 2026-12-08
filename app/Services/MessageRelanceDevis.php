<?php

namespace App\Services;

/** Message de relance d'un devis resté sans réponse (e-mail, WhatsApp…), français ou anglais. */
class MessageRelanceDevis
{
    public static function construire(array $c, string $emetteur, string $lang, string $salut, string $signature): array
    {
        $en = $lang === 'en';
        $L = fn(string $fr, string $an) => $en ? $an : $fr;
        $t = DevisPdf::totaux($c);
        $dev = (string) $c['devise'];
        $m = [$salut . ',', ''];
        $m[] = $L('Je me permets de revenir vers vous au sujet de notre devis ', 'I am following up on our quotation ') . $c['reference']
            . ' (' . DevisPdf::fmt($t['ttc']) . ' ' . $dev . $L(' TTC', ' incl. VAT') . ')' . $L(', envoyé récemment.', ', sent recently.');
        $m[] = '';
        $m[] = $L('Avez-vous pu en prendre connaissance ? Je reste à votre disposition pour répondre à vos questions ou ajuster le devis si besoin.', 'Have you had a chance to review it? I am happy to answer any questions or adjust the quotation if needed.');
        if (!empty($c['validite_devis'])) {
            $m[] = '';
            $m[] = $L('Pour rappel, il est valable jusqu\'au ', 'As a reminder, it is valid until ') . date('d/m/Y', strtotime($c['validite_devis'])) . '.';
        }
        $m[] = '';
        $m[] = $L('Dans l\'attente de votre retour.', 'Looking forward to your reply.');
        $m[] = $L('Cordialement,', 'Best regards,');
        $m[] = $signature !== '' ? $signature : $emetteur;
        return ['sujet' => $L('Relance — devis ', 'Follow-up — quotation ') . $c['reference'] . ' — ' . $emetteur, 'corps' => implode("\n", $m)];
    }
}
