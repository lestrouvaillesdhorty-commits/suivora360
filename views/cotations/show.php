<?php use App\Core\Auth; use App\Core\View; use App\Models\Cotation; use App\Models\Commande; use App\Models\Demande; ?>
<?php
$badges = [
    'brouillon' => 'badge-gray',
    'envoyee' => 'badge-blue',
    'acceptee' => 'badge-green',
    'refusee' => 'badge-red',
];
$commandeExistante = Commande::findByDossier((int) $cotation['dossier_id']);
?>
<a href="/index.php?r=dossiers/<?= $cotation['dossier_id'] ?>" style="font-size:13px;color:#666">&larr; Retour au dossier <?= View::e($cotation['dossier_reference']) ?></a>

<div style="display:flex;justify-content:space-between;align-items:flex-start;margin-top:8px">
  <div>
    <h1><?= View::e($cotation['reference']) ?></h1>
    <div class="subtitle">Cotation pour <?= View::e($cotation['client_nom']) ?></div>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end">
    <a href="/index.php?r=cotations/<?= (int) $cotation['id'] ?>/apercu" target="_blank" class="btn btn-secondary">Voir le devis</a>
    <?php if ($cotation['statut'] !== 'remplacee' && \App\Core\Auth::canGererCotations() && !$commandeExistante): ?><a href="/index.php?r=dossiers/<?= (int) $cotation['dossier_id'] ?>/cotations/nouvelle&version_de=<?= (int) $cotation['id'] ?>" class="btn btn-secondary">Modifier (nouvelle version)</a><?php endif; ?>
    <?php if ($cotation['statut'] !== 'remplacee'): ?><a href="/index.php?r=cotations/<?= (int) $cotation['id'] ?>/envoyer" class="btn"><?= $cotation['statut'] === 'brouillon' ? 'Envoyer au client' : 'Renvoyer au client' ?></a><?php endif; ?>
    <?php if ($cotation['statut'] === 'envoyee'): ?><a href="/index.php?r=cotations/<?= (int) $cotation['id'] ?>/envoyer&relance=1" class="btn btn-secondary">Relancer le client</a><?php endif; ?>
  <?php if ($cotation['statut'] === 'acceptee' && !$commandeExistante): ?>
    <form method="post" action="/index.php?r=dossiers/<?= $cotation['dossier_id'] ?>/commande">
      <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
      <input type="hidden" name="cotation_id" value="<?= $cotation['id'] ?>">
      <button type="submit" class="btn">Créer la commande</button>
    </form>
  <?php elseif ($commandeExistante): ?>
    <a href="/index.php?r=dossiers/<?= $cotation['dossier_id'] ?>/commande" class="btn btn-secondary">Voir la commande</a>
  <?php endif; ?>
  </div>
</div>

