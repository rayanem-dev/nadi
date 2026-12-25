// Parcours complet, préparé et lancé par tests/tout.sh.
const { chromium } = require('playwright');
const base = process.env.NADI_URL || 'http://127.0.0.1:8089/index.php';
const captures = process.env.CAPTURES;
const erreurs = [];
const exiger = (cond, quoi) => { if (!cond) erreurs.push(quoi); };

// Aucun élément fixe ou collant ne doit en recouvrir un autre, et la page ne défile pas en largeur.
async function mesurer(page, ou) {
  const p = await page.evaluate(() => {
    const els = [...document.querySelectorAll('body *')].filter(e => ['fixed', 'sticky'].includes(getComputedStyle(e).position) && e.getClientRects().length);
    // Le décor des fêtes (pointer-events:none) ne gêne aucun clic : il n'est pas mesuré.
    const r = els.filter(e => getComputedStyle(e).pointerEvents !== 'none').map(e => [e.id || String(e.className) || e.tagName, e.getBoundingClientRect()]).filter(([, b]) => b.width && b.height);
    const n = [];
    r.forEach(([na, a], i) => r.slice(i + 1).forEach(([nb, b]) => { if (a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom) n.push(na + ' / ' + nb); }));
    return { n, large: document.documentElement.scrollWidth - document.documentElement.clientWidth };
  });
  exiger(p.n.length === 0, `${ou} : recouvrement ${p.n.join(', ')}`);
  exiger(p.large <= 1, `${ou} : défile en largeur de ${p.large}px`);
  // Accessibilité (facultatif) : NADI_AXE=/chemin/vers/axe.min.js. Les briques copiées de lib sont exclues.
  if (process.env.NADI_AXE) {
    await page.evaluate(require('fs').readFileSync(process.env.NADI_AXE, 'utf8'));
    const v = await page.evaluate(async () => (await window.axe.run({ exclude: [['#pied'], ['.bdp-foot'], ['.bdp-prefs'], ['#installer'], ['[class^="td-"]'], ['[class*="naim"]']] },
      { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => `${x.id} (${x.nodes.slice(0, 2).map(n => n.target.join(' ')).join(' ; ')})`));
    v.forEach(x => erreurs.push(`accessibilité ${x} [${ou.split(' ')[0]}]`));
  }
}

(async () => {
  const nav = await chromium.launch();
  const ctx = await nav.newContext({ viewport: { width: 390, height: 844 } });
  const page = await ctx.newPage();
  page.on('pageerror', e => erreurs.push('JS : ' + e.message));
  await ctx.route('https://naim.jawladev.com/**', r => r.abort());
  page.on('console', m => m.type() === 'error' && !m.text().includes('ERR_FAILED') && erreurs.push('console : ' + m.text()));
  page.on('response', r => r.status() >= 400 && erreurs.push(r.status() + ' ' + r.url()));
  const clic = sel => Promise.all([page.waitForNavigation(), page.click(sel)]);
  const voir = async p => { await page.goto(`${base}?p=${p}`); };

  await voir('accueil');
  await mesurer(page, 'connexion');
  await page.fill('[name=club]', 'essai');
  await page.fill('[name=identifiant]', 'gerant');
  await page.fill('[name=passe]', 'motdepasse1');
  await clic('main button');
  exiger(await page.locator('nav a').count() === 9, 'menu du gérant');

  await voir('formules');
  await page.fill('[name=nom]', 'Mensuel'); await page.fill('[name=jours]', '30'); await page.fill('[name=prix]', '3000');
  await clic('.grille button');
  await voir('adherents');
  await page.fill('.grille [name=nom]', '<b>Exemple</b>'); await page.fill('.grille [name=prenom]', 'Adhérent'); await page.fill('[name=telephone]', '0500 00 00 00');
  await clic('.grille button');
  const fiche = page.url();
  exiger((await page.textContent('h1')).includes('<b>Exemple</b>'), 'nom échappé');
  await clic('text=Abonner ou renouveler >> nth=-1');
  await page.fill('[name=montant]', '1000');
  await clic('text=Encaisser >> nth=-1');
  exiger((await page.textContent('.recu')).includes('00001'), 'reçu numéro 1');
  if (captures) await page.screenshot({ path: captures + '/recu.png', fullPage: true });
  await page.goto(fiche);
  exiger(await page.locator('.qr img').count() === 1, 'QR affiché');
  const jeton = await page.getAttribute('.qr', 'data-qr');
  const lienMoi = await page.getAttribute('.qrcarte a', 'href');
  if (captures) await page.screenshot({ path: captures + '/fiche.png', fullPage: true });

  await voir('scanner');
  await page.fill('[name=jeton]', jeton);
  await clic('#entree button');
  exiger(await page.locator('.verdict.orange').count() === 1, 'entrée avec reste à payer : orange');
  if (captures) await page.screenshot({ path: captures + '/entree.png' });
  await page.fill('[name=jeton]', 'inconnu');
  await clic('#entree button');
  exiger(await page.locator('.verdict.rouge').count() === 1, 'carte inconnue : rouge');

  // Lecture par la caméra : Chromium reçoit une image de la carte QR à la place d'une vraie caméra.
  {
    await page.goto(fiche);
    const image = await page.evaluate(() => {
      const img = document.querySelector('.qr img'), w = 640, h = 480, c = document.createElement('canvas');
      c.width = w; c.height = h;
      const x = c.getContext('2d');
      x.fillStyle = '#fff'; x.fillRect(0, 0, w, h); x.imageSmoothingEnabled = false; x.drawImage(img, 120, 40, 400, 400);
      const d = x.getImageData(0, 0, w, h).data, y = new Array(w * h);
      for (let i = 0; i < y.length; i++) y[i] = d[i * 4] > 128 ? 235 : 16;
      return { w, h, y };
    });
    const trame = Buffer.concat([Buffer.from('FRAME\n'), Buffer.from(image.y), Buffer.alloc(image.w * image.h / 2, 128)]);
    const video = require('path').join(require('os').tmpdir(), 'nadi-camera.y4m');
    require('fs').writeFileSync(video, Buffer.concat([Buffer.from(`YUV4MPEG2 W${image.w} H${image.h} F10:1 Ip A1:1 C420jpeg\n`), ...Array(20).fill(trame)]));
    const nav2 = await chromium.launch({ args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', `--use-file-for-fake-video-capture=${video}`] });
    const c2 = await nav2.newContext({ permissions: ['camera'] });
    await c2.addCookies(await ctx.cookies());
    await c2.route('https://naim.jawladev.com/**', r => r.abort());
    const p2 = await c2.newPage();
    p2.on('pageerror', e => erreurs.push('JS caméra : ' + e.message));
    await p2.goto(`${base}?p=scanner`);
    await p2.click('#camera');
    await p2.waitForSelector('.verdict', { timeout: 15000 }).catch(() => erreurs.push('la caméra n’a pas lu la carte'));
    exiger((await p2.textContent('main')).includes('Exemple'), 'carte reconnue par la caméra');
    await nav2.close();
    require('fs').unlinkSync(video);
  }

  await voir('reglages');
  await page.fill('.grille [name=nom]', 'Accueil'); await page.fill('[name=identifiant]', 'accueil'); await page.fill('[name=passe]', 'motdepasse2');
  await clic('form:has([name=passe]) button');

  // Coach, cours du jour, inscription par l'accueil.
  await voir('reglages');
  await page.fill('.grille [name=nom]', 'Coach'); await page.fill('[name=identifiant]', 'coach'); await page.fill('[name=passe]', 'motdepasse3'); await page.selectOption('[name=role]', 'coach');
  await clic('form:has([name=passe]) button');
  await voir('planning');
  await page.click('summary:has-text("Nouveau coach")');
  await page.fill('details[open] [name=nom]', 'Coach Exemple'); await page.fill('[name=tarif]', '500'); await page.selectOption('[name=compte]', { label: 'Coach' });
  await clic('details[open] button');
  await page.click('summary:has-text("Nouveau cours")');
  const jourAlger = String(new Date(new Date().toLocaleString('en-US', { timeZone: 'Africa/Algiers' })).getDay());
  await page.fill('details[open] [name=nom]', 'Cours Exemple'); await page.selectOption('[name=jour]', jourAlger); await page.fill('[name=debut]', '23:00'); await page.fill('[name=places]', '10');
  await clic('details[open] button');
  await page.click('summary:has-text("Nouveau cours")');
  await page.fill('details[open] [name=nom]', 'Doublon'); await page.selectOption('[name=jour]', jourAlger); await page.fill('[name=debut]', '23:00'); await page.fill('[name=places]', '10');
  await clic('details[open] button');
  exiger((await page.textContent('.msg')).includes('déjà un cours'), 'doublon de coach refusé');
  await clic('a:has-text("Cours Exemple") >> nth=0');
  const seance = page.url();
  await clic('text=Inscrire');
  exiger(await page.locator('.appel li').count() === 1, 'inscription à la séance');
  await mesurer(page, 'séance');

  const pages = ['accueil', 'scanner', 'adherents', 'caisse', 'planning', 'rappels', 'stats', 'formules', 'reglages'];
  for (const langue of ['fr', 'ar', 'en']) {
    for (const theme of ['light', 'dark']) {
      await ctx.addCookies([{ name: 'nadi_lang', value: langue, url: base }]);
      await page.evaluate(t => localStorage.setItem('nadi-theme', t), theme);
      for (const l of [390, 1200]) {
        await page.setViewportSize({ width: l, height: 844 });
        for (const p of pages) {
          await voir(p);
          exiger(await page.getAttribute('html', 'lang') === langue, `${p} : langue ${langue}`);
          await mesurer(page, `${p} ${langue} ${theme} ${l}`);
        }
        await page.goto(fiche); await mesurer(page, `fiche ${langue} ${theme} ${l}`);
      }
      if (captures && theme === 'light' && langue !== 'en') { await page.setViewportSize({ width: 390, height: 844 }); await voir('accueil'); await page.screenshot({ path: `${captures}/accueil-${langue}.png`, fullPage: true }); }
    }
  }
  await ctx.addCookies([{ name: 'nadi_lang', value: 'fr', url: base }]);
  await page.setViewportSize({ width: 390, height: 844 });

  await voir('rappels');
  exiger((await page.getAttribute('table a[href^="https://wa.me/"]', 'href') || '').length > 20 || await page.locator('table').count() === 0, 'lien WhatsApp');
  await voir('stats');
  const csv = await Promise.all([page.waitForEvent('download'), page.click('text=Exporter les reçus (CSV)')]);
  exiger(csv[0].suggestedFilename().endsWith('.csv'), 'export CSV');
  if (captures) await page.screenshot({ path: captures + '/stats.png', fullPage: true });

  const connecterSimple = async (ident, passe) => {
    await voir('accueil');
    await page.fill('[name=club]', 'essai'); await page.fill('[name=identifiant]', ident); await page.fill('[name=passe]', passe);
    await clic('main button');
  };
  await voir('accueil');
  await clic('header .sortie button');
  await page.fill('[name=club]', 'essai'); await page.fill('[name=identifiant]', 'accueil'); await page.fill('[name=passe]', 'motdepasse2');
  await clic('main button');
  exiger(await page.locator('nav a').count() === 6, 'menu de l’accueil');
  await voir('reglages');
  exiger(await page.locator('[name=passe]').count() === 0, 'réglages interdits à l’accueil');
  for (const p of pages.slice(0, 6)) { await voir(p); await mesurer(page, `accueil/${p}`); }
  await clic('header .sortie button');

  await connecterSimple('coach', 'motdepasse3');
  exiger(await page.locator('nav a').count() === 1, 'menu du coach');
  for (const p of ['adherents', 'caisse', 'reglages', 'accueil']) { await voir(p); exiger((await page.textContent('h1')).trim() === 'Cours', 'coach limité : ' + p); }
  await page.goto(seance);
  await page.check('.appel input');
  await clic('text=Valider l’appel');
  exiger((await page.textContent('main')).includes('Faite'), 'appel validé');
  if (captures) await page.screenshot({ path: captures + '/seance.png', fullPage: true });
  await voir('planning');
  exiger((await page.textContent('main')).includes('500 DA'), 'commission du coach');
  if (captures) await page.screenshot({ path: captures + '/planning.png', fullPage: true });
  await clic('header .sortie button');

  await page.goto(new URL(lienMoi, base).href);
  exiger(await page.locator('.qr img').count() === 1, 'page adhérent');
  exiger(await page.locator('nav').count() === 0, 'page adhérent sans menu');
  await mesurer(page, 'page adhérent');

  // Sauvegarde puis restauration depuis les réglages.
  const connecter = async (club, ident, passe) => {
    await voir('accueil');
    await page.fill('[name=club]', club); await page.fill('[name=identifiant]', ident); await page.fill('[name=passe]', passe);
    await clic('main button');
  };
  await page.goto(base);
  await connecter('essai', 'gerant', 'motdepasse1');
  await voir('reglages');
  await clic('text=Sauvegarder maintenant');
  await page.click('summary:has-text("Restaurer")');
  await page.fill('[name=confirme]', "Salle d'essai");
  await clic('button.danger');
  exiger(await page.locator('.msg.ok').count() === 1, 'restauration depuis les réglages');
  const dl = await Promise.all([page.waitForEvent('download'), page.click('text=Télécharger >> nth=0')]);
  exiger(dl[0].suggestedFilename().endsWith('.sbk'), 'téléchargement');
  await mesurer(page, 'réglages avec sauvegardes');
  await clic('header .sortie button');

  // Démonstration.
  await connecter('demo', 'demo', 'demo');
  exiger((await page.textContent('header')).includes('Société Démo'), 'connexion démo');
  await voir('reglages');
  exiger(!(await page.textContent('main')).includes('Sauvegarder maintenant'), 'pas de sauvegarde en démo');
  if (captures) await page.screenshot({ path: captures + '/demo.png' });
  await clic('header .sortie button');

  // Console de l'éditeur, puis suspension d'un club.
  await voir('editeur');
  await page.fill('[name=identifiant]', 'editeur'); await page.fill('[name=passe]', 'motdepasse-editeur');
  await clic('main button');
  exiger((await page.textContent('table')).includes("Salle d'essai"), 'liste des clubs');
  exiger(!(await page.textContent('main')).includes('Exemple'), 'aucune donnée métier chez l’éditeur');
  for (const l of [390, 1200]) { await page.setViewportSize({ width: l, height: 844 }); await mesurer(page, `éditeur ${l}`); }
  await page.setViewportSize({ width: 390, height: 844 });
  if (captures) await page.screenshot({ path: captures + '/editeur.png', fullPage: true });
  await clic('text=Suspendre');
  await clic('text=Se déconnecter');
  await connecter('essai', 'gerant', 'motdepasse1');
  exiger(await page.locator('nav').count() === 0 && (await page.textContent('.msg')).includes('suspendu'), 'club suspendu refusé');

  // Aide publique et boutons flottants avec Naïm, dans les trois langues.
  for (const langue of ['fr', 'ar', 'en']) {
    await ctx.addCookies([{ name: 'nadi_lang', value: langue, url: base }]);
    for (const p of ['aide', 'accueil']) { await voir(p); await mesurer(page, `${p} hors connexion ${langue}`); }
  }
  if (captures) await page.screenshot({ path: captures + '/connexion.png' });

  await nav.close();
  console.log(erreurs.length ? [...new Set(erreurs)].join('\n') : 'Parcours : tout passe.');
  process.exit(erreurs.length ? 1 : 0);
})();
