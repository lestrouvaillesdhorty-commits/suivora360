<?php
use App\Core\View;
use App\Models\Expedition;
/** Formulaire de réservation. Variables : $exp, $dossiers (liste ou []), $dossierFixe (id ou 0), $retourDossier (id ou 0), $csrfToken. */
$dossierFixe = $dossierFixe ?? 0;
$retourDossier = $retourDossier ?? 0;
?>
<?php
$devExp = (string) ($exp['devise'] ?? 'EUR'); $symExp = $devExp === 'EUR' ? '€' : (in_array($devExp, ['XAF', 'XOF'], true) ? 'FCFA' : $devExp);
$devGrille = in_array($devExp, ['XAF', 'XOF', 'FCFA'], true) ? 'XAF' : $devExp;
$grille = [];
try {
    foreach (['kg', 'm3', 'colis', 'palette', 'forfait'] as $u) {
        $g = \App\Models\TarifLogistique::trouver((int) $exp['filiale_id'], Expedition::sousActivite($exp), (string) $exp['destination'], $u);
        if ($g && $g['devise'] === $devGrille) { $grille[$u] = (float) $g['tarif_vente']; }
    }
} catch (\Throwable $eG) { }
$unites = ['kg' => ['Au kilo', 'par kilo', 'kg'], 'm3' => ['Au m³', 'par m³', 'm³'], 'colis' => ['Par colis', 'par colis', 'colis'], 'palette' => ['Par palette', 'par palette', 'palette'], 'forfait' => ['Forfait total', '(montant total)', '']];
$titreSection = 'margin:20px 0 10px;padding-top:14px;border-top:1px solid #e5e7eb;font-size:15px';
?>
<form method="post" action="/index.php?r=expeditions/<?= (int) $exp['id'] ?>/reserver" id="form-resa">
  <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
  <?php if ($retourDossier): ?><input type="hidden" name="retour_dossier" value="<?= (int) $retourDossier ?>"><?php endif; ?>
  <?php if ($dossierFixe): ?>
    <input type="hidden" name="dossier_id" value="<?= (int) $dossierFixe ?>">
  <?php else: ?>
  <h3 style="margin:0 0 10px;font-size:15px">1. Pour quel client ?</h3>
  <div class="form-row">
    <div class="form-group"><label>Client</label><input type="text" name="client_nom" placeholder="Nom du client" autocomplete="off">
      <div class="hint">Un dossier est créé automatiquement pour ce client.</div></div>
    <div class="form-group"><label>Ou un dossier déjà ouvert</label>
      <select name="dossier_id"><option value="">— Aucun —</option>
        <?php foreach ($dossiers as $d): ?><option value="<?= (int) $d['id'] ?>"><?= View::e($d['reference'] . ' · ' . $d['objet']) ?></option><?php endforeach; ?></select></div>
  </div>
  <?php endif; ?>
  <h3 style="<?= $dossierFixe ? 'margin:0 0 10px;font-size:15px' : $titreSection ?>"><?= $dossierFixe ? '1' : '2' ?>. Que transporte-t-il ?</h3>
  <div class="form-row">
    <?php $typesP = \App\Models\TypeProduit::disponible() ? \App\Models\TypeProduit::actifs((int) $exp['filiale_id']) : []; ?>
    <?php if ($typesP): ?>
    <div class="form-group"><label>Type de produit</label><select name="type_produit_id"><?php foreach ($typesP as $t): ?><option value="<?= (int) $t['id'] ?>"><?= View::e($t['libelle']) ?><?= (int) $t['validation_client'] === 1 ? ' (à valider avec le client)' : '' ?></option><?php endforeach; ?></select></div>
    <?php else: ?>
    <div class="form-group"><label>Marchandise</label><select name="type_marchandise"><?php foreach (Expedition::MARCHANDISES as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
    <?php endif; ?>
    <div class="form-group"><label>Description</label><input type="text" name="description"></div>
  </div>
  <h3 style="<?= $titreSection ?>"><?= $dossierFixe ? '2' : '3' ?>. Quelles quantités ?</h3>
  <div class="form-row">
    <div class="form-group"><label>Poids (kg)</label><input type="text" name="poids" inputmode="decimal" id="r-poids"></div>
    <div class="form-group"><label>Volume (m³)</label><input type="text" name="volume" inputmode="decimal" id="r-volume"></div>
    <div class="form-group"><label>Colis</label><input type="text" name="colis" inputmode="numeric" id="r-colis"></div>
    <div class="form-group"><label>Palettes</label><input type="text" name="palettes" inputmode="numeric" id="r-palette"></div>
  </div>
  <h3 style="<?= $titreSection ?>"><?= $dossierFixe ? '3' : '4' ?>. Combien facturez-vous au client ?</h3>
  <div class="form-row">
    <div class="form-group"><label>Facturé</label><select name="tarification" id="r-unite"><?php foreach ($unites as $k => $u): ?><option value="<?= $k ?>" <?= $k === 'kg' ? 'selected' : '' ?>><?= View::e($u[0]) ?></option><?php endforeach; ?></select></div>
    <div class="form-group"><label id="r-lib-tarif">Prix par kilo (<?= View::e($symExp) ?>)</label><input type="text" name="tarif_unitaire" inputmode="decimal" id="r-tarif" placeholder="Ex. 12">
      <div class="hint" id="r-grille"></div></div>
  </div>
  <div id="r-total" style="background:#f0f7f8;border-radius:8px;padding:10px 14px;margin:6px 0 4px;font-size:15px">Prix total pour le client : <strong id="r-total-val">—</strong></div>
  <?php if (\App\Models\Expedition::v60() && !$typesP): ?>
  <div class="form-group"><label>Cas particulier (à valider avec le client avant le départ)</label>
    <select name="cas_special"><option value="">— Aucun —</option><?php foreach (\App\Models\Expedition::CAS_SPECIAUX as $k => $l): ?><option value="<?= $k ?>"><?= View::e($l) ?></option><?php endforeach; ?></select></div>
  <?php endif; ?>
  <?php if (\App\Models\Expedition::v60() && \App\Models\Expedition::modeAchat($exp) === 'tarif'): ?>
  <div class="form-row">
    <div class="form-group"><label>Supplément de coût (hors format, alcool…)</label><input type="text" name="supplement_cout" inputmode="decimal" placeholder="0"></div>
    <div class="form-group"><label>Supplément refacturé au client</label><input type="text" name="supplement_vente" inputmode="decimal" placeholder="0"></div>
    <div class="form-group"><label>Motif du supplément</label><input type="text" name="supplement_motif" placeholder="Ex. hors format"></div>
  </div>
  <?php endif; ?>
  <button class="btn btn-primary" type="submit" style="margin-top:12px">Réserver</button>
</form>
<script>
(function () {
  var f = document.getElementById('form-resa'); if (!f) { return; }
  var U = <?= json_encode(array_map(fn($u) => ['lib' => $u[1], 'abr' => $u[2]], $unites), JSON_UNESCAPED_UNICODE) ?>, G = <?= json_encode($grille) ?>, SYM = <?= json_encode($symExp) ?>;
  var champ = {kg: 'r-poids', m3: 'r-volume', colis: 'r-colis', palette: 'r-palette'};
  var $ = function (id) { return document.getElementById(id); };
  var num = function (v) { var n = parseFloat(String(v).replace(/\s/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; };
  var nb = function (n) { return (Math.round(n * 100) / 100).toLocaleString('fr-FR'); };
  var tarifTouche = false;
  function maj() {
    var u = $('r-unite').value, lib = U[u].lib;
    $('r-lib-tarif').textContent = (u === 'forfait' ? 'Prix total' : 'Prix ' + lib) + ' (' + SYM + ')';
    var g = $('r-grille');
    if (G[u] !== undefined) {
      g.innerHTML = 'Tarif de votre grille : <a href="#" id="r-appliquer">' + nb(G[u]) + ' ' + SYM + ' ' + (u === 'forfait' ? '' : lib) + '</a>';
      $('r-appliquer').addEventListener('click', function (e) { e.preventDefault(); $('r-tarif').value = G[u]; tarifTouche = true; maj(); });
      if (!tarifTouche && !$('r-tarif').value) { $('r-tarif').value = G[u]; }
    } else { g.textContent = ''; }
    var t = num($('r-tarif').value), q = u === 'forfait' ? 1 : num($(champ[u]).value);
    $('r-total-val').textContent = t > 0 && q > 0 ? nb(t * q) + ' ' + SYM + (u === 'forfait' ? '' : '  (' + nb(q) + ' ' + U[u].abr + ' × ' + nb(t) + ')') : (t > 0 && u !== 'forfait' ? 'saisissez la quantité (' + U[u].abr + ')' : '—');
  }
  $('r-tarif').addEventListener('input', function () { tarifTouche = true; maj(); });
  f.addEventListener('input', maj); f.addEventListener('change', maj); maj();
})();
</script>
