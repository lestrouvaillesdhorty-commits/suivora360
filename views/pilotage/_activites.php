<?php
use App\Core\Icon;
use App\Core\View;
use App\Models\Pilotage;

$ad = $activitesData;
$lignes = $ad['tableau']['lignes'];
$total = $ad['tableau']['total'];
function paDetailUrl(string $axe, $valeur, array $filters, string $qs): string {
    $params = array_merge($filters, ['axe' => $axe, 'valeur' => (string) $valeur, 'retour' => $qs]);
    unset($params['periode_label']);
    return '/index.php?r=pilotage/detail&' . http_build_query($params);
}
?>
<div class="kpi-row">
  <div class="kpi-card">
    <div class="kpi-icon blue"><?= Icon::svg('bar-chart-2') ?></div>
    <div class="kpi-body">
      <div class="kpi-label">Ventes HT <span class="info-tip" data-tip="Montant HT des cotations liées aux commandes confirmées sur la période, même population que la Vue générale.">i</span></div>
      <div class="kpi-value"><?= Pilotage::fmt($total['ventes_ht'], $filters['devise']) ?></div>
      <div class="kpi-sub"><?= Pilotage::badgeTendance($ad['tendances']['ventes_ht'] ?? null) ?></div>
      <?= Pilotage::avertissementNonConvertis($total['ventes_non_convertis']) ?>
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-icon green"><?= Icon::svg('pie-chart') ?></div>
    <div class="kpi-body">
      <div class="kpi-label">Marge sur commandes confirmées</div>
      <div class="kpi-value"><?= Pilotage::fmt($total['marge'], $filters['devise']) ?></div>
      <div class="kpi-sub"><?= Pilotage::badgeTendance($ad['tendances']['marge'] ?? null) ?></div>
      <?= Pilotage::avertissementNonConvertis($total['marge_non_convertis']) ?>
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-icon violet"><?= Icon::svg('percent') ?></div>
    <div class="kpi-body">
      <div class="kpi-label">Marge / ventes HT</div>
      <div class="kpi-value"><?= Pilotage::fmtPct($total['marge_pct']) ?></div>
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-icon orange"><?= Icon::svg('shopping-cart') ?></div>
    <div class="kpi-body">
      <div class="kpi-label">Nombre de commandes</div>
      <div class="kpi-value"><?= $total['commandes'] ?></div>
      <div class="kpi-sub"><?= Pilotage::badgeTendance($ad['tendances']['commandes'] ?? null) ?></div>
    </div>
  </div>
</div>

<div class="chart-row">
  <div class="card">
    <h2>Ventes et marge par activité</h2>
    <?php if (empty($lignes)): ?>
      <div class="empty-state">Aucune commande confirmée sur la période.</div>
    <?php else: ?>
      <?= Pilotage::svgBarChart(
        array_column($lignes, 'activite'),
        ['Ventes HT' => array_column($lignes, 'ventes_ht'), 'Marge' => array_column($lignes, 'marge')],
        ['Ventes HT' => '#2F6FED', 'Marge' => '#1FA463']
      ) ?>
      <div class="linechart-legend" style="margin-top:14px">
        <span class="leg-item"><span class="dot" style="background:#2F6FED"></span>Ventes HT</span>
        <span class="leg-item"><span class="dot" style="background:#1FA463"></span>Marge</span>
      </div>
      <div class="kpi-note">Détail et accès par activité dans le tableau "Résultats par activité" ci-dessous.</div>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>Répartition des ventes HT</h2>
    <?php if (empty($lignes)): ?>
      <div class="empty-state">Aucune donnée.</div>
    <?php else: ?>
      <?php $lignesDonut = array_map(fn($r) => ['activite' => $r['activite'], 'part' => $r['part_ventes']], $lignes); ?>
      <div class="donut-wrap">
        <div class="donut" style="background:<?= Pilotage::cssDonut($lignesDonut) ?>">
          <div class="donut-center"><div class="val"><?= Pilotage::fmt($total['ventes_ht'], $filters['devise']) ?></div><div class="lbl">Ventes HT</div></div>
        </div>
        <div class="donut-legend">
          <?php foreach ($lignes as $i => $r): ?>
            <div class="leg-item" onclick="window.location='<?= paDetailUrl('activite', $r['activite'], $filters, $qs) ?>'">
              <span class="dot" style="background:<?= Pilotage::couleurPour($i) ?>"></span>
              <?= View::e($r['activite']) ?>
              <span class="leg-val"><?= $r['part_ventes'] ?>%</span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?= Pilotage::avertissementNonConvertis($total['ventes_non_convertis']) ?>
    <?php endif; ?>
  </div>
