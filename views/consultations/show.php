<?php use App\Core\View; use App\Models\ConsultationFournisseur; ?>
<?php
$badges = [
    'a_envoyer' => 'badge-orange',
    'envoyee' => 'badge-blue',
    'relance' => 'badge-yellow',
    'reponse_recue' => 'badge-green',
    'sans_reponse' => 'badge-gray',
];
?>
<a href="/index.php?r=dossiers/<?= $consultation['dossier_id'] ?>" style="font-size:13px;color:#666">&larr; Retour au dossier <?= View::e($consultation['dossier_reference']) ?></a>

<div style="display:flex;justify-content:space-between;align-items:flex-start;margin-top:8px">
  <div>
    <h1><?= View::e($consultation['reference']) ?></h1>
    <div class="subtitle">Consultation <?= $consultation['statut'] === 'a_envoyer' ? 'à envoyer à' : 'envoyée à' ?> <?= View::e($consultation['fournisseur_nom']) ?></div>
  </div>
  <div>
    <a href="/index.php?r=consultations/<?= $consultation['id'] ?>/recap" class="btn btn-secondary">Voir le récap</a>
    <a href="/index.php?r=consultations/<?= $consultation['id'] ?>/recap/pdf" class="btn btn-secondary">Télécharger le PDF</a>
    <?php if ($consultation['statut'] === 'a_envoyer' && \App\Core\Auth::canWrite()): ?>
      <a href="/index.php?r=consultations/<?= $consultation['id'] ?>/modifier" class="btn">Préparer la consultation</a>
    <?php endif; ?>
    <a href="/index.php?r=consultations/<?= $consultation['id'] ?>/partages/nouvelle" class="btn <?= $consultation['statut'] === 'a_envoyer' ? '' : 'btn-secondary' ?>"><?= $consultation['statut'] === 'a_envoyer' ? 'Envoyer la consultation' : 'Renvoyer / nouveau lien' ?></a>
    <a href="/index.php?r=consultations/<?= $consultation['id'] ?>/offres/nouvelle" class="btn">+ Enregistrer une offre reçue</a>
  </div>
</div>

<?php if ($consultation['statut'] === 'a_envoyer'): ?>
<div class="alert" style="background:#fffbeb;color:#92400e;padding:12px 16px;border-radius:8px;font-size:14px;margin-top:12px">
  <strong>Cette consultation n'a pas encore été envoyée.</strong>
  <div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn btn-sm" href="/index.php?r=consultations/<?= $consultation['id'] ?>/modifier">1. Préparer la consultation</a>
    <a class="btn btn-sm" href="/index.php?r=consultations/<?= $consultation['id'] ?>/partages/nouvelle">2. Envoyer</a>
  </div>
</div>
<?php endif; ?>

