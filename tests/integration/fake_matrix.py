#!/usr/bin/env python3
"""
Faux serveur Matrix (API client, sous-ensemble utilisé par Gestion de projets) pour les tests d'intégration.

    python3 tests/integration/fake_matrix.py --port 8008 --log /tmp/matrix.log --token jeton-matrix

Le bot est « @gestionprojets:test.local ». Chaque message envoyé (PUT …/send/m.room.message/…) est ajouté au journal,
une ligne JSON par message (salon, fil, texte, HTML).

Point d'entrée de test (sans jeton) pour simuler un utilisateur qui répond dans un fil depuis Element :
    POST /_test/reply {"room": "!…", "thread": "$…", "sender": "@alice:test.local", "body": "décision : …"}
"""
import argparse
import json
import re
import threading
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import unquote, urlparse, parse_qs

BOT = '@gestionprojets:test.local'


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--port', type=int, default=8008)
    ap.add_argument('--log', required=True)
    ap.add_argument('--token', default='jeton-matrix')
    args = ap.parse_args()

    lock = threading.Lock()
    rooms = {}
    events = {}  # event_id -> événement
    counter = [0]

    def new_event(room, sender, content):
        with lock:
            counter[0] += 1
            eid = '$ev%d' % counter[0]
            ev = {'event_id': eid, 'room_id': room, 'sender': sender, 'type': 'm.room.message',
                  'content': content, 'origin_server_ts': int(time.time() * 1000) + counter[0]}
            events[eid] = ev
            rooms.setdefault(room, {'members': {BOT}, 'state': {}})
        return ev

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
            url = urlparse(self.path)
            p = url.path
            if p == '/_test/reply' and method == 'POST':
                b = self.body()
                content = {'msgtype': 'm.text', 'body': b['body'],
                           'm.relates_to': {'rel_type': 'm.thread', 'event_id': b['thread']}}
                ev = new_event(b['room'], b.get('sender', '@alice:test.local'), content)
                return self.send(200, {'event_id': ev['event_id']})
            if self.headers.get('Authorization') != 'Bearer ' + args.token:
                return self.send(401, {'errcode': 'M_UNKNOWN_TOKEN', 'error': 'Invalid access token'})
            m = lambda rx: re.fullmatch(rx, p)  # noqa: E731
            if method == 'GET' and p == '/_matrix/client/v3/account/whoami':
                return self.send(200, {'user_id': BOT})
            if method == 'POST' and p == '/_matrix/client/v3/createRoom':
                b = self.body()
                with lock:
                    counter[0] += 1
                    rid = '!room%d:test.local' % counter[0]
                    rooms[rid] = {'members': {BOT, *b.get('invite', [])}, 'state': {}, 'name': b.get('name', '')}
                return self.send(200, {'room_id': rid})
            if method == 'POST' and (r := m(r'/_matrix/client/v3/join/(.+)')):
                rid = unquote(r[1])
                rooms.setdefault(rid, {'members': {BOT}, 'state': {}})
                return self.send(200, {'room_id': rid})
            if method == 'POST' and (r := m(r'/_matrix/client/v3/rooms/([^/]+)/invite')):
                rooms.setdefault(unquote(r[1]), {'members': {BOT}, 'state': {}})['members'].add(self.body().get('user_id'))
                return self.send(200, {})
            if method == 'PUT' and (r := m(r'/_matrix/client/v3/rooms/([^/]+)/state/(.+)')):
                rooms.setdefault(unquote(r[1]), {'members': {BOT}, 'state': {}})['state'][unquote(r[2])] = self.body()
                return self.send(200, {'event_id': '$state%d' % counter[0]})
            if method == 'PUT' and (r := m(r'/_matrix/client/v3/rooms/([^/]+)/send/m\.room\.message/([^/]+)')):
                rid = unquote(r[1])
                content = self.body()
                ev = new_event(rid, BOT, content)
                rel = content.get('m.relates_to') or {}
                entry = {'event_id': ev['event_id'], 'room': rid, 'thread': rel.get('event_id') if rel.get('rel_type') == 'm.thread' else None,
                         'msgtype': content.get('msgtype'), 'body': content.get('body', ''), 'html': content.get('formatted_body', '')}
                with open(args.log, 'a', encoding='utf-8') as f:
                    f.write(json.dumps(entry, ensure_ascii=False) + '\n')
                return self.send(200, {'event_id': ev['event_id']})
            if method == 'GET' and (r := m(r'/_matrix/client/v1/rooms/([^/]+)/relations/([^/]+)/m\.thread')):
                rid, root = unquote(r[1]), unquote(r[2])
                chunk = [e for e in events.values() if e['room_id'] == rid
                         and (e['content'].get('m.relates_to') or {}).get('rel_type') == 'm.thread'
                         and e['content']['m.relates_to'].get('event_id') == root]
                q = parse_qs(url.query)
                if q.get('dir', ['b'])[0] == 'b':
                    chunk.reverse()
                return self.send(200, {'chunk': chunk})
            return self.send(404, {'errcode': 'M_UNRECOGNIZED', 'error': 'not implemented: %s %s' % (method, p)})

        def do_GET(self):
            self.route('GET')

        def do_POST(self):
            self.route('POST')

        def do_PUT(self):
            self.route('PUT')

    print('Faux Matrix sur le port %d' % args.port, flush=True)
    ThreadingHTTPServer(('127.0.0.1', args.port), Handler).serve_forever()


if __name__ == '__main__':
    main()
