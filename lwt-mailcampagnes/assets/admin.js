// Mailcampagnes: bevestigingen, variabelen kopiëren, voortgang van een lopende campagne.
(function () {
  'use strict';

  // Bevestiging voor knoppen met data-bevestig.
  document.addEventListener('click', function (e) {
    var knop = e.target.closest('[data-bevestig]');
    if (knop && !window.confirm(knop.getAttribute('data-bevestig'))) {
      e.preventDefault();
      e.stopPropagation();
    }
  }, true);

  // Variabele kopiëren.
  document.addEventListener('click', function (e) {
    var code = e.target.closest('.lwt-mc-kopieer');
    if (!code || !navigator.clipboard) return;
    navigator.clipboard.writeText(code.textContent).then(function () {
      code.classList.add('gekopieerd');
      setTimeout(function () { code.classList.remove('gekopieerd'); }, 900);
    });
  });

  // Voortgang: elke 15 s, zolang de campagne loopt. Elke oproep doet ook een verzendronde.
  var wrap = document.querySelector('.lwt-mc[data-campagne]');
  if (!wrap || !window.lwtMc) return;
  var status = wrap.getAttribute('data-status');
  if (status !== 'BEZIG' && status !== 'GEPAUZEERD') return;

  function zet(id, waarde) {
    var el = document.getElementById(id);
    if (el) el.textContent = waarde;
  }

  function ophalen() {
    var data = new FormData();
    data.append('action', 'lwt_mc_voortgang');
    data.append('_ajax_nonce', lwtMc.nonce);
    data.append('id', wrap.getAttribute('data-campagne'));
    fetch(lwtMc.ajax, { method: 'POST', body: data, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        if (!r || !r.success) return;
        var d = r.data;
        if (d.status !== status) { window.location.reload(); return; }
        zet('lwt-mc-n-totaal', d.totaal);
        zet('lwt-mc-n-verzonden', d.verzonden);
        zet('lwt-mc-n-mislukt', d.mislukt);
        zet('lwt-mc-n-overgeslagen', d.overgeslagen);
        zet('lwt-mc-n-geopend', d.geopend);
        zet('lwt-mc-n-geklikt', d.geklikt);
        zet('lwt-mc-n-afgemeld', d.afgemeld);
        zet('lwt-mc-rest', d.rest);
        var balk = document.getElementById('lwt-mc-balk');
        if (balk) balk.style.width = d.klaar + '%';
      })
      .catch(function () {})
      .then(function () { setTimeout(ophalen, 15000); });
  }
  setTimeout(ophalen, 3000);
})();
