// Parcours complet. Préparer une base vide avec le club « essai » (gerant / motdepasse1) et lancer `php -S 127.0.0.1:8089 -t public`.
const { chromium } = require('playwright');
const base = process.env.NADI_URL || 'http://127.0.0.1:8089/index.php';
const captures = process.env.CAPTURES;
const erreurs = [];
const exiger = (cond, quoi) => { if (!cond) erreurs.push(quoi); };

// Aucun élément fixe ou collant ne doit en recouvrir un autre, et la page ne défile pas en largeur.
async function mesurer(page, ou) {
  const p = await page.evaluate(() => {
    const els = [...document.querySelectorAll('body *')].filter(e => ['fixed', 'sticky'].includes(getComputedStyle(e).position) && e.getClientRects().length);
    const r = els.map(e => e.getBoundingClientRect()).filter(b => b.width && b.height);
    let n = 0;
    r.forEach((a, i) => r.slice(i + 1).forEach(b => { if (a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom) n++; }));
    return { n, large: document.documentElement.scrollWidth - document.documentElement.clientWidth };
  });
  exiger(p.n === 0, `${ou} : ${p.n} recouvrement(s)`);
  exiger(p.large <= 1, `${ou} : défile en largeur de ${p.large}px`);
}

(async () => {
  const nav = await chromium.launch();
  const ctx = await nav.newContext({ viewport: { width: 390, height: 844 } });
  const page = await ctx.newPage();
  page.on('pageerror', e => erreurs.push('JS : ' + e.message));
  page.on('console', m => m.type() === 'error' && erreurs.push('console : ' + m.text()));
  page.on('response', r => r.status() >= 400 && erreurs.push(r.status() + ' ' + r.url()));
  const clic = sel => Promise.all([page.waitForNavigation(), page.click(sel)]);
  const voir = async p => { await page.goto(`${base}?p=${p}`); };

  await voir('accueil');
  await mesurer(page, 'connexion');
  await page.fill('[name=club]', 'essai');
  await page.fill('[name=identifiant]', 'gerant');
  await page.fill('[name=passe]', 'motdepasse1');
  await clic('main button');
  exiger(await page.locator('nav a').count() === 6, 'menu du gérant');

  await voir('formules');
  await page.fill('[name=nom]', 'Mensuel'); await page.fill('[name=jours]', '30'); await page.fill('[name=prix]', '3000');
  await clic('.grille button');
  await voir('adherents');
  await page.fill('.grille [name=nom]', '<b>Exemple</b>'); await page.fill('.grille [name=prenom]', 'Adhérent'); await page.fill('[name=telephone]', '0000 00 00 00');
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

  await voir('reglages');
  await page.fill('.grille [name=nom]', 'Accueil'); await page.fill('[name=identifiant]', 'accueil'); await page.fill('[name=passe]', 'motdepasse2');
  await clic('form:has([name=passe]) button');

  const pages = ['accueil', 'scanner', 'adherents', 'caisse', 'formules', 'reglages'];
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

  await voir('accueil');
  await clic('header .sortie button');
  await page.fill('[name=club]', 'essai'); await page.fill('[name=identifiant]', 'accueil'); await page.fill('[name=passe]', 'motdepasse2');
  await clic('main button');
  exiger(await page.locator('nav a').count() === 4, 'menu de l’accueil');
  await voir('reglages');
  exiger(await page.locator('[name=passe]').count() === 0, 'réglages interdits à l’accueil');
  for (const p of pages.slice(0, 4)) { await voir(p); await mesurer(page, `accueil/${p}`); }
  await clic('header .sortie button');

  await page.goto(new URL(lienMoi, base).href);
  exiger(await page.locator('.qr img').count() === 1, 'page adhérent');
  exiger(await page.locator('nav').count() === 0, 'page adhérent sans menu');
  await mesurer(page, 'page adhérent');

  await nav.close();
  console.log(erreurs.length ? [...new Set(erreurs)].join('\n') : 'Parcours : tout passe.');
  process.exit(erreurs.length ? 1 : 0);
})();
