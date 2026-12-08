<?php use App\Core\View; ?>
<a href="<?= View::e($retourUrl) ?>" style="font-size:13px;color:#666">&larr; <?= View::e($retourLabel) ?></a>
<h1 style="margin-top:8px"><?= View::e($titre) ?></h1>
<div class="subtitle"><?= View::e($sousTitre) ?></div>

<div class="card" style="max-width:760px">
  <div class="form-row">
    <div class="form-group"><label>Langue du message</label>
      <select id="msgLangue"><option value="fr">Français</option><option value="en">English</option></select></div>
    <?php if (count($contacts) > 1): ?>
    <div class="form-group"><label>Destinataire</label>
      <select id="destContact">
        <?php foreach ($contacts as $i => $c): ?><option value="<?= (int) $i ?>"><?= View::e($c['nom']) ?><?= !empty($c['fonction']) ? ' — ' . View::e($c['fonction']) : '' ?></option><?php endforeach; ?>
      </select></div>
    <?php else: ?>
    <div class="form-group"><label>Destinataire</label><div style="padding:8px 0;font-size:14px"><?= View::e($contacts[0]['nom'] ?? '—') ?></div></div>
    <?php endif; ?>
  </div>
  <div class="form-row">
    <div class="form-group"><label>Téléphone / WhatsApp</label><input type="text" id="destTel" placeholder="ex. 33612345678"></div>
    <div class="form-group"><label>Adresse e-mail</label><input type="email" id="destEmail" placeholder="contact@exemple.com"></div>
  </div>
  <div class="form-group"><label>Objet</label><input type="text" id="sujet"></div>
  <div class="form-group"><label>Message (texte brut, modifiable)</label><textarea id="corps" rows="11" style="font-size:13px;min-height:200px"></textarea></div>

  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <button type="button" class="btn" id="btnWa" style="background:#2E7D5B">Ouvrir WhatsApp</button>
    <button type="button" class="btn" id="btnMail">Ouvrir ma messagerie</button>
    <button type="button" class="btn btn-secondary" id="btnCopie">Copier le message</button>
  </div>
  <div style="font-size:12px;color:#888;margin-top:8px">WhatsApp ou votre messagerie s'ouvre avec le message prêt : vous relisez et envoyez vous-même. Ensuite, confirmez ci-dessous.</div>

  <?php if (\App\Core\Auth::canWrite()): ?>
  <form method="post" action="<?= View::e($formAction) ?>" style="margin-top:18px;padding-top:14px;border-top:1px solid #eef0f4">
    <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
    <input type="hidden" name="canal" id="canalEnvoi" value="">
    <?php foreach ($formHidden as $k => $v): ?><input type="hidden" name="<?= View::e($k) ?>" value="<?= View::e($v) ?>"><?php endforeach; ?>
    <button type="submit" class="btn"><?= View::e($formLabel) ?></button>
    <div style="font-size:12px;color:#888;margin-top:6px"><?= View::e($formAide) ?></div>
  </form>
  <?php endif; ?>
  <?php if (!empty($encaisser) && \App\Core\Auth::canWrite()): ?>
  <form method="post" action="<?= View::e($encaisser['action']) ?>" style="margin-top:12px">
    <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
    <input type="hidden" name="reservation_id" value="<?= (int) $encaisser['reservation_id'] ?>">
    <button type="submit" class="btn btn-secondary">Le client a déjà payé — marquer encaissé</button>
  </form>
  <?php endif; ?>
</div>

<script>
(function () {
  var V = <?= json_encode($variantes, JSON_UNESCAPED_UNICODE) ?>, C = <?= json_encode(array_values($contacts), JSON_UNESCAPED_UNICODE) ?>, mess = <?= json_encode($messagerie) ?>;
  var $ = function (i) { return document.getElementById(i); };
  function charge() { $('sujet').value = V[$('msgLangue').value].sujet; $('corps').value = V[$('msgLangue').value].corps; }
  function dest() { var c = C[$('destContact') ? +$('destContact').value : 0] || {}; $('destTel').value = (c.telephone || '').replace(/[^0-9]/g, ''); $('destEmail').value = c.email || ''; }
  $('msgLangue').addEventListener('change', charge); if ($('destContact')) { $('destContact').addEventListener('change', dest); }
  charge(); dest();
  function canal(c) { var e = $('canalEnvoi'); if (e) e.value = c; }
  $('btnWa').addEventListener('click', function () {
    canal('whatsapp');
    var tel = $('destTel').value.replace(/[^0-9]/g, '');
    window.open('https://wa.me/' + tel + '?text=' + encodeURIComponent($('corps').value), '_blank');
  });
  $('btnMail').addEventListener('click', function () {
    canal('email');
    var to = $('destEmail').value.trim(), su = $('sujet').value, bo = $('corps').value, e = encodeURIComponent, u;
    if (mess === 'gmail') { u = 'https://mail.google.com/mail/?view=cm&fs=1&to=' + e(to) + '&su=' + e(su) + '&body=' + e(bo); }
    else if (mess === 'outlook') { u = 'https://outlook.live.com/mail/0/deeplink/compose?to=' + e(to) + '&subject=' + e(su) + '&body=' + e(bo); }
    else { window.location.href = 'mailto:' + e(to) + '?subject=' + e(su) + '&body=' + e(bo); return; }
    window.open(u, '_blank');
  });
  $('btnCopie').addEventListener('click', function () {
    $('corps').select();
    try { navigator.clipboard.writeText($('corps').value); } catch (e) { document.execCommand('copy'); }
    this.textContent = 'Message copié'; canal('autre');
  });
})();
</script>
