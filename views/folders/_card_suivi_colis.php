<?php
use App\Core\View;
use App\Core\Auth;
use App\Models\SuiviColis;
use App\Models\TypeProduit;
use App\Models\Fournisseur;
// Carte « Suivi du colis » : colis confié à un transitaire qui l'expédie dès qu'il peut (pas de départ programmé).
if (!SuiviColis::disponible()) { return; }
$dc = $dossier;
// Dossier d'achat : ce qui est déjà saisi sur les étapes de la commande (transitaire, reçue le, repartie le, livrée le) est repris ici : pas de double saisie.
try {
    $cmdC = \App\Models\Commande::findByDossier((int) $dossier['id']);
    if ($cmdC) {
        foreach (\App\Models\Commande::steps((int) $cmdC['id']) as $stC) {
            if (($stC['statut'] ?? '') === \App\Models\Commande::STATUT_INCLUS) { continue; }
            if ($stC['libelle'] === 'transitaire') {
                if (empty($dc['colis_transitaire_id']) && !empty($stC['transitaire_id'])) { $dc['colis_transitaire_id'] = $stC['transitaire_id']; }
                if (empty($dc['colis_recu_le']) && !empty($stC['date_arrivee'])) { $dc['colis_recu_le'] = $stC['date_arrivee']; }
                if (empty($dc['colis_parti_le']) && !empty($stC['date_depart'])) { $dc['colis_parti_le'] = $stC['date_depart']; }
            }
            if ($stC['libelle'] === 'expedition' && empty($dc['colis_recu_le']) && ($stC['statut'] ?? '') === 'termine' && !empty($stC['date_reelle'])) { $dc['colis_recu_le'] = $stC['date_reelle']; }
            if ($stC['libelle'] === 'livraison' && empty($dc['colis_livre_le']) && ($stC['statut'] ?? '') === 'termine' && !empty($stC['date_reelle'])) { $dc['colis_livre_le'] = $stC['date_reelle']; }
        }
    }
} catch (\Throwable $ePre) { }
$transitairesC = \App\Models\TransitaireTarif::transitaires(Auth::user());
$typesC = TypeProduit::disponible() ? TypeProduit::actifs((int) $dossier['filiale_id']) : [];
$tidC = (int) ($dc['colis_transitaire_id'] ?? 0) ?: (int) ($dc['tr_transitaire_id'] ?? 0) ?: (int) ($offreRetenue['transitaire_id'] ?? 0);
$paysC = (string) ($dc['colis_pays'] ?? '') !== '' ? (string) $dc['colis_pays'] : (string) ($demande['destination_pays'] ?? '');
$villeC = (string) ($dc['colis_ville'] ?? '') !== '' ? (string) $dc['colis_ville'] : (string) ($demande['lieu_livraison'] ?? '');
// Marchandise saisie sur la demande : préremplit le type de produit et « nombre de colis, poids » tant qu'ils ne sont pas renseignés ici.
$artsC = !empty($demande['id']) ? \App\Models\DemandeArticle::forDemande((int) $demande['id']) : [];
$sumC = ['colis' => 0, 'kg' => 0.0]; $typeArtC = 0;
foreach ($artsC as $ar) { $sumC['colis'] += (int) ($ar['colis'] ?? 0); if (strtolower((string) ($ar['unite'] ?? '')) === 'kg') { $sumC['kg'] += (float) ($ar['quantite'] ?? 0); } if (!$typeArtC && !empty($ar['type_produit_id'])) { $typeArtC = (int) $ar['type_produit_id']; } }
if ((int) ($dc['colis_type_produit_id'] ?? 0) === 0 && $typeArtC) { $dc['colis_type_produit_id'] = $typeArtC; }
if ((string) ($dc['colis_description'] ?? '') === '' && ($sumC['colis'] || $sumC['kg'])) { $dc['colis_description'] = trim(($sumC['colis'] ? $sumC['colis'] . ' colis' : '') . ($sumC['colis'] && $sumC['kg'] ? ' · ' : '') . ($sumC['kg'] ? rtrim(rtrim(number_format($sumC['kg'], 2, '.', ''), '0'), '.') . ' kg' : '')); }
$typeLibC = '';
foreach ($typesC as $t) { if ((int) $t['id'] === (int) ($dc['colis_type_produit_id'] ?? 0)) { $typeLibC = (string) $t['libelle']; } }
$transitaireC = null;
foreach ($transitairesC as $f) { if ((int) $f['id'] === $tidC) { $transitaireC = $f; } }
$remiseOk = SuiviColis::remiseDispo();
$etatC = !empty($dc['colis_livre_le']) ? [$remiseOk ? 'Livré / retiré' : 'Livré', 'success'] : (($remiseOk && !empty($dc['colis_arrive_le'])) ? ['Arrivé à destination', 'warning'] : (!empty($dc['colis_parti_le']) ? ['En route vers la destination', 'accent'] : (!empty($dc['colis_recu_le']) ? ['Chez le transitaire', 'warning'] : ['En attente de la marchandise', 'neutre'])));
$clientC = !empty($demande['client_id']) ? \App\Models\Client::find((int) $demande['client_id']) : null;
$telClientC = preg_replace('/\D+/', '', (string) ($clientC['telephone'] ?? $demande['expediteur_telephone'] ?? ''));
$retardC = !empty($dc["colis_arrivee_le"]) && empty($dc["colis_livre_le"]) && empty($dc["colis_arrive_le"]) && $dc['colis_arrivee_le'] < date('Y-m-d') ? (int) ((time() - strtotime($dc['colis_arrivee_le'])) / 86400) : 0;
$msgClientC = "Bonjour" . (!empty($clientC['nom']) ? ' ' . $clientC['nom'] : '') . ",\n\nPoint sur votre colis (dossier " . ($dossier['reference'] ?? '') . ") : "
    . (!empty($dc['colis_livre_le']) ? 'il a été livré le ' . date('d/m/Y', strtotime($dc['colis_livre_le'])) . '.' : (!empty($dc['colis_parti_le']) ? 'il est parti le ' . date('d/m/Y', strtotime($dc['colis_parti_le'])) . ' vers ' . trim($villeC . ($villeC !== '' && $paysC !== '' ? ', ' : '') . $paysC) . (!empty($dc['colis_arrivee_le']) ? ', arrivée estimée le ' . date('d/m/Y', strtotime($dc['colis_arrivee_le'])) : '') . '.' : (!empty($dc['colis_recu_le']) ? 'il est bien arrivé chez notre transitaire, le départ sera programmé dès que possible.' : "nous attendons sa réception chez notre transitaire.")))
    . ((string) ($dc['colis_suivi'] ?? '') !== '' ? "\nN° de suivi : " . $dc['colis_suivi'] : '') . "\n\nBien cordialement";
