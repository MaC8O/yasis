"""
Builds docs/report/ISMS_Final_Report.md from:
  - sdp_doc/sdp1.md (the IT483 report, version 1.4),
  - the IT483 version 1.3 data dictionary and use cases (faculty repository, doc/SDP1.md at 7a120f3),
    passed as the first argument (a file path),
  - docs/report/ISMS_IT484_Report_Sections.md.
The numbering follows the IT484 structure in the Senior Project Guidelines (page 8).
Run from the repository root: python docs/report/build/assemble_final_report.py <path to SDP1.md v1.3>
"""
import io
import re
import sys

V13_PATH = sys.argv[1]
OUT = 'docs/report/ISMS_Final_Report.md'
DATE = '14 December 2026'
REPO = 'https://github.com/Faculty-of-IT/20252026s2-MaC8O'


def read(path):
    return io.open(path, encoding='utf-8').read().replace('\r\n', '\n')


v14 = read('sdp_doc/sdp1.md')
v13 = read(V13_PATH)
it484 = read('docs/report/ISMS_IT484_Report_Sections.md')


def between(text, start, end):
    i = text.index(start)
    j = text.index(end, i + len(start)) if end else len(text)
    return text[i:j]


def one(text, old, new):
    assert text.count(old) == 1, (old[:70], text.count(old))
    return text.replace(old, new)


# ---------------------------------------------------------------- IT483 part (v1.4)

body = v14[v14.index('## 1. Introduction & Objectives'):]

# 1.1.1 and 1.1.2 as headings.
body = one(body, '**1.1.1 General Objective**', '#### 1.1.1 General objective')
body = one(body, '**1.1.2 Specific Objectives**', '#### 1.1.2 Specific objectives')

# Split off the parts that move.
pre3_10 = body[:body.index('### 3.10 Planning')]
planning = between(body, '### 3.10 Planning', '### 3.11 Feasibility Study')
feasibility = between(body, '### 3.11 Feasibility Study', '## 4. Analysis and Design')
sec4 = between(body, '## 4. Analysis and Design', '## 5. Conclusion and Strategic Recommendation')
sec5 = between(body, '## 5. Conclusion and Strategic Recommendation', '## 6. Future Enhancements')
sec6 = between(body, '## 6. Future Enhancements', '## 7. References')
sec7 = body[body.index('## 7. References'):]


def strip_rule(block):
    """Drop a trailing horizontal rule and blank lines."""
    return re.sub(r'(\n\s*---\s*)+\s*$', '\n', block.rstrip() + '\n').rstrip() + '\n'


# Guidelines order: 3.10 Feasibility study, 3.11 Planning. Renumber with placeholders so the two
# swaps don't collide, in headings and in references in the whole IT483 text.
def swap_3_10_3_11(text):
    text = re.sub(r'\b3\.10(?=\b|\.)', '@@310@@', text)
    text = re.sub(r'\b3\.11(?=\b|\.)', '3.10', text)
    return text.replace('@@310@@', '3.11')


# IT483 section 5 becomes the end of the feasibility study.
sec5_body = sec5[sec5.index('\n') + 1:]
feasibility = strip_rule(feasibility) + '\n#### 3.11.7 Strategic recommendation\n' + strip_rule(sec5_body)

it483 = pre3_10 + feasibility + '\n' + strip_rule(planning) + '\n---\n\n' + sec4
it483 = swap_3_10_3_11(it483)
sec7 = swap_3_10_3_11(sec7)
sec6 = swap_3_10_3_11(sec6)

# ---------------------------------------------------------------- section 4.3 (design models)

# v1.4 4.3 to 4.11 become 4.3.1 to 4.3.9 under one 4.3 heading.
def renumber_design(m):
    hashes, n, rest = m.group(1), int(m.group(2)), m.group(3)
    new = n - 2
    depth = len(hashes) + 1
    return '#' * depth + ' 4.3.' + str(new) + rest