<div class="detail-grid">
  <div>
    <div class="card">
      <h2>Articles</h2>
      <?php if (empty($items)): ?>
        <div class="empty-state">Aucun article détaillé.</div>
      <?php else: ?>
        <table>
          <thead><tr><th>Désignation</th><th>Qté</th><th>Unité</th><th>Prix unitaire</th><th>Montant</th></tr></thead>
          <tbody>
          <?php foreach ($items as $item): ?>
            <?php if (!empty($item['est_note'])): ?><tr><td colspan="5" style="background:#fffbef;font-style:italic;color:#8a4b00">&#9998; <?= View::e($item['designation']) ?></td></tr><?php continue; endif; ?>
            <tr>
              <td><?= View::e($item['designation']) ?><?php $det = \App\Services\DevisPdf::details($item); ?><?= $det !== '' ? '<div style="font-size:12px;color:#667">' . View::e($det) . '</div>' : '' ?></td>
              <td><?= View::e((string) $item['quantite']) ?></td>
              <td><?= View::e($item['unite']) ?></td>
              <td><?= $item['prix_unitaire'] !== null ? number_format((float) $item['prix_unitaire'], 2, ',', ' ') : '—' ?></td>
              <td><?= $item['montant'] !== null ? number_format((float) $item['montant'], 2, ',', ' ') : '—' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

    <div class="card">
      <h2>Notes</h2>
      <div style="white-space:pre-wrap;font-size:14px"><?= View::e($cotation['notes']) ?: '—' ?></div>
    </div>
  </div>

  <div>
    <div class="card">
      <h2>Détails financiers</h2>
      <?php if (Auth::canSeeMarges()): ?>
      <div class="info-row"><span class="label">Montant d'achat</span><span><?= $cotation['montant_achat'] !== null ? number_format((float) $cotation['montant_achat'], 2, ',', ' ') . ' ' . View::dev($cotation['devise']) : '—' ?></span></div>
      <div class="info-row"><span class="label">Marge</span><span><?= $cotation['marge_montant'] !== null ? number_format((float) $cotation['marge_montant'], 2, ',', ' ') . ' ' . View::dev($cotation['devise']) : '—' ?><?= $cotation['marge_pourcentage'] !== null ? ' (' . rtrim(rtrim(number_format((float) $cotation['marge_pourcentage'], 2), '0'), '.') . '%)' : '' ?></span></div>
      <?php endif; ?>
      <?php $tt = \App\Services\DevisPdf::totaux($cotation); ?>
      <?php if ($tt['brut'] !== null): ?>
      <div class="info-row"><span class="label">Total brut HT</span><span><?= number_format($tt['brut'], 2, ',', ' ') ?> <?= View::dev($cotation['devise']) ?></span></div>
      <?php if ($tt['remise_lignes'] > 0): ?><div class="info-row"><span class="label">Remises sur lignes</span><span>− <?= number_format($tt['remise_lignes'], 2, ',', ' ') ?></span></div><?php endif; ?>
      <?php if ($tt['remise_globale'] > 0): ?><div class="info-row"><span class="label">Remise globale <?= rtrim(rtrim(number_format((float) $tt['remise_globale_pct'], 2, ',', ''), '0'), ',') ?> %<?= $tt['remise_motif'] !== '' ? ' (' . View::e($tt['remise_motif']) . ')' : '' ?></span><span>− <?= number_format($tt['remise_globale'], 2, ',', ' ') ?></span></div><?php endif; ?>
      <?php endif; ?>
      <div class="info-row"><span class="label">Montant <?= $tt['brut'] !== null ? 'net ' : '' ?>HT</span><span><?= number_format($tt['ht'], 2, ',', ' ') ?> <?= View::dev($cotation['devise']) ?></span></div>
      <div class="info-row"><span class="label">TVA<?= $tt['tva_taux'] !== null ? ' (' . rtrim(rtrim(number_format($tt['tva_taux'], 2, ',', ''), '0'), ',') . ' %)' : '' ?></span><span><?= number_format($tt['tva'], 2, ',', ' ') ?> <?= View::dev($cotation['devise']) ?></span></div>
      <div class="info-row"><span class="label">Total TTC facturé au client</span><span><strong><?= number_format((float) $cotation['montant_total'], 2, ',', ' ') ?> <?= View::dev($cotation['devise']) ?></strong></span></div>
      <?php $d2 = \App\Services\DevisPdf::deuxiemeDevise($cotation); if ($d2 !== null): ?>
      <div class="info-row"><span class="label">Affiché aussi en <?= View::e($d2['nom']) ?></span><span>≈ <?= View::e($d2['montant_txt']) ?> <?= View::e($d2['nom']) ?> (taux <?= View::e($d2['taux_txt']) ?>)</span></div>
      <?php endif; ?>
      <?php if (!empty($cotation['taux_change']) && (float) $cotation['taux_change'] != 1.0): ?>
      <div class="info-row"><span class="label">Taux de change</span><span>1 <?= View::e((string) ($cotation['devise_achat'] ?? '')) ?> = <?= rtrim(rtrim(number_format((float) $cotation['taux_change'], 6, ',', ' '), '0'), ',') ?> <?= View::dev($cotation['devise']) ?></span></div>
      <?php endif; ?>
      <div class="info-row"><span class="label">Mode de paiement négocié</span><span><?= View::e(Demande::MODES_PAIEMENT[$cotation['mode_paiement_negocie']] ?? $cotation['mode_paiement_negocie']) ?: '—' ?></span></div>
      <?php if (!empty($cotation['transport_mode'])): ?><div class="info-row"><span class="label">Transport</span><span><?= $cotation['transport_mode'] === 'inclus' ? 'Inclus dans le prix' . (isset($cotation['transport_cout']) ? ' — coût imputé ' . number_format((float) $cotation['transport_cout'], 2, ',', ' ') . ' ' . View::e((string) $cotation['transport_devise']) . ' déduit de la marge' : '') 
    : 'Facturé à part — ' . number_format((float) $cotation['transport_prix'], 2, ',', ' ') . ' ' . View::e((string) $cotation['transport_devise']) . (isset($cotation['transport_cout']) ? ' (coût ' . number_format((float) $cotation['transport_cout'], 2, ',', ' ') . ', marge transport ' . number_format((float) $cotation['transport_prix'] - (float) $cotation['transport_cout'], 2, ',', ' ') . ')' : '') ?></span></div><?php endif; ?>
      <?php if (($cotation['transport_mode'] ?? '') === 'a_part' && \App\Core\Schema::colonne('cotations', 'transport_paye_le') && Auth::canGererCotations()): ?>
      <div class="info-row"><span class="label">Paiement du transport</span><span>
        <?php if (!empty($cotation['transport_paye_le'])): ?>
          <strong style="color:#059669">Encaissé le <?= date('d/m/Y', strtotime($cotation['transport_paye_le'])) ?></strong>
          <form method="post" action="/index.php?r=cotations/<?= (int) $cotation['id'] ?>/transport-paye" style="display:inline;margin-left:8px"><input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>"><input type="hidden" name="action" value="annuler"><button type="submit" class="btn btn-secondary btn-sm">Annuler</button></form>
        <?php else: ?>
          <strong style="color:#b45309">À encaisser</strong> (souvent à l'arrivée du colis)
          <form method="post" action="/index.php?r=cotations/<?= (int) $cotation['id'] ?>/transport-paye" style="display:inline-flex;gap:6px;align-items:center;margin-left:8px;flex-wrap:wrap"><input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>"><input type="date" name="date" value="<?= date('Y-m-d') ?>" style="width:auto"><button type="submit" class="btn btn-primary btn-sm">Marquer encaissé</button></form>
        <?php endif; ?>
      </span></div>
      <?php endif; ?>
      <div class="info-row"><span class="label">Incoterm client</span><span><?= View::e(Demande::INCOTERMS[$cotation['incoterm_client']] ?? $cotation['incoterm_client']) ?: '—' ?></span></div>
      <div class="info-row"><span class="label">Validité</span><span><?= $cotation['validite_devis'] ? date('d/m/Y', strtotime($cotation['validite_devis'])) : '—' ?></span></div>
    </div>

    <div class="card">
      <h2>Statut</h2>
      <div class="info-row"><span class="label">Statut actuel</span><span><span class="badge <?= $badges[$cotation['statut']] ?? 'badge-gray' ?>"><?= Cotation::STATUTS[$cotation['statut']] ?? $cotation['statut'] ?></span></span></div>
      <?php if ($cotation['statut'] === 'remplacee'): ?>
        <div class="hint" style="margin-top:12px">Version remplacée par une plus récente — conservée pour historique, non modifiable.</div>
      <?php else: ?>
      <form method="post" action="/index.php?r=cotations/<?= $cotation['id'] ?>/statut" style="margin-top:16px;padding-top:16px;border-top:1px solid #eef0f4">
        <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
        <label>Changer le statut</label>
        <select name="statut" id="selStatutCot">
          <?php foreach (Cotation::statutsManuels() as $code => $label): ?>
            <option value="<?= $code ?>" <?= $cotation['statut'] === $code ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (Cotation::colonnesPerte()): ?>
        <div id="blocPerte" style="margin-top:12px;<?= $cotation['statut'] === 'refusee' ? '' : 'display:none' ?>">
          <label>Pourquoi ce devis est-il perdu ?</label>
          <select name="motif_perte" id="motifPerte">
            <option value="">— Choisir le motif —</option>
            <?php foreach (\App\Models\MotifPerte::actifs((int) $cotation['filiale_id']) + (($cotation['motif_perte'] ?? '') !== '' ? [$cotation['motif_perte'] => \App\Models\MotifPerte::libelle($cotation['motif_perte'], (int) $cotation['filiale_id'])] : []) as $k => $lb): ?><option value="<?= $k ?>" <?= ($cotation['motif_perte'] ?? '') === $k ? 'selected' : '' ?>><?= View::e($lb) ?></option><?php endforeach; ?>
          </select>
          <label style="margin-top:8px">Précision (facultatif)</label>
          <input type="text" name="motif_perte_detail" maxlength="300" value="<?= View::e((string) ($cotation['motif_perte_detail'] ?? '')) ?>" placeholder="ex. concurrent 8 % moins cher">
        </div>
        <button type="submit" class="btn btn-sm" id="btnStatutCot" style="margin-top:12px;<?= $cotation['statut'] === 'refusee' ? '' : 'display:none' ?>">Enregistrer</button>
        <script>
        (function () {
          var sel = document.getElementById('selStatutCot'), bloc = document.getElementById('blocPerte'), btn = document.getElementById('btnStatutCot'), mot = document.getElementById('motifPerte');
          sel.addEventListener('change', function () {
            if (sel.value === 'refusee') { bloc.style.display = ''; btn.style.display = ''; mot.required = true; mot.focus(); }
            else { bloc.style.display = 'none'; btn.style.display = 'none'; mot.required = false; sel.form.submit(); }
          });
          if (sel.value === 'refusee') { mot.required = true; }
        })();
        </script>
        <?php else: ?>
        <script>document.getElementById('selStatutCot').addEventListener('change', function () { this.form.submit(); });</script>
        <?php endif; ?>
      </form>
      <?php endif; ?>
    </div>
  </div>
</div>
