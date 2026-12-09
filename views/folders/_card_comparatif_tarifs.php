<?php
use App\Core\View;
use App\Core\Auth;
use App\Models\Expedition;
use App\Models\TransitaireTarif;
// Parcours transport : petit colis (tarif connu des fiches transitaires, comparé automatiquement)
// ou volumineux (devis à demander au transitaire).
$trListe = TransitaireTarif::transitaires(Auth::user());
$trTarifs = TransitaireTarif::pourFormulaire(array_column($trListe, 'id'));
$trDest = (string) ($dossier['tr_destination'] ?? '') !== '' ? (string) $dossier['tr_destination'] : trim((string) ($demande['lieu_livraison'] ?? ''));
$qA = ['kg' => 0.0, 'm3' => 0.0, 'colis' => 0.0];
foreach (!empty($demande['id']) ? \App\Models\DemandeArticle::forDemande((int) $demande['id']) : [] as $ar) {
    if (strtolower((string) ($ar['unite'] ?? '')) === 'kg') { $qA['kg'] += (float) ($ar['quantite'] ?? 0); }
    $qA['m3'] += (float) ($ar['volume_m3'] ?? 0); $qA['colis'] += (float) ($ar['colis'] ?? 0);
}
$qA = array_map(fn($v) => $v > 0 ? rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.') : '', $qA);
$margeDef = (float) (\App\Models\Parametres::forFiliale((int) $dossier['filiale_id'])['marge_defaut_pourcentage'] ?? 0);
$noms = array_column($trListe, 'nom', 'id');
$devs = array_column($trListe, 'devise', 'id');
?>
<div class="ex-transport" id="offre-tarif">
  <div class="ex-tr-titre"><b>Transport : quel type d'envoi ?</b></div>
  <div class="tr-choix">
    <button type="button" class="tr-opt on" id="optColis"><b>Petit colis</b><span>Tarif du transitaire déjà connu : comparaison automatique</span></button>
    <button type="button" class="tr-opt" id="optVolume"><b>Volumineux</b><span>Devis à demander au transitaire (maritime, aérien)</span></button>
  </div>

  <div id="paneColis">
  <?php if (!$trListe): ?>
    <div class="empty-state">Aucun transitaire avec des tarifs n'est enregistré. Ajoutez-en un dans la fiche d'un partenaire de type « Transitaire ».</div>
  <?php else: ?>
  <form method="post" action="/index.php?r=dossiers/<?= (int) $dossier['id'] ?>/offre-depuis-tarif" id="formTransport">
    <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
    <input type="hidden" name="tr_transitaire_id" id="trT"><input type="hidden" name="tr_mode" id="trM"><input type="hidden" name="tr_quantite" id="trQ"><input type="hidden" name="tr_montant_force" id="trForce"><input type="hidden" name="tr_remise_pct" value="0">
    <div class="ex-tr-grid">
      <div><label>Marchandise</label><select name="tr_famille" id="trF"><?php foreach (Expedition::MARCHANDISES as $k => $lb): ?><option value="<?= $k ?>" <?= ($dossier['tr_famille'] ?? 'alimentaire') === $k ? 'selected' : '' ?>><?= View::e($lb) ?></option><?php endforeach; ?></select></div>
      <div><label>Destination</label><input type="text" name="tr_destination" id="trD" value="<?= View::e($trDest) ?>" maxlength="120"></div>
      <div><label>Poids (kg)</label><input type="text" inputmode="decimal" id="qKg" value="<?= View::e($qA['kg']) ?>"></div>
      <div><label>Volume (m³)</label><input type="text" inputmode="decimal" id="qM3" value="<?= View::e($qA['m3']) ?>"></div>
      <div><label>Colis</label><input type="text" inputmode="decimal" id="qColis" value="<?= View::e($qA['colis']) ?>"></div>
      <div><label>Valises de 23 kg</label><input type="text" inputmode="decimal" id="qV23" value=""></div>
      <div><label>Valises de 32 kg</label><input type="text" inputmode="decimal" id="qV32" value=""></div>
    </div>
    <div class="hint" style="margin:6px 0 8px">Renseignez ce que vous envoyez : chaque transitaire est calculé selon son unité (au m³, au kilo, par colis ou par valise de 23 ou 32 kg).</div>
    <div class="table-scroll"><table class="dtable" id="trTable"><thead><tr><th>Transitaire</th><th>Mode</th><th>Tarif de sa fiche</th><th>Achat (modifiable)</th><?php if ($margeDef > 0): ?><th class="num">Vente estimée</th><?php endif; ?><th></th></tr></thead><tbody></tbody></table></div>
    <div class="hint" id="trVide" style="display:none;margin-top:8px"></div>
    <div class="sy-s" style="margin-top:8px">Le montant d'achat se calcule seul d'après le tarif du transitaire ; en cas d'exception (prix négocié), modifiez-le avant de cliquer sur « Choisir ».<?php if ($margeDef > 0): ?> La vente estimée applique votre marge par défaut de <?= rtrim(rtrim(number_format($margeDef, 2, ',', ''), '0'), ',') ?> % ; elle se règle ensuite dans la cotation client.<?php endif; ?> « Choisir » crée l'offre du transitaire avec ce montant et la retient pour le dossier ; vous faites ensuite la cotation client. Pas de consultation à envoyer.</div>
  </form>
  <script>
  (function () {
    var MARGE = <?= json_encode($margeDef) ?>, T = <?= json_encode($trTarifs) ?>, N = <?= json_encode($noms) ?>, D = <?= json_encode($devs) ?>;
    var MO = <?= json_encode(Expedition::MODES, JSON_UNESCAPED_UNICODE) ?>;
    var UP = {m3: 'au m³', kg: 'au kilo', colis: 'par colis', valise23: 'par valise de 23 kg', valise32: 'par valise de 32 kg', valise: 'par valise', palette: 'par palette'};
    var $ = function (i) { return document.getElementById(i); };
    var num = function (v) { var n = parseFloat(String(v).replace(/\s/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; };
    var fmt = function (n) { return n.toLocaleString('fr-FR', {minimumFractionDigits: 2, maximumFractionDigits: 2}); };
    var derniere = null;
    function calc() {
      var d = $('trD').value.trim().toLowerCase(), f = $('trF').value, Q = {kg: num($('qKg').value), m3: num($('qM3').value), colis: num($('qColis').value), valise23: num($('qV23').value), valise32: num($('qV32').value), valise: num($('qV23').value) + num($('qV32').value), palette: 0};
      var rows = [], manque = 0, best = {};
      Object.keys(T).forEach(function (tid) {
        var par = {};
        T[tid].forEach(function (r) {
          if (r.f !== f) { return; }
          var k = r.mo;
          if (r.d === d) { par[k] = r; } else if (r.d === '' && !par[k]) { par[k] = r; }
        });
        Object.keys(par).forEach(function (mo) {
          var r = par[mo], q = Q[r.u] || 0;
          if (q <= 0) { manque++; return; }
          rows.push({tid: tid, mo: mo, r: r, q: q, tot: Math.round(r.m * q * 100) / 100});
        });
      });
      rows.sort(function (a, b) { return a.tot - b.tot; });
      var sig = JSON.stringify(rows.map(function (x) { return [x.tid, x.mo, x.q, x.tot]; })) + rows.length;
      var tb = $('trTable').querySelector('tbody');
      if (sig !== derniere) { derniere = sig; tb.innerHTML = '';
      rows.forEach(function (x, i) {
        var tr = document.createElement('tr'); if (i === 0) { tr.className = 'tr-best'; }
        var c1 = document.createElement('td'); c1.textContent = N[x.tid]; if (i === 0 && rows.length > 1) { var b = document.createElement('span'); b.className = 'tr-bd'; b.textContent = 'Moins cher'; c1.appendChild(b); }
        var c2 = document.createElement('td'); c2.textContent = MO[x.mo] || x.mo;
        var c3 = document.createElement('td'); c3.textContent = fmt(x.r.m) + ' ' + (D[x.tid] || '') + ' ' + UP[x.r.u] + ' × ' + x.q.toLocaleString('fr-FR');
        var c4 = document.createElement('td'); var inp = document.createElement('input'); inp.type = 'text'; inp.inputMode = 'decimal'; inp.value = x.tot.toFixed(2).replace('.', ','); inp.style.width = '96px'; inp.setAttribute('aria-label', 'Montant d\'achat'); c4.appendChild(inp); c4.appendChild(document.createTextNode(' ' + (D[x.tid] || '')));
        var cV = null; if (MARGE > 0) { cV = document.createElement('td'); cV.className = 'num'; }
        function vente() { if (cV) { cV.textContent = fmt(num(inp.value) * (1 + MARGE / 100)) + ' ' + (D[x.tid] || ''); } }
        inp.addEventListener('input', vente); vente();
        var c5 = document.createElement('td'); var bt = document.createElement('button'); bt.type = 'button'; bt.className = 'btn btn-sm'; bt.textContent = 'Choisir';
        bt.addEventListener('click', function () { $('trT').value = x.tid; $('trM').value = x.mo; $('trQ').value = x.q; var m = num(inp.value); $('trForce').value = (m > 0 && Math.abs(m - x.tot) > 0.004) ? m : ''; $('formTransport').submit(); });
        c5.appendChild(bt); [c1, c2, c3, c4, cV, c5].forEach(function (c) { if (c) { tr.appendChild(c); } }); tb.appendChild(tr);
      }); }
      var v = $('trVide');
      if (!rows.length) { v.style.display = ''; v.textContent = manque ? 'Indiquez le poids, le volume, le nombre de colis ou de valises pour calculer les prix.' : 'Aucun transitaire n\'a de tarif pour cette marchandise et cette destination. Ajoutez ses tarifs dans sa fiche, ou demandez un devis (« Volumineux »).'; }
      else { v.style.display = manque ? '' : 'none'; v.textContent = manque ? manque + ' tarif(s) non calculé(s) : unité non renseignée ci-dessus.' : ''; }
    }
    ['trF', 'trD', 'qKg', 'qM3', 'qColis', 'qV23', 'qV32'].forEach(function (i) { $(i).addEventListener('input', calc); $(i).addEventListener('change', calc); });
    calc();
  })();
  </script>
  <?php endif; ?>
  </div>

  <div id="paneVolume" style="display:none">
    <div class="hint" style="margin:0 0 10px">Pour un envoi volumineux, demandez un devis à un ou plusieurs transitaires (maritime, aérien…), puis saisissez les devis reçus : vous les comparerez ensuite.</div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a href="/index.php?r=dossiers/<?= (int) $dossier['id'] ?>/consultations/nouvelle" class="btn">Demander un devis à un transitaire</a>
      <a href="/index.php?r=dossiers/<?= (int) $dossier['id'] ?>/offres/manuelle" class="btn btn-secondary">Saisir un devis déjà reçu</a>
    </div>
  </div>
  <script>
  (function () {
    var a = document.getElementById('optColis'), b = document.getElementById('optVolume'), p1 = document.getElementById('paneColis'), p2 = document.getElementById('paneVolume');
    function sel(c) { a.classList.toggle('on', c); b.classList.toggle('on', !c); p1.style.display = c ? '' : 'none'; p2.style.display = c ? 'none' : ''; }
    a.addEventListener('click', function () { sel(true); }); b.addEventListener('click', function () { sel(false); });
  })();
  </script>
</div>
