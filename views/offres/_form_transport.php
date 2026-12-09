<?php
use App\Core\View;
use App\Models\Expedition;
use App\Models\Offre;
// Offre d'un transitaire (dossier Transport / Logistique, envoi volumineux) : formulaire propre au métier,
// sans les champs du sourcing (MOQ, garantie, conformité, photos produit, articles, pays d'origine).
// Les noms des champs restent ceux du formulaire général : le contrôleur n'a pas changé.
$qA = ['kg' => 0.0, 'm3' => 0.0, 'colis' => 0.0];
foreach (!empty($dossier['demande_id']) ? \App\Models\DemandeArticle::forDemande((int) $dossier['demande_id']) : [] as $ar) {
    if (strtolower((string) ($ar['unite'] ?? '')) === 'kg') { $qA['kg'] += (float) ($ar['quantite'] ?? 0); }
    $qA['m3'] += (float) ($ar['volume_m3'] ?? 0); $qA['colis'] += (float) ($ar['colis'] ?? 0);
}
$fmtq = fn($x) => $x > 0 ? rtrim(rtrim(number_format($x, 3, '.', ''), '0'), '.') : '';
$demande = !empty($dossier['demande_id']) ? \App\Models\Demande::find((int) $dossier['demande_id']) : null;
$destination = trim((string) ($demande['lieu_livraison'] ?? ''));
$transitaires = \App\Models\TransitaireTarif::transitaires(\App\Core\Auth::user());
$action = $edition ? '/index.php?r=offres/' . (int) $offrePrecedente['id'] . '/modifier' : ($manuel ? '/index.php?r=dossiers/' . (int) $dossier['id'] . '/offres/manuelle' : '/index.php?r=consultations/' . $consultation['id'] . '/offres');
$modeActuel = (string) $v('mode_transport');
$fid = (int) ($consultation['fournisseur_id'] ?? 0);
?>
<div class="card" style="max-width:760px">
  <form method="post" enctype="multipart/form-data" action="<?= $action ?>" id="formTr">
    <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
    <?php if ($offrePrecedente && !$edition): ?><input type="hidden" name="offre_precedente_id" value="<?= (int) $offrePrecedente['id'] ?>"><?php endif; ?>
    <input type="hidden" name="transport_qui" value="transitaire">
    <input type="hidden" name="source_type" value="autre">
    <input type="hidden" name="montant_total" id="montantTotal" value="<?= View::e((string) $v('montant_total')) ?>">
    <input type="hidden" name="item_designation[]" id="itDes" value=""><input type="hidden" name="item_demande_article[]" value="">
    <?php if ($manuel): ?>
      <input type="hidden" name="transitaire_id" id="trId" value="">
      <div class="form-group"><label>Transitaire *</label>
        <select name="fournisseur_id" id="trSel" required><option value="">Choisir…</option><?php foreach ($transitaires as $t): ?><option value="<?= (int) $t['id'] ?>"><?= View::e($t['nom']) ?></option><?php endforeach; ?></select>
        <div class="hint">Le transitaire doit exister dans vos fournisseurs (type « Transitaire »).</div></div>
    <?php else: ?>
      <input type="hidden" name="transitaire_id" value="<?= $fid ?: (int) $v('transitaire_id') ?>">
    <?php endif; ?>

    <h3 style="margin:6px 0 8px">Trajet</h3>
    <div class="form-row">
      <div class="form-group"><label>Mode de transport</label>
        <select name="mode_transport"><?php foreach (Expedition::MODES as $k => $lb): ?><option value="<?= View::e($lb) ?>" <?= $modeActuel === $lb ? 'selected' : '' ?>><?= View::e($lb) ?></option><?php endforeach; ?><?php if ($modeActuel !== '' && !in_array($modeActuel, Expedition::MODES, true)): ?><option selected><?= View::e($modeActuel) ?></option><?php endif; ?></select></div>
      <div class="form-group"><label>Lieu de départ</label><input type="text" name="lieu_depart" value="<?= View::e((string) $v('lieu_depart')) ?>" placeholder="ex: Paris, Le Havre"></div>
    </div>
    <?php if ($destination !== ''): ?><div class="hint" style="margin:-4px 0 10px">Destination (reprise de la demande) : <b><?= View::e($destination) ?></b></div><?php endif; ?>

    <h3 style="margin:14px 0 8px">Marchandise</h3>
    <div class="form-row">
      <div class="form-group"><label>Poids (kg)</label><input type="number" step="0.01" name="poids_kg" id="pKg" value="<?= View::e((string) ($v('poids_kg') !== '' ? $v('poids_kg') : $fmtq($qA['kg']))) ?>"></div>
      <div class="form-group"><label>Volume (m³)</label><input type="number" step="0.001" name="volume_m3" id="pM3" value="<?= View::e((string) ($v('volume_m3') !== '' ? $v('volume_m3') : $fmtq($qA['m3']))) ?>"></div>
      <div class="form-group"><label>Colis</label><input type="number" name="nombre_colis" id="pCol" value="<?= View::e((string) ($v('nombre_colis') !== '' ? $v('nombre_colis') : $fmtq($qA['colis']))) ?>"></div>
      <div class="form-group"><label>Valises de 23 kg</label><input type="number" id="pV23" value=""></div>
      <div class="form-group"><label>Valises de 32 kg</label><input type="number" id="pV32" value=""></div>
    </div>

    <h3 style="margin:14px 0 8px">Tarif du transitaire</h3>
    <div class="form-row">
      <div class="form-group"><label>Il facture</label>
        <select id="tUnite" name="item_unite[]"><option value="m³">Au m³</option><option value="kg">Au kilo</option><option value="colis">Par colis</option><option value="valise23">Par valise de 23 kg</option><option value="valise32">Par valise de 32 kg</option><option value="forfait">Au forfait</option></select></div>
      <div class="form-group"><label id="tPrixLib">Prix unitaire</label><input type="number" step="0.01" name="item_prix_unitaire[]" id="tPrix" value="" required></div>
      <div class="form-group"><label>Quantité</label><input type="number" step="0.001" name="item_quantite[]" id="tQte" value="" required></div>
      <div class="form-group"><label>Devise</label><select name="devise"><?php foreach (['EUR', 'USD', 'XOF', 'XAF', 'GBP', 'CNY'] as $d): ?><option <?= $v('devise') === $d ? 'selected' : '' ?>><?= $d ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="cout-total" style="margin:0 0 8px">Transport : <strong id="tTotal">—</strong></div>

    <h3 style="margin:14px 0 8px">Frais en plus <span style="font-weight:400;font-size:12.5px;color:#667">(facultatif, dans la même devise)</span></h3>
    <div class="form-row">
      <div class="form-group"><label>Enlèvement et autres frais</label><input type="number" step="0.01" name="autres_frais_montant" value="<?= View::e((string) $v('autres_frais_montant')) ?>"></div>
      <div class="form-group"><label>Dédouanement</label><input type="number" step="0.01" name="dedouanement_montant" value="<?= View::e((string) $v('dedouanement_montant')) ?>"></div>
      <div class="form-group"><label>Assurance</label><input type="number" step="0.01" name="assurance_montant" value="<?= View::e((string) $v('assurance_montant')) ?>"></div>
      <div class="form-group"><label>Douane / droits estimés</label><input type="number" step="0.01" name="douane_montant" value="<?= View::e((string) $v('douane_montant')) ?>"></div>
    </div>
    <div class="cout-total">Total de l'offre : <strong id="coutTotalOffre">—</strong></div>

    <h3 style="margin:14px 0 8px">Délais et conditions</h3>
    <div class="form-row">
      <div class="form-group"><label>Transit annoncé</label><input type="text" name="delai_livraison" value="<?= View::e((string) $v('delai_livraison')) ?>" placeholder="ex: 4 à 6 semaines"></div>
      <div class="form-group"><label>Offre valable jusqu'au</label><input type="date" name="validite_offre" value="<?= View::e((string) $v('validite_offre')) ?>"></div>
      <div class="form-group"><label>Incoterm</label><select name="incoterm_negocie"><option value="">— Non précisé —</option><?php foreach (\App\Models\Demande::INCOTERMS as $ic => $il): ?><option value="<?= $ic ?>" <?= $v("incoterm_negocie") === $ic ? "selected" : "" ?>><?= View::e($il) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="form-group"><label>Devis du transitaire (PDF, photo, Excel, Word)</label><input type="file" name="fichier_offre" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.txt" style="max-width:100%"><div class="hint">Rangé dans les documents du dossier à l'enregistrement.</div></div>
    <?php if (\App\Core\Schema::colonne('offres', 'ref_devis_fournisseur')): ?>
    <div class="form-row">
      <div class="form-group"><label>N° de son devis</label><input type="text" name="ref_devis_fournisseur" maxlength="80" value="<?= View::e((string) $v('ref_devis_fournisseur')) ?>"></div>
      <div class="form-group"><label>Date de son devis</label><input type="date" name="date_devis_fournisseur" value="<?= View::e((string) $v('date_devis_fournisseur')) ?>"></div>
    </div>
    <?php endif; ?>
    <div class="form-group"><label>Notes</label><textarea name="notes" rows="3"><?= View::e((string) $v('notes')) ?></textarea></div>
    <button type="submit" class="btn"><?= $edition ? 'Enregistrer les modifications' : "Enregistrer l'offre" ?></button>
  </form>
