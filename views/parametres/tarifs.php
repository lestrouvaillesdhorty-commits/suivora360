<?php use App\Core\View; use App\Models\TarifLogistique as T;
$fmt = fn(float $v) => number_format($v, 2, ',', ' ');
$sym = fn(string $d) => $d === 'XAF' ? 'FCFA' : $d;
?>
<h1>Tarifs logistique</h1>
<div class="subtitle">Une seule grille pour tous vos tarifs. Saisissez chaque tarif dans une devise : l'autre s'affiche au taux (1 € = <?= View::e(number_format($taux, 3, ',', ' ')) ?> FCFA). <a href="/index.php?r=parametres">← Paramètres</a></div>

<?php if (count($filiales) > 1): ?>
<form method="get" action="/index.php" style="margin:14px 0">
  <input type="hidden" name="r" value="parametres/tarifs">
  <div class="form-group" style="max-width:280px"><label>Filiale</label>
    <select name="filiale_id" onchange="this.form.submit()">
      <?php foreach ($filiales as $f): ?><option value="<?= $f['id'] ?>" <?= $filialeId === (int) $f['id'] ? 'selected' : '' ?>><?= View::e($f['nom']) ?></option><?php endforeach; ?>
    </select>
  </div>
</form>
<?php endif; ?>

<?php if (!$disponible): ?>
  <div class="card"><div class="empty-state">Cette fonction demande la dernière mise à jour de la base : lancez <strong>migrate_v85.php</strong>.</div></div>
<?php elseif (!$filialeId): ?>
  <div class="card"><div class="empty-state">Aucune filiale disponible.</div></div>
<?php else: ?>
<div class="card">
  <h2>Tarifs enregistrés</h2>
  <?php if (!$tarifs): ?>
    <div class="empty-state">Aucun tarif pour l'instant. Ajoutez le premier ci-dessous.</div>
  <?php else: ?>
  <div style="overflow-x:auto"><table style="width:100%;min-width:640px">
    <thead><tr><th>Sous-activité</th><th>Destination</th><th>Unité</th><th>Tarif vendu</th><th>Coût d'achat</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($tarifs as $t):
        [$eqV, $dEq] = T::equivalent((float) $t['tarif_vente'], $t['devise'], $taux);
        $achat = $t['cout_achat'] !== null && $t['cout_achat'] !== '' ? (float) $t['cout_achat'] : null;
        $eqA = $achat !== null ? T::equivalent($achat, $t['devise'], $taux)[0] : null; ?>
      <tr>
        <td><?= View::e($t['sous_activite']) ?></td>
        <td><?= View::e($t['destination'] ?: '—') ?></td>
        <td><?= View::e(T::UNITES[$t['unite']] ?? $t['unite']) ?></td>
        <td><strong><?= $fmt((float) $t['tarif_vente']) . ' ' . View::e($sym($t['devise'])) ?></strong><div class="hint">≈ <?= $fmt($eqV) . ' ' . $dEq ?></div></td>
        <td><?php if ($achat !== null): ?><?= $fmt($achat) . ' ' . View::e($sym($t['devise'])) ?><div class="hint">≈ <?= $fmt($eqA) . ' ' . $dEq ?></div><?php else: ?>—<?php endif; ?></td>
        <td>
          <form method="post" action="/index.php?r=parametres/tarifs" style="margin:0" onsubmit="return confirm('Retirer ce tarif ?')">
            <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>"><input type="hidden" name="filiale_id" value="<?= $filialeId ?>">
            <input type="hidden" name="action" value="supprimer"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
            <button type="submit" class="btn btn-secondary btn-sm">Retirer</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Ajouter un tarif</h2>
  <form method="post" action="/index.php?r=parametres/tarifs">
    <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>"><input type="hidden" name="filiale_id" value="<?= $filialeId ?>">
    <div class="form-row">
      <div class="form-group"><label>Sous-activité</label>
        <select name="sous_activite" required><option value="">Choisir…</option>
          <?php foreach ($sousActivites as $n): ?><option><?= View::e($n) ?></option><?php endforeach; ?>
        </select></div>
      <div class="form-group"><label>Destination</label><input type="text" name="destination" placeholder="Douala"></div>
      <div class="form-group"><label>Unité</label>
        <select name="unite"><?php foreach (T::UNITES as $k => $l): ?><option value="<?= $k ?>"><?= View::e($l) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="form-row">
      <div class="form-group"><label>Devise saisie</label>
        <select name="devise"><option value="EUR">€ EUR</option><option value="XAF">FCFA</option></select></div>
      <div class="form-group"><label>Tarif vendu</label><input type="number" step="0.01" min="0" name="tarif_vente" required></div>
      <div class="form-group"><label>Coût d'achat (facultatif)</label><input type="number" step="0.01" min="0" name="cout_achat"></div>
    </div>
    <button type="submit" class="btn btn-primary">Ajouter le tarif</button>
  </form>
</div>
<?php endif; ?>
