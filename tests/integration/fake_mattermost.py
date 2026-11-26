#!/usr/bin/env python3
"""
Faux serveur Mattermost (API v4, sous-ensemble utilisé par Gestion de projets) pour les tests d'intégration.

    python3 tests/integration/fake_mattermost.py --port 8065 --log /tmp/mattermost.log \
        --token jeton-bot --team palmbeach --users alice,bob

Comptes : le bot « gestionprojets » et les utilisateurs donnés (adresse <nom>@societe-a.fr).
Chaque message publié (POST /api/v4/posts) est ajouté au journal, une ligne JSON par message.
"""
import argparse
import hashlib
import json
import re
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer


def ident(seed):
    return hashlib.md5(seed.encode()).hexdigest()[:26]


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--port', type=int, default=8065)
    ap.add_argument('--log', required=True)
    ap.add_argument('--token', default='jeton-bot')
    ap.add_argument('--team', default='palmbeach')
    ap.add_argument('--users', default='alice,bob')
    args = ap.parse_args()

    bot = {'id': ident('bot'), 'username': 'gestionprojets', 'email': 'bot@societe-a.fr', 'is_bot': True}
    users = {bot['id']: bot}
    for name in args.users.split(','):
        u = {'id': ident('user:' + name), 'username': name, 'email': name + '@societe-a.fr'}
        users[u['id']] = u
    team = {'id': ident('team:' + args.team), 'name': args.team, 'display_name': args.team}
    channels = {}
    members = {}

    class Handler(BaseHTTPRequestHandler):
        def log_message(self, *a):
            pass

        def send(self, status, data):
            body = json.dumps(data).encode()
            self.send_response(status)
            self.send_header('Content-Type', 'application/json')
            self.send_header('Content-Length', str(len(body)))
            self.end_headers()
            self.wfile.write(body)

        def body(self):
            n = int(self.headers.get('Content-Length') or 0)
            return json.loads(self.rfile.read(n) or b'{}') if n else {}

        def route(self, method):
            if self.headers.get('Authorization') != 'Bearer ' + args.token:
                return self.send(401, {'message': 'Invalid or expired session, please login again.'})
            p = self.path.split('?')[0]
            if not p.startswith('/api/v4/'):
                return self.send(404, {'message': 'not found'})
            p = p[len('/api/v4'):]
            m = lambda rx: re.fullmatch(rx, p)  # noqa: E731
            if method == 'GET' and p == '/users/me':
                return self.send(200, bot)
            if method == 'GET' and (r := m(r'/users/username/([^/]+)')):
                u = next((u for u in users.values() if u['username'] == r[1]), None)
                return self.send(200, u) if u else self.send(404, {'message': 'Unable to find an existing account matching your username'})
            if method == 'GET' and (r := m(r'/users/email/([^/]+)')):
                from urllib.parse import unquote
                u = next((u for u in users.values() if u['email'] == unquote(r[1])), None)
                return self.send(200, u) if u else self.send(404, {'message': 'Unable to find the user.'})
            if method == 'GET' and (r := m(r'/users/([a-z0-9]{26})')):
                return self.send(200, users[r[1]]) if r[1] in users else self.send(404, {'message': 'Unable to find the user.'})
            if method == 'GET' and (r := m(r'/teams/name/([^/]+)')) and r[1] == team['name']:
                return self.send(200, team)
            if method == 'GET' and (r := m(r'/teams/([a-z0-9]{26})')) and r[1] == team['id']:
                return self.send(200, team)
            if method == 'POST' and m(r'/teams/[a-z0-9]{26}/members'):
                return self.send(201, {'team_id': team['id'], 'user_id': self.body().get('user_id')})
            if method == 'POST' and p == '/channels':
                b = self.body()
                if any(c['name'] == b['name'] for c in channels.values()):
                    return self.send(400, {'message': 'A channel with that name already exists on the same team.'})
                c = {'id': ident('channel:' + b['name']), 'team_id': b['team_id'], 'name': b['name'],
                     'display_name': b.get('display_name', ''), 'type': b.get('type', 'O'), 'header': b.get('header', '')}
                channels[c['id']] = c
                members[c['id']] = {bot['id']}
                return self.send(201, c)
            if method == 'GET' and (r := m(r'/teams/name/([^/]+)/channels/name/([^/]+)')):
                c = next((c for c in channels.values() if c['name'] == r[2]), None)
                return self.send(200, c) if c else self.send(404, {'message': 'Unable to find the channel.'})
            if method == 'GET' and (r := m(r'/channels/([a-z0-9]{26})')):
                return self.send(200, channels[r[1]]) if r[1] in channels else self.send(404, {'message': 'Unable to find the channel.'})
            if method == 'POST' and (r := m(r'/channels/([a-z0-9]{26})/members')):
                if r[1] not in channels:
                    return self.send(404, {'message': 'Unable to find the channel.'})
                uid = self.body().get('user_id')
                members[r[1]].add(uid)
                return self.send(201, {'channel_id': r[1], 'user_id': uid})
            if method == 'POST' and p == '/posts':
                b = self.body()
                if b.get('channel_id') not in channels:
                    return self.send(403, {'message': 'You do not have the appropriate permissions.'})
                entry = {'channel_id': b['channel_id'], 'channel': channels[b['channel_id']]['name'], 'message': b.get('message', ''),
                         'props': b.get('props') or {},
                         'members': sorted(users[u]['username'] for u in members[b['channel_id']] if u in users)}
                with open(args.log, 'a', encoding='utf-8') as f:
                    f.write(json.dumps(entry, ensure_ascii=False) + '\n')
                return self.send(201, {'id': ident('post:' + json.dumps(entry)), **b})
            return self.send(404, {'message': 'not implemented: %s %s' % (method, p)})

        def do_GET(self):
            self.route('GET')

        def do_POST(self):
            self.route('POST')

    print('Faux Mattermost sur le port %d (équipe %s, utilisateurs : %s)' % (args.port, team['name'], args.users), flush=True)
    ThreadingHTTPServer(('127.0.0.1', args.port), Handler).serve_forever()


if __name__ == '__main__':
    main()