<div class="detail-grid">
  <div>
    <div class="card">
      <h2>Offres reçues</h2>
      <?php if (empty($offres)): ?>
        <div class="empty-state">Aucune offre reçue pour cette consultation.</div>
      <?php else: ?>
        <table>
          <thead><tr><th>Référence</th><th>Version</th><th>Montant</th><th>Incoterm négocié</th><th>Délai</th><th>Statut</th><th>Actions</th></tr></thead>
          <tbody>
          <?php foreach ($offres as $o): ?>
            <tr>
              <td><?= View::e($o['reference']) ?></td>
              <td>v<?= (int) $o['version'] ?></td>
              <td><?= number_format((float) $o['montant_total'], 2, ',', ' ') ?> <?= View::e($o['devise']) ?></td>
              <td><?= View::e($o['incoterm_negocie']) ?></td>
              <td><?= View::e($o['delai_livraison']) ?></td>
              <td><span class="badge <?= $o['statut'] === 'retenue' ? 'badge-green' : ($o['statut'] === 'rejetee' ? 'badge-red' : ($o['statut'] === 'remplacee' ? 'badge-gray' : ($o['statut'] === 'a_verifier' ? 'badge-yellow' : 'badge-blue'))) ?>"><?= \App\Models\Offre::STATUTS[$o['statut']] ?? $o['statut'] ?></span></td>
              <td>
                <?php if ($o['statut'] === 'a_verifier' && \App\Core\Auth::canValiderOffres()): ?>
                  <form method="post" action="/index.php?r=offres/<?= (int) $o['id'] ?>/valider" style="display:inline"><input type="hidden" name="csrf_token" value="<?= View::e(\App\Core\Auth::csrfToken()) ?>"><input type="hidden" name="retour" value="consultations/<?= (int) $consultation['id'] ?>"><button type="submit" class="btn btn-sm">Valider l'offre</button></form>
                <?php endif; ?>
                <?php if ($o['statut'] !== 'remplacee'): ?>
                  <?php if (\App\Core\Auth::canWrite() && $o['statut'] !== 'retenue'): ?><a href="/index.php?r=offres/<?= (int) $o['id'] ?>/modifier" class="btn btn-sm btn-secondary" title="Modifier">Modifier</a><?php endif; ?>
                  <a href="/index.php?r=consultations/<?= $consultation['id'] ?>/offres/nouvelle&version_de=<?= $o['id'] ?>" class="btn btn-sm btn-secondary">+ Nouvelle version</a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

    <div class="card">
      <?php
        $ligneDossier = \App\Models\Dossier::find((int) $consultation['dossier_id']);
        $artsDemande = !empty($ligneDossier['demande_id']) ? \App\Models\DemandeArticle::forDemande((int) $ligneDossier['demande_id']) : [];
        $artsConcernes = ConsultationFournisseur::filtrerArticles($consultation, $artsDemande);
      ?>
      <?php if ($artsDemande): ?>
        <h2>Articles concernés (<?= count($artsConcernes) ?> sur <?= count($artsDemande) ?>)</h2>
        <ul style="margin:0 0 14px 18px;padding:0;font-size:14px">
          <?php foreach ($artsConcernes as $a): ?><li><?= View::e(trim(rtrim(rtrim(number_format((float) $a['quantite'], 2, ',', ''), '0'), ',') . ' ' . ($a['unite'] ?? '') . ' ' . $a['designation'])) ?></li><?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <h2>Besoins communiqués</h2>
      <div style="white-space:pre-wrap;font-size:14px"><?= View::e($consultation['articles_demandes']) ?: '—' ?></div>
    </div>
  </div>

  <div>
    <div class="card">
      <h2>Suivi</h2>
      <div class="info-row"><span class="label">Statut</span><span><span class="badge <?= $badges[$consultation['statut']] ?? 'badge-gray' ?>"><?= ConsultationFournisseur::STATUTS[$consultation['statut']] ?? $consultation['statut'] ?></span></span></div>
      <div class="info-row"><span class="label">Date d'envoi</span><span><?= $consultation['date_envoi'] ? date('d/m/Y', strtotime($consultation['date_envoi'])) : '—' ?></span></div>
      <div class="info-row"><span class="label">Canal d'envoi</span><span><?= !empty($consultation['canal_envoi']) ? View::e(ConsultationFournisseur::CANAUX[$consultation['canal_envoi']] ?? $consultation['canal_envoi']) : '—' ?></span></div>
      <div class="info-row"><span class="label">Relance</span><span><?= $consultation['date_relance'] ? date('d/m/Y', strtotime($consultation['date_relance'])) : '—' ?></span></div>
      <div class="info-row"><span class="label">Fournisseur</span><span><?= View::e($consultation['fournisseur_nom']) ?></span></div>

      <form method="post" action="/index.php?r=consultations/<?= $consultation['id'] ?>/statut" style="margin-top:16px;padding-top:16px;border-top:1px solid #eef0f4">
        <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
        <label>Mettre à jour le statut</label>
        <select name="statut">
          <?php foreach (ConsultationFournisseur::STATUTS as $code => $label): ?>
            <option value="<?= $code ?>" <?= $consultation['statut'] === $code ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (ConsultationFournisseur::colonneCanal()): ?>
        <label style="margin-top:10px">Canal utilisé (si envoyée)</label>
        <select name="canal_envoi">
          <option value="">—</option>
          <?php foreach (ConsultationFournisseur::CANAUX as $code => $label): ?>
            <option value="<?= $code ?>" <?= ($consultation['canal_envoi'] ?? '') === $code ? 'selected' : '' ?>><?= View::e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <?php endif; ?>
        <label style="margin-top:10px">Date de relance</label>
        <input type="date" name="date_relance" value="<?= View::e($consultation['date_relance'] ?? '') ?>">
        <button type="submit" class="btn btn-sm" style="margin-top:10px">Enregistrer</button>
      </form>
    </div>

    <?php if (in_array($consultation['statut'], ['envoyee', 'relance'], true)): ?>
    <div class="card"><a href="/index.php?r=consultations/<?= (int) $consultation['id'] ?>/relancer" class="btn btn-secondary">Relancer le fournisseur</a></div>
    <?php endif; ?>

    <?php if (\App\Core\Auth::canWrite()): ?>
    <div class="card">
      <h2>Supprimer cette consultation</h2>
      <?php
        $nbO = ConsultationFournisseur::nbOffres((int) $consultation['id']);
        $nonEnvoyee = $consultation['statut'] === 'a_envoyer';
        $peutSupprimer = $nonEnvoyee || \App\Core\Auth::isAdmin();
      ?>
      <?php if ($nbO > 0): ?>
        <div style="font-size:13px;color:#6b7280">Cette consultation a <?= $nbO ?> offre<?= $nbO > 1 ? 's' : '' ?> enregistrée<?= $nbO > 1 ? 's' : '' ?> : elle fait partie de l'historique du dossier et ne peut pas être supprimée. Si elle n'est plus d'actualité, passez-la en « Sans réponse ».</div>
      <?php elseif (!$peutSupprimer): ?>
        <div style="font-size:13px;color:#6b7280">Cette consultation a déjà été envoyée : seul un administrateur peut la supprimer.</div>
      <?php else: ?>
        <div style="font-size:13px;color:#6b7280;margin-bottom:10px">
          <?= $nonEnvoyee ? "Cette consultation n'a pas encore été envoyée : vous pouvez la supprimer." : "Cette consultation a déjà été envoyée au fournisseur : en tant qu'administrateur, vous pouvez la supprimer (aucune offre n'y est liée)." ?>
          Ses liens de partage sont supprimés avec elle. Action définitive.
        </div>
        <form method="post" action="/index.php?r=consultations/<?= (int) $consultation['id'] ?>/supprimer" onsubmit="return confirm('Supprimer définitivement la consultation <?= View::e($consultation['reference']) ?> ?');">
          <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
          <button type="submit" class="btn btn-sm" style="background:#b91c1c">Supprimer la consultation</button>
        </form>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="card">
      <h2>Notes internes</h2>
      <div style="white-space:pre-wrap;font-size:14px"><?= View::e($consultation['notes']) ?: '—' ?></div>
    </div>
  </div>
</div>
