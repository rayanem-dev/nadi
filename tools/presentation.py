"""Présentation PowerPoint FR / EN / AR (après tools/kit.js, qui prend les captures)."""
import json, pathlib
from pptx import Presentation
from pptx.util import Inches, Pt
from pptx.dml.color import RGBColor
from pptx.enum.text import PP_ALIGN

racine = pathlib.Path(__file__).resolve().parent.parent
textes = json.loads((racine / 'tools/kit-textes.json').read_text(encoding='utf-8'))
marine, orange, blanc = RGBColor(0x12, 0x28, 0x3F), RGBColor(0xC2, 0x50, 0x0B), RGBColor(255, 255, 255)

for langue, t in textes.items():
    rtl = langue == 'ar'
    p = Presentation()
    p.slide_width, p.slide_height = Inches(13.333), Inches(7.5)

    def diapo(fond=None):
        d = p.slides.add_slide(p.slide_layouts[6])
        if fond is not None:
            d.background.fill.solid()
            d.background.fill.fore_color.rgb = fond
        return d

    def texte(d, x, y, w, h, lignes):
        cadre = d.shapes.add_textbox(Inches(x), Inches(y), Inches(w), Inches(h)).text_frame
        cadre.word_wrap = True
        for i, (contenu, taille, couleur) in enumerate(lignes):
            par = cadre.paragraphs[0] if i == 0 else cadre.add_paragraph()
            par.alignment = PP_ALIGN.RIGHT if rtl else PP_ALIGN.LEFT
            if rtl:
                par._p.get_or_add_pPr().set('rtl', '1')
            r = par.add_run()
            r.text, r.font.size, r.font.color.rgb, r.font.bold = contenu, Pt(taille), couleur, taille >= 24
            par.space_after = Pt(8)

    def x(gauche, largeur):  # en arabe, la mise en page est en miroir
        return 13.333 - gauche - largeur if rtl else gauche

    d = diapo(marine)
    d.shapes.add_picture(str(racine / 'public/icon-512.png'), Inches(x(0.8, 1.6)), Inches(1.2), Inches(1.6))
    texte(d, x(0.8, 11.5), 3.1, 11.5, 3, [(t['accroche'], 48, blanc), (t['sous'], 22, blanc), (t['pres'], 16, blanc)])
    for i in range(0, len(t['points']), 2):
        d = diapo()
        lignes = []
        for titre, corps in t['points'][i:i + 2]:
            lignes += [(titre, 28, orange), (corps, 20, marine)]
        texte(d, x(0.8, 11.5), 1.5, 11.5, 5, lignes)
    for nom, titre in t['ecrans'].items():
        d = diapo()
        texte(d, x(0.8, 7.5), 3, 7.5, 1.5, [(titre, 36, marine)])
        d.shapes.add_picture(str(racine / f'kit/{langue}/captures/{nom}.png'), Inches(x(9, 3.4)), Inches(0.4), height=Inches(6.7))
    d = diapo(marine)
    texte(d, x(0.8, 11.5), 2.6, 11.5, 3, [(t['cta'], 40, blanc), ('https://jawladev.com/#nadi/essai', 22, blanc), ('https://nadi.jawladev.com/ · nadi@jawladev.com', 18, blanc)])
    p.save(racine / f'kit/{langue}/presentation.pptx')
    print(f'kit/{langue}/presentation.pptx')
