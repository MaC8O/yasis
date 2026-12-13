"""
Makes docs/report/ISMS_Final_Report.docx from the HTML that render_final_report.mjs writes
(docs/report/build/ISMS_Final_Report.html), with the diagrams as images. Wide figures go in
landscape sections, as in the PDF.

Needs python-docx and lxml (pip install --target <folder> python-docx; set PYLIB to that folder).
Run from the repository root: python docs/report/build/html_to_docx.py
"""
import os
import re
import sys

sys.path.insert(0, os.environ.get('PYLIB', 'D:/SDP/tools/pylib'))

from docx import Document  # noqa: E402
from docx.enum.section import WD_ORIENT, WD_SECTION  # noqa: E402
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_BREAK  # noqa: E402
from docx.oxml import OxmlElement  # noqa: E402
from docx.oxml.ns import qn  # noqa: E402
from docx.shared import Inches, Pt, RGBColor  # noqa: E402
from lxml import html as lhtml  # noqa: E402
from PIL import Image  # noqa: E402

DIR = 'docs/report'
SRC = os.path.join(DIR, 'build', 'ISMS_Final_Report.html')
OUT = os.path.join(DIR, 'ISMS_Final_Report.docx')
GREEN = RGBColor(0x1F, 0x57, 0x3D)

A4_W, A4_H = Inches(8.27), Inches(11.69)
MARGIN = Inches(0.75)

doc = Document()
st = doc.styles['Normal']
st.font.name = 'Calibri'
st.font.size = Pt(10.5)
for lvl in range(1, 7):
    hs = doc.styles['Heading %d' % lvl]
    hs.font.color.rgb = GREEN
    hs.font.name = 'Calibri'


def set_page(section, landscape):
    section.orientation = WD_ORIENT.LANDSCAPE if landscape else WD_ORIENT.PORTRAIT
    section.page_width, section.page_height = (A4_H, A4_W) if landscape else (A4_W, A4_H)
    for side in ('left_margin', 'right_margin', 'top_margin', 'bottom_margin'):
        setattr(section, side, MARGIN)


set_page(doc.sections[0], False)
state = {'landscape': False}


def orientation(landscape):
    if state['landscape'] != landscape:
        set_page(doc.add_section(WD_SECTION.NEW_PAGE), landscape)
        state['landscape'] = landscape


def text_of(el):
    return re.sub(r'\s+', ' ', el.text_content() or '').strip()


def add_runs(par, el, bold=False, italic=False, mono=False):
    """Inline content of an element as runs."""
    def run(text, b, i, m):
        if not text:
            return
        text = re.sub(r'\s+', ' ', text)
        r = par.add_run(text)
        r.bold, r.italic = b or None, i or None
        if m:
            r.font.name = 'Consolas'
            r.font.size = Pt(9)

    run(el.text, bold, italic, mono)
    for child in el:
        tag = child.tag if isinstance(child.tag, str) else ''
        if tag == 'br':
            par.add_run().add_break()
        elif tag in ('ul', 'ol', 'table', 'pre', 'blockquote', 'div'):
            pass  # block content inside a list item is handled by the caller
        else:
            add_runs(par, child,
                     bold or tag in ('strong', 'b', 'th'),
                     italic or tag in ('em', 'i'),
                     mono or tag == 'code')
        run(child.tail, bold, italic, mono)


def add_list(el, level=0):
    numbered = el.tag == 'ol'
    for li in el.findall('li'):
        style = ('List Number' if numbered else 'List Bullet') + (' %d' % (level + 1) if level else '')
        try:
            par = doc.add_paragraph(style=style)
        except KeyError:
            par = doc.add_paragraph(style='List Number' if numbered else 'List Bullet')
        # A loose list wraps the text in <p>.
        ps = li.findall('p')
        if ps:
            for k, p in enumerate(ps):
                if k:
                    par = doc.add_paragraph()
                add_runs(par, p)
        else:
            add_runs(par, li)
        for sub in li:
            if sub.tag in ('ul', 'ol'):
                add_list(sub, level + 1)


def shade(cell, color):
    tcpr = cell._tc.get_or_add_tcPr()
    shd = OxmlElement('w:shd')
    shd.set(qn('w:val'), 'clear')
    shd.set(qn('w:color'), 'auto')
    shd.set(qn('w:fill'), color)
    tcpr.append(shd)


def add_table(el):
    rows = el.findall('.//tr')
    if not rows:
        return
    ncols = max(len(r.findall('th') + r.findall('td')) for r in rows)
    t = doc.add_table(rows=0, cols=ncols)
    t.style = 'Table Grid'
    for r in rows:
        cells = r.findall('th') + r.findall('td')
        row = t.add_row().cells
        for k, c in enumerate(cells):
            par = row[k].paragraphs[0]
            add_runs(par, c, bold=c.tag == 'th')
            for run in par.runs:
                run.font.size = Pt(9)
            if c.tag == 'th':
                shade(row[k], 'E8F0EB')
    doc.add_paragraph()


def add_figure(div):
    wide = 'wide' in (div.get('class') or '')
    orientation(wide)
    img = div.find('.//img')
    path = os.path.join(DIR, img.get('src'))
    w, h = Image.open(path).size
    sec = doc.sections[-1]
    max_w = sec.page_width - sec.left_margin - sec.right_margin
    max_h = sec.page_height - sec.top_margin - sec.bottom_margin - Inches(0.6)
    ratio = min(max_w / w, max_h / h)
    if 'part' in (div.get('class') or '') and len(doc.paragraphs):
        doc.add_paragraph().add_run().add_break(WD_BREAK.PAGE)
    par = doc.add_paragraph()
    par.alignment = WD_ALIGN_PARAGRAPH.CENTER
    par.add_run().add_picture(path, width=int(w * ratio), height=int(h * ratio))
    cap = div.find('.//p')
    c = doc.add_paragraph()
    c.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r = c.add_run(text_of(cap))
    r.italic = True
    r.font.size = Pt(9)


def block(el):
    tag = el.tag if isinstance(el.tag, str) else ''
    if tag == 'div' and 'figure' in (el.get('class') or ''):
        add_figure(el)
        return
    if tag in ('h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'ul', 'ol', 'table', 'pre', 'blockquote', 'hr'):
        orientation(False)
    if tag in ('h1', 'h2', 'h3', 'h4', 'h5', 'h6'):
        level = int(tag[1])
        par = doc.add_heading(level=0 if level == 1 else min(level - 1, 6))
        add_runs(par, el)
    elif tag == 'p':
        par = doc.add_paragraph()
        add_runs(par, el)
    elif tag in ('ul', 'ol'):
        add_list(el)
    elif tag == 'table':
        add_table(el)
    elif tag == 'pre':
        par = doc.add_paragraph()
        r = par.add_run(el.text_content())
        r.font.name = 'Consolas'
        r.font.size = Pt(8.5)
    elif tag == 'blockquote':
        for child in el:
            if child.tag == 'p':
                par = doc.add_paragraph(style='Quote')
                add_runs(par, child)
            else:
                block(child)
    elif tag == 'hr':
        pass
    elif tag == 'div':
        for child in el:
            block(child)


tree = lhtml.parse(SRC)
for el in tree.getroot().find('body'):
    block(el)

doc.core_properties.title = 'ISMS final report (IT484)'
doc.core_properties.author = 'Matthew Phillip Morgan'
doc.save(OUT)
pics = len(doc.inline_shapes)
print('written', OUT, '| pictures', pics, '| sections', len(doc.sections), '| tables', len(doc.tables))