it483 = one(it483, '### 4.3 System Architecture',
            '### 4.3 Analysis and design models\n\nThe models below are the design from the IT483 report. '
            'Where the built system differs, the differences are listed in "Changes since the IT483 report".\n\n'
            '### 4.3.1 System Architecture')
it483 = it483.replace('### 4.3.1 System Architecture', '#### 4.3.1 System Architecture')
it483 = re.sub(r'^(#{3,4}) 4\.(4|5|6|7|8|9|10|11)((?:\.\d+)*\b.*)$', renumber_design, it483, flags=re.M)
# Bold diagram labels such as "**4.8.4 Teacher Leave Request**" follow their section.
it483 = re.sub(r'\*\*4\.(4|5|6|7|8|9|10|11)\.(\d+)', lambda m: '**4.3.%d.%s' % (int(m.group(1)) - 2, m.group(2)), it483)

# ---------------------------------------------------------------- data dictionary: all 23 tables

dd14 = between(it483, '#### 4.3.4 Data Dictionary', '#### 4.3.5 ')
dd13 = between(v13, '### 4.6 Data Dictionary', '### 4.7 ')


def tables(block, level):
    parts = re.split(r'(?m)^%s 4\.(?:3\.4|6)\.\d+ ' % ('#' * level), block)
    out = []
    for p in parts[1:]:
        name = re.match(r'(\w+)', p).group(1)
        rest = p[p.index('\n') + 1:]
        out.append((name, rest.rstrip() + '\n'))
    return out


t13 = tables(dd13, 4)
t14 = dict(tables(dd14, 5))
assert len(t13) == 18 and len(t14) == 8, (len(t13), len(t14))
order = [n for n, _ in t13] + [n for n in t14 if n not in dict(t13)]
assert len(order) == 23, len(order)

merged = []
for i, name in enumerate(order, 1):
    text = t14.get(name) or dict(t13)[name]
    merged.append((i, name, text))
num_of = {name: i for i, name, _ in merged}

intro = dd14[dd14.index('\n') + 1:dd14.index('##### 4.3.4.1 ')]
intro = re.sub(r'Only entities that are new or changed in v1\.4 are reproduced in full below;.*?are unchanged from v1\.3\.',
               'All 23 entities of the design are reproduced below. Fifteen are unchanged from the IT483 design '
               '(version 1.3), and the other eight were added or changed in version 1.4.', intro, flags=re.S)
assert 'v1.3' not in intro, intro

dd = '#### 4.3.4 Data Dictionary\n' + intro
for i, name, text in merged:
    # The 1.3 correction notes refer to the old numbers.
    text = re.sub(r'§4\.6\.(\d+)', lambda m: '§4.3.4.%d' % num_of[[n for n, _ in t13][int(m.group(1)) - 1]], text)
    dd += '##### 4.3.4.%d %s\n%s\n' % (i, name, text)
dd += ('The full data dictionary of the built system (102 tables) is in `sdp_doc/testing/data-dictionary.md`, '
       'see appendix 6.2.1.\n\n')
it483 = it483.replace(dd14, dd)

# ---------------------------------------------------------------- use case diagram: three use cases back

uc = between(it483, '#### 4.3.2 Use Case Diagram', '#### 4.3.3 ')
uc_new = one(uc, '        UC17("View Own Grades & Schedule")\n    end',
             '        UC17("View Own Grades & Schedule")\n'
             '        UC3("View Audit Logs")\n'
             '        UC5("Link Guardian")\n'
             '        UCN("Notify Guardian of Absence")\n    end')
uc_new = one(uc_new, '    UCG1 -.->|"«flags»"| UC9\n',
             '    UCG1 -.->|"«flags»"| UC9\n'
             '    Admin --- UC3\n'
             '    Registrar --- UC5\n'
             '    UC9 -.->|"«extend»"| UCN\n')
overview = uc_new[uc_new.index('##### 4.3.2.1'):]
first_par_end = overview.index('\n\n', overview.index('\n') + 1)
uc_new = uc_new.replace(overview, overview[:first_par_end] +
                        ' The diagram also has three use cases from the IT483 design (version 1.3) that are part of the '
                        'delivered system: the Admin views the audit log (UC3), the Registrar links guardians to '
                        'students (UC5), and recording attendance can extend to notifying the guardian of an '
                        'absence (UCN).' + overview[first_par_end:])
