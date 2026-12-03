<?php
use App\Core\View;
$fm = fn($m, $d) => number_format((float) $m, 0, ',', ' ') . ' ' . ($d !== null && $d !== '' ? \App\Core\View::dev($d) : '');
$badges = ['envoyee' => ['À valider', 'ye'], 'acceptee' => ['Acceptée', 'gr'], 'refusee' => ['Refusée', 'rd']];
$bg = $badges[$cotation['statut']];
?>
<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>Cotation <?= View::e($cotation['reference']) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
<?php include __DIR__ . '/_style.php'; ?></head><body>
<?php include __DIR__ . '/_entete.php'; ?>
<div class="w" style="padding-top:20px">
  <a href="<?= $base ?>&onglet=cotations" class="noprint mut">&larr; Retour à mon espace</a>
  <?php if (!empty($flashPortail)): ?><div class="alert <?= $flashPortail['type'] === 'succes' ? 'al-s' : 'al-e' ?>"><?= View::e($flashPortail['message']) ?></div><?php endif; ?>
  <div class="card" style="margin-top:14px">
    <span class="badge <?= $bg[1] ?>"><?= $bg[0] ?></span>
    <h1 style="margin-top:8px">Cotation <?= View::e($cotation['reference']) ?></h1>
    <div class="sub"><?= View::e($cotation['dossier_objet']) ?> · dossier <?= View::e($cotation['dossier_reference']) ?> · émise le <?= date('d/m/Y', strtotime($cotation['created_at'])) ?></div>
    <?php if (!empty($lignes)): ?>
    <table class="t" style="margin-top:16px"><thead><tr><th>Désignation</th><th class="n">Qté</th><th>Unité</th><th class="n">Prix unitaire</th><th class="n">Montant</th></tr></thead><tbody>
    <?php foreach ($lignes as $l): if (!empty($l['est_note'])): ?><tr><td colspan="5" style="font-style:italic;color:#8a4b00;background:#fffbef"><?= View::e($l['designation']) ?></td></tr><?php continue; endif; ?><tr><td class="des"><?= View::e($l['designation']) ?></td><td class="n" data-l="Quantité"><?= View::e((string) $l['quantite']) ?></td><td data-l="Unité"><?= View::e($l['unite']) ?></td>
      <td class="n" data-l="Prix unitaire"><?= $l['prix_unitaire'] !== null ? number_format((float) $l['prix_unitaire'], 2, ',', ' ') : '—' ?></td><td class="n mt" data-l="Montant"><?= $l['montant'] !== null ? number_format((float) $l['montant'], 2, ',', ' ') : '—' ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php endif; ?>
    <div class="big" style="margin-top:16px">Total : <?= $fm($cotation['montant_total'], $cotation['devise']) ?></div>
    <?php $d2 = \App\Services\DevisPdf::deuxiemeDevise($cotation); if ($d2 !== null): ?>
    <div style="margin-top:4px;font-size:15px;font-weight:600">≈ <?= \App\Core\View::e($d2['montant_txt']) ?> <?= \App\Core\View::e($d2['nom']) ?></div>
    <div class="mut" style="margin-top:2px"><?= \App\Core\View::e(str_replace('  -  ', ' · ', $d2['ligne_taux'])) ?></div>
    <?php endif; ?>
    <div class="mut" style="margin-top:6px">
      <?= !empty($cotation['incoterm_client']) ? 'Incoterm : ' . View::e($cotation['incoterm_client']) . ' · ' : '' ?>
      <?= !empty($cotation['mode_paiement_negocie']) ? 'Paiement : ' . View::e(\App\Models\Demande::MODES_PAIEMENT[$cotation['mode_paiement_negocie']] ?? $cotation['mode_paiement_negocie']) . ' · ' : '' ?>
      <?= !empty($cotation['validite_devis']) ? 'Valable jusqu\'au ' . date('d/m/Y', strtotime($cotation['validite_devis'])) : '' ?>
    </div>
    <div class="act noprint"><a class="btn bp" href="<?= $base ?>/cotations/<?= (int) $cotation['id'] ?>/pdf">Télécharger le devis (PDF)</a>
      <a class="btn bs" href="<?= $base ?>/cotations/<?= (int) $cotation['id'] ?>/document" target="_blank" rel="noopener">Voir le devis / imprimer</a></div>
  </div>

  <?php if ($decisionPossible): ?>
  <div class="card cota noprint"><h2>Votre réponse</h2>
    <form method="post" action="<?= $base ?>/cotations/<?= (int) $cotation['id'] ?>/decision">
      <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
      <label for="commentaire">Un commentaire pour votre interlocuteur (facultatif)</label>
      <input type="text" id="commentaire" name="commentaire" maxlength="300">
      <?php if (\App\Models\Cotation::colonnesPerte()): ?>
      <label for="motif" style="margin-top:10px">Si vous refusez, quelle en est la raison ? (facultatif)</label>
      <select id="motif" name="motif"><option value="">—</option>
        <?php foreach (\App\Models\MotifPerte::actifs((int) ($cotation['filiale_id'] ?? 0)) as $k => $lb): if ($k === 'sans_reponse') { continue; } ?><option value="<?= $k ?>"><?= View::e($lb) ?></option><?php endforeach; ?>
      </select>
      <?php endif; ?>
      <div class="act">
        <button type="submit" name="decision" value="acceptee" class="btn bp">J'accepte cette cotation</button>
        <button type="submit" name="decision" value="refusee" class="btn bs">Je refuse</button>
      </div>
      <div class="mut" style="margin-top:10px">Votre réponse est transmise immédiatement à votre interlocuteur.</div>
    </form>
  </div>
  <?php elseif ($cotation['statut'] === 'envoyee'): ?>
    <div class="alert al-e noprint">Cette cotation n'est plus valable en ligne. Contactez votre interlocuteur.</div>
  <?php endif; ?>
  <div class="priv">Ce lien est personnel : ne le partagez pas.</div>
</div></body></html>
