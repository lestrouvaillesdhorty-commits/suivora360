<?php

/**
 * Migration V85 — Suivora360
 * ---------------------------------------------------------------
 * Sous-activités de logistique (Groupage maritime, Fret aérien, Colis), grille des tarifs, sous-activité des expéditions.
 * Strictement additive et idempotente. Protégée par INSTALL_TOKEN (.env). Après usage, supprimez ce fichier.
 */

use App\Core\Database;
use App\Core\Env;

require __DIR__ . '/../app/autoload.php';
Env::load(__DIR__ . '/../.env');

$token = $_GET['token'] ?? $_POST['token'] ?? '';
$expected = Env::get('INSTALL_TOKEN', '');
if ($expected === '' || $expected === 'change-moi-avant-mise-en-ligne') {
    http_response_code(403);
    die("Sécurité : INSTALL_TOKEN doit être défini dans .env avant de lancer la migration.");
}
if (!hash_equals($expected, (string) $token)) {
    http_response_code(403);
    die("Jeton incorrect. Vérifiez l'URL utilisée.");
}

$pdo = Database::connection();
$driver = Database::driver();
$log = [];
$ran = false;

function colonneExiste(\PDO $pdo, string $driver, string $table, string $colonne): bool
{
    if ($driver === 'sqlite') {
        foreach ($pdo->query("PRAGMA table_info($table)")->fetchAll(\PDO::FETCH_ASSOC) as $col) {
            if ($col['name'] === $colonne) {
                return true;
            }
        }
        return false;
    }
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1');
    $stmt->execute([$table, $colonne]);
    return (bool) $stmt->fetch();
}

function tableExiste(\PDO $pdo, string $driver, string $table): bool
{
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ?");
    } else {
        $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
    }
    $stmt->execute([$table]);
    return (bool) $stmt->fetch();
}

if (($_SERVER['REQUEST_METHOD'] === 'POST') && ($_POST['action'] ?? '') === 'migrer') {
    try {
        $id = Database::idColumnType();
        $engine = $driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
        // Sous-activité de l'expédition (groupage maritime, fret aérien, colis…).
        if (tableExiste($pdo, $driver, 'expeditions') && !colonneExiste($pdo, $driver, 'expeditions', 'sous_activite')) {
            $pdo->exec("ALTER TABLE expeditions ADD COLUMN sous_activite VARCHAR(120) NULL");
            $log[] = 'AJOUTÉE — expeditions.sous_activite';
        } else {
            $log[] = 'OK — expeditions.sous_activite';
        }
        // Grille unique des tarifs logistique (saisis dans une seule devise ; l'autre est calculée au taux).
        if (!tableExiste($pdo, $driver, 'tarifs_logistique')) {
            $pdo->exec("CREATE TABLE tarifs_logistique (
                id $id,
                filiale_id INT NOT NULL,
                sous_activite VARCHAR(120) NOT NULL DEFAULT '',
                destination VARCHAR(120) NOT NULL DEFAULT '',
                unite VARCHAR(10) NOT NULL DEFAULT 'm3',
                devise VARCHAR(10) NOT NULL DEFAULT 'EUR',
                tarif_vente DECIMAL(14,2) NOT NULL DEFAULT 0,
                cout_achat DECIMAL(14,2) NULL,
                actif TINYINT NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL
            )$engine");
            $log[] = 'AJOUTÉE — table tarifs_logistique';
        } else {
            $log[] = 'OK (déjà présente) — table tarifs_logistique';
        }
        // Les trois sous-activités de logistique, pour chaque filiale (modifiables ensuite dans Paramètres).
        if (tableExiste($pdo, $driver, 'sous_activites') && tableExiste($pdo, $driver, 'filiales')) {
            foreach ($pdo->query('SELECT id FROM filiales')->fetchAll(\PDO::FETCH_COLUMN) as $fid) {
                foreach (['Groupage maritime', 'Fret aérien', 'Colis'] as $nom) {
                    $st = $pdo->prepare("SELECT 1 FROM sous_activites WHERE filiale_id = ? AND activite = 'Transport et logistique' AND LOWER(nom) = LOWER(?)");
                    $st->execute([$fid, $nom]);
                    if (!$st->fetch()) {
                        $ordre = (int) $pdo->query('SELECT COALESCE(MAX(ordre),0)+1 FROM sous_activites WHERE filiale_id = ' . (int) $fid)->fetchColumn();
                        $pdo->prepare("INSERT INTO sous_activites (filiale_id, activite, nom, ordre, actif, created_at) VALUES (?, 'Transport et logistique', ?, ?, 1, ?)")->execute([$fid, $nom, $ordre, date('Y-m-d H:i:s')]);
                        $log[] = "AJOUTÉE — sous-activité $nom (filiale $fid)";
                    }
                }
            }
        }
        $ran = true;
    } catch (\Throwable $e) {
        $log[] = 'ERREUR : ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Migration V85 — Suivora360</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
body { font-family: -apple-system, Segoe UI, Roboto, sans-serif; background: #f4f5f7; margin: 0; padding: 40px 20px; }
.card { max-width: 640px; margin: 0 auto; background: #fff; border-radius: 12px; padding: 32px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
h1 { font-size: 20px; margin-top: 0; }
button { margin-top: 18px; padding: 12px 20px; background: #0B7C8A; color: #fff; border: none; border-radius: 6px; font-size: 15px; cursor: pointer; }
.note { font-size: 13px; color: #666; margin-top: 20px; line-height: 1.5; }
li.err { color: #9b1c1c; }
</style>
</head>
<body>
<div class="card">
<h1>Migration V85 — Sous-activités logistique et tarifs</h1>
<p style="font-size:14px;color:#555">Ajoute les sous-activités Groupage maritime, Fret aérien et Colis, et la grille des tarifs logistique. Aucune donnée existante n'est modifiée.</p>
<?php if ($ran): ?>
<ul style="font-size:13px;line-height:1.6">
<?php foreach ($log as $line): ?><li class="<?= str_starts_with($line, 'ERREUR') ? 'err' : '' ?>"><?= htmlspecialchars($line) ?></li><?php endforeach; ?>
</ul>
<p><strong>Migration terminée.</strong> <a href="/index.php">Retour à l'application →</a></p>
<div class="note">Pour votre sécurité, supprimez maintenant ce fichier <code>public/migrate_v85.php</code> de votre hébergement.</div>
<?php else: ?>
<?php foreach ($log as $line): ?><p class="err"><?= htmlspecialchars($line) ?></p><?php endforeach; ?>
<form method="post"><input type="hidden" name="action" value="migrer"><input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>"><button type="submit">Lancer la migration</button></form>
<?php endif; ?>
</div>
</body>
</html>