</div>

<div class="chart-row">
  <?php $etapes = $ad['entonnoir']; include __DIR__ . '/_entonnoir.php'; ?>
</div>

<div class="card">
  <h2>Résultats par activité</h2>
  <?php if (empty($lignes)): ?>
    <div class="empty-state">Aucune commande confirmée sur la période.</div>
  <?php else: ?>
    <table class="pilotage-table responsive-cards">
      <thead><tr><th>Activité</th><th class="num">Commandes</th><th class="num">Ventes HT</th><th class="num">Marge</th><th class="num">Marge / ventes HT</th><th class="num">Part des ventes</th><th class="col-arrow"></th></tr></thead>
      <tbody>
        <?php foreach ($lignes as $r): ?>
        <tr class="row-clickable" onclick="window.location='<?= paDetailUrl('activite', $r['activite'], $filters, $qs) ?>'">
          <td data-label="Activité"><?= View::e($r['activite']) ?></td>
          <td data-label="Commandes" class="num"><?= $r['commandes'] ?></td>
          <td data-label="Ventes HT" class="num"><?= Pilotage::fmt($r['ventes_ht'], $filters['devise']) ?><?= Pilotage::noteNonConvertis($r['ventes_non_convertis']) ?></td>
          <td data-label="Marge" class="num"><?= Pilotage::fmt($r['marge'], $filters['devise']) ?><?= Pilotage::noteNonConvertis($r['marge_non_convertis']) ?></td>
          <td data-label="Marge/Ventes HT" class="num"><?= Pilotage::fmtPct($r['marge_pct']) ?></td>
          <td data-label="Part des ventes" class="num"><?= $r['part_ventes'] ?> %</td>
          <td class="col-arrow"><?= Icon::rowArrow() ?></td>
        </tr>
        <?php endforeach; ?>
        <tr class="row-total">
          <td>Total</td>
          <td class="num"><?= $total['commandes'] ?></td>
          <td class="num"><?= Pilotage::fmt($total['ventes_ht'], $filters['devise']) ?><?= Pilotage::noteNonConvertis($total['ventes_non_convertis']) ?></td>
          <td class="num"><?= Pilotage::fmt($total['marge'], $filters['devise']) ?><?= Pilotage::noteNonConvertis($total['marge_non_convertis']) ?></td>
          <td class="num"><?= Pilotage::fmtPct($total['marge_pct']) ?></td>
          <td class="num">100 %</td>
          <td></td>
        </tr>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<?php
$activiteDetail = $filters['activite'] ?: ($lignes[0]['activite'] ?? null);
$ligneDetail = null;
foreach ($lignes as $r) {
    if ($r['activite'] === $activiteDetail) { $ligneDetail = $r; break; }
}
?>
<div class="card">
  <h2>Détail de l'activité</h2>
  <?php if (!$ligneDetail): ?>
    <?php /* [corrigé 03/10] $lignes ne contient que les activités ayant au
       moins une commande sur la période : une activité explicitement
       sélectionnée mais sans commande sur la période n'y figure jamais,
       et affichait à tort le même message "Sélectionnez..." que l'absence
       de sélection — distingué ici des deux cas réels. */ ?>
    <div class="empty-state"><?= $filters['activite'] ? "Aucune commande sur cette activité pour la période sélectionnée." : "Sélectionnez une activité dans le filtre pour voir son détail." ?></div>
  <?php else: ?>
    <div class="detail-panel-head">
      <div class="kpi-icon" style="width:52px;height:52px"><?= Icon::svg('package', 'icon', 24) ?></div>
      <div style="flex:1;min-width:150px">
        <div style="font-weight:700;font-size:16px"><?= View::e($ligneDetail['activite']) ?></div>
        <div style="color:#888;font-size:13px"><?= $ligneDetail['commandes'] ?> commande(s)</div>
      </div>
      <div class="detail-panel-stat">
        <div class="v"><?= Pilotage::fmt($ligneDetail['ventes_ht'], $filters['devise']) ?></div>
        <div class="l">de ventes HT</div>
      </div>
      <div class="detail-panel-stat">
        <div class="v" style="color:#059669"><?= Pilotage::fmt($ligneDetail['marge'], $filters['devise']) ?></div>
        <div class="l">de marge</div>
      </div>
    </div>
    <a href="<?= paDetailUrl('activite', $ligneDetail['activite'], $filters, $qs) ?>" class="btn btn-pilotage" style="margin-top:16px;display:flex;justify-content:center">Ouvrir les opérations <?= Icon::svg('arrow-right', 'icon', 15) ?></a>
  <?php endif; ?>