$w = Auth::canWrite() && ($dossier['statut'] ?? '') === 'actif';
$d = fn($k) => View::e((string) ($dc[$k] ?? ''));
$msg = "Bonjour" . ($transitaireC ? ' ' . $transitaireC['nom'] : '') . ",\n\nUn colis va arriver chez vous (dossier " . ($dossier['reference'] ?? '') . ").\n"
    . ($typeLibC !== '' ? "Type de produit : $typeLibC\n" : '')
    . (($dc['colis_description'] ?? '') !== '' ? 'Colis : ' . $dc['colis_description'] . "\n" : '')
    . (!empty($dc['colis_mode']) ? "Mode d'expédition : " . (\App\Models\Expedition::MODES[$dc['colis_mode']] ?? '') . "\n" : '')
    . 'Destination : ' . trim($villeC . ($villeC !== '' && $paysC !== '' ? ', ' : '') . $paysC) . "\n"
    . (($dc['colis_suivi'] ?? '') !== '' ? 'N° de suivi : ' . $dc['colis_suivi'] . "\n" : '')
    . "\nMerci de me confirmer la réception et la date d'expédition.";
$tel = $transitaireC ? preg_replace('/\D+/', '', (string) ($transitaireC['telephone'] ?? '')) : '';
$mail = $transitaireC ? trim((string) ($transitaireC['email'] ?? '')) : '';
?>
<div class="card" id="suivi-colis">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap"><h2 style="margin:0">Suivi du colis</h2><span class="sc-etat sc-<?= $etatC[1] ?>"><?= View::e($etatC[0]) ?></span></div>
  <?php if ($retardC > 0): ?><div class="amber-alert" style="margin-top:10px">Arrivée estimée dépassée de <?= $retardC ?> jour<?= $retardC > 1 ? 's' : '' ?> (prévue le <?= date('d/m/Y', strtotime($dc['colis_arrivee_le'])) ?>). Demandez des nouvelles au transitaire.</div><?php endif; ?>
  <form method="post" action="/index.php?r=dossiers/<?= (int) $dossier['id'] ?>/suivi-colis" id="formColis">
    <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
    <div class="hint" style="margin:10px 0 6px">Ce que le transitaire doit savoir</div>
    <div class="sc-grid">
      <div class="form-group"><label>Transitaire</label>
        <select name="colis_transitaire_id" <?= $w ? '' : 'disabled' ?>><option value="">Choisir…</option>
          <?php foreach ($transitairesC as $f): ?><option value="<?= (int) $f['id'] ?>" <?= (int) $f['id'] === $tidC ? 'selected' : '' ?>><?= View::e($f['nom']) ?></option><?php endforeach; ?></select></div>
      <div class="form-group"><label>Type de produit</label>
        <select name="colis_type_produit_id" <?= $w ? '' : 'disabled' ?>><option value="">Choisir…</option>
          <?php foreach ($typesC as $t): ?><option value="<?= (int) $t['id'] ?>" <?= (int) $t['id'] === (int) ($dc['colis_type_produit_id'] ?? 0) ? 'selected' : '' ?>><?= View::e($t['libelle']) ?></option><?php endforeach; ?></select></div>
      <?php if (\App\Core\Schema::colonne('dossiers', 'colis_mode')): ?>
      <div class="form-group"><label>Mode d'expédition</label>
        <select name="colis_mode" <?= $w ? '' : 'disabled' ?>><option value="">Choisir…</option>
          <?php foreach (\App\Models\Expedition::MODES as $k => $l): ?><option value="<?= $k ?>" <?= ($dc['colis_mode'] ?? '') === $k ? 'selected' : '' ?>><?= View::e($l) ?></option><?php endforeach; ?></select></div>
      <?php endif; ?>
      <div class="form-group"><label>Pays de destination</label><input type="text" name="colis_pays" value="<?= View::e($paysC) ?>" <?= $w ? '' : 'disabled' ?>></div>
      <div class="form-group"><label>Ville de destination</label><input type="text" name="colis_ville" value="<?= View::e($villeC) ?>" <?= $w ? '' : 'disabled' ?>></div>
      <div class="form-group"><label>Nombre de colis, poids</label><input type="text" name="colis_description" value="<?= $d('colis_description') ?>" placeholder="1 colis · 3 kg" <?= $w ? '' : 'disabled' ?>></div>
      <div class="form-group"><label>N° de suivi du transitaire</label><input type="text" name="colis_suivi" value="<?= $d('colis_suivi') ?>" placeholder="ex. KG-482910" <?= $w ? '' : 'disabled' ?>></div>
    </div>
    <div class="hint" style="margin:14px 0 6px">Avancement du colis : saisissez chaque date quand le transitaire vous prévient</div>
    <div class="sc-dates">
      <div><label>Reçu chez le transitaire</label><input type="date" name="colis_recu_le" value="<?= $d('colis_recu_le') ?>" <?= $w ? '' : 'disabled' ?>></div>
      <div><label>Parti le</label><input type="date" name="colis_parti_le" value="<?= $d('colis_parti_le') ?>" <?= $w ? '' : 'disabled' ?>></div>
      <div><label>Arrivée estimée</label><input type="date" name="colis_arrivee_le" value="<?= $d('colis_arrivee_le') ?>" <?= $w ? '' : 'disabled' ?>></div>
      <?php if ($remiseOk): ?><div><label>Arrivé à destination le</label><input type="date" name="colis_arrive_le" value="<?= $d('colis_arrive_le') ?>" <?= $w ? '' : 'disabled' ?>></div><?php endif; ?>
      <div><label><?= $remiseOk ? 'Livré / retiré le' : 'Livré le' ?></label><input type="date" name="colis_livre_le" value="<?= $d('colis_livre_le') ?>" <?= $w ? '' : 'disabled' ?>></div>
    </div>
    <div class="hint" style="margin-top:8px">Une date saisie met à jour les étapes de la commande et l'avancement du dossier.</div>
    <?php if ($remiseOk):
      $photosC = array_values(array_filter(\App\Models\DossierPieceJointe::forDossier((int) $dossier['id']), fn($pj) => ($pj['categorie'] ?? '') === 'colis_arrive'));
      $lienEspaceC = '';
      if ($clientC) { foreach (\App\Models\PortailClient::liensDuClient((int) $clientC['id']) as $lk) { if (empty($lk['revoque_le']) && strtotime((string) $lk['expire_le']) > time()) { $lienEspaceC = \App\Models\Echange::urlBase((int) $dossier['filiale_id']) . '/index.php?r=espace-client/' . $lk['token'] . '/dossiers/' . (int) $dossier['id']; break; } } }
      $prevenuC = !empty($dc['colis_client_prevenu_le']);
      $emailClientC = trim((string) ($clientC['email'] ?? $demande['expediteur_email'] ?? ''));
      $adresseClientC = trim((string) ($demande['lieu_livraison'] ?? ''));
    ?>
    <div style="border-top:1px solid #E3E8EC;margin:18px 0 12px"></div>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
      <h3 style="margin:0;font-size:16px">Prévenir le client</h3>
      <span id="scPrevenu" class="sc-etat <?= $prevenuC ? 'sc-success' : '' ?>" style="<?= $prevenuC ? '' : 'background:#FDE8E8;color:#9B1C1C' ?>"><?= $prevenuC ? 'Client prévenu le ' . date('d/m/Y', strtotime($dc['colis_client_prevenu_le'])) : 'Client pas encore prévenu' ?></span>
    </div>
    <div class="hint" style="margin:10px 0 6px">Comment le client récupère son colis</div>
    <div style="display:flex;gap:8px;flex-wrap:wrap" id="scMode">
      <label class="sc-choix"><input type="radio" name="colis_remise_mode" value="retrait" <?= ($dc['colis_remise_mode'] ?? '') === 'retrait' ? 'checked' : '' ?> <?= $w ? '' : 'disabled' ?>> Il vient le récupérer</label>
      <label class="sc-choix"><input type="radio" name="colis_remise_mode" value="livraison" <?= ($dc['colis_remise_mode'] ?? '') === 'livraison' ? 'checked' : '' ?> <?= $w ? '' : 'disabled' ?>> On le livre</label>
    </div>
    <div class="sc-grid" style="margin-top:10px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
      <div class="form-group"><label id="scLieuLib">Lieu de retrait</label><input type="text" name="colis_remise_lieu" id="scLieu" value="<?= View::e((string) (($dc['colis_remise_lieu'] ?? '') !== '' ? $dc['colis_remise_lieu'] : (($dc['colis_remise_mode'] ?? '') === 'livraison' ? $adresseClientC : ''))) ?>" placeholder="Adresse de l'agence ou du client" <?= $w ? '' : 'disabled' ?>></div>
      <div class="form-group"><label>Horaires / contact sur place</label><input type="text" name="colis_remise_contact" id="scContact" value="<?= $d('colis_remise_contact') ?>" placeholder="Lun-sam 9h-17h · numéro" <?= $w ? '' : 'disabled' ?>></div>
    </div>
    <div class="hint" style="margin:4px 0 6px">Photos du colis (le client les voit dans son espace client)</div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;font-size:13px">
      <?php foreach ($photosC as $pj): ?><a href="/index.php?r=dossiers/<?= (int) $dossier['id'] ?>/pieces/<?= (int) $pj['id'] ?>/telecharger" target="_blank" rel="noopener" class="sc-photo"><?= View::e(mb_strimwidth((string) $pj['nom_original'], 0, 22, '…')) ?></a><?php endforeach; ?>
      <?php if ($w): ?><label class="btn btn-sm btn-secondary" style="margin:0;cursor:pointer">+ Ajouter une photo<input type="file" name="fichier" accept="image/jpeg,image/png" capture="environment" form="formPhotoColis" style="display:none" onchange="this.form.submit()"></label><?php endif; ?>
    </div>
    <?php if (!empty($photosC) && $lienEspaceC === ''): ?><div class="hint" style="margin-top:6px">Pour que le client voie les photos, créez son espace client (fiche client) : le lien sera alors ajouté au message.</div><?php endif; ?>
    <div style="display:flex;justify-content:space-between;align-items:center;margin:12px 0 6px;gap:8px;flex-wrap:wrap">
      <label style="margin:0;font-size:13px;color:#5B6B78" for="scMsg">Message (modifiable)</label>
      <select id="scLangue" style="width:auto"><option value="fr">Français</option><option value="en">English</option></select>
    </div>
    <textarea id="scMsg" rows="9" style="width:100%;box-sizing:border-box"></textarea>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px">
      <?php if ($w): ?>
      <a class="btn btn-sm" id="scWa" target="_blank" rel="noopener" href="#" <?= $telClientC === '' ? 'style="display:none"' : '' ?>>WhatsApp au client</a>
      <?php if ($emailClientC !== ''): ?><a class="btn btn-sm btn-secondary" id="scMail" href="#">E-mail</a><?php endif; ?>
      <button type="button" class="btn btn-sm btn-secondary" id="scCopie">Copier le message</button>
      <?php endif; ?>
    </div>
    <?php if ($telClientC === '' && $emailClientC === ''): ?><div class="hint" style="margin-top:6px">Ajoutez le téléphone ou l'e-mail du client sur sa fiche pour l'envoyer d'ici. Vous pouvez copier le message.</div><?php endif; ?>
    <div class="hint" style="margin-top:6px">Enregistrez d'abord le lieu et le mode : le message se met à jour en direct. Au clic sur WhatsApp, E-mail ou Copier, « Client prévenu » est enregistré.</div>
    <?php endif; ?>
    <?php if ($w): ?><div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
      <button type="submit" class="btn btn-sm">Enregistrer</button>
      <?php if ($tel !== ''): ?><a class="btn btn-sm btn-secondary" target="_blank" rel="noopener" href="https://wa.me/<?= $tel ?>?text=<?= rawurlencode($msg) ?>">Prévenir par WhatsApp</a><?php endif; ?>
      <?php if ($mail !== ''): ?><a class="btn btn-sm btn-secondary" href="mailto:<?= View::e($mail) ?>?subject=<?= rawurlencode('Colis à recevoir — dossier ' . ($dossier['reference'] ?? '')) ?>&body=<?= rawurlencode($msg) ?>">Prévenir par e-mail</a><?php endif; ?>
    </div>
    <?php if ($transitaireC && $tel === '' && $mail === ''): ?><div class="hint" style="margin-top:8px">Ajoutez le téléphone ou l'e-mail du transitaire sur sa fiche pour pouvoir le prévenir d'ici.</div>
    <?php elseif (!$transitaireC): ?><div class="hint" style="margin-top:8px">Choisissez un transitaire et enregistrez : les boutons WhatsApp et e-mail apparaîtront.</div><?php endif; ?>
    <?php endif; ?>
  </form>
