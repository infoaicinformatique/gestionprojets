#!/usr/bin/env python3
"""
Faux serveur Rocket.Chat (API REST v1, sous-ensemble utilisé par Gestion de projets) pour les tests d'intégration.

    python3 tests/integration/fake_rocketchat.py --port 3000 --log /tmp/rocketchat.log \
        --user-id botid --token jeton-bot --users alice,bob

Comptes : le bot « gestionprojets » (identifiant --user-id) et les utilisateurs donnés (adresse <nom>@societe-a.fr).
Chaque message publié (chat.postMessage) est ajouté au journal, une ligne JSON par message.
"""
import argparse
import hashlib
import json
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse


def ident(seed):
    return hashlib.md5(seed.encode()).hexdigest()[:17]


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--port', type=int, default=3000)
    ap.add_argument('--log', required=True)
    ap.add_argument('--user-id', default='botid')
    ap.add_argument('--token', default='jeton-bot')
    ap.add_argument('--users', default='alice,bob')
    args = ap.parse_args()

    bot = {'_id': args.user_id, 'username': 'gestionprojets', 'emails': [{'address': 'bot@societe-a.fr'}], 'roles': ['bot']}
    users = {bot['_id']: bot}
    for name in args.users.split(','):
        u = {'_id': ident('user:' + name), 'username': name, 'emails': [{'address': name + '@societe-a.fr'}]}
        users[u['_id']] = u
    rooms = {}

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

        def ok(self, **data):
            self.send(200, dict(data, success=True))

        def fail(self, status, error):
            self.send(status, {'success': False, 'error': error})

        def route(self, method):
            if self.headers.get('X-Auth-Token') != args.token or self.headers.get('X-User-Id') != args.user_id:
                return self.send(401, {'status': 'error', 'message': 'You must be logged in to do this.'})
            url = urlparse(self.path)
            q = {k: v[0] for k, v in parse_qs(url.query).items()}
            b = {}
            if method == 'POST':
                n = int(self.headers.get('Content-Length') or 0)
                b = json.loads(self.rfile.read(n) or b'{}') if n else {}
            ep = url.path[len('/api/v1/'):] if url.path.startswith('/api/v1/') else ''
            if method == 'GET' and ep == 'me':
                return self.ok(**bot)
            if method == 'GET' and ep == 'users.info':
                u = users.get(q.get('userId')) if 'userId' in q else next((u for u in users.values() if u['username'] == q.get('username')), None)
                return self.ok(user=u) if u else self.fail(400, 'User not found.')
            if method == 'GET' and ep == 'users.list':
                address = json.loads(q.get('query', '{}')).get('emails.address')
                return self.ok(users=[u for u in users.values() if any(e['address'] == address for e in u['emails'])])
            if method == 'POST' and ep in ('groups.create', 'channels.create'):
                if any(r['name'] == b['name'] for r in rooms.values()):
                    return self.fail(400, 'A channel with name \'%s\' exists' % b['name'])
                r = {'_id': ident('room:' + b['name']), 'name': b['name'], 't': 'p' if ep == 'groups.create' else 'c', 'members': {bot['_id']}}
                rooms[r['_id']] = r
                return self.ok(**{'group' if r['t'] == 'p' else 'channel': {'_id': r['_id'], 'name': r['name'], 't': r['t']}})
            if method == 'GET' and ep in ('groups.info', 'channels.info'):
                t = 'p' if ep == 'groups.info' else 'c'
                r = next((r for r in rooms.values() if r['t'] == t and (r['name'] == q.get('roomName') or r['_id'] == q.get('roomId'))), None)
                if not r or (t == 'p' and bot['_id'] not in r['members']):
                    return self.fail(400, 'The required "roomId" or "roomName" param provided does not match any group')
                return self.ok(**{'group' if t == 'p' else 'channel': {'_id': r['_id'], 'name': r['name'], 't': t}})
            if method == 'POST' and ep in ('groups.invite', 'channels.invite', 'channels.join'):
                r = rooms.get(b.get('roomId'))
                if not r:
                    return self.fail(400, 'Room not found')
                r['members'].add(b.get('userId', bot['_id']))
                return self.ok()
            if method == 'POST' and ep in ('groups.setTopic', 'channels.setTopic'):
                return self.ok(topic=b.get('topic'))
            if method == 'POST' and ep == 'chat.postMessage':
                r = rooms.get(b.get('roomId'))
                if not r or bot['_id'] not in r['members']:
                    return self.fail(400, 'error-not-allowed')
                entry = {'room_id': r['_id'], 'room': r['name'], 'text': b.get('text', ''), 'attachments': b.get('attachments') or [],
                         'members': sorted(users[m]['username'] for m in r['members'] if m in users)}
                with open(args.log, 'a', encoding='utf-8') as f:
                    f.write(json.dumps(entry, ensure_ascii=False) + '\n')
                return self.ok(message={'_id': ident('msg:' + json.dumps(entry)), 'rid': r['_id'], 'msg': b.get('text', '')})
            return self.send(404, {'success': False, 'error': 'not implemented: %s %s' % (method, ep)})

        def do_GET(self):
            self.route('GET')

        def do_POST(self):
            self.route('POST')

    print('Faux Rocket.Chat sur le port %d (utilisateurs : %s)' % (args.port, args.users), flush=True)
    ThreadingHTTPServer(('127.0.0.1', args.port), Handler).serve_forever()


if __name__ == '__main__':
    main()
