#!/usr/bin/env python3
"""
Chaînes de l'interface sans traduction anglaise (l10n/en.json) : avertissement dans la CI.

    python3 scripts/l10n_verifier.py

Les chaînes sont extraites par scripts/l10n_extraire.py (t() et n() du JavaScript, $l->t() du PHP).
"""
import json
import os
import subprocess
import sys
import tempfile

root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
with tempfile.TemporaryDirectory() as tmp:
    out = os.path.join(tmp, 'chaines.json')
    subprocess.run([sys.executable, os.path.join(root, 'scripts', 'l10n_extraire.py'), root, out], check=True, capture_output=True)
    found = json.load(open(out, encoding='utf-8'))
catalog = json.load(open(os.path.join(root, 'l10n', 'en.json'), encoding='utf-8'))['translations']
missing = [s for s in found['single'] if s not in catalog] + [k for k in found['plural'] if k not in catalog]
for s in missing:
    print('::warning title=Traduction anglaise manquante::%s' % s)
print('%d chaîne(s) sans traduction sur %d' % (len(missing), len(found['single']) + len(found['plural'])))
