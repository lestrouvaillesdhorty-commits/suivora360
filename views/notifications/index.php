<?php
use App\Core\View;
?>
<div style="display:flex;justify-content:space-between;align-items:center">
  <h1>Notifications</h1>
  <?php if (!empty($notifications)): ?>
  <form method="post" action="/index.php?r=notifications/tout-marquer-lu">
    <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
    <button type="submit" class="btn btn-sm btn-secondary">Tout marquer comme lu</button>
  </form>
  <?php endif; ?>
</div>
<div class="subtitle">Mouvements importants qui vous concernent (assignation à un dossier, retrait, etc.).</div>

<div class="card" id="cartePush" style="margin-bottom:12px">
  <strong>Notifications sur ce téléphone</strong>
  <div style="font-size:13px;color:#555;margin:4px 0 8px">Comme les autres applications : l'alerte s'affiche sur l'écran du téléphone, même quand Suivora360 est fermé. À activer une fois sur chaque appareil (téléphone, ordinateur).</div>
  <div id="pushAide" style="font-size:13px;color:#8a5a00;margin-bottom:8px;display:none"></div>
  <button type="button" class="btn btn-sm" id="btnPush">Activer sur cet appareil</button>
  <button type="button" class="btn btn-sm btn-secondary" id="btnPushTest" style="display:none">Envoyer un test</button>
  <span id="etatPush" style="font-size:13px;margin-left:8px"></span>
  <div style="font-size:12px;color:#666;margin-top:10px;border-top:1px solid #eee;padding-top:8px;line-height:1.7">
    <strong>État du système</strong><br>
    <?= !empty($diag['push']) ? '✓' : '✗' ?> Envoi vers les téléphones <?= !empty($diag['push']) ? 'disponible' : 'indisponible sur ce serveur' ?><br>
    <?= $diag['appareils'] > 0 ? '✓' : '✗' ?> Appareils activés pour vous : <?= (int) $diag['appareils'] ?><br>
    <?= $diag['mail'] ? '✓' : '✗' ?> E-mails d'alerte <?= $diag['mail'] ? 'configurés' : 'non configurés (adresse d\'expéditeur manquante dans .env)' ?>
    <?php if ($diag['mail']): ?>
      <form method="post" action="/index.php?r=push/test-email" style="display:inline"><input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>"><button type="submit" class="btn btn-sm btn-secondary" style="padding:1px 8px;margin-left:6px">M'envoyer un e-mail de test</button></form>
    <?php endif; ?><br>
    <?php if ($diag['cron']): $h = (time() - $diag['cron']) / 3600; ?>
      <?= $h < 30 ? '✓' : '⚠' ?> Rappels automatiques : dernier passage le <?= date('d/m/Y à H:i', $diag['cron']) ?><?= $h >= 30 ? ' (plus de 24 h : vérifiez la tâche planifiée IONOS)' : '' ?>
    <?php else: ?>
      ✗ Rappels automatiques jamais exécutés : la tâche planifiée IONOS n'est pas encore active (sans elle, aucun rappel ne part tant que personne n'ouvre l'application).
    <?php endif; ?>
  </div>
</div>
<script>
(function () {
  var CSRF = <?= json_encode((string) $csrfToken) ?>;
  var b = document.getElementById('btnPush'), t = document.getElementById('btnPushTest'), e = document.getElementById('etatPush'), aide = document.getElementById('pushAide');
  var ok = ('serviceWorker' in navigator) && ('PushManager' in window) && ('Notification' in window);
  var ios = /iphone|ipad|ipod/i.test(navigator.userAgent);
  var installee = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;
  if (!ok) {
    b.style.display = 'none';
    aide.style.display = 'block';
    aide.textContent = ios && !installee
      ? "Sur iPhone : ouvrez Suivora360 dans Safari, touchez Partager puis « Sur l'écran d'accueil », ouvrez l'application depuis cette icône, puis revenez ici."
      : "Ce navigateur ne permet pas les notifications sur l'écran. Utilisez Chrome (Android / ordinateur) ou Safari 16.4+ avec l'application ajoutée à l'écran d'accueil (iPhone).";
    return;
  }
  function u8(base64) {
    var p = '='.repeat((4 - base64.length % 4) % 4), s = (base64 + p).replace(/-/g, '+').replace(/_/g, '/'), r = atob(s), o = new Uint8Array(r.length);
    for (var i = 0; i < r.length; i++) o[i] = r.charCodeAt(i);
    return o;
  }
  function post(url, body) {
    body.csrf_token = CSRF;
    return fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)}).then(function (r) { return r.json(); });
  }
  function reg() { return navigator.serviceWorker.register('/sw.js').then(function () { return navigator.serviceWorker.ready; }); }
  function maj() {
    reg().then(function (r) { return r.pushManager.getSubscription(); }).then(function (s) {
      b.textContent = s ? 'Désactiver sur cet appareil' : 'Activer sur cet appareil';
      t.style.display = s ? 'inline-block' : 'none';
      e.textContent = s ? '✓ Activé sur cet appareil' : (Notification.permission === 'denied' ? 'Bloqué dans les réglages du navigateur : autorisez les notifications pour ce site.' : '');
    }).catch(function () {});
  }
  b.addEventListener('click', function () {
    b.disabled = true; e.textContent = '';
    reg().then(function (r) {
      return r.pushManager.getSubscription().then(function (s) {
        if (s) {
          return post('/index.php?r=push/desabonner', {endpoint: s.endpoint}).then(function () { return s.unsubscribe(); });
        }
        return Notification.requestPermission().then(function (p) {
          if (p !== 'granted') { throw new Error('Autorisation refusée : touchez « Autoriser » quand le navigateur le demande.'); }
          return fetch('/index.php?r=push/cle', {credentials: 'same-origin'}).then(function (x) { return x.json(); }).then(function (k) {
            if (!k.cle) { throw new Error("L'envoi de notifications n'est pas disponible sur ce serveur."); }
            return r.pushManager.subscribe({userVisibleOnly: true, applicationServerKey: u8(k.cle)});
          }).then(function (sub) {
            var j = sub.toJSON();
            return post('/index.php?r=push/abonner', {endpoint: sub.endpoint, p256dh: j.keys.p256dh, auth: j.keys.auth});
          }).then(function (res) { if (!res.ok) { throw new Error(res.erreur || 'Échec'); } });
        });
      });
    }).then(function () { maj(); }).catch(function (err) { e.textContent = '✗ ' + err.message; }).then(function () { b.disabled = false; });
  });
  t.addEventListener('click', function () {
    t.disabled = true; e.textContent = 'Envoi du test…';
    post('/index.php?r=push/test', {}).then(function (r) {
      e.textContent = r.ok ? '✓ Test envoyé : la notification doit apparaître sur votre écran dans quelques secondes.' : '✗ ' + (r.erreur || 'Échec');
    }).catch(function () { e.textContent = '✗ Échec de la requête.'; }).then(function () { t.disabled = false; });
  });
  maj();
})();
</script>
<div class="card" id="carteAlertes" style="margin-bottom:12px">
  <strong>Alertes sonores et à l'écran</strong>
  <div style="font-size:13px;color:#555;margin:4px 0 8px">Un son et une notification s'affichent quand une nouvelle alerte arrive (tâche en retard, échéance proche…), tant que Suivora360 est ouvert sur cet appareil. À activer sur chaque appareil (ordinateur, téléphone).</div>
  <button type="button" class="btn btn-sm" id="btnAlertes">Activer les alertes</button>
  <span id="etatAlertes" style="font-size:13px;margin-left:8px"></span>
  <div style="font-size:12px;color:#888;margin-top:8px">Par e-mail : les rappels sont aussi envoyés par e-mail à votre adresse de connexion lorsque l'envoi d'e-mails est activé sur cette installation.</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var b = document.getElementById('btnAlertes'), e = document.getElementById('etatAlertes'), A = window.suivoraAlertes;
  if (!A) { document.getElementById('carteAlertes').style.display = 'none'; return; }
  function maj() {
    var on = A.actif();
    b.textContent = on ? 'Désactiver les alertes' : 'Activer les alertes';
    var p = A.permission();
    e.textContent = on ? ('✓ Son activé' + (p === 'granted' ? ' + notifications à l\'écran' : (p === 'denied' ? ' (notifications à l\'écran bloquées dans le navigateur)' : ''))) : '';
  }
  b.addEventListener('click', function () { if (A.actif()) { A.desactiver(); } else { A.activer(); } setTimeout(maj, 400); });
  maj();
});
</script>
<div class="card">
  <?php if (empty($notifications)): ?>
    <div class="empty-state">Aucune notification pour le moment.</div>
  <?php else: ?>
    <?php foreach ($notifications as $n): ?>
      <form method="post" action="/index.php?r=notifications/<?= $n['id'] ?>/lue" style="margin:0">
        <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
        <button type="submit" class="notif-row-btn" style="width:100%;text-align:left;background:<?= $n['lu'] ? 'transparent' : '#f5f7ff' ?>;border:none;border-bottom:1px solid #eef0f4;padding:12px 4px;cursor:pointer;display:flex;justify-content:space-between;align-items:flex-start;gap:12px">
          <span>
            <span style="display:block">
              <?php if (!$n['lu']): ?><span class="badge badge-blue" style="margin-right:6px">Nouveau</span><?php endif; ?>
              <strong><?= View::e($n['titre']) ?></strong>
            </span>
            <?php if (!empty($n['message'])): ?><span style="display:block;color:#666;font-size:13px;margin-top:4px"><?= View::e($n['message']) ?></span><?php endif; ?>
          </span>
          <span class="label" style="white-space:nowrap"><?= date('d/m/Y H:i', strtotime($n['created_at'])) ?></span>
        </button>
      </form>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
