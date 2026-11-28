#!/usr/bin/env python3
"""
Catalogue français (l10n/fr.json et fr.js) : les chaînes sources sont déjà en français, chacune est sa propre traduction.

    python3 scripts/l10n_francais.py            # régénère le catalogue
    python3 scripts/l10n_francais.py --verifier # échoue si le catalogue n'est pas à jour (CI)

Sans ce catalogue, Nextcloud considère que l'app n'existe pas en français : un utilisateur réglé en français se voyait
servir la langue de son navigateur, souvent l'anglais.
"""
import json
import os
import subprocess
import sys
import tempfile

root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PLURAL_FORM = 'nplurals=2; plural=(n > 1);'

with tempfile.TemporaryDirectory() as tmp:
    out = os.path.join(tmp, 'chaines.json')
    subprocess.run([sys.executable, os.path.join(root, 'scripts', 'l10n_extraire.py'), root, out], check=True, capture_output=True)
    found = json.load(open(out, encoding='utf-8'))
english = json.load(open(os.path.join(root, 'l10n', 'en.json'), encoding='utf-8'))['translations']

translations = {}
for key in sorted(set(found['single']) | set(found['plural']) | set(english)):
    if key.startswith('_') and '_::_' in key:
        translations[key] = found['plural'].get(key) or key[1:-1].split('_::_')
    else:
        translations[key] = key

catalog = json.dumps({'translations': translations, 'pluralForm': PLURAL_FORM}, ensure_ascii=False, indent=1) + '\n'
script = 'OC.L10N.register(\n    "gestionprojets",\n    ' \
    + json.dumps(translations, ensure_ascii=False, indent=1).replace('\n', '\n    ') \
    + ',\n' + json.dumps(PLURAL_FORM) + ');\n'

files = {os.path.join(root, 'l10n', 'fr.json'): catalog, os.path.join(root, 'l10n', 'fr.js'): script}
if '--verifier' in sys.argv:
    stale = [p for p, c in files.items() if not os.path.exists(p) or open(p, encoding='utf-8').read() != c]
    for p in stale:
        print('::error title=Catalogue français à régénérer::%s — lancez python3 scripts/l10n_francais.py' % os.path.relpath(p, root))
    sys.exit(1 if stale else 0)
for p, c in files.items():
    open(p, 'w', encoding='utf-8').write(c)
print('%d chaînes dans le catalogue français' % len(translations))