</div>

<?php
$parSa = [];
try {
    if ($activiteDetail && \App\Models\Dossier::deduireType((string) $activiteDetail) === 'transport_logistique') {
        $parSa = Pilotage::logistiqueParSousActivite(\App\Core\Auth::user(), $filters);
    }
} catch (\Throwable $eSa) { $parSa = []; }
if ($parSa):
    $uSa = \App\Core\Auth::user(); $fSa = !empty($filters['filiale_id']) ? (int) $filters['filiale_id'] : null; $dSa = (string) ($filters['devise'] ?? 'EUR');
    $totCa = array_sum(array_column($parSa, 'ca')); $totMarge = array_sum(array_column($parSa, 'marge')); $totDos = array_sum(array_column($parSa, 'dossiers'));
    $cellule = function (float $v) use ($uSa, $fSa, $dSa) {
        [$eq, $dEq] = Pilotage::equivalentAutreDevise($v, $dSa, $uSa, $fSa);
        return Pilotage::fmt($v, $dSa) . ($eq !== null ? '<div class="hint">≈ ' . Pilotage::fmt($eq, $dEq) . '</div>' : '');
    };
    $voitMarges = \App\Core\Permissions::canSeeMarges(\App\Core\Auth::user()['role']);
?>
<div class="card">
  <h2>Chiffre d'affaires par sous-activité</h2>
  <div class="hint" style="margin-bottom:8px">Réservations des expéditions de la période, regroupées par sous-activité, plus le transport facturé à part sur les dossiers d'achat (devis acceptés). Montants en <?= View::e($dSa) ?>, équivalent indiqué dessous.</div>
  <div style="overflow-x:auto"><table style="width:100%;min-width:520px">
    <thead><tr><th>Sous-activité</th><th>Dossiers</th><th>CA HT</th><?php if ($voitMarges): ?><th>Marge</th><?php endif; ?><th>Part du CA</th></tr></thead>
    <tbody>
    <?php foreach ($parSa as $nom => $r): ?>
      <tr>
        <td><?= View::e($nom) ?></td>
        <td><?= (int) $r['dossiers'] ?> <span class="hint">(<?= (int) $r["nb"] ?> opér.)</span></td>
        <td><?= $cellule((float) $r['ca']) ?></td>
        <?php if ($voitMarges): ?><td><?= $cellule((float) $r['marge']) ?></td><?php endif; ?>
        <td><?= $totCa > 0 ? Pilotage::fmtPct($r['ca'] / $totCa * 100) : '—' ?></td>
      </tr>
    <?php endforeach; ?>
      <tr style="font-weight:500;border-top:1px solid var(--border,#ddd)">
        <td>Total</td><td><?= (int) $totDos ?></td><td><?= $cellule((float) $totCa) ?></td><?php if ($voitMarges): ?><td><?= $cellule((float) $totMarge) ?></td><?php endif; ?><td>100 %</td>
      </tr>
    </tbody>
  </table></div>
  <?php $enc = Pilotage::transportEncaissement($uSa, $filters);
    if ($enc['a_encaisser'] || $enc['encaisse']):
      $vAe = Pilotage::enDeviseCible($enc['a_encaisser'], $dSa, $uSa, $fSa); $vEn = Pilotage::enDeviseCible($enc['encaisse'], $dSa, $uSa, $fSa); ?>
  <div style="display:flex;gap:24px;flex-wrap:wrap;margin-top:14px;padding-top:12px;border-top:1px solid var(--border,#ddd)">
    <div><div class="hint">À encaisser sur les expéditions (souvent payé à l'arrivée du colis)</div><strong style="font-size:1.2em;color:#b45309"><?= $cellule($vAe) ?></strong></div>
    <div><div class="hint">Encaissé sur la période</div><strong style="font-size:1.2em;color:#059669"><?= $cellule($vEn) ?></strong></div>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php
$ficheExp = null;
try {
    if ($activiteDetail && \App\Models\Dossier::deduireType((string) $activiteDetail) === 'transport_logistique' && class_exists(\App\Models\Expedition::class) && \App\Models\Expedition::disponible()) {
        $ficheExp = \App\Models\Expedition::fiche(\App\Core\Auth::user(), $filters['date_debut'] ?? null, $filters['date_fin'] ?? null, !empty($filters['filiale_id']) ? (int) $filters['filiale_id'] : null);
    }
} catch (\Throwable $eFx) { $ficheExp = null; }
if ($ficheExp):
    $uPil = \App\Core\Auth::user(); $fPil = !empty($filters['filiale_id']) ? (int) $filters['filiale_id'] : null; $dPil = (string) ($filters['devise'] ?? 'EUR');
    // Une seule devise (celle du reporting) ; l'équivalent dans l'autre devise est affiché en dessous, au taux de la filiale.
    $parDev = function (array $m, int $div = 1) use ($uPil, $fPil, $dPil) {
        if (!$m) { return '—'; }
        $v = Pilotage::enDeviseCible($m, $dPil, $uPil, $fPil) / max(1, $div);
        [$eq, $dEq] = Pilotage::equivalentAutreDevise($v, $dPil, $uPil, $fPil);
        return Pilotage::fmt($v, $dPil) . ($eq !== null ? '<div class="hint" style="font-weight:400;font-size:12px">≈ ' . Pilotage::fmt($eq, $dEq) . '</div>' : '');
    };
    $voitM = \App\Core\Permissions::canSeeMarges(\App\Core\Auth::user()['role']);
?>
<div class="card">
  <h2>Groupage et transport : expéditions de la période</h2>
  <?php if ($ficheExp['nb'] === 0): ?>
    <div class="empty-state">Aucune expédition sur cette période.</div>
  <?php else: ?>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px">
    <div><div class="hint">Expéditions</div><strong style="font-size:1.4em"><?= (int) $ficheExp['nb'] ?></strong></div>
    <div><div class="hint">Remplissage moyen</div><strong style="font-size:1.4em"><?= $ficheExp['remplissage'] !== null ? (int) $ficheExp['remplissage'] . ' %' : '—' ?></strong></div>
    <div><div class="hint">m³ vendus</div><strong style="font-size:1.4em"><?= number_format($ficheExp['m3'], 1, ',', ' ') ?></strong></div>
    <div><div class="hint">Expéditions en retard</div><strong style="font-size:1.4em"><?= (int) $ficheExp['retard'] ?></strong></div>
    <?php if ($voitM): ?>
    <div><div class="hint">Résultat des expéditions</div><strong style="font-size:1.2em"><?= $parDev($ficheExp['marge']) ?></strong></div>
    <div><div class="hint">Marge par expédition</div><strong style="font-size:1.2em"><?= $parDev($ficheExp['marge'], (int) $ficheExp['nb']) ?></strong></div>
    <div><div class="hint">Coût de la place libre</div><strong style="font-size:1.2em"><?= $parDev($ficheExp['libre']) ?></strong></div>
    <?php endif; ?>
  </div>
  <div class="hint" style="margin-top:10px">Montants en <?= View::e($dPil ?? 'EUR') ?>, convertis au taux de vos paramètres (l'équivalent est indiqué dessous). <a href="/index.php?r=expeditions&statut=toutes">Voir les expéditions</a></div>
  <?php endif; ?>
</div>
<?php endif; ?>
