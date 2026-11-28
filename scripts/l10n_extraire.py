#!/usr/bin/env python3
"""Extraction des chaînes traduisibles de Gestion de projets (JS/Vue : t() et n() ; PHP : $l->t())."""
import glob, json, re, sys
root = sys.argv[1]
single = {}
plural = {}
unescape = lambda s: s.replace("\\'", "'").replace('\\\\', '\\')
js = re.compile(r"""\b(t|n)\(\s*'gestionprojets'\s*,\s*'((?:[^'\\]|\\.)*)'(?:\s*,\s*'((?:[^'\\]|\\.)*)')?""")
for f in sorted(glob.glob(root + '/src/**/*.vue', recursive=True) + glob.glob(root + '/src/**/*.js', recursive=True)):
    for m in js.finditer(open(f, encoding='utf-8').read()):
        if m.group(1) == 'n' and m.group(3) is not None:
            plural['_%s_::_%s_' % (unescape(m.group(2)), unescape(m.group(3)))] = [unescape(m.group(2)), unescape(m.group(3))]
        else:
            single[unescape(m.group(2))] = None
for f in sorted(glob.glob(root + '/lib/**/*.php', recursive=True)):
    src = open(f, encoding='utf-8').read()
    for m in re.finditer(r"""\$l->t\(\s*'((?:[^'\\]|\\.)*)'""", src):
        single[unescape(m.group(1))] = None
    for m in re.finditer(r"""\$l->n\(\s*'((?:[^'\\]|\\.)*)'\s*,\s*'((?:[^'\\]|\\.)*)'""", src):
        plural['_%s_::_%s_' % (unescape(m.group(1)), unescape(m.group(2)))] = [unescape(m.group(1)), unescape(m.group(2))]
    # Activité : $l->t($you . ' …') → « Vous avez … » et « {user} a … »
    for m in re.finditer(r"""\$l->t\(\$you \. '((?:[^'\\]|\\.)*)'""", src):
        rest = unescape(m.group(1))
        single['Vous avez' + rest] = None
        single['{user} a' + rest] = None
json.dump({'single': sorted(single), 'plural': plural}, open(sys.argv[2], 'w', encoding='utf-8'), ensure_ascii=False, indent=0)
print(len(single), 'chaînes simples,', len(plural), 'pluriels')