</div>
<script>
(function () {
  var f = document.getElementById('formTr'), $ = function (i) { return document.getElementById(i); };
  var num = function (v) { var n = parseFloat(String(v).replace(',', '.')); return isNaN(n) ? 0 : n; };
  var fmt = function (n) { return n.toLocaleString('fr-FR', {minimumFractionDigits: 2, maximumFractionDigits: 2}); };
  var Q = {'m³': 'pM3', 'kg': 'pKg', 'colis': 'pCol', 'valise23': 'pV23', 'valise32': 'pV32'}, manuelQ = false;
  function dev() { var d = f.querySelector('[name="devise"]'); return d ? d.value : ''; }
  function qteAuto() {
    var u = $('tUnite').value; $('tPrixLib').textContent = u === 'forfait' ? 'Montant du forfait' : 'Prix ' + (u === 'm³' ? 'par m³' : u === 'kg' ? 'par kilo' : u === 'colis' ? 'par colis' : u === 'valise23' ? 'par valise de 23 kg' : 'par valise de 32 kg');
    if (u === 'forfait') { $('tQte').value = 1; manuelQ = false; return; }
    if (!manuelQ) { var s = $(Q[u]).value; $('tQte').value = s; }
  }
  function maj() {
    var u = $('tUnite').value, t = Math.round(num($('tPrix').value) * num($('tQte').value) * 100) / 100;
    $('tTotal').textContent = t > 0 ? fmt(t) + ' ' + dev() : '—';
    $('montantTotal').value = t > 0 ? t.toFixed(2) : '';
    var frais = 0; ['autres_frais_montant', 'dedouanement_montant', 'assurance_montant', 'douane_montant'].forEach(function (n) { var e = f.querySelector('[name="' + n + '"]'); frais += e ? num(e.value) : 0; });
    $('coutTotalOffre').textContent = (t + frais) > 0 ? fmt(t + frais) + ' ' + dev() : '—';
    var mode = f.querySelector('[name="mode_transport"]').value;
    $('itDes').value = 'Transport ' + String(mode).toLowerCase();
  }
  $('tUnite').addEventListener('change', function () { manuelQ = false; qteAuto(); maj(); });
  $('tQte').addEventListener('input', function () { manuelQ = true; maj(); });
  ['pKg', 'pM3', 'pCol', 'pV23', 'pV32'].forEach(function (i) { $(i).addEventListener('input', function () { if (!manuelQ) { qteAuto(); } maj(); }); });
  f.addEventListener('input', maj); f.addEventListener('change', maj);
  var sel = $('trSel'); if (sel) { sel.addEventListener('change', function () { $('trId').value = sel.value; }); }
  f.addEventListener('submit', function (e) { if (!num($('montantTotal').value)) { e.preventDefault(); $('tPrix').focus(); } });
  qteAuto(); maj();
})();
</script>