<?php if ($remiseOk): ?>
<form id="formPhotoColis" method="post" action="/index.php?r=dossiers/<?= (int) $dossier['id'] ?>/pieces" enctype="multipart/form-data" style="display:none">
  <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>"><input type="hidden" name="categorie" value="colis_arrive"><input type="hidden" name="visibilite" value="client"><input type="hidden" name="onglet_retour" value="execution">
</form>
<script>
(function () {
  var D = <?= json_encode([
    'nom' => (string) ($clientC['nom'] ?? ''), 'ref' => (string) ($dossier['reference'] ?? ''), 'objet' => (string) ($dossier['objet'] ?? ''),
    'articles' => array_slice(array_values(array_filter(array_map(fn($ar) => trim((string) ($ar['designation'] ?? '')), $artsC))), 0, 6), 'nbArticles' => count($artsC), 'colis' => (string) ($dc['colis_description'] ?? ''),
    'suivi' => (string) ($dc['colis_suivi'] ?? ''), 'ville' => $villeC, 'arrive' => date('d/m/Y', strtotime(!empty($dc['colis_arrive_le']) ? (string) $dc['colis_arrive_le'] : date('Y-m-d'))),
    'photos' => count($photosC) > 0 ? $lienEspaceC : '', 'tel' => $telClientC, 'mail' => $emailClientC, 'adresse' => $adresseClientC,
    'pid' => (int) $dossier['id'], 'csrf' => (string) $csrfToken,
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var msg = document.getElementById('scMsg'), lieu = document.getElementById('scLieu'), contact = document.getElementById('scContact'), lg = document.getElementById('scLangue');
  var tape = false;
  function mode() { var r = document.querySelector('#scMode input:checked'); return r ? r.value : ''; }
  function fabrique() {
    var fr = lg.value === 'fr', m = mode(), L = lieu.value.trim(), C = contact.value.trim(), t = [];
    t.push((fr ? 'Bonjour' : 'Hello') + (D.nom ? ' ' + D.nom : '') + ',');
    t.push('');
    var objet = (D.objet || '').replace(/^\s*demande\s*:\s*/i, '').trim();
    var uniques = D.articles.filter(function (x, i, a) { return a.indexOf(x) === i; });
    var quoi = objet || (uniques.join(', ') + (D.nbArticles > uniques.length && uniques.length > 1 ? ', etc.' : ''));
    var ref = (fr ? 'dossier ' : 'file ') + D.ref + (D.colis ? ', ' + D.colis : '');
    t.push(fr ? 'Bonne nouvelle : votre colis' + (quoi ? ' « ' + quoi + ' »' : '') + ' (' + ref + ') est arrivé' + (D.ville ? ' à ' + D.ville : '') + ' le ' + D.arrive + '.'
              : 'Good news: your parcel' + (quoi ? ' "' + quoi + '"' : '') + ' (' + ref + ') arrived' + (D.ville ? ' in ' + D.ville : '') + ' on ' + D.arrive + '.');
    if (m === 'retrait') { t.push(fr ? 'Vous pouvez le récupérer à : ' + (L || '…') + (C ? ' (' + C + ')' : '') + '.' : 'You can collect it at: ' + (L || '…') + (C ? ' (' + C + ')' : '') + '.'); }
    else if (m === 'livraison') { t.push(fr ? 'Nous organisons la livraison à : ' + (L || '…') + '.' + (C ? ' ' + C : '') : 'We are arranging delivery to: ' + (L || '…') + '.' + (C ? ' ' + C : '')); }
    else { t.push(fr ? 'Dites-nous si vous préférez venir le récupérer ou être livré.' : 'Please tell us whether you prefer to collect it or have it delivered.'); }
    if (D.suivi) { t.push((fr ? 'N° de suivi : ' : 'Tracking no.: ') + D.suivi); }
    if (D.photos) { t.push(''); t.push((fr ? 'Photos de votre colis : ' : 'Photos of your parcel: ') + D.photos); }
    t.push('');
    t.push(m === 'retrait' ? (fr ? 'Merci de nous dire quand vous passez.' : 'Please let us know when you will come.') : (fr ? 'Merci de nous confirmer que vous êtes disponible.' : 'Please confirm that you will be available.'));
    t.push(fr ? 'Bien cordialement' : 'Kind regards');
    return t.join('\n');
  }
  function maj() { if (!tape) { msg.value = fabrique(); } liens(); }
  function liens() {
    var wa = document.getElementById('scWa'), ml = document.getElementById('scMail'), tx = encodeURIComponent(msg.value);
    if (wa && D.tel) { wa.href = 'https://wa.me/' + D.tel + '?text=' + tx; }
    if (ml) { ml.href = 'mailto:' + D.mail + '?subject=' + encodeURIComponent((lg.value === 'fr' ? 'Votre colis est arrivé — dossier ' : 'Your parcel has arrived — file ') + D.ref) + '&body=' + tx; }
  }
  function prevenu() {
    var f = new FormData(); f.append('csrf_token', D.csrf);
    fetch('/index.php?r=dossiers/' + D.pid + '/colis-client-prevenu', { method: 'POST', body: f, keepalive: true }).then(function () {
      var b = document.getElementById('scPrevenu'); if (b) { var n = new Date(); b.textContent = 'Client prévenu le ' + ('0' + n.getDate()).slice(-2) + '/' + ('0' + (n.getMonth() + 1)).slice(-2) + '/' + n.getFullYear(); b.style.background = '#E3F4EA'; b.style.color = '#1E6B3C'; }
    });
  }
  document.querySelectorAll('#scMode input').forEach(function (r) { r.addEventListener('change', function () {
    var lib = document.getElementById('scLieuLib'); lib.textContent = mode() === 'livraison' ? 'Adresse de livraison' : 'Lieu de retrait';
    if (mode() === 'livraison' && lieu.value.trim() === '' && D.adresse) { lieu.value = D.adresse; }
    maj(); }); });
  [lieu, contact].forEach(function (e) { e.addEventListener('input', maj); });
  lg.addEventListener('change', function () { tape = false; maj(); });
  msg.addEventListener('input', function () { tape = true; liens(); });
  ['scWa', 'scMail'].forEach(function (id) { var a = document.getElementById(id); if (a) { a.addEventListener('click', function () { liens(); prevenu(); }); } });
  var cp = document.getElementById('scCopie');
  if (cp) { cp.addEventListener('click', function () { (navigator.clipboard ? navigator.clipboard.writeText(msg.value) : Promise.reject()).catch(function () { msg.select(); document.execCommand('copy'); }); cp.textContent = 'Copié'; prevenu(); }); }
  var lib0 = document.getElementById('scLieuLib'); if (mode() === 'livraison') { lib0.textContent = 'Adresse de livraison'; }
  maj();
})();
</script>
<?php endif; ?>
</div>
