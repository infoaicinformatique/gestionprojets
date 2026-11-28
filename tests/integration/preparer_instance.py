#!/usr/bin/env python3
"""
Prépare une instance Nextcloud de test vierge pour verifier_integrations.py (utilisé par la CI) :
comptes alice et bob, applications d'intégration, réglages de Gestion de projets, projet « Refonte site web »
avec son équipe, ses tâches, sa conversation Talk, puis les intégrations créées depuis l'interface
(Deck, Tables, Formulaires, Collectives, Cospend, Photos, Mattermost, Rocket.Chat) comme le ferait un utilisateur.

    python3 tests/integration/preparer_instance.py --url http://localhost:8080 --occ "php /srv/nextcloud/occ" \
        --mattermost http://127.0.0.1:8065 --rocketchat http://127.0.0.1:3000 --matrix http://127.0.0.1:8008

Affiche à la fin l'identifiant du projet créé. Jamais sur une instance de production.
"""
import argparse
import json
import os
import shlex
import subprocess
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from verifier_integrations import Client  # noqa: E402

PASSWORDS = {'admin': 'Adm1n-Pass-2026!', 'alice': 'Alice-Pass-2026!', 'bob': 'Bob-Pass-2026!'}
APPS = ['spreed', 'deck', 'calendar', 'contacts', 'tasks', 'notes', 'forms', 'tables', 'collectives', 'cospend',
        'bookmarks', 'maps', 'polls', 'whiteboard']
UI_LINKS = ['Créer un formulaire de demandes', 'Créer le suivi des dépenses', 'Créer l\'album Photos du projet',
            'Créer la table de suivi', 'Créer l\'espace de documentation', 'Créer un tableau Deck du projet',
            'Créer un canal Mattermost', 'Créer un salon Rocket.Chat', 'Créer un salon Element']


def occ(args, *cmd, env=None, check=True):
    r = subprocess.run(shlex.split(args.occ) + list(cmd), capture_output=True, text=True, env=dict(os.environ, **(env or {})))
    if check and r.returncode != 0:
        raise SystemExit('occ %s : %s' % (' '.join(cmd), (r.stderr or r.stdout).strip()[-300:]))
    return r.stdout


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--url', required=True)
    ap.add_argument('--occ', required=True, help='commande occ, ex. « php /srv/nextcloud/occ »')
    ap.add_argument('--mattermost', help='faux serveur Mattermost (jeton jeton-bot, équipe palmbeach)')
    ap.add_argument('--rocketchat', help='faux serveur Rocket.Chat (bot botid0000000000, jeton jeton-rc)')
    ap.add_argument('--matrix', help='faux serveur Matrix (jeton jeton-matrix, domaine test.local)')
    ap.add_argument('--skip-apps', action='store_true', help='ne pas installer les applications de l\'App Store')
    args = ap.parse_args()

    print('▶ Comptes et réglages', flush=True)
    occ(args, 'app:disable', 'firstrunwizard', check=False)
    occ(args, 'config:system:set', 'allow_local_remote_servers', '--value=true', '--type=boolean')
    for user in ('alice', 'bob'):
        occ(args, 'user:add', '--password-from-env', '--display-name', user, user, env={'OC_PASS': PASSWORDS[user]}, check=False)
        occ(args, 'user:setting', user, 'settings', 'email', '%s@societe-a.fr' % user)
    if not args.skip_apps:
        for app in APPS:
            r = subprocess.run(shlex.split(args.occ) + ['app:install', app], capture_output=True, text=True)
            if 'already installed' in (r.stdout + r.stderr):
                r = subprocess.run(shlex.split(args.occ) + ['app:enable', app], capture_output=True, text=True)
            print('  %s : %s' % (app, (r.stdout or r.stderr).strip().splitlines()[-1:] or ['?']), flush=True)
    occ(args, 'app:enable', 'gestionprojets')

    admin = Client(args.url, 'admin:' + PASSWORDS['admin'])
    alice = Client(args.url, 'alice:' + PASSWORDS['alice'])
    settings = {}
    if args.mattermost:
        settings.update(mattermost_enabled=True, mattermost_url=args.mattermost, mattermost_team='palmbeach',
                        mattermost_token='jeton-bot', mattermost_command_token='jeton-commande')
    if args.rocketchat:
        settings.update(rocketchat_enabled=True, rocketchat_url=args.rocketchat, rocketchat_user_id='botid0000000000',
                        rocketchat_token='jeton-rc', rocketchat_webhook_token='jeton-webhook')
    if args.matrix:
        settings.update(matrix_enabled=True, matrix_homeserver=args.matrix, matrix_token='jeton-matrix',
                        matrix_user_template='@{uid}:test.local')
    if settings:
        admin.app('PUT', '/admin/settings', settings)

    print('▶ Projet de test', flush=True)
    project = alice.app('POST', '/projects', {'name': 'Refonte site web', 'code': 'RSW', 'startDate': '2026-11-01',
                                              'endDate': '2027-03-31', 'createFolder': True})
    pid = project['id']
    alice.app('POST', '/projects/%d/members' % pid, {'type': 'user', 'principal': 'bob', 'role': 'member'})
    for title, start, end in (('Maquettes', '2026-11-15', '2026-12-05'), ('Intégration', '2026-12-01', '2027-01-15'),
                              ('Recette', '2027-01-10', '2027-02-15')):
        alice.app('POST', '/projects/%d/tasks' % pid, {'title': title, 'startDate': start, 'endDate': end,
                                                       'assignees': ['alice', 'bob']})
    try:
        token = alice.app('POST', '/projects/%d/talk' % pid)['talkToken']
        bots = alice.call('GET', '/ocs/v2.php/apps/spreed/api/v1/bot/%s' % token)
        for bot in bots or []:
            if bot.get('name') == 'Gestion de projets':
                alice.call('POST', '/ocs/v2.php/apps/spreed/api/v1/bot/%s/%d' % (token, bot['id']))
    except AssertionError as e:
        print('  Talk indisponible : %s' % str(e)[:120])
    try:
        alice.app('POST', '/projects/%d/map' % pid)
    except AssertionError:
        pass

    print('▶ Intégrations créées depuis l\'interface', flush=True)
    script = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'relier_projet.js')
    out = subprocess.run(['node', script, args.url, 'alice:' + PASSWORDS['alice'], str(pid), json.dumps(UI_LINKS)],
                         capture_output=True, text=True, timeout=900)
    print(out.stdout + out.stderr, flush=True)
    print('PROJET=%d' % pid)


if __name__ == '__main__':
    main()
