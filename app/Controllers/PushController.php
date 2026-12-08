<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Env;
use App\Core\View;
use App\Models\Notification;
use App\Services\Mailer;
use App\Services\WebPush;

/** Notifications sur téléphone/ordinateur (Web Push) : abonnement, test, lecture par le service worker. */
class PushController
{
    private function json(array $data, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data);
        exit;
    }

    private function corps(): array
    {
        $j = json_decode((string) file_get_contents('php://input'), true);
        return is_array($j) ? $j : [];
    }

    public function cle(): void
    {
        $c = WebPush::disponible() ? WebPush::cles() : null;
        $this->json(['cle' => $c['public'] ?? null]);
    }

    public function abonner(): void
    {
        $b = $this->corps();
        if (!Auth::verifyCsrf($b['csrf_token'] ?? null)) {
            $this->json(['ok' => false, 'erreur' => 'Session expirée, rechargez la page.'], 403);
        }
        $endpoint = (string) ($b['endpoint'] ?? '');
        if (!str_starts_with($endpoint, 'https://') || strlen($endpoint) > 2000) {
            $this->json(['ok' => false, 'erreur' => 'Appareil non reconnu.'], 422);
        }
        $user = Auth::user();
        $hash = hash('sha256', $endpoint);
        $pdo = Database::connection();
        $pdo->prepare('DELETE FROM push_abonnements WHERE endpoint_hash = ?')->execute([$hash]);
        $pdo->prepare('INSERT INTO push_abonnements (utilisateur_id, endpoint_hash, endpoint, p256dh, auth_cle, appareil, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                (int) $user['id'], $hash, $endpoint,
                substr((string) ($b['p256dh'] ?? ''), 0, 250), substr((string) ($b['auth'] ?? ''), 0, 250),
                substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250), date('Y-m-d H:i:s'),
            ]);
        $this->json(['ok' => true]);
    }

    public function desabonner(): void
    {
        $b = $this->corps();
        if (!Auth::verifyCsrf($b['csrf_token'] ?? null)) {
            $this->json(['ok' => false], 403);
        }
        $user = Auth::user();
        Database::connection()->prepare('DELETE FROM push_abonnements WHERE endpoint_hash = ? AND utilisateur_id = ?')
            ->execute([hash('sha256', (string) ($b['endpoint'] ?? '')), (int) $user['id']]);
        $this->json(['ok' => true]);
    }

    /** Crée une alerte de test (cloche + téléphone) et renvoie le résultat de chaque appareil. */
    public function test(): void
    {
        $b = $this->corps();
        if (!Auth::verifyCsrf($b['csrf_token'] ?? null)) {
            $this->json(['ok' => false, 'erreur' => 'Session expirée, rechargez la page.'], 403);
        }
        $user = Auth::user();
        $pdo = Database::connection();
        $st = $pdo->prepare('SELECT id, endpoint FROM push_abonnements WHERE utilisateur_id = ?');
        $st->execute([(int) $user['id']]);
        $appareils = $st->fetchAll();
        if (!$appareils) {
            $this->json(['ok' => false, 'erreur' => "Aucun appareil activé. Appuyez d'abord sur « Activer sur cet appareil »."]);
        }
        $filiale = (int) (\App\Models\Filiale::activeId($user) ?? 0);
        // Alerte visible dans la cloche ; l'envoi téléphone part dans Notification::creer.
        $pdo->prepare('INSERT INTO notifications (utilisateur_id, filiale_id, type, titre, message, lien, lu, created_at) VALUES (?, ?, ?, ?, ?, ?, 0, ?)')
            ->execute([(int) $user['id'], $filiale, 'test', 'Test de notification', 'Si vous lisez ceci sur votre téléphone, tout fonctionne.', '/index.php?r=notifications', date('Y-m-d H:i:s')]);
        $resultats = [];
        foreach ($appareils as $a) {
            $r = WebPush::envoyerA((string) $a['endpoint']);
            if ($r['gone']) {
                $pdo->prepare('DELETE FROM push_abonnements WHERE id = ?')->execute([$a['id']]);
            }
            $resultats[] = $r['ok'] ? 'ok' : ($r['erreur'] ?? 'échec');
        }
        $ok = in_array('ok', $resultats, true);
        $this->json(['ok' => $ok, 'details' => $resultats, 'erreur' => $ok ? null : "Le serveur n'a pas réussi à joindre le service de notifications : " . implode(' / ', $resultats)]);
    }

    /** Lu par le service worker à chaque signal : dernière alerte non lue de la personne connectée. */
    public function derniere(): void
    {
        $generic = ['titre' => 'Suivora360', 'message' => 'Vous avez une nouvelle notification.', 'lien' => '/index.php?r=notifications', 'id' => 0];
        $user = Auth::user();
        if (!$user) {
            $this->json($generic);
        }
        foreach (Notification::recentesFor((int) $user['id'], 5) as $n) {
            if ((int) $n['lu'] === 0) {
                $this->json(['titre' => (string) $n['titre'], 'message' => (string) $n['message'], 'lien' => (string) ($n['lien'] ?: '/index.php?r=notifications'), 'id' => (int) $n['id']]);
            }
        }
        $this->json($generic);
    }

    /** Envoie un e-mail de test à l'adresse de connexion (pour vérifier la configuration d'envoi). */
    public function testEmail(): void
    {
        if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
            header('Location: /index.php?r=notifications');
            exit;
        }
        $user = Auth::user();
        $de = (string) Env::get('MAIL_FROM_ADDRESS', '');
        if ($de === '' || !filter_var($de, FILTER_VALIDATE_EMAIL)) {
            View::flash('erreur', "E-mail non configuré : l'adresse d'expéditeur (MAIL_FROM_ADDRESS) est vide dans le fichier .env du serveur.");
        } else {
            $ok = Mailer::envoyer((string) $user['email'], 'Test Suivora360', "Ceci est un e-mail de test.\nSi vous le lisez, les e-mails d'alerte fonctionnent (pensez à vérifier le dossier spam).");
            $ok
                ? View::flash('succes', 'E-mail de test envoyé à ' . $user['email'] . ' (vérifiez aussi les courriers indésirables).')
                : View::flash('erreur', "Le serveur a refusé l'envoi de l'e-mail. Vérifiez l'adresse d'expéditeur dans .env (elle doit appartenir à votre domaine).");
        }
        header('Location: /index.php?r=notifications');
        exit;
    }
}