it483 = it483.replace(uc, uc_new)

# ---------------------------------------------------------------- IT484 part

i4 = it484[it484.index('## Changes since the IT483 report'):]
changes = i4[:i4.index('## 4.4 Testing')]
rest = i4[i4.index('## 4.4 Testing'):]
s45 = rest[:rest.index('## 5. Conclusions')]
s5on = rest[rest.index('## 5. Conclusions'):]

# 4.4 and 4.5 sit under "## 4." like the IT483 subsections: one level deeper.
s45 = re.sub(r'(?m)^(#{2,4}) ', lambda m: m.group(1) + '# ', s45)

s5on = one(s5on, 'are in section 4 of the IT483 report.', 'are in section 4.3 of this report.')

# IT483 section 6 (future enhancements) under 5.1, as the IT483 plan.
sec6_body = strip_rule(sec6[sec6.index('\n') + 1:])
plan = ('\n#### Enhancements planned in the IT483 report\n\n'
        'The IT483 report listed the enhancements below for after the first release. Online admissions was '
        'built during IT484 and is switched off until the school wants it, and payroll is still a future work '
        '(see the list above).\n\n' + sec6_body)
s5on = s5on.replace('\n## 6. Appendix', plan + '\n## 6. Appendix', 1)

# ---------------------------------------------------------------- title and assembly

title = f"""# Integrated School Management System (ISMS) for Yangon Adventist Seminary

**IT484 Systems Development Project II: final report**

**Developer:** Matthew Phillip Morgan  
**Date:** {DATE}  
**Repository:** {REPO}

---

## About this report

This is the final senior project report. It contains the IT483 report (version 1.4, 3 July 2026) and the sections added in IT484, numbered as in the Senior Project Guidelines (page 8):

- Sections 1 to 3: introduction, related works and the preliminary investigation (IT483).
- Section 4.1 to 4.3: analysis and design, with the design models (IT483).
- Sections 4.4 and 4.5: testing and implementation details (IT484).
- Section 5: conclusions and future works (IT484).
- Section 6: appendix, with the software cost estimation and the documentation (IT484).
- Section 7: references.

The section below lists what changed between the IT483 design and the delivered system.

"""

footer = f'\n---\n\n*ISMS final report (IT484) | Yangon Adventist Seminary | {DATE}*\n'

# The IT483 introduction describes the IT483 layout: describe this report's instead.
it483 = one(it483, '**Document Structure:** This document is organized as follows:',
            '**Document structure:** This document is organized as follows:')
it483 = one(it483, 'planning (Section 3.11), and feasibility study (Section 3.10).',
            'feasibility study (Section 3.10), and planning (Section 3.11).')
it483 = re.sub(r'Section 4 presents the analysis and design of the system.*?Section 7 lists the references cited throughout the document\.',
               'Section 4 presents the analysis and design of the system: the risk analysis (Section 4.2) and the design models '
               '(Section 4.3: system architecture, use case and entity relationship diagrams, the data dictionary, class, '
               'sequence, swimlane, and component diagrams, and wireframe documentation), followed by testing (Section 4.4) '
               'and implementation details (Section 4.5). Section 5 presents the conclusions and future works, Section 6 '
               'the appendix (software cost estimation and documentation), and Section 7 lists the references cited '
               'throughout the document.', it483, count=1, flags=re.S)
assert 'Section 4.4' in it483
sec7 = re.sub(r'\n---\s*\n\*ISMS IT483 Report.*$', '', sec7.rstrip(), flags=re.S) + '\n'

doc = (title + changes.rstrip() + '\n\n---\n\n' + it483.rstrip() + '\n\n' + s45.rstrip() + '\n\n---\n\n'
       + s5on.rstrip() + '\n\n---\n\n' + sec7.rstrip() + '\n' + footer)

# ---------------------------------------------------------------- headings in sentence case

