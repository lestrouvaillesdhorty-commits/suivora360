<?php

namespace App\Services;

use App\Core\Database;
use App\Core\Env;

/**
 * Notifications "push" sur téléphone / ordinateur (Web Push + VAPID), sans librairie externe
 * (openssl + curl suffisent). On envoie un "signal" vide : le service worker (public/sw.js)
 * vient alors lire la dernière alerte non lue et l'affiche. Best-effort : ne lève jamais d'exception.
 */
class WebPush
{
    private static function fichierCles(): string
    {
        return dirname(__DIR__, 2) . '/storage/push_vapid.json';
    }

    private static function b64u(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    /** @return array{prive:string,public:string}|null */
    public static function cles(): ?array
    {
        $f = self::fichierCles();
        if (is_file($f)) {
            $j = json_decode((string) @file_get_contents($f), true);
            if (is_array($j) && !empty($j['prive']) && !empty($j['public'])) {
                return $j;
            }
        }
        try {
            $res = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
            if (!$res) {
                return null;
            }
            openssl_pkey_export($res, $pem);
            $d = openssl_pkey_get_details($res);
            $pub = "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
            $j = ['prive' => $pem, 'public' => self::b64u($pub)];
            if (!is_dir(dirname($f))) {
                @mkdir(dirname($f), 0775, true);
            }
            if (@file_put_contents($f, json_encode($j), LOCK_EX) === false) {
                return null;
            }
            @chmod($f, 0600);
            return $j;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function disponible(): bool
    {
        return function_exists('openssl_sign') && function_exists('curl_init') && self::cles() !== null;
    }

    /** Signature ES256 : le DER d'openssl est converti en R||S (64 octets) attendu par JWT. */
    private static function derVersRaw(string $der): string
    {
        $o = 3;
        $lr = ord($der[$o]);
        $r = substr($der, $o + 1, $lr);
        $o += 1 + $lr + 1;
        $ls = ord($der[$o]);
        $s = substr($der, $o + 1, $ls);
        $r = str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT);
        $s = str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
        return $r . $s;
    }

    private static function jwt(string $audience, array $cles): ?string
    {
        $sujet = (string) Env::get('APP_URL', '');
        if (!str_starts_with($sujet, 'https://')) {
            $mail = (string) Env::get('MAIL_FROM_ADDRESS', '');
            $sujet = filter_var($mail, FILTER_VALIDATE_EMAIL) ? 'mailto:' . $mail : 'mailto:contact@suivora360.com';
        }
        $h = self::b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $p = self::b64u(json_encode(['aud' => $audience, 'exp' => time() + 12 * 3600, 'sub' => $sujet]));
        $cle = openssl_pkey_get_private($cles['prive']);
        if (!$cle || !openssl_sign($h . '.' . $p, $der, $cle, OPENSSL_ALGO_SHA256)) {
            return null;
        }
        return $h . '.' . $p . '.' . self::b64u(self::derVersRaw($der));
    }

    /** @return array{ok:bool,code:int,gone:bool,erreur:?string} */
    public static function envoyerA(string $endpoint): array
    {
        $cles = self::cles();
        $p = parse_url($endpoint);
        if (!$cles || empty($p['scheme']) || empty($p['host']) || !function_exists('curl_init')) {
            return ['ok' => false, 'code' => 0, 'gone' => false, 'erreur' => 'Envoi indisponible sur ce serveur'];
        }
        $jwt = self::jwt($p['scheme'] . '://' . $p['host'], $cles);
        if ($jwt === null) {
            return ['ok' => false, 'code' => 0, 'gone' => false, 'erreur' => 'Signature impossible'];
        }
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => '',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HTTPHEADER => [
                'Authorization: vapid t=' . $jwt . ', k=' . $cles['public'],
                'TTL: 86400',
                'Urgency: high',
                'Content-Length: 0',
            ],
        ]);
        $rep = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $ok = $code >= 200 && $code < 300;
        return [
            'ok' => $ok,
            'code' => $code,
            'gone' => $code === 404 || $code === 410,
            'erreur' => $ok ? null : ($err !== '' ? $err : 'HTTP ' . $code . ' ' . substr(trim((string) $rep), 0, 120)),
        ];
    }

    /** Envoie le signal à tous les appareils de l'utilisateur. Retourne le nombre d'envois réussis. */
    public static function pourUtilisateur(int $utilisateurId): int
    {
        $n = 0;
        try {
            $pdo = Database::connection();
            $st = $pdo->prepare('SELECT id, endpoint FROM push_abonnements WHERE utilisateur_id = ? LIMIT 8');
            $st->execute([$utilisateurId]);
            foreach ($st->fetchAll() as $a) {
                $r = self::envoyerA((string) $a['endpoint']);
                if ($r['gone']) {
                    $pdo->prepare('DELETE FROM push_abonnements WHERE id = ?')->execute([$a['id']]);
                    continue;
                }
                $pdo->prepare('UPDATE push_abonnements SET dernier_envoi = ?, derniere_erreur = ? WHERE id = ?')
                    ->execute([$r['ok'] ? date('Y-m-d H:i:s') : null, $r['ok'] ? null : substr((string) $r['erreur'], 0, 250), $a['id']]);
                if ($r['ok']) {
                    $n++;
                }
            }
        } catch (\Throwable $e) {
            // best-effort (table absente avant migration, etc.)
        }
        return $n;
    }
}
