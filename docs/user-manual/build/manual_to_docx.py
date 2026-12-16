"""
Makes docs/user-manual/ISMS_User_Manual.docx from docs/user-manual.md.

The Markdown goes through marked (Node, outside the repository) to HTML, and the HTML is written
into the Word file with python-docx. The existing Word file is the template: its styles (Title,
Subtitle, Heading 1-2, First Paragraph, Body Text, Compact, Table) and its list definitions are
kept, and its body is replaced. "# title" becomes the Title, followed by the school's name as the
Subtitle; "##" is Heading 1 and "###" Heading 2.

Needs python-docx and lxml (set PYLIB to their folder) and marked (set TOOLS_NODE_MODULES).
Run from the repository root:
  python -I docs/user-manual/build/manual_to_docx.py
"""
import copy
import json
import os
import subprocess
import sys

sys.path.insert(0, os.environ.get('PYLIB', 'D:/SDP/tools/pylib'))

from docx import Document  # noqa: E402
from docx.oxml import OxmlElement  # noqa: E402
from docx.oxml.ns import qn  # noqa: E402
from lxml import html as lhtml  # noqa: E402

SRC = 'docs/user-manual.md'
OUT = 'docs/user-manual/ISMS_User_Manual.docx'
MODULES = os.environ.get('TOOLS_NODE_MODULES', 'D:/SDP/tools/mermaid/node_modules')
SUBTITLE = 'Yangon Adventist Seminary International School'

# Markdown to HTML with marked (GitHub-flavoured: tables).
js = (
    "const {pathToFileURL}=require('url');"
    "import(pathToFileURL(process.argv[1]+'/marked/lib/marked.esm.js').href).then(({marked})=>{"
    "let s='';process.stdin.on('data',d=>s+=d);process.stdin.on('end',()=>process.stdout.write(marked.parse(s,{gfm:true})));});"
)
md = open(SRC, encoding='utf-8').read()
html = subprocess.run(['node', '-e', js, MODULES], input=md.encode('utf-8'), capture_output=True, check=True).stdout.decode('utf-8')
root = lhtml.fromstring('<div>' + html + '</div>')

doc = Document(OUT)
body = doc.element.body
for child in list(body):
    if child.tag != qn('w:sectPr'):
        body.remove(child)

# Lists: a new w:num per list (so numbered lists restart), on the template's abstract definitions.
numbering = doc.part.numbering_part.element
for num in numbering.findall(qn('w:num')):
    numbering.remove(num)
abstract = {}
for a in numbering.findall(qn('w:abstractNum')):
    lvl0 = a.find(qn('w:lvl'))
    fmt = lvl0.find(qn('w:numFmt')).get(qn('w:val'))
    abstract.setdefault('decimal' if fmt == 'decimal' else 'bullet', a.get(qn('w:abstractNumId')))
next_num = [1000]


def new_num(kind):
    num = OxmlElement('w:num')
    num.set(qn('w:numId'), str(next_num[0]))
    a = OxmlElement('w:abstractNumId')
    a.set(qn('w:val'), abstract[kind])
    num.append(a)
    if kind == 'decimal':
        for lvl in range(2):
            o = OxmlElement('w:lvlOverride')
            o.set(qn('w:ilvl'), str(lvl))
            s = OxmlElement('w:startOverride')
            s.set(qn('w:val'), '1')
            o.append(s)
            num.append(o)
    numbering.append(num)
    next_num[0] += 1
    return next_num[0] - 1


def add_runs(p, el, bold=False, italic=False, code=False):
    """Writes an element's text and inline children (strong, em, code) as runs."""
    def run(text, b, i, c):
        if not text:
            return
        r = p.add_run(text.replace('\n', ' '))
        r.bold = b or None
        r.italic = i or None
        if c:
            r.font.name = 'Consolas'
    run(el.text, bold, italic, code)
    for child in el:
        if child.tag in ('ul', 'ol'):
            pass  # nested lists are written by the list walker
        elif child.tag == 'br':
            p.add_run().add_break()
        else:
            add_runs(p, child, bold or child.tag in ('strong', 'b', 'th'), italic or child.tag in ('em', 'i'), code or child.tag == 'code')
        run(child.tail, bold, italic, code)


# By id: pandoc-made templates name their headings in a way python-docx's name lookup misses.
STYLE_IDS = {'Title': 'Title', 'Subtitle': 'Subtitle', 'Heading 1': 'Heading1', 'Heading 2': 'Heading2',
             'First Paragraph': 'FirstParagraph', 'Body Text': 'BodyText', 'Compact': 'Compact'}
STYLES = {s.style_id: s for s in doc.styles}


def style(name):
    return STYLES[STYLE_IDS[name]]


def paragraph(name):
    p = doc.add_paragraph()
    p.style = style(name)
    return p


def write_list(el, level=0, num_id=None):
    num_id = num_id if num_id is not None and level else new_num('decimal' if el.tag == 'ol' else 'bullet')
    for li in el.findall('li'):
        p = paragraph('Compact')
        ppr = p._p.get_or_add_pPr()
        numpr = OxmlElement('w:numPr')
        il = OxmlElement('w:ilvl')
        il.set(qn('w:val'), str(level))
        ni = OxmlElement('w:numId')
        ni.set(qn('w:val'), str(num_id if el.tag == 'ul' or level == 0 else num_id))
        numpr.append(il)
        numpr.append(ni)
        ppr.append(numpr)
        # A loose list item wraps its text in <p>.
        inner = li.find('p')
        add_runs(p, inner if inner is not None else li)
        for sub in li:
            if sub.tag in ('ul', 'ol'):
                write_list(sub, level + 1, new_num('decimal' if sub.tag == 'ol' else 'bullet'))


def write_table(el):
    rows = el.findall('.//tr')
    cols = max(len(r.findall('th') + r.findall('td')) for r in rows)
    t = doc.add_table(rows=0, cols=cols)
    t.style = STYLES['Table']
    for r in rows:
        cells = r.findall('th') + r.findall('td')
        row = t.add_row().cells
        for i, c in enumerate(cells):
            p = row[i].paragraphs[0]
            p.style = style('Compact')
            add_runs(p, c, bold=c.tag == 'th')


title_done = False
first = True
for el in root:
    tag = el.tag
    if tag == 'h1' and not title_done:
        add_runs(paragraph('Title'), el)
        add_runs(paragraph('Subtitle'), lhtml.fromstring('<p>' + SUBTITLE + '</p>'))
        title_done = True
        first = True
    elif tag in ('h1', 'h2'):
        add_runs(paragraph('Heading 1'), el)
        first = True
    elif tag in ('h3', 'h4', 'h5', 'h6'):
        add_runs(paragraph('Heading 2'), el)
        first = True
    elif tag == 'p':
        add_runs(paragraph('First Paragraph' if first else 'Body Text'), el)
        first = False
    elif tag in ('ul', 'ol'):
        write_list(el)
        first = False
    elif tag == 'table':
        write_table(el)
        first = True
    elif tag == 'hr':
        continue
    else:
        add_runs(paragraph('Body Text'), el)
        first = False

doc.core_properties.title = 'ISMS user manual'
doc.save(OUT)
counts = {'paragraphs': len(doc.paragraphs), 'tables': len(doc.tables), 'lists': next_num[0] - 1000}
print(json.dumps(counts))
