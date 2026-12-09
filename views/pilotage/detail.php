<?php
use App\Core\View;
use App\Models\Pilotage;
use App\Models\Utilisateur;

$titre = 'Détail des opérations';
if ($axe === 'activite') {
    $titre = 'Opérations — activité « ' . $valeur . ' »';
} elseif ($axe === 'responsable') {
    $titre = 'Opérations — ' . Utilisateur::nameOf((int) $valeur);
}
if ($axe === 'actifs') {
    $titre = 'Valeur des dossiers actifs';
}
$retourUrl = '/index.php?r=pilotage' . ($retour !== '' ? '&' . $retour : '');
?>
<div class="pilotage-header">
  <div>
    <h1><?= View::e($titre) ?></h1>
    <div class="subtitle" style="margin-bottom:0"><?= $axe === 'actifs' ? 'Dossiers actifs et dernier devis accepté de chacun (photographie à date, indépendante de la période)' : 'Commandes confirmées composant ce résultat, sur ' . View::e($filters['periode_label']) ?></div>
  </div>
  <a href="<?= View::e($retourUrl) ?>" class="btn btn-secondary">← Retour à Pilotage</a>
</div>

<?php if ($axe === 'actifs'): ?>
<div class="card">
  <?php if (empty($operations)): ?>
    <div class="empty-state">Aucun dossier actif avec un devis accepté sur ce périmètre.</div>
  <?php else: $tot = []; ?>
    <table class="pilotage-table responsive-cards">
      <thead><tr><th>Dossier</th><th>Client</th><th>Activité</th><th>Responsable</th><th>Devis accepté</th><th class="num">Montant HT</th></tr></thead>
      <tbody>
      <?php foreach ($operations as $o): $tot[$o['devise']] = ($tot[$o['devise']] ?? 0) + (float) $o['montant_total']; ?>
        <tr>
          <td data-label="Dossier"><a href="/index.php?r=dossiers/<?= (int) $o['dossier_id'] ?>"><?= View::e($o['dossier_reference']) ?></a><?php if (!empty($o['dossier_objet'])): ?><br><span style="color:#888;font-size:12px"><?= View::e($o['dossier_objet']) ?></span><?php endif; ?></td>
          <td data-label="Client"><?= View::e((string) $o['client_nom']) ?></td>
          <td data-label="Activité"><?= View::e($o['activite']) ?></td>
          <td data-label="Responsable"><?= $o['responsable_id'] ? View::e(Utilisateur::nameOf((int) $o['responsable_id'])) : '—' ?></td>
          <td data-label="Devis accepté"><a href="/index.php?r=cotations/<?= (int) $o['cotation_id'] ?>"><?= View::e($o['cotation_reference']) ?></a></td>
          <td data-label="Montant HT" class="num"><?= Pilotage::fmt((float) $o['montant_total'], $o['devise']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <div class="kpi-note" style="margin-top:10px"><?= count($operations) ?> dossier(s) · total dans leur devise d'origine : <?= View::e(implode(' · ', array_map(fn($d, $v) => number_format($v, 2, ',', ' ') . ' ' . $d, array_keys($tot), $tot))) ?>. Le chiffre de la carte est converti en <?= View::e($filters['devise']) ?>.</div>
  <?php endif; ?>
</div>
<?php else: ?>
<div class="card">
  <?php if (empty($operations)): ?>
    <div class="empty-state">Aucune opération sur ce périmètre.</div>
  <?php else: ?>
    <table class="pilotage-table responsive-cards">
      <thead>
        <tr><th>Référence</th><th>Client</th><th>Activité</th><th>Responsable</th><th>Date</th><th>Statut</th><th class="num">Montant HT</th><th class="num">Marge</th></tr>
      </thead>
      <tbody>
        <?php foreach ($operations as $o): ?>
        <tr>
          <td data-label="Référence">
            <a href="/index.php?r=dossiers/<?= $o['dossier_id'] ?>"><?= View::e($o['dossier_reference']) ?></a><br>
            <span style="color:#888;font-size:12px">Commande <?= View::e($o['commande_reference']) ?></span>
          </td>
          <td data-label="Client"><?= View::e($o['client_nom']) ?></td>
          <td data-label="Activité"><?= View::e($o['activite']) ?></td>
          <td data-label="Responsable"><?= $o['responsable_id'] ? View::e(Utilisateur::nameOf((int) $o['responsable_id'])) : '—' ?></td>
          <td data-label="Date"><?= date('d/m/Y', strtotime($o['date'])) ?></td>
          <td data-label="Statut"><span class="badge badge-blue"><?= View::e(ucfirst(str_replace('_', ' ', $o['statut']))) ?></span></td>
          <td data-label="Montant HT" class="num"><?= Pilotage::fmt((float) $o['montant_total'], $o['devise']) ?></td>
          <td data-label="Marge" class="num"><?= $o['marge_montant'] !== null ? Pilotage::fmt((float) $o['marge_montant'], $o['devise']) : 'Non renseigné' ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
<?php endif; ?>
