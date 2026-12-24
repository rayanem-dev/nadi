// Kit commercial FR / EN / AR, à partir de la démonstration : sh tools/kit.sh
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const racine = path.join(__dirname, '..');
const T = require('./kit-textes.json');
const aide = JSON.parse(fs.readFileSync(path.join(racine, 'public/naim-kb.json'))).passages;
const base = process.env.NADI_URL || 'http://127.0.0.1:8089/index.php';
const ADRESSE = 'https://nadi.jawladev.com/';
const EVAL = 'https://jawladev.com/#nadi/essai';
const h = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const image = f => 'data:image/png;base64,' + fs.readFileSync(f).toString('base64');
const logo = image(path.join(racine, 'public/icon-512.png'));

const qrSource = fs.readFileSync(path.join(racine, 'public/assets/qrcode.js'), 'utf8');
const qrcode = new Function(qrSource + '; return qrcode;')();
function qr(url) { const q = qrcode(0, 'M'); q.addData(url); q.make(); return q.createDataURL(8, 8); }

const style = `*{box-sizing:border-box;margin:0;padding:0}body{font-family:system-ui,"Segoe UI",Tahoma,sans-serif;color:#12283f}
h1{font-size:26px}h2{font-size:18px;color:#c2500b;margin-bottom:6px}p{line-height:1.5}img{max-width:100%}
.page{page-break-after:always;position:relative;overflow:hidden}.page:last-child{page-break-after:auto}
.bande{background:#12283f;color:#fff;border-radius:12px;padding:18px;display:flex;gap:14px;align-items:center}.bande img{width:64px;border-radius:12px}
.pied{display:flex;gap:14px;align-items:center;border-top:3px solid #c2500b;padding-top:10px}.pied img{width:90px}`;
const doc = (l, corps, extra = '') => `<!doctype html><html lang="${l}" dir="${l === 'ar' ? 'rtl' : 'ltr'}"><meta charset="utf-8"><style>${style}${extra}</style><body>${corps}</body></html>`;
const bande = t => `<div class="bande"><img src="${logo}"><div><h1>${h(t.accroche)}</h1><p>${h(t.sous)}</p></div></div>`;
const pied = t => `<div class="pied"><img src="${qr(EVAL)}"><div><h2>${h(t.cta)}</h2><p><bdi dir="ltr">${EVAL}</bdi></p><p><bdi dir="ltr">${ADRESSE}</bdi> · nadi@jawladev.com</p><p>JawlaDev</p></div></div>`;
const liste = p => p.map(([a, b]) => `<div style="margin-bottom:12px"><h2>${h(a)}</h2><p>${h(b)}</p></div>`).join('');

