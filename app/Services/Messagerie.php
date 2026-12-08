<?php

namespace App\Services;

class Messagerie
{
    /** Messagerie web à proposer selon l'adresse de connexion : gmail, outlook ou application installée (mailto). */
    public static function detecter(array $user): string
    {
        $domaine = strtolower(substr(strrchr((string) ($user['email'] ?? ''), '@') ?: '', 1));
        if (in_array($domaine, ['gmail.com', 'googlemail.com'], true)) {
            return 'gmail';
        }
        if (in_array($domaine, ['outlook.com', 'outlook.fr', 'hotmail.com', 'hotmail.fr', 'live.com', 'live.fr', 'msn.com'], true)) {
            return 'outlook';
        }
        return 'mailto';
    }
}
