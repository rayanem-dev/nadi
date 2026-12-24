(function () {
  'use strict';
  var lang = document.documentElement.lang || 'fr';
  function cookie(l) { document.cookie = 'nadi_lang=' + l + ';path=/;max-age=31536000;SameSite=Lax' + (location.protocol === 'https:' ? ';Secure' : ''); }
  // La langue affichée vient du serveur : basdepage s'aligne sur elle, puis un changement recharge la page.
  try { localStorage.setItem('nadi-lang', lang); } catch (e) { /* ignore */ }
  var version = document.body.getAttribute('data-version');
  window.BasDePage.monter({
    nom: 'Nadi', version: version, comparer: { urlSite: 'version.json' },
    copyright: '© 2026 JawlaDev — ' + { fr: 'Tous droits réservés', en: 'All rights reserved', ar: 'جميع الحقوق محفوظة' }[lang],
    copyrightLien: { texte: 'JawlaDev', href: 'https://jawladev.com' },
    langues: [['fr', 'Français'], ['ar', 'العربية'], ['en', 'English']], langue: lang, cle: 'nadi',
    surLangue: function (l) { if (l !== lang) { cookie(l); location.reload(); } }
  });
  window.BoutonInstaller.monter({ cible: '#installer', icone: 'icon-192.png', langue: lang, serviceWorker: 'sw.js' });
  window.ThemeDynamique.monter({ langue: lang, mode: document.body.getAttribute('data-ecran'), entete: 'header' });
  window.Naim.monter({ app: 'nadi', nomApp: 'Nadi' });
  document.addEventListener('click', function (e) { if (e.target.closest('[data-imprimer]')) window.print(); });
}());