(async () => {
  const nav = await chromium.launch();
  for (const [rang, l] of ['fr', 'en', 'ar'].entries()) {
    const t = T[l];
    const dossier = path.join(racine, 'kit', l);
    const cap = path.join(dossier, 'captures');
    fs.mkdirSync(path.join(dossier, 'emails'), { recursive: true });
    fs.mkdirSync(cap, { recursive: true });

    // 1. Captures de la démonstration (données fictives), sans les boutons flottants.
    const ctx = await nav.newContext({ viewport: { width: 390, height: 760 }, deviceScaleFactor: 2, colorScheme: 'light' });
    await ctx.route('https://naim.jawladev.com/**', r => r.abort());
    await ctx.addCookies([{ name: 'nadi_lang', value: l, url: base }]);
    const page = await ctx.newPage();
    await page.goto(base);
    await page.fill('[name=club]', 'demo'); await page.fill('[name=identifiant]', 'demo'); await page.fill('[name=passe]', 'demo');
    await Promise.all([page.waitForNavigation(), page.click('main button')]);
    const prendre = async nom => {
      await page.addStyleTag({ content: '.bdp-prefs,[class*=naim],#naim,#installer,.td-neige,[class^=td-]{display:none!important}' });
      await page.screenshot({ path: path.join(cap, nom + '.png') });
    };
    for (const p of ['accueil', 'planning', 'rappels', 'stats']) { await page.goto(`${base}?p=${p}`); await prendre(p); }
    await page.goto(`${base}?p=adherents`);
    await page.click(`table a >> nth=${rang}`);
    await page.waitForLoadState();
    const jeton = await page.getAttribute('.qr', 'data-qr');
    await prendre('fiche');
    await page.goto(`${base}?p=scanner`);
    await page.fill('[name=jeton]', jeton);
    await Promise.all([page.waitForNavigation(), page.click('#entree button')]);
    await prendre('scanner');
    await ctx.close();

    const img = n => image(path.join(cap, n + '.png'));
    const imprimer = async (html, fichier, options) => {
      const p = await nav.newPage();
      await p.setContent(html, { waitUntil: 'load' });
      await p.pdf({ path: path.join(dossier, fichier), printBackground: true, ...options });
      await p.close();
    };

    // 2. Manuel : les écrans puis toute l'aide publiée.
    const ecrans = Object.entries(t.ecrans).map(([n, titre]) => `<figure><img src="${img(n)}"><figcaption>${h(titre)}</figcaption></figure>`).join('');
    const rubriques = aide.filter(a => a.langue === l).map(a => `<section><h2>${h(a.titre)}</h2><p>${h(a.texte)}</p></section>`).join('');
    await imprimer(doc(l, `${bande(t)}<h1 style="margin:16px 0">${h(t.manuel)}</h1><div class="ecrans">${ecrans}</div><div style="page-break-before:always">${rubriques}</div>`,
      '.ecrans{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}figure{break-inside:avoid;text-align:center;font-size:12px}figure img{border:1px solid #d9dfe7;border-radius:10px}section{break-inside:avoid;margin-bottom:14px}'),
      'manuel.pdf', { format: 'A4', margin: { top: '14mm', bottom: '14mm', left: '14mm', right: '14mm' } });

    // 3. Flyer A5 recto-verso.
    const a5 = '.page{width:148mm;height:209mm;padding:9mm;display:flex;flex-direction:column;justify-content:space-between;font-size:12px}.page h1{font-size:21px}.page h2{font-size:14px}';
    await imprimer(doc(l, `<div class="page">${bande(t)}<img src="${img('scanner')}" style="height:112mm;align-self:center;border:1px solid #d9dfe7;border-radius:10px">${pied(t)}</div>
      <div class="page"><div style="font-size:15px;line-height:1.6">${liste(t.points)}</div>${pied(t)}</div>`, a5), 'flyer-a5.pdf', { width: '148mm', height: '210mm' });

    // 4. Dépliant A4 à deux plis (trois volets par face).
    const a4 = '.page{width:297mm;height:209mm;display:grid;grid-template-columns:1fr 1fr 1fr;font-size:12px}.v{padding:9mm;display:flex;flex-direction:column;justify-content:space-between;gap:8px;overflow:hidden}.v .bande{flex-direction:column;text-align:center}.v .pied{flex-direction:column;text-align:center;font-size:11px}.v>img{height:125mm;align-self:center;object-fit:contain}';
    await imprimer(doc(l, `<div class="page"><div class="v">${liste(t.points.slice(4))}</div><div class="v">${pied(t)}</div><div class="v">${bande(t)}<img src="${img('accueil')}"></div></div>
      <div class="page"><div class="v">${liste(t.points.slice(0, 2))}<img src="${img('fiche')}" style="height:100mm"></div><div class="v">${liste(t.points.slice(2, 4))}<img src="${img('planning')}" style="height:100mm"></div><div class="v"><img src="${img('scanner')}">${pied(t)}</div></div>`, a4),
      'depliant-a4.pdf', { width: '297mm', height: '210mm' });

    // 5. E-mails prêts à envoyer, et message court.
    for (const [nom, [objet, texte]] of Object.entries(t.mails)) {
      fs.writeFileSync(path.join(dossier, 'emails', nom + '.html'),
        `<!doctype html>\n<html lang="${l}" dir="${l === 'ar' ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"><title>${h(objet)}</title></head><body style="margin:0;background:#f4f6f9;font-family:Arial,sans-serif;color:#12283f">\n`
        + `<div style="max-width:600px;margin:auto;background:#fff;padding:24px"><h1 style="background:#12283f;color:#fff;padding:16px;border-radius:10px;font-size:20px">${h(t.accroche)}</h1>\n`
        + `<p style="line-height:1.6">${h(texte).replace(/\n/g, '<br>')}</p>\n<ul style="line-height:1.6">${t.points.map(([a, b]) => `<li><b>${h(a)}</b> : ${h(b)}</li>`).join('')}</ul>\n`
        + `<p style="text-align:center"><a href="${EVAL}" style="background:#c2500b;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none">${h(t.cta)}</a></p>\n`
        + `<p style="font-size:13px"><a href="${ADRESSE}">${ADRESSE}</a><br>JawlaDev · nadi@jawladev.com</p></div></body></html>\n`);
    }
    fs.writeFileSync(path.join(dossier, 'emails', 'message-court.txt'), t.court + '\n');
    console.log('kit/' + l);
  }
  await nav.close();
})().catch(e => { console.error(e); process.exit(1); });