HEADINGS = {
    '1. Introduction & Objectives': '1. Introduction and objectives',
    '1.1 Project Objectives': '1.1 Project objectives',
    '2. Related Works': '2. Related works',
    '3. Preliminary Investigation': '3. Preliminary investigation',
    '3.1 Company Profile': '3.1 Company profile',
    'Stakeholder Contact List': 'Stakeholder contact list',
    '3.2 Organizational Structure': '3.2 Organizational structure',
    'YASIS Organizational Chart': 'YASIS organizational chart',
    '3.3 Institutional Mission': '3.3 Institutional mission',
    '3.4 Project Request': '3.4 Project request',
    '3.5 Problem Description': '3.5 Problem description',
    '3.6 Project Scopes and Constraints': '3.6 Project scopes and constraints',
    'In-Scope: Functions and Features': 'In scope: functions and features',
    'In-Scope: Data and Complexity': 'In scope: data and complexity',
    'In-Scope: Users & Role Justifications': 'In scope: users and role justifications',
    'In-Scope: Use Cases (Minimum 30)': 'In scope: use cases (minimum 30)',
    'Out-of-Scope': 'Out of scope',
    'Quantitative Performance Requirements': 'Quantitative performance requirements',
    'Constraints and Limitations': 'Constraints and limitations',
    'Pending School Documents': 'Pending school documents',
    '3.7 Expected Business Benefits': '3.7 Expected business benefits',
    '3.8 Expected System Capabilities': '3.8 Expected system capabilities',
    '3.9 Development Environment': '3.9 Development environment',
    '3.10 Feasibility Study': '3.10 Feasibility study',
    '3.10.1 Technical Feasibility': '3.10.1 Technical feasibility',
    '3.10.2 Legal Feasibility': '3.10.2 Legal feasibility',
    '3.10.3 Operational Feasibility': '3.10.3 Operational feasibility',
    '3.10.4 Schedule Feasibility (UCP-Based Estimation)': '3.10.4 Schedule feasibility (UCP-based estimation)',
    '3.10.5 Financial Feasibility': '3.10.5 Financial feasibility',
    '3.10.6 Consolidated Feasibility Decision': '3.10.6 Consolidated feasibility decision',
    '3.11 Planning': '3.11 Planning',
    '3.11.1 Project Schedule': '3.11.1 Project schedule',
    '3.11.2 Preliminary Software Cost Estimation': '3.11.2 Preliminary software cost estimation',
    '4. Analysis and Design': '4. Analysis and design',
    '4.2 Risk Analysis': '4.2 Risk analysis',
    '4.2.1 Risks Table': '4.2.1 Risks table',
    '4.3.1 System Architecture': '4.3.1 System architecture',
    '4.3.2 Use Case Diagram': '4.3.2 Use case diagram',
    '4.3.2.1 Use Case Diagram Overview': '4.3.2.1 Use case diagram overview',
    '4.3.3 Entity Relationship Diagram (ERD)': '4.3.3 Entity relationship diagram (ERD)',
    '4.3.3.1 ERD Overview': '4.3.3.1 ERD overview',
    '4.3.3.2 Relationship Summary': '4.3.3.2 Relationship summary',
    '4.3.4 Data Dictionary': '4.3.4 Data dictionary',
    '4.3.5 Class Diagram': '4.3.5 Class diagram',
    '4.3.5.1 Class Diagram Overview': '4.3.5.1 Class diagram overview',
    '4.3.6 Sequence Diagrams': '4.3.6 Sequence diagrams',
    '4.3.7 Swimlane Diagrams (Use Case Process Flows)': '4.3.7 Swimlane diagrams (use case process flows)',
    '4.3.8 Component Diagram': '4.3.8 Component diagram',
    '4.3.8.1 Component Diagram Overview': '4.3.8.1 Component diagram overview',
    '4.3.9 Wireframe Documentation': '4.3.9 Wireframe documentation',
    '7. References': '7. References',
}


def heading(m):
    hashes, text = m.group(1), m.group(2).strip()
    text = re.sub(r'\s*\*\((?:new|changed)\)\*\s*$', '', text)  # the dictionary is one list now
    return hashes + ' ' + HEADINGS.get(text, text)


doc = re.sub(r'(?m)^(#{1,6}) (.+)$', heading, doc)

# Bold lines that work as headings (and become figure captions): sentence case, no "(new)".
LABELS = {
    'Step 1: Unadjusted Actor Weight (UAW)': 'Step 1: Unadjusted actor weight (UAW)',
    'Step 2: Unadjusted Use Case Weight (UUCW)': 'Step 2: Unadjusted use case weight (UUCW)',
    'Step 3: Unadjusted Use Case Points (UUCP)': 'Step 3: Unadjusted use case points (UUCP)',
    'Step 4: Technical Complexity Factor (TCF)': 'Step 4: Technical complexity factor (TCF)',
    'Step 5: Environmental Complexity Factor (ECF)': 'Step 5: Environmental complexity factor (ECF)',
    'Step 6: Use Case Points (UCP)': 'Step 6: Use case points (UCP)',
    'Step 7: Productivity Factor (PF) derivation': 'Step 7: Productivity factor (PF) derivation',
    'Step 8: Nominal Effort Estimation': 'Step 8: Nominal effort estimation',
    'Step 9: Interpretation and Reconciliation with the Academic Schedule':
        'Step 9: Interpretation and reconciliation with the academic schedule',
    'Project Schedule: January – October 2026': 'Project schedule: January to October 2026',
    '4.3.6.1 Record Attendance with Guardian Notification': '4.3.6.1 Record attendance with guardian notification',
    '4.3.6.2 Import Fee Records (Bulk Upload)': '4.3.6.2 Import fee records (bulk upload)',
    '4.3.6.3 Enter Grades with GPA Calculation': '4.3.6.3 Enter grades with GPA calculation',
    '4.3.6.4 Teacher Leave Request (new)': '4.3.6.4 Teacher leave request',
    '4.3.6.5 Guardian Absence Notice (new)': '4.3.6.5 Guardian absence notice',
    '4.3.7.1 Fee-Record Import and Visibility': '4.3.7.1 Fee-record import and visibility',
    '4.3.7.2 Teacher Leave Request (new)': '4.3.7.2 Teacher leave request',
    '4.3.7.3 Guardian Absence Notice: Notify, Acknowledge, Classify at Attendance (new)':
        '4.3.7.3 Guardian absence notice: notify, acknowledge, classify at attendance',
}

# ---------------------------------------------------------------- no em dashes


def no_em_dashes(text):
    out, in_code = [], False
    for line in text.split('\n'):
        if line.startswith('```'):
            in_code = not in_code
        if '—' not in line:
            out.append(line)
            continue
        if in_code:
            out.append(line.replace(' — ', ' - ').replace('—', '-'))
            continue
        line = re.sub(r'\|\s*—\s*\|', '| - |', line)
        line = re.sub(r'\|\s*—\s*\|', '| - |', line)
        parts = re.split(r'\s*—\s*', line)
        rebuilt = parts[0]
        n = len(parts) - 1
        for k, part in enumerate(parts[1:], 1):
            # Pairs read as commas around an aside; a single one introduces what follows.
            sep = ', ' if (n % 2 == 0 or k < n) else ': '
            if rebuilt.endswith(':'):
                sep = ' '
            rebuilt += sep + part
        out.append(rebuilt)
    return '\n'.join(out)


doc = no_em_dashes(doc)
assert '—' not in doc

for old, new in LABELS.items():
    assert doc.count('**%s**' % old) == 1, old
    doc = doc.replace('**%s**' % old, '**%s**' % new)
doc = re.sub(r' \*\(new\)\*', '', doc)  # wireframe table markers

io.open(OUT, 'w', encoding='utf-8', newline='\n').write(doc)
print('written', OUT, '| lines', doc.count('\n'), '| mermaid blocks', doc.count('```mermaid'),
      '| dictionary tables', len(re.findall(r'(?m)^##### 4\.3\.4\.\d+ ', doc)))
