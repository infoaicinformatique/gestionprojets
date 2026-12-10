#!/usr/bin/env python3
"""
Vérification de TOUTES les intégrations de Gestion de projets, en une seule passe, sur une instance Nextcloud
de test (jamais en production : le script crée puis supprime des tâches, des fichiers, une note…).

    python3 tests/integration/verifier_integrations.py --url http://localhost:8080 --project 1 \
        --user alice:MOT_DE_PASSE --member bob:MOT_DE_PASSE [options]

Le projet indiqué doit avoir ses intégrations reliées (dossier, Talk, Deck, Tables, Formulaire, Collectives,
album Photos…) : une intégration non reliée est signalée « ignorée », pas en échec. Options pour aller plus loin :

    --smtp-log FICHIER         journal d'un serveur SMTP de test : vérifie les e-mails envoyés
    --matrix-log FICHIER       journal d'un faux serveur Matrix : vérifie les publications dans le salon Element
    --webmail-account ID       compte du webmail (application webmail) : agendas de projet dans son agenda
    --widget URL --widget-token JETON   panneau « Nextcloud » du chat Element (dépôt element, widget/app.py)
    --ui                       passe aussi l'interface au crible (verifier_interface.js, Playwright requis)
    --json FICHIER             rapport détaillé au format JSON

Code de sortie : 0 si aucune vérification n'échoue, 1 sinon.
"""

import argparse
import base64
import json
import os
import re
import shlex
import ssl
import subprocess
import sys
import time
import traceback
import urllib.error
import urllib.parse
import urllib.request
import uuid
from datetime import date, timedelta

APP = '/index.php/apps/gestionprojets/api/v1'


class Skip(Exception):
    """Intégration non reliée ou non disponible : ignorée."""


class Client:
    def __init__(self, base, credentials):
        self.base = base.rstrip('/')
        self.user, _, password = credentials.partition(':')
        self.auth = 'Basic ' + base64.b64encode(credentials.encode()).decode()
        self.ctx = ssl.create_default_context()
        self.opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPSHandler(context=self.ctx))

    def call(self, method, path, body=None, headers=None, raw=False, ok=(200, 201, 204, 207)):
        url = path if path.startswith('http') else self.base + path
        h = {'OCS-APIRequest': 'true', 'Accept': 'application/json'}
        if self.auth:
            h['Authorization'] = self.auth
        data = None
        if body is not None:
            if isinstance(body, (bytes, str)):
                data = body.encode() if isinstance(body, str) else body
            else:
                data = json.dumps(body).encode()
                h['Content-Type'] = 'application/json'
        h.update(headers or {})
        req = urllib.request.Request(url, data=data, method=method, headers=h)
        try:
            with self.opener.open(req, timeout=60) as r:
                status, text = r.status, r.read().decode('utf-8', 'replace')
        except urllib.error.HTTPError as e:
            status, text = e.code, e.read().decode('utf-8', 'replace')
        if ok and status not in ok:
            raise AssertionError('%s %s → HTTP %s %s' % (method, path, status, text[:200].replace('\n', ' ')))
        if raw:
            return status, text
        try:
            data = json.loads(text) if text else None
        except ValueError:
            return text
        return data['ocs']['data'] if isinstance(data, dict) and 'ocs' in data else data

    def app(self, method, path, body=None, **kw):
        return self.call(method, APP + path, body, **kw)

    def dav(self, method, path, body=None, headers=None, ok=(200, 201, 204, 207)):
        return self.call(method, '/remote.php/dav' + path, body, headers=headers, raw=True, ok=ok)

    def webdav_path(self, rel):
        return '/files/%s%s' % (urllib.parse.quote(self.user), urllib.parse.quote(rel))


class Anon(Client):
    """Visiteur sans compte (portail client) : cookies de session et jeton CSRF de Nextcloud."""
    def __init__(self, base):
        import http.cookiejar
        self.base = base.rstrip('/')
        self.user, self.auth, self.token = None, None, None
        self.ctx = ssl.create_default_context()
        self.opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPSHandler(context=self.ctx),
                                                  urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def call(self, method, path, body=None, headers=None, **kw):
        h = dict(headers or {})
        if method != 'GET':
            if not self.token:
                self.token = json.loads(Client.call(self, 'GET', '/index.php/csrftoken', raw=True)[1])['token']
            h['requesttoken'] = self.token
        return Client.call(self, method, path, body, headers=h, **kw)


def make_png(w, h):
    """PNG uni (trait de signature factice) de w × h pixels."""
    import struct
    import zlib
    rows = b''.join(b'\x00' + bytes([20, 40, 120] if 30 < y < 60 else [255, 255, 255]) * w for y in range(h))
    chunk = lambda kind, data: struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data) & 0xffffffff)
    return b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', w, h, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress(rows)) + chunk(b'IEND', b'')


def as_list(data, key):
    return data.get(key, []) if isinstance(data, dict) else (data or [])


class Verifier:
    def __init__(self, args):
        self.args = args
        self.a = Client(args.url, args.user)
        self.b = Client(args.url, args.member)
        self.pid = args.project
        self.results = []
        self.cleanup = []
        # Identifiant ASCII : retrouvé tel quel dans les e-mails, les journaux et les adresses WebDAV
        self.tag = '[verif-%s]' % uuid.uuid4().hex[:6]
        self.project = {}
        self.task = None

    # ------------------------------------------------------------------ outils
    def run(self, area, name, fn):
        start = time.time()
        try:
            detail = fn() or ''
            status = 'ok'
        except Skip as e:
            status, detail = 'ignoré', str(e)
        except AssertionError as e:
            status, detail = 'ÉCHEC', str(e) or 'assertion'
        except Exception as e:  # noqa: BLE001 — une vérification ne doit pas arrêter les autres
            status, detail = 'ÉCHEC', '%s: %s' % (type(e).__name__, e)
            if self.args.verbose:
                traceback.print_exc()
        self.results.append({'area': area, 'name': name, 'status': status, 'detail': detail, 'seconds': round(time.time() - start, 1)})
        mark = {'ok': '✓', 'ignoré': '–', 'ÉCHEC': '✗'}[status]
        print('%s %-24s %-46s %s' % (mark, area, name, detail[:120]), flush=True)

    def new_task(self, title, **extra):
        body = {'title': '%s %s' % (self.tag, title)}
        body.update(extra)
        t = self.a.app('POST', '/projects/%d/tasks' % self.pid, body)
        t = t.get('task', t)
        self.cleanup.append(('task', t['id']))
        return t

    def get_task(self, tid, client=None):
        t = (client or self.a).app('GET', '/tasks/%d' % tid)
        return t.get('task', t)

    def tasks(self):
        return as_list(self.a.app('GET', '/projects/%d/tasks' % self.pid), 'tasks')

    def need(self, field, label):
        if not self.project.get(field):
            raise Skip('%s non relié au projet' % label)
        return self.project[field]

    @staticmethod
    def wait(predicate, timeout=8.0):
        end = time.time() + timeout
        while True:
            value = predicate()
            if value or time.time() > end:
                return value
            time.sleep(0.5)

    # ------------------------------------------------------------------ cœur
    def c_project(self):
        p = self.a.app('GET', '/projects/%d' % self.pid)
        self.project = p.get('project', p)
        assert self.project.get('role') in ('manager', 'member'), 'le compte doit être membre ou gestionnaire du projet'
        linked = [k for k in ('folderId', 'talkToken', 'matrixRoomId', 'deckBoardId', 'tableId', 'formId', 'collectiveId',
                              'photosAlbum', 'cospendProjectId', 'bookmarksFolderId', 'mapFolderId') if self.project.get(k)]
        return '%s — reliés : %s' % (self.project['name'], ', '.join(linked) or 'aucun')

    def c_task(self):
        start = date.today() + timedelta(days=10)
        uid_b = self.b.user
        self.task = self.new_task('Tâche de contrôle', startDate=str(start), endDate=str(start + timedelta(days=2)),
                                  assignees=[{'userId': self.a.user, 'allocation': 100}, {'userId': uid_b, 'allocation': 50}])
        return 'tâche %d créée' % self.task['id']

    def c_comment(self):
        t = self.task or self._no_task()
        self.a.app('POST', '/tasks/%d/comments' % t['id'], {'message': 'Contrôle @%s' % self.b.user})
        comments = as_list(self.a.app('GET', '/tasks/%d/comments' % t['id']), 'comments')
        assert any('Contrôle' in (c.get('message') or '') for c in comments), 'commentaire absent'
        return '%d commentaire(s)' % len(comments)

    def c_notifications(self):
        t = self.task or self._no_task()
        found = self.wait(lambda: [n for n in self.b.call('GET', '/ocs/v2.php/apps/notifications/api/v2/notifications') or []
                                   if n.get('app') == 'gestionprojets' and str(t['id']) in json.dumps(n)])
        assert found, 'aucune notification pour %s' % self.b.user
        return '%d notification(s) pour %s' % (len(found), self.b.user)

    def c_activity(self):
        status, text = self.a.call('GET', '/ocs/v2.php/apps/activity/api/v2/activity/gestionprojets?format=json&limit=50', raw=True, ok=(200, 304))
        if status == 304:
            raise Skip('aucune activité « Projets »')
        assert self.tag in text, 'la création de la tâche n\'apparaît pas dans le flux « Projets »'
        return 'flux « Projets » à jour'

    def c_search(self):
        t = self.task or self._no_task()
        res = self.a.call('GET', '/ocs/v2.php/search/providers/gestionprojets-tasks/search?term=%s' % urllib.parse.quote('Tâche de contrôle'))
        assert any(str(t['id']) in json.dumps(e) for e in res.get('entries', [])), 'tâche introuvable'
        res = self.a.call('GET', '/ocs/v2.php/search/providers/gestionprojets-projects/search?term=%s' % urllib.parse.quote(self.project['name'][:12]))
        assert res.get('entries'), 'projet introuvable'
        return 'projets et tâches trouvés'

    def c_dashboard(self):
        res = self.a.call('GET', '/ocs/v2.php/apps/dashboard/api/v1/widget-items?widgets[]=gestionprojets-my-tasks')
        items = res.get('gestionprojets-my-tasks', []) if isinstance(res, dict) else []
        return '%d élément(s) dans « Mes tâches de projet »' % len(items)

    def c_reference(self):
        t = self.task or self._no_task()
        url = '%s/index.php/apps/gestionprojets/projects/%d/tasks/%d' % (self.a.base, self.pid, t['id'])
        res = self.a.call('GET', '/ocs/v2.php/references/resolve?reference=' + urllib.parse.quote(url, safe=''))
        ref = (res or {}).get('references', {}).get(url) or {}
        rich = ref.get('richObject') or {}
        assert self.tag in (rich.get('name') or ''), 'pas de fiche pour la tâche'
        return 'fiche « %s »' % (rich.get('description') or '')[:50]

    def c_ical(self):
        url = self.need('calendarUrl', 'abonnement iCal')
        status, text = self.a.call('GET', url, raw=True)
        assert 'BEGIN:VCALENDAR' in text, 'flux iCal invalide'
        return '%d événement(s)' % text.count('BEGIN:VEVENT')

    def c_widget(self):
        url = self.need('widgetUrl', 'widget public')
        status, text = self.a.call('GET', url, raw=True)
        assert self.project['name'][:10] in text, 'nom du projet absent'
        return 'page publique servie'

    def _no_task(self):
        raise Skip('tâche de contrôle non créée')

    # ------------------------------------------------------------------ agenda / tâches (CalDAV)
    def c_caldav_event(self):
        t = self.task or self._no_task()
        cal = '/calendars/%s/app-generated--gestionprojets--project-%d/task-%d.ics' % (self.a.user, self.pid, t['id'])
        status, ics = self.a.dav('GET', cal)
        assert 'X-GESTIONPROJETS-PROGRESS' in ics and self.tag in ics, 'événement incomplet'
        new_start = date.today() + timedelta(days=12)
        moved = re.sub(r'DTSTART;VALUE=DATE:\d+', 'DTSTART;VALUE=DATE:' + new_start.strftime('%Y%m%d'), ics)
        moved = re.sub(r'DTEND;VALUE=DATE:\d+', 'DTEND;VALUE=DATE:' + (new_start + timedelta(days=3)).strftime('%Y%m%d'), moved)
        self.a.dav('PUT', cal, moved, headers={'Content-Type': 'text/calendar'})
        got = self.get_task(t['id'])
        assert got['startDate'] == str(new_start), 'tâche non replanifiée (%s)' % got['startDate']
        return 'lu avec l\'avancement, déplacé → replanifié'

    def c_caldav_todo(self):
        t = self.task or self._no_task()
        status, xml = self.a.dav('PROPFIND', '/calendars/%s/app-generated--gestionprojets--tasks-%d/' % (self.a.user, self.pid), headers={'Depth': '1'})
        assert 'task-%d.ics' % t['id'] in xml, 'tâche absente de la liste du projet'
        status, xml = self.a.dav('PROPFIND', '/calendars/%s/app-generated--gestionprojets--my-tasks/' % self.a.user, headers={'Depth': '1'}, ok=(207, 404))
        mine = 'task-%d.ics' % t['id'] in xml
        return 'liste du projet' + (' et « Mes tâches de projet »' if mine else ' (« Mes tâches de projet » désactivée)')

    def c_meetings(self):
        res = self.a.app('GET', '/projects/%d/meetings' % self.pid)
        return '%d réunion(s) à venir' % len(res if isinstance(res, list) else as_list(res, 'meetings'))

    # ------------------------------------------------------------------ contacts / mail
    def c_contacts(self):
        status, xml = self.a.dav('PROPFIND', '/addressbooks/users/%s/z-app-generated--gestionprojets--project-%d/' % (self.a.user, self.pid),
                                 headers={'Depth': '1'}, ok=(207, 404))
        stakeholders = self.a.app('GET', '/projects/%d/stakeholders' % self.pid)
        if status == 404:
            return 'carnet CardDAV désactivé · %d partie(s) prenante(s)' % len(stakeholders)
        return 'carnet CardDAV (%d fiche(s)) · %d partie(s) prenante(s)' % (xml.count('.vcf</d:href>'), len(stakeholders))

    def c_mail(self):
        recipients = self.a.app('GET', '/projects/%d/report/recipients' % self.pid)
        accounts = self.a.app('GET', '/mail/accounts')
        detail = '%d destinataire(s) proposé(s), %d compte(s) Mail' % (len(recipients), len(accounts))
        if not self.args.smtp_log:
            return detail + ' (envoi non vérifié : --smtp-log)'
        size = os.path.getsize(self.args.smtp_log)
        own = [r['email'] for r in recipients if r.get('kind') == 'member'][:1]
        assert own, 'aucun membre avec adresse e-mail'
        self.a.app('POST', '/projects/%d/report' % self.pid, {'emails': own, 'message': self.tag})
        sent = self.wait(lambda: self.tag.encode() in open(self.args.smtp_log, 'rb').read()[size:])
        assert sent, 'rapport absent du journal SMTP'
        return detail + ' · rapport reçu'

    # ------------------------------------------------------------------ fichiers / photos / documents
    def c_files(self):
        folder = self.need('folderPath', 'dossier du projet')
        name = '%s-fichier.txt' % self.tag.strip('[]')
        path = self.a.webdav_path(folder + '/' + name)
        self.a.dav('PUT', path, 'contrôle', headers={'Content-Type': 'text/plain'})
        self.cleanup.append(('file', path))
        atts = self.wait(lambda: [x for x in as_list(self.a.app('GET', '/projects/%d/attachments' % self.pid), 'attachments') if x['fileName'] == name])
        assert atts, 'fichier déposé non joint au projet'
        head = self.a.app('GET', '/files/%d/project' % self.project['folderId']).get('project') or {}
        assert head.get('id') == self.pid, 'bandeau Fichiers : projet non reconnu'
        self.a.dav('DELETE', path)
        self.cleanup.remove(('file', path))
        gone = self.wait(lambda: not [x for x in as_list(self.a.app('GET', '/projects/%d/attachments' % self.pid), 'attachments') if x['fileName'] == name])
        assert gone, 'pièce jointe restée après suppression du fichier'
        return 'dépôt → pièce jointe, bandeau, suppression suivie'

    def c_photos(self):
        album = self.need('photosAlbum', 'album Photos')
        if self.project.get('photosOwner') != self.a.user:
            raise Skip('album géré par %s' % self.project.get('photosOwner'))
        png = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC')
        name = '%s-photo.png' % self.tag.strip('[]')
        path = self.a.webdav_path(self.project['folderPath'] + '/' + name)
        self.a.dav('PUT', path, png, headers={'Content-Type': 'image/png'})
        self.cleanup.append(('file', path))
        album_path = '/photos/%s/albums/%s/' % (urllib.parse.quote(self.a.user), urllib.parse.quote(album))
        found = self.wait(lambda: name in self.a.dav('PROPFIND', album_path, headers={'Depth': '1'})[1])
        assert found, 'image absente de l\'album'
        return 'image ajoutée à l\'album « %s »' % album

    def c_recognize(self):
        atts = as_list(self.a.app('GET', '/projects/%d/attachments' % self.pid), 'attachments')
        tagged = [a for a in atts if a.get('tags')]
        if not tagged:
            raise Skip('aucune étiquette Recognize sur les images du projet')
        return '%d fichier(s) étiqueté(s)' % len(tagged)

    def c_text(self):
        doc = self.a.app('POST', '/projects/%d/documents' % self.pid, {'title': '%s Document' % self.tag, 'template': 'blank'})
        att = doc.get('attachment', doc)
        path = att.get('path')
        if path:
            self.cleanup.append(('file', self.a.webdav_path(path)))
        assert (att.get('fileName') or '').endswith('.md'), 'document Markdown non créé'
        return 'document %s' % att.get('fileName')

    def c_whiteboard(self):
        wb = self.a.app('POST', '/projects/%d/whiteboards' % self.pid, {'title': '%s Tableau' % self.tag, 'template': 'kanban'})
        att = wb.get('attachment', wb)
        if att.get('path'):
            self.cleanup.append(('file', self.a.webdav_path(att['path'])))
        assert (att.get('fileName') or '').endswith('.whiteboard'), 'tableau blanc non créé'
        return 'tableau %s' % att.get('fileName')

    # ------------------------------------------------------------------ Talk / Element
    def talk_messages(self, token, limit=20):
        return self.a.call('GET', '/ocs/v2.php/apps/spreed/api/v1/chat/%s?lookIntoFuture=0&limit=%d' % (token, limit)) or []

    def c_talk(self):
        token = self.need('talkToken', 'conversation Talk')
        t = self.task or self._no_task()
        published = self.wait(lambda: [m for m in self.talk_messages(token, 50) if m.get('actorType') == 'bots' and self.tag in m.get('message', '')])
        self.a.call('POST', '/ocs/v2.php/apps/spreed/api/v1/chat/%s' % token, {'message': '!échéances'})
        answer = self.wait(lambda: [m for m in self.talk_messages(token, 5) if m.get('actorType') == 'bots' and 'échéances' in m.get('message', '')])
        assert answer, 'le bot ne répond pas à !échéances'
        return ('événement publié · ' if published else 'publication non vue (événement désactivé ?) · ') + 'commande !échéances OK'

    def c_matrix(self):
        self.need('matrixRoomId', 'salon Element')
        if not self.args.matrix_log:
            raise Skip('publication non vérifiée (--matrix-log)')
        found = self.wait(lambda: self.tag in open(self.args.matrix_log, encoding='utf-8', errors='replace').read())
        assert found, 'aucune publication dans le salon pour la tâche de contrôle'
        return 'événement publié dans le salon'

    def c_mattermost(self):
        channel = self.need('mattermostChannelId', 'canal Mattermost')
        done = []
        if self.args.mattermost_log:
            found = self.wait(lambda: any(self.tag in line and channel in line
                                          for line in open(self.args.mattermost_log, encoding='utf-8', errors='replace')))
            assert found, 'aucune publication dans le canal pour la tâche de contrôle'
            done.append('événement publié dans le canal')
            posts = [json.loads(line) for line in open(self.args.mattermost_log, encoding='utf-8', errors='replace')
                     if self.tag in line and channel in line]
            actions = [a for p in posts for att in (p.get('props') or {}).get('attachments', []) for a in att.get('actions', [])]
            assert actions, 'message de la tâche sans boutons d\'action'
            if self.args.mattermost_url and self.args.mattermost_token:
                mm = Client(self.args.mattermost_url, 'x:x')
                mm.auth = 'Bearer ' + self.args.mattermost_token
                clicker = mm.call('GET', '/api/v4/users/username/%s' % urllib.parse.quote(self.b.user.lower()))
                take = next(a for a in actions if a['integration']['context']['action'] == 'take')
                anon = Client(self.args.url, 'x:x')
                anon.auth = None
                forged = dict(take['integration']['context'], sig='0' * 64)
                status, _ = anon.call('POST', APP + '/mattermost/action', {'context': forged, 'user_id': clicker['id'], 'channel_id': channel},
                                      raw=True, ok=None)
                assert status == 401, 'bouton à signature falsifiée accepté (HTTP %s)' % status
                res = anon.call('POST', APP + '/mattermost/action', {'context': take['integration']['context'], 'user_id': clicker['id'],
                                                                     'channel_id': channel})
                text = res.get('ephemeral_text', '')
                assert 'occupe' in text or 'déjà affecté' in text, 'réponse au bouton : %s' % res
                done.append('bouton « Je m\'en occupe » (signature contrôlée)')
        if self.args.mattermost_url and self.args.mattermost_token and self.args.mattermost_command_token:
            mm = Client(self.args.mattermost_url, 'x:x')
            mm.auth = 'Bearer ' + self.args.mattermost_token
            author = mm.call('GET', '/api/v4/users/username/%s' % urllib.parse.quote(self.a.user.lower()))
            # Mattermost appelle la commande sans session Nextcloud, avec le jeton de la commande
            anon = Client(self.args.url, 'x:x')
            anon.auth = None
            form = {'channel_id': channel, 'user_id': author['id'], 'user_name': author['username'], 'command': '/projet', 'text': 'échéances'}
            headers = {'Content-Type': 'application/x-www-form-urlencoded'}
            status, _ = anon.call('POST', APP + '/mattermost/command', urllib.parse.urlencode(dict(form, token='mauvais-jeton')),
                                  headers=headers, raw=True, ok=None)
            assert status == 401, 'commande acceptée avec un mauvais jeton (HTTP %s)' % status
            res = anon.call('POST', APP + '/mattermost/command', urllib.parse.urlencode(dict(form, token=self.args.mattermost_command_token)),
                            headers=headers)
            assert res.get('response_type') == 'in_channel' and 'échéances' in res.get('text', ''), \
                'réponse inattendue à /projet échéances : %s' % str(res)[:160]
            done.append('commande /projet échéances OK, jeton contrôlé')
        if not done:
            raise Skip('canal relié, non vérifié (--mattermost-log ou --mattermost-url, --mattermost-token, --mattermost-command-token)')
        return ' · '.join(done)

    def c_rocketchat(self):
        room = self.need('rocketchatRoomId', 'salon Rocket.Chat')
        done = []
        if self.args.rocketchat_log:
            found = self.wait(lambda: any(self.tag in line and room in line
                                          for line in open(self.args.rocketchat_log, encoding='utf-8', errors='replace')))
            assert found, 'aucune publication dans le salon pour la tâche de contrôle'
            done.append('événement publié dans le salon')
            msgs = [a['msg'] for line in open(self.args.rocketchat_log, encoding='utf-8', errors='replace') if self.tag in line and room in line
                    for att in json.loads(line).get('attachments', []) for a in att.get('actions', [])]
            if self.args.rocketchat_webhook_token or msgs:
                t = self.task or self._no_task()
                assert '!projet fait %d' % t['id'] in msgs, 'boutons de la tâche absents : %s' % msgs[:3]
                done.append('boutons !projet')
        if self.args.rocketchat_url and self.args.rocketchat_user_id and self.args.rocketchat_token and self.args.rocketchat_webhook_token:
            rc = Client(self.args.rocketchat_url, 'x:x')
            rc.auth = None
            auth = {'X-Auth-Token': self.args.rocketchat_token, 'X-User-Id': self.args.rocketchat_user_id}
            author = rc.call('GET', '/api/v1/users.info?username=%s' % urllib.parse.quote(self.a.user), headers=auth)['user']
            # Webhook sortant de Rocket.Chat : sans session Nextcloud, avec le jeton du webhook
            anon = Client(self.args.url, 'x:x')
            anon.auth = None
            hook = {'channel_id': room, 'user_id': author['_id'], 'user_name': author['username'], 'bot': False,
                    'text': '!projet échéances', 'trigger_word': '!projet'}
            status, _ = anon.call('POST', APP + '/rocketchat/webhook', dict(hook, token='mauvais-jeton'), raw=True, ok=None)
            assert status == 401, 'webhook accepté avec un mauvais jeton (HTTP %s)' % status
            res = anon.call('POST', APP + '/rocketchat/webhook', dict(hook, token=self.args.rocketchat_webhook_token))
            assert 'échéances' in res.get('text', ''), 'réponse inattendue à !projet échéances : %s' % str(res)[:160]
            silent = anon.call('POST', APP + '/rocketchat/webhook', dict(hook, token=self.args.rocketchat_webhook_token,
                                                                         user_id=self.args.rocketchat_user_id))
            assert not silent, 'le webhook répond aux messages du bot (risque de boucle)'
            done.append('commande !projet échéances OK, jeton contrôlé')
        if not done:
            raise Skip('salon relié, non vérifié (--rocketchat-log ou --rocketchat-url, --rocketchat-user-id, '
                       '--rocketchat-token, --rocketchat-webhook-token)')
        return ' · '.join(done)

    def c_element_widget(self):
        if not self.args.widget:
            raise Skip('panneau du chat non vérifié (--widget, --widget-token)')
        c = Client(self.args.widget, 'x:x')
        c.auth = 'Bearer ' + self.args.widget_token
        res = c.call('GET', '/nextcloud/api/browse/projects')
        assert any(i['id'] == self.pid for i in res.get('items', [])), 'projet absent du panneau'
        tasks = c.call('GET', '/nextcloud/api/browse/projects?project=%d' % self.pid)
        return '%d section(s) de tâches' % len(tasks.get('sections', []))

    # ------------------------------------------------------------------ Deck
    def deck(self, method, path, body=None):
        return self.a.call(method, '/index.php/apps/deck/api/v1.0' + path, body)

    def c_deck(self):
        board = self.need('deckBoardId', 'tableau Deck')
        stacks = sorted(self.deck('GET', '/boards/%d/stacks' % board), key=lambda s: s['order'])
        assert stacks, 'tableau sans colonne'
        title = '%s Carte Deck' % self.tag
        card = self.deck('POST', '/boards/%d/stacks/%d/cards' % (board, stacks[0]['id']), {'title': title, 'type': 'plain', 'order': 999})
        self.cleanup.append(('card', (board, stacks[0]['id'], card['id'])))
        task = self.wait(lambda: [t for t in self.tasks() if t.get('deckCardId') == card['id']])
        assert task, 'carte créée dans Deck sans tâche'
        self.cleanup.append(('task', task[0]['id']))
        self.deck('PUT', '/boards/%d/stacks/%d/cards/%d' % (board, stacks[0]['id'], card['id']),
                  {'title': title + ' renommée', 'type': 'plain', 'owner': self.a.user, 'order': 999})
        renamed = self.wait(lambda: self.get_task(task[0]['id'])['title'].endswith('renommée'))
        assert renamed, 'renommage Deck non reporté'
        self.a.app('PUT', '/tasks/%d' % task[0]['id'], {'status': 'done'})
        done = self.wait(lambda: self.deck('GET', '/boards/%d/stacks/%d/cards/%d' % (board, stacks[0]['id'], card['id'])).get('done')
                         or any(c['id'] == card['id'] for s in self.deck('GET', '/boards/%d/stacks' % board)
                                if 'termin' in s['title'].lower() or s['title'].lower() == 'done' for c in (s.get('cards') or [])))
        return 'carte → tâche, renommage → tâche' + (', tâche terminée → carte' if done else ' (retour projet → Deck non vu)')

    # ------------------------------------------------------------------ Tables
    def tables(self, method, path, body=None, client=None, ok=(200, 201, 204)):
        return (client or self.a).call(method, '/index.php/apps/tables/api/1' + path, body, ok=ok)

    def c_tables(self):
        table = self.need('tableId', 'table de suivi')
        cols = {c['title']: c['id'] for c in self.tables('GET', '/tables/%d/columns' % table)}
        if 'Tâche' not in cols or 'Statut' not in cols:
            raise Skip('table de suivi jamais synchronisée')
        row = self.tables('POST', '/tables/%d/rows' % table, {'data': {str(cols['Tâche']): '%s Ligne Tables' % self.tag, str(cols['Statut']): 'À faire'}}, client=self.b)
        self.cleanup.append(('row', row['id']))
        task = self.wait(lambda: [t for t in self.tasks() if t.get('tableRowId') == row['id']])
        assert task, 'ligne ajoutée sans tâche'
        self.cleanup.append(('task', task[0]['id']))
        self.tables('PUT', '/rows/%d' % row['id'], {'data': {str(cols['Statut']): 'En cours'}}, client=self.b)
        assert self.wait(lambda: self.get_task(task[0]['id'])['status'] == 'in_progress'), 'statut Tables non reporté'
        self.a.app('PUT', '/tasks/%d' % task[0]['id'], {'status': 'review'})
        cells = {d['columnId']: d['value'] for d in self.tables('GET', '/rows/%d' % row['id'])['data']}
        assert cells.get(cols['Statut']) == 'En revue', 'statut du projet non reporté dans la ligne'
        return 'ligne → tâche, cellule → tâche, tâche → ligne (par %s)' % self.b.user

    # ------------------------------------------------------------------ Forms
    def c_forms(self):
        form_id = self.need('formId', 'formulaire de demandes')
        form = self.b.call('GET', '/ocs/v2.php/apps/forms/api/v3/forms/%d' % form_id)
        short = [q for q in form['questions'] if q['type'] in ('short', 'long')]
        assert short, 'formulaire sans question texte'
        before = self.a.app('GET', '/projects/%d/requests' % self.pid)['total']
        self.b.call('POST', '/ocs/v2.php/apps/forms/api/v3/forms/%d/submissions' % form_id,
                    {'answers': {str(short[0]['id']): ['%s Demande' % self.tag]}})
        req = self.wait(lambda: [r for r in self.a.app('GET', '/projects/%d/requests' % self.pid)['requests'] if self.tag in r['title']])
        assert req, 'réponse sans tâche'
        self.cleanup.append(('task', req[0]['id']))
        self.a.app('PUT', '/tasks/%d' % req[0]['id'], {'status': 'done'})
        notified = self.wait(lambda: [n for n in self.b.call('GET', '/ocs/v2.php/apps/notifications/api/v2/notifications') or []
                                      if n.get('app') == 'gestionprojets' and n.get('object_type') == 'request' and n.get('object_id') == str(req[0]['id'])])
        return 'réponse → tâche (%d → %d demandes)' % (before, before + 1) + (', demandeur prévenu' if notified else ' (suivi désactivé ?)')

    # ------------------------------------------------------------------ Notes / Collectives
    def c_notes(self):
        t = self.task or self._no_task()
        url = '%s/index.php/apps/gestionprojets/projects/%d/tasks/%d' % (self.a.base, self.pid, t['id'])
        note = self.a.call('POST', '/index.php/apps/notes/api/v1/notes', {'title': self.tag + ' Note', 'category': 'Projets/' + self.project['name'],
                                                                              'content': '- [ ] Action → [tâche #%d](%s)\n' % (t['id'], url)})
        self.cleanup.append(('note', note['id']))
        self.a.app('PUT', '/tasks/%d' % t['id'], {'status': 'done'})
        checked = self.wait(lambda: '- [x]' in self.a.call('GET', '/index.php/apps/notes/api/v1/notes/%d' % note['id'])['content'])
        assert checked, 'tâche terminée sans case cochée dans la note'
        content = self.a.call('GET', '/index.php/apps/notes/api/v1/notes/%d' % note['id'])['content']
        self.a.call('PUT', '/index.php/apps/notes/api/v1/notes/%d' % note['id'], {'content': content.replace('- [x]', '- [ ]')})
        assert self.wait(lambda: self.get_task(t['id'])['status'] != 'done'), 'case décochée sans tâche rouverte'
        return 'tâche ↔ case à cocher dans les deux sens'

    def c_collectives(self):
        self.need('collectiveId', 'collectif')
        res = self.a.app('POST', '/projects/%d/collective/status-page' % self.pid)
        # Dossier des collectifs : nom selon la langue, caché à partir de Collectives 4
        folders = []
        for root in ('/.Collectifs/', '/.Collectives/', '/Collectifs/', '/Collectives/'):
            status, xml = self.a.dav('PROPFIND', self.a.webdav_path(root), headers={'Depth': '1'}, ok=(207, 404))
            if status == 207:
                folders += [urllib.parse.unquote(h) for h in re.findall(r'<d:href>([^<]*)</d:href>', xml)][1:]
        page = None
        for f in folders:
            st, text = self.a.call('GET', '/remote.php/dav' + urllib.parse.quote(f.split('/remote.php/dav', 1)[-1]) + urllib.parse.quote('Suivi du projet.md'), raw=True, ok=None)
            if st == 200 and 'Avancement' in text:
                page = text
                break
        assert page, 'page « Suivi du projet » introuvable'
        return 'page « Suivi du projet » à jour (%s)' % res.get('url', '').rsplit('/', 2)[-2]

    # ------------------------------------------------------------------ autres applications
    def c_simple(self, path, label, field=None, name=None):
        def check():
            if field:
                self.need(field, name or label)
            res = self.a.app('GET', path % self.pid)
            n = len(res) if isinstance(res, list) else len(res) if isinstance(res, dict) else 0
            return '%s : réponse OK (%d élément(s))' % (label, n)
        return check

    def c_analytics(self):
        st, text = self.a.call('GET', '/index.php/apps/analytics/datasource', raw=True, ok=(200, 404))
        if st == 404:
            raise Skip('application Analytics absente')
        assert 'Gestion de projets' in text, 'source « Gestion de projets » absente'
        return 'source de données déclarée'

    def c_news(self):
        feeds = self.project.get('newsFeeds') or []
        if not feeds:
            raise Skip('aucun flux de veille')
        st, text = self.a.call('GET', '/index.php/apps/news/api/v1-3/feeds', raw=True, ok=(200, 404))
        if st == 404:
            raise Skip('application News absente')
        known = sum(1 for f in feeds if (f.get('url') if isinstance(f, dict) else f) in text)
        return '%d flux de veille, dont %d suivi(s) dans News par %s (bouton « Suivre la veille »)' % (len(feeds), known, self.a.user)

    def upload(self, path, field, filename, data, mime):
        boundary = 'gp' + uuid.uuid4().hex
        body = ('--%s\r\nContent-Disposition: form-data; name="%s"; filename="%s"\r\nContent-Type: %s\r\n\r\n'
                % (boundary, field, filename, mime)).encode() + data + ('\r\n--%s--\r\n' % boundary).encode()
        return self.a.call('POST', APP + path, body, headers={'Content-Type': 'multipart/form-data; boundary=' + boundary})

    def c_exchange(self):
        import io
        import zipfile
        t = self.task or self._no_task()
        st, xml = self.a.call('GET', APP + '/projects/%d/export?format=msproject' % self.pid, raw=True)
        assert '<Project' in xml and t['title'] in xml, 'export MS Project sans la tâche de contrôle'
        url = self.a.base + APP + '/projects/%d/export?format=xlsx' % self.pid
        req = urllib.request.Request(url, headers={'Authorization': self.a.auth, 'OCS-APIRequest': 'true'})
        with self.a.opener.open(req, timeout=60) as r:
            data = r.read()
        sheet = zipfile.ZipFile(io.BytesIO(data)).read('xl/worksheets/sheet1.xml').decode('utf-8')
        assert t['title'].replace('&', '&amp;') in sheet, 'export Excel sans la tâche de contrôle'
        msp = ('<?xml version="1.0"?><Project xmlns="http://schemas.microsoft.com/project"><Tasks>'
               '<Task><UID>1</UID><Name>%(tag)s Lot importé</Name><OutlineLevel>1</OutlineLevel><Summary>1</Summary>'
               '<Start>2027-03-01T08:00:00</Start><Finish>2027-03-12T17:00:00</Finish></Task>'
               '<Task><UID>2</UID><Name>%(tag)s Étape A</Name><OutlineLevel>2</OutlineLevel>'
               '<Start>2027-03-01T08:00:00</Start><Finish>2027-03-05T17:00:00</Finish></Task>'
               '<Task><UID>3</UID><Name>%(tag)s Étape B</Name><OutlineLevel>2</OutlineLevel>'
               '<Start>2027-03-08T08:00:00</Start><Finish>2027-03-12T17:00:00</Finish>'
               '<PredecessorLink><PredecessorUID>2</PredecessorUID><Type>1</Type></PredecessorLink></Task>'
               '</Tasks></Project>') % {'tag': self.tag}
        res = self.upload('/projects/%d/import/file' % self.pid, 'file', 'plan.xml', msp.encode('utf-8'), 'application/xml')
        imported = [x for x in self.tasks() if x['title'].startswith(self.tag) and ('Étape' in x['title'] or 'Lot importé' in x['title'])]
        for x in imported:
            self.cleanup.append(('task', x['id']))
        assert res.get('format') == 'msproject' and res.get('created') == 3 and res.get('dependencies') == 1, 'import MS Project : %s' % res
        lot = next(x for x in imported if 'Lot' in x['title'])
        assert all(x['parentId'] == lot['id'] for x in imported if 'Étape' in x['title']), 'hiérarchie MS Project perdue'
        csv = ('Tâche;Échéance;Statut\n%s Ligne CSV;15/03/2027;En cours\n' % self.tag).encode('utf-8')
        res2 = self.upload('/projects/%d/import/file' % self.pid, 'file', 'plan.csv', csv, 'text/csv')
        for x in self.tasks():
            if x['title'] == '%s Ligne CSV' % self.tag:
                self.cleanup.append(('task', x['id']))
                assert x['endDate'] == '2027-03-15' and x['status'] == 'in_progress', 'ligne CSV mal lue : %s / %s' % (x['endDate'], x['status'])
        assert res2.get('created') == 1, 'import CSV : %s' % res2
        return 'exports MS Project et Excel ; import MS Project (3 tâches, hiérarchie, 1 dépendance) et CSV'

    def c_chat_accounts(self):
        before = self.b.app('GET', '/me/chat-accounts') or {}
        st, _ = self.b.call('PUT', APP + '/me/chat-accounts', {'matrix': 'pas-un-identifiant'}, raw=True, ok=None)
        assert st == 400, 'identifiant Matrix invalide accepté (HTTP %s)' % st
        saved = self.b.app('PUT', '/me/chat-accounts', {'matrix': '@verif-%s:exemple.fr' % self.tag[7:13], 'mattermost': '@Verif.Bob'})
        try:
            assert saved.get('mattermost') == 'verif.bob', 'nom Mattermost non normalisé : %s' % saved.get('mattermost')
            st, _ = self.a.call('PUT', APP + '/me/chat-accounts', {'mattermost': 'verif.bob'}, raw=True, ok=None)
            assert st == 400, 'même compte Mattermost accepté pour deux utilisateurs (HTTP %s)' % st
        finally:
            self.b.app('PUT', '/me/chat-accounts', {k: before.get(k) for k in ('matrix', 'mattermost', 'rocketchat')})
        return 'comptes enregistrés et normalisés, format contrôlé, doublon refusé'

    def c_approval(self):
        approver = self.b.user
        t = self.new_task('Livrable à valider', startDate=str(date.today()), endDate=str(date.today() + timedelta(days=3)))
        self.a.app('PUT', '/tasks/%d' % t['id'], {'approver': approver})
        status, _ = self.a.call('PUT', APP + '/tasks/%d' % t['id'], {'status': 'done'}, raw=True, ok=None)
        assert status == 403, 'tâche terminée sans validation (HTTP %s)' % status
        self.a.app('PUT', '/tasks/%d' % t['id'], {'status': 'review'})
        assert any(x['id'] == t['id'] for x in self.b.app('GET', '/approvals')), 'tâche absente des validations du validateur'
        st, _ = self.b.call('POST', APP + '/tasks/%d/approval' % t['id'], {'decision': 'reject'}, raw=True, ok=None)
        assert st == 400, 'refus sans motif accepté (HTTP %s)' % st
        r = self.b.app('POST', '/tasks/%d/approval' % t['id'], {'decision': 'reject', 'comment': 'Logo à corriger'})
        assert r['status'] == 'in_progress' and r['approvalStatus'] == 'rejected', 'refus : %s / %s' % (r['status'], r['approvalStatus'])
        self.a.app('PUT', '/tasks/%d' % t['id'], {'status': 'review'})
        ok = self.b.app('POST', '/tasks/%d/approval' % t['id'], {'decision': 'approve'})
        assert ok['status'] == 'done' and ok['approvalStatus'] == 'approved', 'approbation : %s / %s' % (ok['status'], ok['approvalStatus'])
        return 'clôture refusée sans validation, refus motivé → en cours, approbation → terminée'

    def c_recurrence(self):
        t = self.new_task('Contrôle mensuel', startDate='2027-01-29', endDate='2027-01-31', recurrence='monthly')
        self.a.app('POST', '/tasks/%d/checklist' % t['id'], {'title': 'Point 1'})
        self.a.app('PUT', '/tasks/%d' % t['id'], {'status': 'done'})
        done = self.a.app('GET', '/tasks/%d' % t['id'])
        nid = done.get('recurrenceNextId')
        assert nid, 'occurrence suivante non créée'
        self.cleanup.append(('task', nid))
        nxt = self.a.app('GET', '/tasks/%d' % nid)
        assert (nxt['startDate'], nxt['endDate']) == ('2027-02-26', '2027-02-28'), \
            'dates de l\'occurrence suivante : %s → %s' % (nxt['startDate'], nxt['endDate'])
        items = nxt.get('checklistItems') or []
        assert [i['title'] for i in items] == ['Point 1'] and not items[0]['done'], 'liste de contrôle non recopiée décochée'
        again = self.a.app('PUT', '/tasks/%d' % t['id'], {'status': 'todo'})
        self.a.app('PUT', '/tasks/%d' % t['id'], {'status': 'done'})
        assert self.a.app('GET', '/tasks/%d' % t['id'])['recurrenceNextId'] == nid, 'occurrence créée deux fois'
        return 'terminée → occurrence du 26/02 au 28/02 (fin de mois), liste de contrôle recopiée, pas de doublon'

    def c_risks(self):
        member = self.b.user
        r = self.a.app('POST', '/projects/%d/risks' % self.pid, {
            'title': '%s Risque de contrôle' % self.tag, 'category': 'schedule', 'probability': 4, 'impact': 4,
            'owner': member, 'reviewDate': str(date.today()), 'strategy': 'reduce', 'actionPlan': 'Plan de contrôle'})
        self.cleanup.append(('risk', r['id']))
        assert r['score'] == 16 and r['level'] == 'critical', 'criticité attendue 16 (critique), obtenue %s' % r.get('score')
        notified = self.wait(lambda: [n for n in self.b.call('GET', '/ocs/v2.php/apps/notifications/api/v2/notifications') or []
                                      if self.tag in json.dumps(n, ensure_ascii=False)])
        task = self.a.app('POST', '/risks/%d/task' % r['id'])
        self.cleanup.append(('task', task['taskId']))
        assert task['status'] == 'mitigating', 'risque non passé « en traitement » avec sa tâche'
        occurred = self.a.app('PUT', '/risks/%d' % r['id'], {'status': 'occurred'})
        assert occurred['status'] == 'occurred'
        reg = self.a.app('GET', '/projects/%d/risks' % self.pid)
        assert any(x['id'] == r['id'] for x in reg['risks']), 'risque absent du registre'
        assert reg['occurred'] >= 1, 'risque survenu non compté'
        return 'risque critique (16) → %s, tâche de traitement, survenu compté' % (
            'responsable prévenu' if notified else 'notification non vue')

    def c_baseline(self):
        t = self.task or self._no_task()
        before = self.a.app('GET', '/projects/%d/baselines' % self.pid)
        res = self.a.app('POST', '/projects/%d/baselines' % self.pid, {'name': '%s Référence' % self.tag})
        bid = res['referenceId']
        self.cleanup.append(('baseline', (self.pid, bid, before.get('referenceId'))))
        current = self.a.app('GET', '/tasks/%d' % t['id'])
        end = date.fromisoformat(current['endDate'][:10])
        self.a.app('PUT', '/tasks/%d' % t['id'], {'endDate': str(end + timedelta(days=3))})
        v = self.a.app('GET', '/projects/%d/baseline/variance' % self.pid)
        delta = v['tasks'].get(str(t['id']), {}).get('endDelta')
        assert delta == 3, 'écart attendu +3 j, obtenu %s' % delta
        assert v['summary']['late'] >= 1, 'tâche décalée non comptée en retard'
        return 'planning figé (%d tâches), tâche décalée → +3 j, %d tâche(s) en retard' % (
            next(b['tasks'] for b in res['baselines'] if b['id'] == bid), v['summary']['late'])

    def c_workload(self):
        res = self.a.app('GET', '/resources/workload')
        return 'plan de charge : %d ressource(s)' % len(as_list(res, 'resources'))

    # ------------------------------------------------------------------ équipes (1.34 à 1.38)
    def c_bulk(self):
        ts = [self.new_task('Lot %d' % i, startDate='2027-04-0%d' % i, endDate='2027-04-1%d' % i) for i in (1, 2, 3)]
        ids = [t['id'] for t in ts]
        r = self.a.app('POST', '/projects/%d/tasks/bulk' % self.pid, {'taskIds': ids, 'action': 'status', 'value': {'status': 'in_progress'}})
        assert r['updated'] == 3 and not r['errors'], 'statut groupé : %s' % r
        self.a.app('POST', '/projects/%d/tasks/bulk' % self.pid, {'taskIds': ids[:2], 'action': 'shift', 'value': {'days': 2}})
        self.a.app('POST', '/projects/%d/tasks/bulk' % self.pid, {'taskIds': ids, 'action': 'assign', 'value': {'assignees': [{'userId': self.b.user}]}})
        got = {t['id']: t for t in self.tasks() if t['id'] in ids}
        assert all(got[i]['status'] == 'in_progress' for i in ids), 'statuts non modifiés'
        assert (got[ids[0]]['startDate'], got[ids[0]]['endDate']) == ('2027-04-03', '2027-04-13'), 'décalage : %s → %s' % (got[ids[0]]['startDate'], got[ids[0]]['endDate'])
        assert got[ids[2]]['startDate'] == '2027-04-03', 'tâche non sélectionnée décalée'
        assert all(any(a.get('resource', {}).get('userId') == self.b.user for a in got[i]['assignees']) for i in ids), 'affectation groupée'
        d = self.a.app('POST', '/projects/%d/tasks/bulk' % self.pid, {'taskIds': [ids[2]], 'action': 'delete'})
        assert d['updated'] == 1 and ids[2] not in [t['id'] for t in self.tasks()], 'suppression groupée'
        st, _ = self.b.call('POST', APP + '/projects/%d/tasks/bulk' % self.pid, {'taskIds': ids, 'action': 'inconnue'}, raw=True, ok=None)
        assert st == 400, 'action inconnue acceptée (HTTP %s)' % st
        return '3 tâches : statut, décalage de 2 j (2 tâches), affectation, suppression ; action inconnue refusée'

    def c_views(self):
        v = self.a.app('POST', '/projects/%d/views' % self.pid, {'name': '%s Vue' % self.tag, 'shared': True,
                                                               'config': {'statuses': ['in_progress'], 'groupBy': 'assignee', 'pirate': 1}})
        try:
            assert v['config'] == {'search': '', 'statuses': ['in_progress'], 'assignee': None, 'label': None, 'completion': 'open',
                                   'mine': False, 'groupBy': 'assignee'}, 'configuration : %s' % v['config']
            assert any(x['id'] == v['id'] for x in self.b.app('GET', '/projects/%d/views' % self.pid)), 'vue partagée invisible du membre'
            st, _ = self.b.call('DELETE', APP + '/views/%d' % v['id'], raw=True, ok=None)
            assert st == 403, 'vue d\'un autre supprimée par un membre (HTTP %s)' % st
            mine = self.b.app('POST', '/projects/%d/views' % self.pid, {'name': '%s Perso' % self.tag, 'config': {}})
            assert not any(x['id'] == mine['id'] for x in self.a.app('GET', '/projects/%d/views' % self.pid)), 'vue personnelle visible des autres'
            self.b.app('DELETE', '/views/%d' % mine['id'])
        finally:
            self.a.app('DELETE', '/views/%d' % v['id'], ok=None)
        return 'vue partagée (regroupement par personne) visible du membre, non supprimable par lui ; vue personnelle privée'

    def c_timer(self):
        t1 = self.new_task('Chrono 1', startDate=str(date.today()), endDate=str(date.today() + timedelta(days=2)))
        t2 = self.new_task('Chrono 2', startDate=str(date.today()), endDate=str(date.today() + timedelta(days=2)))
        self.b.app('POST', '/timer/stop', {'discard': True}, ok=None)
        started = self.b.app('POST', '/tasks/%d/timer' % t1['id'])
        assert started['timer']['taskId'] == t1['id'], 'chronomètre non démarré'
        assert self.b.app('GET', '/timer')['timer']['taskId'] == t1['id'], 'chronomètre en cours non retrouvé'
        switched = self.b.app('POST', '/tasks/%d/timer' % t2['id'])
        assert switched['stopped']['status'] == 'short' and switched['timer']['taskId'] == t2['id'], 'changement de tâche : %s' % switched.get('stopped')
        res = self.b.app('POST', '/timer/stop', {'hours': 0.75, 'comment': self.tag})
        assert res['status'] == 'recorded' and res['hours'] == 0.75, 'arrêt : %s' % res
        assert self.b.app('GET', '/timer')['timer'] is None, 'chronomètre toujours actif'
        entries = self.b.app('GET', '/tasks/%d/time-entries' % t2['id'])
        assert any(e['hours'] == 0.75 and e['comment'] == self.tag for e in entries), 'temps non enregistré'
        return 'démarré, basculé sur une autre tâche (moins d\'une minute : rien enregistré), 0,75 h enregistrée à l\'arrêt'

    def c_digest(self):
        prefs = self.b.app('GET', '/me/digest')
        saved = self.b.app('PUT', '/me/digest', {'channel': 'notification', 'day': 3})
        try:
            assert (saved['channel'], saved['day']) == ('notification', 3), 'préférences : %s' % saved
            self.new_task('Échéance de la semaine', startDate=str(date.today()), endDate=str(date.today() + timedelta(days=2)),
                          assignees=[{'userId': self.b.user}])
            res = self.b.app('POST', '/me/digest/preview', {'channel': 'notification'})
            assert res['sent'] and any(self.tag in x['title'] for x in res['content']['week']), 'contenu : %s' % res['content'].get('week')
            notified = self.wait(lambda: [n for n in self.b.call('GET', '/ocs/v2.php/apps/notifications/api/v2/notifications') or []
                                          if n.get('object_type') == 'digest'])
            assert notified, 'notification du récapitulatif absente'
        finally:
            self.b.app('PUT', '/me/digest', {'channel': prefs['channel'], 'day': prefs['day']})
        return 'préférences enregistrées, aperçu : tâche de la semaine listée, notification reçue'

    def _matrix_lines(self):
        if not self.args.matrix_log:
            return []
        return [json.loads(x) for x in open(self.args.matrix_log, encoding='utf-8', errors='replace') if x.strip()]

    def c_review(self):
        st = self.a.app('GET', '/projects/%d/review' % self.pid)
        if st['review']:
            self.a.app('DELETE', '/reviews/%d' % st['review']['id'], ok=None)
        late = self.new_task('Point en retard', startDate=str(date.today() - timedelta(days=10)), endDate=str(date.today() - timedelta(days=2)))
        r = self.a.app('POST', '/projects/%d/review' % self.pid, {'nextDate': str(date.today() + timedelta(days=7)), 'attendees': [self.a.user, self.b.user]})
        try:
            agenda = self.a.app('GET', '/projects/%d/review' % self.pid)['agenda']
            assert late['id'] in agenda['overdue'], 'tâche en retard absente de l\'ordre du jour'
            r = self.a.app('POST', '/reviews/%d/notes' % r['id'], {'taskId': late['id'], 'text': '%s relance faite' % self.tag})
            assert r['notes'][str(late['id'])]['text'].endswith('relance faite'), 'note non enregistrée'
            r = self.a.app('POST', '/reviews/%d/items' % r['id'], {'type': 'decision', 'text': '%s Décision de contrôle' % self.tag})
            r = self.a.app('POST', '/reviews/%d/items' % r['id'], {'type': 'action', 'text': '%s Action de contrôle' % self.tag,
                                                                   'assignee': self.b.user, 'due': str(date.today() + timedelta(days=5))})
            action = r['items'][-1]
            assert action.get('taskId'), 'l\'action n\'a pas créé de tâche'
            self.cleanup.append(('task', action['taskId']))
            element = 'sans Element'
            if r['matrixThread'] and self.args.matrix_url:
                lines = self._matrix_lines()
                root = next(x for x in lines if x['body'].startswith('🟢') and x['room'] == self.project.get('matrixRoomId'))
                assert any(x['thread'] == root['event_id'] and 'relance faite' in x['body'] for x in self._matrix_lines()), 'note absente du fil Element'
                for body in ('décision : %s Décidé dans Element' % self.tag, 'action : %s Appeler le fournisseur @%s 05/12' % (self.tag, self.b.user),
                             '%s Remarque depuis Element' % self.tag):
                    req = urllib.request.Request(self.args.matrix_url + '/_test/reply', data=json.dumps(
                        {'room': root['room'], 'thread': root['event_id'], 'sender': '@%s:test.local' % self.b.user, 'body': body}).encode())
                    urllib.request.urlopen(req, timeout=10).read()
                synced = self.a.app('POST', '/reviews/%d/sync' % r['id'])
                assert synced['added'] == 3, 'réponses Element reprises : %s' % synced['added']
                items = synced['review']['items']
                by_type = {i['type']: i for i in items if i.get('source') == 'element'}
                assert set(by_type) == {'decision', 'action', 'remark'}, 'types : %s' % sorted(by_type)
                assert by_type['decision']['by'] == self.b.user, 'auteur Element non reconnu : %s' % by_type['decision']['by']
                self.cleanup.append(('task', by_type['action']['taskId']))
                t = self.get_task(by_type['action']['taskId'])
                assert any(a.get('resource', {}).get('userId') == self.b.user for a in t['assignees']), 'action Element non affectée'
                again = self.a.app('POST', '/reviews/%d/sync' % r['id'])
                assert again['added'] == 0, 'réponses reprises deux fois'
                element = 'ordre du jour et note dans le fil Element, 3 réponses reprises (décision, action affectée, remarque)'
            end = self.a.app('POST', '/reviews/%d/end' % r['id'], {'sendEmail': False})
            r = None
            md = end['markdown']
            assert 'relance faite' in md and 'Décision de contrôle' in md and 'Action de contrôle' in md, 'compte rendu incomplet'
            assert end['reportPath'] and end['reportPath'].endswith('.md'), 'compte rendu non enregistré'
            if element != 'sans Element':
                assert self.wait(lambda: any(x['body'].startswith('🔴 Réunion terminée') for x in self._matrix_lines())), 'fin non publiée dans Element'
            return 'ordre du jour (retard), note, décision, action → tâche ; %s ; compte rendu %s' % (element, end['reportPath'].split('/')[-1])
        finally:
            if r is not None:
                self.a.app('DELETE', '/reviews/%d' % r['id'], ok=None)

    # ------------------------------------------------------------------ technique et pilotage (1.39 à 1.42)
    def c_equipment(self):
        e = self.a.app('POST', '/projects/%d/equipments' % self.pid, {'code': 'CTA-%s' % self.tag[7:11], 'name': '%s Centrale de traitement d\'air' % self.tag,
                                                                      'category': 'Ventilation / CVC', 'location': 'Toiture B', 'supplier': 'Dalkia'})
        try:
            nxt = str(date.today() + timedelta(days=5))
            plan = self.a.app('POST', '/equipments/%d/plans' % e['id'], {'title': 'Filtres', 'every': 3, 'unit': 'month', 'nextDate': nxt,
                                                                       'leadDays': 14, 'assignee': self.b.user, 'checklist': 'Couper\nRemplacer', 'regulatory': True})
            d = self.a.app('GET', '/equipments/%d' % e['id'])
            gen = [t for t in d['interventions'] if t.get('maintPlanId') == plan['id']]
            assert gen, 'tâche de maintenance non générée'
            t = gen[0]
            self.cleanup.append(('task', t['id']))
            assert t['endDate'] == nxt and t['checklist']['total'] == 2, 'tâche générée : %s / %s' % (t['endDate'], t['checklist'])
            assert any(a.get('resource', {}).get('userId') == self.b.user for a in t['assignees']), 'responsable du plan non affecté'
            self.b.app('PUT', '/tasks/%d' % t['id'], {'status': 'done'})
            p2 = self.a.app('GET', '/equipments/%d' % e['id'])['plans'][0]
            m = date.fromisoformat(nxt)
            expected = date(m.year + (m.month + 2) // 12, (m.month + 2) % 12 + 1, 1)
            assert p2['nextDate'][:7] == str(expected)[:7], 'échéance suivante : %s' % p2['nextDate']
            token = e['qrUrl'].rstrip('/').split('/')[-1]
            scanned = self.b.app('GET', '/equipments/by-token/%s' % token)
            assert scanned['id'] == e['id'], 'QR code : mauvais équipement'
            inter = self.b.app('POST', '/equipments/%d/interventions' % e['id'], {'title': '%s Bruit anormal' % self.tag})
            self.cleanup.append(('task', inter['id']))
            png = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')
            res = self.upload('/projects/%d/attachments/upload?taskId=%d' % (self.pid, inter['id']), 'file[]', '%s photo.png' % self.tag, png, 'image/png')
            assert res, 'photo non jointe'
            for att in as_list(res, 'attachments'):
                self.cleanup.append(('attachment', att['id']))
            assert inter.get('equipmentId') == e['id'], 'intervention non reliée à l\'équipement'
            return 'fiche, plan trimestriel → tâche (checklist, responsable), clôture → échéance %s, QR code, intervention avec photo' % p2['nextDate']
        finally:
            self.a.app('DELETE', '/equipments/%d' % e['id'], ok=None)

    def c_rules(self):
        lab = self.a.app('POST', '/projects/%d/labels' % self.pid, {'name': '%s Sécu' % self.tag[1:12], 'color': '#e9322d'})
        rules = []
        try:
            rules.append(self.a.app('POST', '/projects/%d/rules' % self.pid, {'name': '%s Sécurité' % self.tag, 'trigger': 'label_added', 'triggerValue': str(lab['id']),
                                                                                'actions': [{'type': 'set_priority', 'value': 3}, {'type': 'assign', 'value': self.b.user}]}))
            rules.append(self.a.app('POST', '/projects/%d/rules' % self.pid, {'name': '%s Réception' % self.tag, 'trigger': 'status_changed', 'triggerValue': 'done',
                                                                                'actions': [{'type': 'add_checklist', 'value': ['PV signé']}]}))
            rules.append(self.a.app('POST', '/projects/%d/rules' % self.pid, {'name': '%s Retard' % self.tag, 'trigger': 'overdue', 'triggerValue': '2',
                                                                                'actions': [{'type': 'notify', 'to': self.b.user, 'message': '%s retard' % self.tag}]}))
            st, _ = self.b.call('POST', APP + '/projects/%d/rules' % self.pid, {'name': 'x', 'trigger': 'task_created', 'actions': [{'type': 'set_priority', 'value': 1}]}, raw=True, ok=None)
            assert st == 403, 'règle créée par un membre (HTTP %s)' % st
            t = self.new_task('Règle étiquette', startDate=str(date.today() - timedelta(days=10)), endDate=str(date.today() - timedelta(days=4)))
            self.a.app('PUT', '/tasks/%d' % t['id'], {'labels': [lab['id']]})
            d = self.get_task(t['id'])
            assert d['priority'] == 3 and any(a.get('resource', {}).get('userId') == self.b.user for a in d['assignees']), 'règle étiquette non appliquée'
            self.a.app('PUT', '/tasks/%d' % t['id'], {'status': 'done'})
            assert [i['title'] for i in self.get_task(t['id']).get('checklistItems', [])] == ['PV signé'], 'checklist de réception absente'
            late = self.new_task('Règle retard', startDate=str(date.today() - timedelta(days=10)), endDate=str(date.today() - timedelta(days=3)))
            occ = shlex.split(self.args.occ) if self.args.occ else None
            timed = 'non vérifiée (--occ)'
            if occ:
                jobs = subprocess.run(occ + ['background-job:list', '--class', 'OCA\\GestionProjets\\BackgroundJob\\RuleJob'], capture_output=True, text=True).stdout
                job = re.search(r'\|\s*(\d+)\s*\|\s*OCA\\\\GestionProjets\\\\BackgroundJob\\\\RuleJob', jobs) or re.search(r'\|\s*(\d+)\s*\|\s*OCA.GestionProjets.BackgroundJob.RuleJob', jobs)
                if job:
                    subprocess.run(occ + ['background-job:execute', job.group(1), '--force-execute'], capture_output=True, text=True)
                    notified = self.wait(lambda: [n for n in self.b.call('GET', '/ocs/v2.php/apps/notifications/api/v2/notifications') or []
                                                  if self.tag + ' retard' in json.dumps(n, ensure_ascii=False)])
                    assert notified, 'retard de 3 jours : personne prévenue'
                    timed = 'retard de 3 j → notification'
            runs = self.a.app('GET', '/projects/%d/rules' % self.pid)['runs']
            assert any(r['taskId'] == t['id'] for r in runs), 'exécutions non journalisées'
            self.cleanup.append(('task', late['id']))
            return 'étiquette → priorité critique + affectation, terminée → checklist, %s, règle refusée au membre' % timed
        finally:
            for r in rules:
                self.a.app('DELETE', '/projects/%d/rules/%d' % (self.pid, r['id']), ok=None)
            self.a.call('DELETE', APP + '/labels/%d' % lab['id'], ok=None)

    def c_absences(self):
        start = date.today() + timedelta(days=30)
        while start.weekday() != 0:
            start += timedelta(days=1)
        end = start + timedelta(days=4)
        a = self.b.app('POST', '/absences', {'startDate': str(start), 'endDate': str(end), 'kind': 'leave', 'note': self.tag})
        try:
            listed = self.a.app('GET', '/absences?from=%s&to=%s' % (start, end))
            mine = [x for x in listed if x['id'] == a['id']]
            assert mine and mine[0]['userId'] == self.b.user, 'absence invisible'
            w = self.a.app('GET', '/resources/workload?from=%s&to=%s' % (start, end))
            row = next((r for r in w['resources'] if r.get('userId') == self.b.user), None)
            assert row is not None and len(row['absent']) == 5 and row['capacityHours'] == 0, 'capacité pendant l\'absence : %s' % (row and row['capacityHours'])
            dispo = self.a.app('GET', '/projects/%d/availability?from=%s&to=%s' % (self.pid, start, end))
            bob = next(x for x in dispo if x['userId'] == self.b.user)
            assert not bob['available'], 'absent proposé comme disponible'
            assert dispo[0]['available'], 'remplaçant disponible non proposé en premier'
            return 'absence saisie, capacité à 0 h sur 5 jours ouvrés, %s proposé(e) en remplacement' % dispo[0]['displayName']
        finally:
            self.b.app('DELETE', '/absences/%d' % a['id'], ok=None)

    def c_intervention_report(self):
        e = self.a.app('POST', '/projects/%d/equipments' % self.pid, {'name': '%s Chaudière' % self.tag, 'code': 'CH-%s' % self.tag[7:11], 'location': 'Sous-sol'})
        try:
            t = self.b.app('POST', '/equipments/%d/interventions' % e['id'], {'title': '%s Fuite' % self.tag})
            self.cleanup.append(('task', t['id']))
            png = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')
            photo = as_list(self.upload('/projects/%d/attachments/upload?taskId=%d' % (self.pid, t['id']), 'file[]', '%s avant.png' % self.tag, png, 'image/png'), 'attachments')[0]
            st, _ = self.b.call('POST', APP + '/tasks/%d/reports' % t['id'], {'workDone': 'x', 'clientName': 'M. Client'}, raw=True, ok=None)
            assert st == 400, 'rapport accepté sans signature (HTTP %s)' % st
            sig = 'data:image/png;base64,' + base64.b64encode(make_png(240, 90)).decode()
            r = self.b.app('POST', '/tasks/%d/reports' % t['id'], {
                'workDone': 'Joint de vanne remplacé, étanchéité contrôlée.', 'parts': [{'label': 'Joint 3/4"', 'qty': '2'}],
                'hours': 1.5, 'photosBefore': [photo['id']], 'photosAfter': [], 'clientName': 'M. Client', 'signature': sig,
                'logTime': True, 'markDone': True})
            assert r['signed'] and r['pdfUrl'] and r['equipmentId'] == e['id'], 'rapport incomplet : %s' % r
            st, pdf = self.b.call('GET', APP + '/reports/%d/pdf' % r['id'], raw=True)
            assert pdf.startswith('%PDF') and r['number'] in pdf, 'PDF du rapport illisible'
            atts = as_list(self.a.app('GET', '/projects/%d/attachments?taskId=%d' % (self.pid, t['id'])), 'attachments')
            assert any(a['fileName'].endswith('.pdf') and r['number'] in a['fileName'] for a in atts), 'PDF absent des fichiers de la tâche'
            task = self.get_task(t['id'])
            assert task['status'] == 'done' and abs(task['spentHours'] - 1.5) < 0.01, 'tâche %s, %s h' % (task['status'], task['spentHours'])
            eq = self.a.app('GET', '/equipments/%d' % e['id'])
            assert any(x['id'] == r['id'] for x in eq.get('reports', [])), 'rapport absent de la fiche équipement'
            return 'rapport %s signé : PDF dans les fichiers de la tâche, 1,5 h saisies, tâche terminée, fiche équipement' % r['number']
        finally:
            self.a.app('DELETE', '/equipments/%d' % e['id'], ok=None)

    def c_timesheets(self):
        monday = date.today() - timedelta(days=date.today().weekday() + 70)
        iso = monday.isocalendar()
        week = '%d-W%02d' % (iso[0], iso[1])
        t = self.new_task('Feuille de temps')
        entry = self.b.app('POST', '/tasks/%d/time-entries' % t['id'], {'hours': 3, 'date': str(monday), 'comment': self.tag})
        occ = shlex.split(self.args.occ) if self.args.occ else None
        saved = None
        try:
            sheet = self.b.app('POST', '/timesheets/submit', {'week': week})
            assert sheet['status'] == 'submitted' and sheet['total'] >= 3, 'semaine non soumise : %s' % sheet['status']
            st, _ = self.b.call('PUT', APP + '/time-entries/%d' % entry['id'], {'hours': 4}, raw=True, ok=None)
            assert st == 400, 'saisie modifiable dans une semaine soumise (HTTP %s)' % st
            st, _ = self.b.call('GET', APP + '/timesheets/approvals', raw=True, ok=None)
            assert st == 403, 'un simple membre voit les feuilles à valider (HTTP %s)' % st
            if not occ:
                self.b.app('POST', '/timesheets/recall', {'week': week})
                return 'soumission, verrouillage, rappel (validation non vérifiée : --occ)'
            saved = subprocess.run(occ + ['config:app:get', 'gestionprojets', 'settings'], capture_output=True, text=True).stdout.strip()
            conf = json.loads(saved) if saved else {}
            conf['timesheet_approvers'] = ['gp-valideurs']
            subprocess.run(occ + ['group:add', 'gp-valideurs'], capture_output=True)
            subprocess.run(occ + ['group:adduser', 'gp-valideurs', self.a.user], capture_output=True)
            subprocess.run(occ + ['config:app:set', 'gestionprojets', 'settings', '--value', json.dumps(conf)], capture_output=True, check=True)
            pending = [p for p in self.a.app('GET', '/timesheets/approvals')['pending'] if p['userId'] == self.b.user and p['week'] == week]
            assert pending, 'feuille absente des validations'
            sid = pending[0]['id']
            st, _ = self.a.call('POST', APP + '/timesheets/%d/decision' % sid, {'decision': 'reject'}, raw=True, ok=None)
            assert st == 400, 'renvoi sans commentaire accepté'
            self.a.app('POST', '/timesheets/%d/decision' % sid, {'decision': 'reject', 'comment': '%s Ajoutez le mardi' % self.tag})
            notes = self.wait(lambda: [n for n in self.b.call('GET', '/ocs/v2.php/apps/notifications/api/v2/notifications') or []
                                       if n.get('object_type') == 'timesheet' and self.tag in json.dumps(n, ensure_ascii=False)])
            assert notes, 'personne non prévenue du renvoi'
            extra = self.b.app('POST', '/tasks/%d/time-entries' % t['id'], {'hours': 1, 'date': str(monday + timedelta(days=1))})
            self.b.app('POST', '/timesheets/submit', {'week': week})
            done = self.a.app('POST', '/timesheets/%d/decision' % sid, {'decision': 'approve'})
            assert done['status'] == 'approved', 'feuille non validée'
            st, csv = self.a.call('GET', APP + '/timesheets/export?from=%s&to=%s' % (monday, monday + timedelta(days=6)), raw=True)
            assert self.tag in csv and 'validée' in csv, 'export CSV incomplet'
            st, _ = self.b.call('DELETE', APP + '/time-entries/%d' % extra['id'], raw=True, ok=None)
            assert st == 400, 'saisie supprimable dans une semaine validée (HTTP %s)' % st
            self.a.app('POST', '/timesheets/%d/decision' % sid, {'decision': 'reopen'})
            self.b.app('DELETE', '/time-entries/%d' % extra['id'])
            return 'soumission, verrouillage, renvoi commenté + notification, correction, validation, export CSV, réouverture'
        finally:
            self.b.call('POST', APP + '/timesheets/recall', {'week': week}, ok=None)
            self.b.call('DELETE', APP + '/time-entries/%d' % entry['id'], ok=None)
            if occ and saved is not None:
                if saved:
                    subprocess.run(occ + ['config:app:set', 'gestionprojets', 'settings', '--value', saved], capture_output=True)
                subprocess.run(occ + ['group:removeuser', 'gp-valideurs', self.a.user], capture_output=True)

    def c_finance(self):
        res = as_list(self.a.app('GET', '/resources'), 'resources')
        me = [r for r in res if r.get('userId') == self.a.user]
        old_rate = me[0].get('costRate') if me else None
        if me:
            self.a.app('PUT', '/resources/%d' % me[0]['id'], {'costRate': 50})
        before = self.a.app('GET', '/projects/%d/finance' % self.pid)
        t = self.new_task('Finances', estimatedHours=10, budget=1000, progress=50)
        entry = None
        try:
            entry = self.a.app('POST', '/tasks/%d/time-entries' % t['id'], {'hours': 4, 'date': str(date.today())})
            f = self.a.app('GET', '/projects/%d/finance' % self.pid)
            assert abs(f['tasksBudget'] - before['tasksBudget'] - 1000) < 0.01, 'budget de la tâche non compté (%s → %s)' % (before['tasksBudget'], f['tasksBudget'])
            if me:
                assert abs(f['labor'] - before['labor'] - 200) < 0.01, 'coût réel : %s → %s' % (before['labor'], f['labor'])
            assert f['ev'] >= before['ev'] and f['eac'] >= f['ac'], 'indicateurs incohérents'
            st, _ = self.b.call('PUT', APP + '/projects/%d/finance' % self.pid, {'budget': 1}, raw=True, ok=None)
            assert st == 403, 'budget modifié par un simple membre (HTTP %s)' % st
            low = max(1.0, f['ac'] / 0.9)
            self.a.app('PUT', '/projects/%d/finance' % self.pid, {'budget': round(low, 2), 'billingRate': 90})
            alert = self.wait(lambda: [n for n in self.a.call('GET', '/ocs/v2.php/apps/notifications/api/v2/notifications') or []
                                       if n.get('object_type') == 'project' and str(n.get('object_id')) == str(self.pid) and '/finance' in (n.get('link') or '')])
            assert alert, 'pas d\'alerte de consommation du budget'
            g = self.a.app('GET', '/projects/%d/finance' % self.pid)
            assert g['billing']['rate'] == 90 and g['consumed'] >= 80, 'refacturation ou consommation : %s' % g['billing']
            return 'budget tâche, coût réel 4 h × 50 €, valeur acquise, prévision, alerte à %s %%, refacturation' % round(g['consumed'])
        finally:
            self.a.app('PUT', '/projects/%d/finance' % self.pid, {'budget': before['budget'], 'billingRate': before['billing']['rate']})
            if entry:
                self.a.app('DELETE', '/time-entries/%d' % entry['id'], ok=None)
            if me:
                self.a.app('PUT', '/resources/%d' % me[0]['id'], {'costRate': old_rate}, ok=None)

    def c_stock(self):
        item = self.a.app('POST', '/stock', {'name': '%s Filtre' % self.tag, 'reference': 'F-%s' % self.tag[7:11], 'quantity': 10, 'minQuantity': 3, 'unitCost': 12.5})
        before = self.a.app('GET', '/projects/%d/finance' % self.pid)
        try:
            t = self.new_task('Intervention stock')
            sig = 'data:image/png;base64,' + base64.b64encode(make_png(240, 90)).decode()
            self.b.app('POST', '/tasks/%d/reports' % t['id'], {
                'workDone': 'Filtres changés', 'parts': [{'label': 'Filtre', 'qty': '8', 'itemId': item['id']}],
                'hours': 0, 'clientName': 'M. Client', 'signature': sig})
            it = next(x for x in self.a.app('GET', '/stock')['items'] if x['id'] == item['id'])
            assert it['quantity'] == 2 and it['low'], 'stock après rapport : %s' % it
            alert = self.wait(lambda: [n for n in self.a.call('GET', '/ocs/v2.php/apps/notifications/api/v2/notifications') or []
                                       if n.get('object_type') == 'stock' and str(n.get('object_id')) == str(item['id'])])
            assert alert, 'pas d\'alerte de stock bas'
            f = self.a.app('GET', '/projects/%d/finance' % self.pid)
            assert abs(f['parts'] - before['parts'] - 100) < 0.01, 'coût des pièces : %s → %s' % (before['parts'], f['parts'])
            order = [x for x in as_list(self.a.app('GET', '/stock/to-order'), 'items') if x['id'] == item['id']]
            assert order and order[0]['suggested'] == 4, 'liste à commander : %s' % order
            self.a.app('POST', '/stock/%d/moves' % item['id'], {'kind': 'in', 'quantity': 10, 'unitCost': 15})
            it = next(x for x in self.a.app('GET', '/stock')['items'] if x['id'] == item['id'])
            assert it['quantity'] == 12 and not it['low'] and abs(it['unitCost'] - 14.58) < 0.01, 'réception : %s' % it
            hist = self.a.app('GET', '/stock/%d/moves' % item['id'])
            assert len(as_list(hist, 'moves')) >= 3, 'historique incomplet'
            return 'pièces du rapport déduites (10 → 2), alerte, 100 € imputés au projet, 4 à commander, réception au coût moyen'
        finally:
            self.a.app('PUT', '/stock/%d' % item['id'], {'active': False}, ok=None)

    def run_job(self, occ, name):
        """Exécute tout de suite une tâche de fond de l'application (OCA\\GestionProjets\\BackgroundJob\\<name>)."""
        jobs = subprocess.run(occ + ['background-job:list', '--class', 'OCA\\GestionProjets\\BackgroundJob\\' + name], capture_output=True, text=True).stdout
        job = re.search(r'\|\s*(\d+)\s*\|\s*OCA.{1,2}GestionProjets.{1,2}BackgroundJob.{1,2}' + name, jobs)
        assert job, 'tâche de fond %s introuvable' % name
        subprocess.run(occ + ['background-job:execute', job.group(1), '--force-execute'], capture_output=True, text=True)

    def c_sla(self):
        occ = shlex.split(self.args.occ) if self.args.occ else None
        saved = subprocess.run(occ + ['config:app:get', 'gestionprojets', 'settings'], capture_output=True, text=True).stdout.strip() if occ else None
        if occ:
            conf = json.loads(saved) if saved else {}
            conf['working_days'] = [0, 1, 2, 3, 4, 5, 6]
            subprocess.run(occ + ['config:app:set', 'gestionprojets', 'settings', '--value', json.dumps(conf)], capture_output=True, check=True)
        delays = {'3': {'response': 0.005, 'resolution': 2}, '2': {'response': 2, 'resolution': 8}, '1': {'response': 4, 'resolution': 16}, '0': {'response': 8, 'resolution': 40}}
        st, _ = self.b.call('POST', APP + '/projects/%d/contracts' % self.pid, {'name': 'x'}, raw=True, ok=None)
        assert st == 403, 'contrat créé par un simple membre (HTTP %s)' % st
        c = self.a.app('POST', '/projects/%d/contracts' % self.pid, {'name': '%s Contrat' % self.tag, 'clientName': 'Client SLA',
                                                                     'hoursStart': 0, 'hoursEnd': 24, 'allTasks': True, 'delays': delays})
        try:
            t = self.new_task('Panne urgente', priority=3)
            self.cleanup.append(('task', t['id']))
            t = self.get_task(t['id'])
            assert t['slaContractId'] == c['id'] and t['slaResponseDue'] and t['slaResolutionDue'] > t['slaResponseDue'], 'échéances absentes : %s' % t
            t2 = self.new_task('Demande normale', priority=1)
            self.cleanup.append(('task', t2['id']))
            self.b.app('POST', '/tasks/%d/comments' % t2['id'], {'message': 'Je regarde'})
            t2 = self.get_task(t2['id'])
            assert t2['slaRespondedAt'], 'premier commentaire de l\'équipe non compté comme prise en charge'
            self.a.app('PUT', '/tasks/%d' % t2['id'], {'priority': 0})
            t2b = self.get_task(t2['id'])
            assert t2b['slaResolutionDue'] > t2['slaResolutionDue'], 'échéance non recalculée au changement de priorité'
            breach = ''
            if occ:
                time.sleep(max(0, t['slaResponseDue'] - time.time()) + 2)
                self.run_job(occ, 'SlaJob')
                notes = self.wait(lambda: [n for n in self.a.call('GET', '/ocs/v2.php/apps/notifications/api/v2/notifications') or []
                                           if n.get('object_type') == 'task' and str(n.get('object_id')) == str(t['id']) and 'dépassé' in n.get('subject', '')])
                assert notes, 'pas d\'alerte de dépassement'
                breach = ', alerte de dépassement'
            self.a.app('PUT', '/tasks/%d' % t['id'], {'status': 'done'})
            t = self.get_task(t['id'])
            assert t['slaResolvedAt'] and t['slaRespondedAt'], 'résolution non enregistrée'
            rep = self.a.app('GET', '/projects/%d/contracts/compliance' % self.pid)
            row = next((r for r in rep['tasks'] if r['id'] == t['id']), None)
            assert row and row['resolution']['state'] == 'met', 'tableau mensuel : %s' % row
            if occ:
                assert row['response']['state'] == 'missed', 'prise en charge tardive non comptée : %s' % row['response']
            assert rep['summary']['total'] >= 2, 'synthèse : %s' % rep['summary']
            st, csv = self.a.call('GET', APP + '/projects/%d/contracts/export' % self.pid, raw=True)
            assert 'Panne urgente' in csv, 'export CSV incomplet'
            return 'échéances en heures ouvrées, prise en charge au premier commentaire, recalcul à la priorité%s, résolution, tableau mensuel %s %% / %s %%, CSV' % (
                breach, rep['summary']['responseRate'], rep['summary']['resolutionRate'])
        finally:
            self.a.app('DELETE', '/projects/%d/contracts/%d' % (self.pid, c['id']), ok=None)
            if occ and saved:
                subprocess.run(occ + ['config:app:set', 'gestionprojets', 'settings', '--value', saved], capture_output=True)

    def c_templates(self):
        src_tasks = [t for t in self.tasks()]
        rule = self.a.app('POST', '/projects/%d/rules' % self.pid, {'name': '%s Règle modèle' % self.tag, 'enabled': False, 'trigger': 'task_created',
                                                                   'actions': [{'type': 'set_priority', 'value': 2}]})
        tpl = self.a.app('POST', '/projects/%d/template' % self.pid, {'name': '%s Modèle' % self.tag})
        created = None
        try:
            listed = [x for x in self.b.app('GET', '/templates') if x['id'] == tpl['id']]
            assert listed and listed[0]['taskCount'] == len(src_tasks), 'modèle non proposé : %s' % listed
            assert not any(p['id'] == tpl['id'] for p in as_list(self.a.app('GET', '/projects'), 'projects')), 'modèle affiché dans le portefeuille'
            start = str(date.today() + timedelta(days=30))
            created = self.b.app('POST', '/templates/%d/projects' % tpl['id'], {'name': '%s Depuis modèle' % self.tag, 'startDate': start})
            created = created.get('project', created)
            tasks = as_list(self.b.app('GET', '/projects/%d/tasks' % created['id']), 'tasks')
            assert len(tasks) == len(src_tasks), 'tâches copiées : %d / %d' % (len(tasks), len(src_tasks))
            starts = [t['startDate'] for t in tasks if t.get('startDate')]
            assert not starts or min(starts) == start, 'dates non recalées : %s' % min(starts)
            assert all(t['status'] == 'todo' for t in tasks), 'statuts non remis à zéro'
            if rule:
                rules = as_list(self.b.app('GET', '/projects/%d/rules' % created['id']), 'rules')
                assert any(r['name'] == rule['name'] for r in rules), 'automatisations non reprises'
            return '%d tâches reprises, dates recalées au %s, automatisations, modèle hors portefeuille' % (len(tasks), start)
        finally:
            if created:
                self.b.app('DELETE', '/projects/%d' % created['id'], ok=None)
            self.a.app('DELETE', '/projects/%d' % tpl['id'], ok=None)
            if rule:
                self.a.app('DELETE', '/projects/%d/rules/%d' % (self.pid, rule['id']), ok=None)

    def c_portal(self):
        link = self.a.app('POST', '/projects/%d/portal/links' % self.pid, {'label': '%s Client' % self.tag, 'options': {'tasks': True}})
        st, _ = self.b.call('POST', APP + '/projects/%d/portal/links' % self.pid, {'label': 'x'}, raw=True, ok=None)
        assert st == 403, 'lien créé par un simple membre (HTTP %s)' % st
        anon = Anon(self.a.base)
        token = link['url'].rstrip('/').split('/')[-1]
        base = '/index.php/apps/gestionprojets/portal/' + token
        t = self.new_task('Livrable maquette', clientApproval=True)
        try:
            st, html = anon.call('GET', link['url'], raw=True)
            assert st == 200 and 'gestionprojets-portal' in html, 'page du portail : HTTP %s' % st
            view = anon.call('GET', base + '/data')
            assert view['project']['name'] and 'progress' in view and any(x['title'] == t['title'] for x in view['tasks']), 'contenu du portail incomplet'
            self.a.app('PUT', '/tasks/%d' % t['id'], {'status': 'review'})
            view = anon.call('GET', base + '/data')
            assert any(x['id'] == t['id'] for x in view['approvals']), 'livrable absent des validations'
            st, _ = anon.call('POST', base + '/tasks/%d/decision' % t['id'], {'decision': 'reject'}, raw=True, ok=None)
            assert st == 400, 'refus accepté sans commentaire (HTTP %s)' % st
            anon.call('POST', base + '/tasks/%d/decision' % t['id'], {'decision': 'reject', 'comment': 'Logo trop petit', 'name': 'Jean Client'})
            assert self.get_task(t['id'])['status'] == 'in_progress', 'livrable refusé non repassé en cours'
            self.a.app('PUT', '/tasks/%d' % t['id'], {'status': 'review'})
            anon.call('POST', base + '/tasks/%d/decision' % t['id'], {'decision': 'approve', 'name': 'Jean Client'})
            assert self.get_task(t['id'])['status'] == 'done', 'livrable validé non terminé'
            anon.call('POST', base + '/messages', {'message': '%s Question du client' % self.tag, 'name': 'Jean Client'})
            notes = self.wait(lambda: [n for n in self.a.call('GET', '/ocs/v2.php/apps/notifications/api/v2/notifications') or []
                                       if 'Jean Client' in n.get('subject', '')])
            assert notes, 'équipe non prévenue'
            self.a.app('POST', '/projects/%d/portal/messages' % self.pid, {'message': 'Réponse de l\'équipe', 'linkId': link['id']})
            msgs = anon.call('GET', base + '/data')['messages']
            assert any(m['message'] == 'Réponse de l\'équipe' and not m['fromClient'] for m in msgs), 'réponse de l\'équipe absente du portail'
            uploaded = ''
            if self.project.get('folderId') or self.project.get('hasFolder'):
                boundary = 'gp' + uuid.uuid4().hex
                body = ('--%s\r\nContent-Disposition: form-data; name="file"; filename="%s plan.txt"\r\nContent-Type: text/plain\r\n\r\n' % (boundary, self.tag)).encode() + b'plan' + ('\r\n--%s--\r\n' % boundary).encode()
                up = anon.call('POST', base + '/upload', body, headers={'Content-Type': 'multipart/form-data; boundary=' + boundary})
                assert up['name'].endswith('plan.txt'), 'dépôt : %s' % up
                uploaded = ', dépôt de document'
            self.a.app('PUT', '/projects/%d/portal/links/%d' % (self.pid, link['id']), {'revoked': True})
            st, _ = anon.call('GET', base + '/data', raw=True, ok=None)
            assert st == 404, 'lien révoqué encore utilisable (HTTP %s)' % st
            return 'consultation sans compte, refus commenté puis validation du livrable, messages dans les deux sens%s, révocation' % uploaded
        finally:
            self.a.app('DELETE', '/projects/%d/portal/links/%d' % (self.pid, link['id']), ok=None)
            self.cleanup.append(('task', t['id']))

    def c_mail_inbox(self):
        if not (self.args.maildir and self.args.imap_port and self.args.occ):
            raise Skip('faux serveur IMAP non fourni (--maildir, --imap-port, --occ)')
        occ = shlex.split(self.args.occ)
        code = self.project.get('code')
        if not code:
            raise Skip('projet sans code')
        saved = subprocess.run(occ + ['config:app:get', 'gestionprojets', 'settings'], capture_output=True, text=True).stdout.strip()
        conf = json.loads(saved) if saved else {}
        conf.update({'inbox_enabled': True, 'inbox_host': '127.0.0.1', 'inbox_port': self.args.imap_port, 'inbox_security': 'none',
                     'inbox_user': 'boite', 'inbox_address': 'projets@exemple.test', 'inbox_ack': True, 'inbox_status_mail': True})
        subprocess.run(occ + ['config:app:set', 'gestionprojets', 'settings', '--value', json.dumps(conf)], capture_output=True, check=True)
        subprocess.run(occ + ['config:app:set', 'gestionprojets', 'inbox_password', '--value', 'secret', '--sensitive'], capture_output=True, check=True)
        tg = self.tag.strip('[]')  # les crochets de l'objet désignent un projet : étiquette sans crochets
        sender = 'client.%s@exemple.test' % tg[6:12]
        size = os.path.getsize(self.args.smtp_log) if self.args.smtp_log and os.path.exists(self.args.smtp_log) else 0

        def drop(name, subject, body, attachment=None):
            msg = ('From: "Client Test" <%s>\r\nTo: projets+%s@exemple.test\r\nSubject: %s\r\nMessage-ID: <%s@exemple.test>\r\nMIME-Version: 1.0\r\n'
                   % (sender, code, subject, uuid.uuid4().hex))
            if attachment:
                msg += ('Content-Type: multipart/mixed; boundary="b"\r\n\r\n--b\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n%s\r\n'
                        '--b\r\nContent-Type: text/plain; name="%s"\r\nContent-Disposition: attachment; filename="%s"\r\nContent-Transfer-Encoding: base64\r\n\r\n%s\r\n--b--\r\n'
                        % (body, attachment, attachment, base64.b64encode(b'contenu joint').decode()))
            else:
                msg += 'Content-Type: text/plain; charset=utf-8\r\n\r\n%s\r\n' % body
            with open(os.path.join(self.args.maildir, '%s-%s.eml' % (self.tag, name)), 'wb') as f:
                f.write(msg.encode())

        task = None
        try:
            drop('1', '%s Panne de chauffage' % tg, 'Bonjour,\r\nle chauffage ne marche plus.', '%s releve.txt' % tg)
            self.run_job(occ, 'MailInboxJob')
            found = [t for t in self.tasks() if tg in t['title'] and 'chauffage' in t['title']]
            assert found, 'aucune tâche créée depuis l\'e-mail'
            task = self.get_task(found[0]['id'])
            assert task['requesterEmail'] == sender, 'demandeur non enregistré : %s' % task.get('requesterEmail')
            assert 'chauffage ne marche plus' in (task.get('description') or ''), 'texte du message absent'
            atts = as_list(self.a.app('GET', '/projects/%d/attachments?taskId=%d' % (self.pid, task['id'])), 'attachments')
            has_folder = bool(self.project.get('folderId') or self.project.get('hasFolder'))
            if has_folder:
                assert any('releve.txt' in a['fileName'] for a in atts), 'pièce jointe non rangée avec la tâche'
            ref = ('[#%d]' % task['id']).encode()
            if self.args.smtp_log:
                assert self.wait(lambda: ref in open(self.args.smtp_log, 'rb').read()[size:]), 'pas d\'accusé de réception'
            drop('2', 'RE: [#%d] %s Panne de chauffage' % (task['id'], tg), 'Précision : radiateur du salon.\r\n> Bonjour,\r\n> ancien texte')
            self.run_job(occ, 'MailInboxJob')
            comments = as_list(self.a.app('GET', '/tasks/%d/comments' % task['id']), 'comments')
            assert any('radiateur du salon' in c['message'] and 'ancien texte' not in c['message'] for c in comments), 'réponse non ajoutée en commentaire'
            if self.args.smtp_log:
                before = open(self.args.smtp_log, 'rb').read().count(ref)
                self.a.app('PUT', '/tasks/%d' % task['id'], {'status': 'in_progress'})
                assert self.wait(lambda: open(self.args.smtp_log, 'rb').read().count(ref) > before), 'demandeur non prévenu de la prise en charge'
            return 'tâche créée (demandeur, texte%s), accusé de réception, réponse → commentaire, suivi par e-mail' % (', pièce jointe' if has_folder else '')
        finally:
            if task:
                self.cleanup.append(('task', task['id']))
            if saved:
                subprocess.run(occ + ['config:app:set', 'gestionprojets', 'settings', '--value', saved], capture_output=True)

    def c_shared_folders(self):
        tg = self.tag.strip('[]')
        data = self.a.app('POST', '/shared-folders', {'name': '%s Équipe' % tg})
        folder = next(f for f in data['folders'] if f['name'] == '%s Équipe' % tg)
        other = None
        try:
            self.a.app('PUT', '/shared-folders/projects/%d' % self.pid, {'folderId': folder['id']})
            seen = next((f for f in self.b.app('GET', '/shared-folders')['folders'] if f['id'] == folder['id']), None)
            assert seen and self.pid in seen['projects'], 'dossier d\'équipe non visible du membre : %s' % seen
            st, _ = self.b.call('PUT', APP + '/shared-folders/projects/%d' % self.pid, {'folderId': 'none'}, raw=True, ok=None)
            assert st == 403, 'projet sorti du dossier par un simple membre (HTTP %s)' % st
            other = self.a.app('POST', '/projects', {'name': '%s Second projet' % tg})
            other = other.get('project', other)
            self.a.app('PUT', '/shared-folders/projects/%d' % other['id'], {'folderId': folder['id']})
            r = self.a.app('POST', '/shared-folders/projects/%d/move' % other['id'], {'dir': -1})
            order = next(f for f in r['folders'] if f['id'] == folder['id'])['projects']
            assert order == [other['id'], self.pid], 'ordre dans le dossier : %s' % order
            seen = next(f for f in self.b.app('GET', '/shared-folders')['folders'] if f['id'] == folder['id'])
            assert other['id'] not in seen['projects'], 'projet inaccessible montré au membre'
            r = self.a.app('PUT', '/shared-folders/%s' % folder['id'], {'name': '%s Clients' % tg})
            assert any(f['name'] == '%s Clients' % tg for f in r['folders']), 'dossier non renommé'
            self.a.app('DELETE', '/projects/%d' % other['id'])
            seen = next(f for f in self.a.app('GET', '/shared-folders')['folders'] if f['id'] == folder['id'])
            assert seen['projects'] == [self.pid], 'projet supprimé resté dans le dossier : %s' % seen['projects']
            other = None
            return 'dossier commun visible des membres (projets accessibles seulement), rangement réservé au responsable, ordre, renommage'
        finally:
            if other:
                self.a.app('DELETE', '/projects/%d' % other['id'], ok=None)
            self.a.app('DELETE', '/shared-folders/%s' % folder['id'], ok=None)

    def c_cross_dependencies(self):
        other = self.a.app('POST', '/projects', {'name': '%s Projet aval' % self.tag, 'code': 'AV%s' % self.tag[7:10]})
        try:
            self.a.app('POST', '/projects/%d/members' % other['id'], {'type': 'user', 'principal': self.b.user, 'role': 'manager'})
            start = date.today() + timedelta(days=10)
            up = self.new_task('Amont', startDate=str(start), endDate=str(start + timedelta(days=4)))
            down = self.a.app('POST', '/projects/%d/tasks' % other['id'], {'title': '%s Aval' % self.tag, 'startDate': str(start + timedelta(days=1)), 'endDate': str(start + timedelta(days=3))})
            down = down.get('task', down)
            nxt = self.a.app('POST', '/projects/%d/tasks' % other['id'], {'title': '%s Après' % self.tag, 'startDate': str(start + timedelta(days=4)), 'endDate': str(start + timedelta(days=5))})
            nxt = nxt.get('task', nxt)
            self.a.app('POST', '/projects/%d/dependencies' % other['id'], {'predecessorId': down['id'], 'successorId': nxt['id'], 'type': 'FS'})
            found = self.a.app('GET', '/tasks/%d/cross-dependencies/search?q=%s' % (down['id'], urllib.parse.quote(self.tag + ' Amont')))
            assert any(x['id'] == up['id'] for x in found), 'tâche amont introuvable depuis l\'autre projet'
            res = self.a.app('POST', '/tasks/%d/cross-dependencies' % down['id'], {'predecessorId': up['id']})
            d1 = self.get_task(down['id'])
            assert d1['startDate'] > up['endDate'], 'tâche aval non repoussée à la création du lien (%s)' % d1['startDate']
            st, _ = self.a.call('POST', APP + '/tasks/%d/cross-dependencies' % up['id'], {'predecessorId': down['id']}, raw=True, ok=None)
            assert st == 400, 'boucle entre projets acceptée (HTTP %s)' % st
            new_end = str(date.fromisoformat(up['endDate']) + timedelta(days=7))
            self.a.app('PUT', '/tasks/%d' % up['id'], {'endDate': new_end})
            d2 = self.get_task(down['id'])
            n2 = self.get_task(nxt['id'])
            assert d2['startDate'] > new_end, 'tâche aval non suivie (%s)' % d2['startDate']
            assert n2['startDate'] > d2['endDate'], 'successeur dans le projet aval non décalé'
            notified = self.wait(lambda: [n for n in self.b.call('GET', '/ocs/v2.php/apps/notifications/api/v2/notifications') or []
                                          if self.tag + ' Aval' in json.dumps(n, ensure_ascii=False)])
            assert notified, 'responsable du projet aval non prévenu'
            links = self.a.app('GET', '/tasks/%d/cross-dependencies' % up['id'])
            assert any(x['taskId'] == down['id'] for x in links['successors']), 'lien absent côté amont'
            self.a.app('DELETE', '/cross-dependencies/%d' % res['predecessors'][0]['id'])
            return 'lien amont → aval, décalage à la création et au report (%s → %s), cascade dans le projet aval, notification, boucle refusée' % (up['endDate'], new_end)
        finally:
            self.a.app('DELETE', '/projects/%d' % other['id'], ok=None)

    def c_leveling(self):
        monday = date.today() + timedelta(days=7 - date.today().weekday())
        heavy = self.new_task('Surcharge', startDate=str(monday), endDate=str(monday + timedelta(days=4)), estimatedHours=50, priority=0,
                              assignees=[{'userId': self.a.user, 'allocation': 100}])
        res = self.a.app('GET', '/leveling?projectId=%d' % self.pid)
        mine = [o for o in res['overloads'] if o.get('userId') == self.a.user]
        assert mine, 'surcharge non détectée'
        props = [s for s in res['suggestions'] if s['task']['id'] == heavy['id']]
        assert props, 'aucune solution proposée'
        s = props[0]
        self.a.app('PUT', '/tasks/%d' % heavy['id'], s['patch'])
        after = self.a.app('GET', '/leveling?projectId=%d' % self.pid)
        left = [x for x in after['suggestions'] if x['task']['id'] == heavy['id']]
        before_h = sum(o['excessHours'] for o in mine)
        after_h = sum(o['excessHours'] for o in after['overloads'] if o.get('userId') == self.a.user)
        assert after_h < before_h - 0.4, 'solution appliquée sans effet (%s h → %s h au-delà de la capacité)' % (before_h, after_h)
        return 'surcharge détectée (%s h au-delà de la capacité), solution « %s » appliquée → %s h (%d proposition(s) restante(s))' % (before_h, s['kind'], after_h, len(left))

    def c_weather(self):
        before = self.a.app('GET', '/projects/%d/weather' % self.pid)
        st, _ = self.b.call('PUT', APP + '/projects/%d/weather' % self.pid, {'weather': 'sunny'}, raw=True, ok=None)
        assert st == 403, 'météo donnée par un simple membre (HTTP %s)' % st
        res = self.a.app('PUT', '/projects/%d/weather' % self.pid, {'weather': 'rainy', 'comment': '%s Livraison décalée' % self.tag})
        assert res['current']['weather'] == 'rainy', 'météo non enregistrée'
        projects = as_list(self.a.app('GET', '/projects'), 'projects')
        mine = next(p for p in projects if p['id'] == self.pid)
        assert mine.get('weather', {}).get('weather') == 'rainy', 'météo absente du portefeuille'
        report = self.a.app('GET', '/weather')
        row = next(p for p in report['projects'] if p['id'] == self.pid)
        assert row['weather']['comment'].endswith('Livraison décalée') and report['counts']['rainy'] >= 1, 'synthèse incorrecte'
        if before.get('current'):
            self.a.app('PUT', '/projects/%d/weather' % self.pid, {'weather': before['current']['weather'], 'comment': before['current'].get('comment') or ''})
        return 'météo 🌧️ + commentaire, visible au portefeuille et dans la synthèse, refusée au simple membre'

    # ------------------------------------------------------------------ webmail
    def c_webmail(self):
        if not self.args.webmail_account:
            raise Skip('agenda du webmail non vérifié (--webmail-account)')
        t = self.task or self._no_task()
        base = '/index.php/apps/webmail/api/accounts/%s/calendar' % self.args.webmail_account
        cals = self.a.call('GET', base + '/calendars')
        key = 'nc:app:app-generated--gestionprojets--project-%d' % self.pid
        assert any(c['key'] == key for c in cals.get('calendars', [])), 'agenda du projet absent du webmail'
        start = date.today()
        events = self.a.call('GET', base + '/events?calendar=%s&start=%sT00:00:00Z&end=%sT00:00:00Z&tz=Europe/Paris'
                             % (urllib.parse.quote(key), start, start + timedelta(days=60)))
        mine = [e for e in events.get('events', []) if e['id'] == 'task-%d.ics' % t['id']]
        assert mine, 'tâche de contrôle absente de l\'agenda du webmail'
        return 'agenda du projet affiché, « %s »' % mine[0]['subject'][-30:]

    def c_webmail_tasks(self):
        if not self.args.webmail_account:
            raise Skip('tâches du webmail non vérifiées (--webmail-account)')
        t = self.task or self._no_task()
        base = '/index.php/apps/webmail/api/accounts/%s/tasks' % self.args.webmail_account
        key = 'nc:app:app-generated--gestionprojets--tasks-%d' % self.pid
        lists = self.a.call('GET', base + '/lists').get('lists', [])
        assert any(l['key'] == key for l in lists), 'liste du projet absente des Tâches du webmail'
        items = self.a.call('GET', base + '?completed=1&list=' + urllib.parse.quote(key)).get('tasks', [])
        assert any(i['id'] == 'task-%d.ics' % t['id'] for i in items), 'tâche de contrôle absente'
        done = self.get_task(t['id'])['status'] == 'done'
        self.a.call('POST', base + '/complete', {'list': key, 'taskId': 'task-%d.ics' % t['id'], 'done': not done})
        assert self.wait(lambda: (self.get_task(t['id'])['status'] == 'done') != done), 'case cochée sans effet sur la tâche'
        mine = any(l['key'].endswith('--my-tasks') for l in lists)
        return 'liste du projet' + (' et « Mes tâches de projet »' if mine else '') + ', cocher → tâche'

    # ------------------------------------------------------------------ interface
    def c_ui(self):
        if not self.args.ui:
            raise Skip('interface non vérifiée (--ui)')
        script = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'verifier_interface.js')
        out = subprocess.run(['node', script, self.args.url, self.args.user, str(self.pid)], capture_output=True, text=True, timeout=600)
        failed = [line for line in out.stdout.splitlines() if line.startswith('✗')]
        assert out.returncode == 0 and not failed, '; '.join(failed)[:300] or out.stderr[-300:]
        return '%d vue(s) sans erreur' % sum(1 for line in out.stdout.splitlines() if line.startswith('✓'))

    def c_mobile(self):
        if not self.args.ui:
            raise Skip('web-app non vérifiée (--ui)')
        script = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'verifier_mobile.js')
        out = subprocess.run(['node', script, self.args.url, self.args.user, str(self.pid)], capture_output=True, text=True, timeout=600)
        print(out.stdout.rstrip())
        failed = [line for line in out.stdout.splitlines() if line.startswith('✗')]
        assert out.returncode == 0 and not failed, '; '.join(failed)[:400] or out.stderr[-300:]
        return '%d vérification(s) : écrans, hors connexion, QR code, push chiffré' % sum(1 for line in out.stdout.splitlines() if line.startswith('✓'))

    # ------------------------------------------------------------------ déroulé
    def main(self):
        print('Vérification des intégrations — projet %d sur %s (%s)\n' % (self.pid, self.args.url, self.tag))
        steps = [
            ('Projet', 'Lecture du projet et intégrations reliées', self.c_project),
            ('Tâches', 'Création d\'une tâche de contrôle', self.c_task),
            ('Commentaires', 'Commentaire avec mention', self.c_comment),
            ('Notifications', 'Notification du membre', self.c_notifications),
            ('Activité', 'Flux « Projets »', self.c_activity),
            ('Recherche unifiée', 'Projets et tâches', self.c_search),
            ('Tableau de bord', 'Widget « Mes tâches de projet »', self.c_dashboard),
            ('Smart Picker', 'Aperçu de lien d\'une tâche', self.c_reference),
            ('Agenda (CalDAV)', 'Événement, avancement, déplacement', self.c_caldav_event),
            ('Tâches (CalDAV)', 'Listes de tâches', self.c_caldav_todo),
            ('Agenda (réunions)', 'Réunions du projet', self.c_meetings),
            ('Abonnement iCal', 'Flux public', self.c_ical),
            ('Widget public', 'Page publique du projet', self.c_widget),
            ('Contacts', 'Carnet CardDAV, parties prenantes', self.c_contacts),
            ('Mail', 'Rapport d\'avancement', self.c_mail),
            ('Files', 'Dépôt, bandeau, suppression', self.c_files),
            ('Photos', 'Album tenu à jour', self.c_photos),
            ('Recognize', 'Étiquettes des images', self.c_recognize),
            ('Text', 'Document collaboratif', self.c_text),
            ('Whiteboard', 'Tableau blanc', self.c_whiteboard),
            ('Talk', 'Publication et commande du bot', self.c_talk),
            ('Element / Matrix', 'Publication dans le salon', self.c_matrix),
            ('Mattermost', 'Publication et commande /projet', self.c_mattermost),
            ('Rocket.Chat', 'Publication et commande !projet', self.c_rocketchat),
            ('Element (chat)', 'Panneau « Nextcloud » du chat', self.c_element_widget),
            ('Deck', 'Synchronisation dans les deux sens', self.c_deck),
            ('Tables', 'Synchronisation dans les deux sens', self.c_tables),
            ('Formulaires', 'Réponse → tâche, suivi du demandeur', self.c_forms),
            ('Notes', 'Cases à cocher synchronisées', self.c_notes),
            ('Collectives', 'Page « Suivi du projet »', self.c_collectives),
            ('Webmail', 'Agendas de projet dans l\'agenda', self.c_webmail),
            ('Webmail', 'Listes de tâches de projet', self.c_webmail_tasks),
            ('Cospend', 'Dépenses du projet', self.c_simple('/projects/%d/expenses', 'dépenses', 'cospendProjectId', 'projet Cospend')),
            ('Bookmarks / Passwords', 'Accès du projet', self.c_simple('/projects/%d/credentials', 'accès')),
            ('Maps', 'Lieux du projet', self.c_simple('/projects/%d/places', 'lieux', 'mapFolderId', 'carte Maps')),
            ('Polls', 'Sondages du projet', self.c_simple('/projects/%d/polls', 'sondages')),
            ('News', 'Flux de veille', self.c_news),
            ('Analytics', 'Source de données', self.c_analytics),
            ('Échanges', 'Import et export MS Project, Excel, CSV', self.c_exchange),
            ('Comptes de messagerie', 'Correspondance des comptes', self.c_chat_accounts),
            ('Validation', 'Circuit d\'approbation des tâches', self.c_approval),
            ('Tâches récurrentes', 'Occurrence suivante à la clôture', self.c_recurrence),
            ('Risques', 'Registre, criticité, traitement', self.c_risks),
            ('Planning de référence', 'Écarts au planning figé', self.c_baseline),
            ('Ressources', 'Plan de charge', self.c_workload),
            ('Actions groupées', 'Statut, décalage, affectation, suppression', self.c_bulk),
            ('Vues enregistrées', 'Vues personnelles et partagées', self.c_views),
            ('Chronomètre', 'Démarrage, bascule, enregistrement', self.c_timer),
            ('Récapitulatif', 'Préférences et aperçu hebdomadaire', self.c_digest),
            ('Réunion d\'équipe', 'Revue, fil Element, compte rendu', self.c_review),
            ('Équipements', 'QR code, maintenance préventive, intervention', self.c_equipment),
            ('Automatisations', 'Règles quand / si / alors', self.c_rules),
            ('Absences', 'Capacité et remplaçant', self.c_absences),
            ('Météo des projets', 'Météo, portefeuille, synthèse', self.c_weather),
            ('Rapports d\'intervention', 'Signature, PDF, temps, équipement', self.c_intervention_report),
            ('Feuilles de temps', 'Soumission, validation, verrouillage, export', self.c_timesheets),
            ('Suivi financier', 'Valeur acquise, prévision, alertes, refacturation', self.c_finance),
            ('Dépendances entre projets', 'Report en cascade, notification', self.c_cross_dependencies),
            ('Nivellement de la charge', 'Surcharges, solutions appliquées', self.c_leveling),
            ('Stock de pièces', 'Rapport → sortie de stock, alerte, coût projet, réapprovisionnement', self.c_stock),
            ('E-mail → tâche', 'Relève IMAP, tâche, pièces jointes, accusé, réponse en commentaire', self.c_mail_inbox),
            ('Portail client', 'Lien sans compte, validation des livrables, messages, dépôt', self.c_portal),
            ('Dossiers d\'équipe', 'Dossiers communs, droits, ordre, renommage', self.c_shared_folders),
            ('Modèles de projets', 'Enregistrer comme modèle, créer avec dates recalées', self.c_templates),
            ('Contrats et délais (SLA)', 'Échéances ouvrées, prise en charge, alertes, tableau mensuel', self.c_sla),
            ('Interface', 'Toutes les vues (Playwright)', self.c_ui),
            ('Web-app mobile', 'Téléphone simulé, hors connexion, push', self.c_mobile),
        ]
        if self.args.only:
            wanted = set(self.args.only.split(','))
            steps = [s for s in steps if getattr(s[2], '__name__', '') in wanted]
        try:
            for area, name, fn in steps:
                self.run(area, name, fn)
        finally:
            self.clean()
        counts = {s: sum(1 for r in self.results if r['status'] == s) for s in ('ok', 'ignoré', 'ÉCHEC')}
        print('\n%d vérifiée(s), %d ignorée(s), %d en échec' % (counts['ok'], counts['ignoré'], counts['ÉCHEC']))
        if self.args.json:
            with open(self.args.json, 'w', encoding='utf-8') as f:
                json.dump({'project': self.pid, 'tag': self.tag, 'results': self.results}, f, ensure_ascii=False, indent=2)
        return 1 if counts['ÉCHEC'] else 0

    def clean(self):
        for kind, ref in reversed(self.cleanup):
            try:
                if kind == 'task':
                    self.a.app('DELETE', '/tasks/%d' % ref, ok=None)
                elif kind == 'file':
                    self.a.dav('DELETE', ref, ok=None)
                elif kind == 'note':
                    self.a.call('DELETE', '/index.php/apps/notes/api/v1/notes/%d' % ref, ok=None)
                elif kind == 'card':
                    self.a.call('DELETE', '/index.php/apps/deck/api/v1.0/boards/%d/stacks/%d/cards/%d' % ref, ok=None)
                elif kind == 'attachment':
                    self.a.app('DELETE', '/attachments/%d?deleteFile=1' % ref, ok=None)
                elif kind == 'risk':
                    self.a.app('DELETE', '/risks/%d' % ref, ok=None)
                elif kind == 'baseline':
                    pid, bid, previous = ref
                    self.a.app('DELETE', '/projects/%d/baselines/%d' % (pid, bid), ok=None)
                    if previous:
                        self.a.app('PUT', '/projects/%d/baseline' % pid, {'baselineId': previous}, ok=None)
                elif kind == 'row':
                    self.a.call('DELETE', '/index.php/apps/tables/api/1/rows/%d' % ref, ok=None)
            except Exception:  # noqa: BLE001 — nettoyage au mieux
                pass


def parse():
    p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    p.add_argument('--url', required=True)
    p.add_argument('--project', type=int, required=True)
    p.add_argument('--user', required=True, help='gestionnaire du projet, « identifiant:mot de passe »')
    p.add_argument('--member', required=True, help='autre membre du projet, « identifiant:mot de passe »')
    p.add_argument('--smtp-log')
    p.add_argument('--maildir', help='dossier des messages du faux serveur IMAP (tests/integration/fake_mail.py)')
    p.add_argument('--imap-port', type=int, help='port du faux serveur IMAP')
    p.add_argument('--matrix-log')
    p.add_argument('--matrix-url', help='faux serveur Matrix (réponses simulées dans le fil de la réunion)')
    p.add_argument('--mattermost-log', help='journal du faux serveur Mattermost (tests/integration/fake_mattermost.py)')
    p.add_argument('--mattermost-url', help='serveur Mattermost, pour tester la commande /projet')
    p.add_argument('--mattermost-token', help='jeton du bot Mattermost (recherche du compte de --user)')
    p.add_argument('--mattermost-command-token', help='jeton de la commande /projet enregistré dans Gestion de projets')
    p.add_argument('--rocketchat-log', help='journal du faux serveur Rocket.Chat (tests/integration/fake_rocketchat.py)')
    p.add_argument('--rocketchat-url', help='serveur Rocket.Chat, pour tester la commande !projet')
    p.add_argument('--rocketchat-user-id', help='identifiant du compte bot Rocket.Chat')
    p.add_argument('--rocketchat-token', help='jeton d\'accès personnel du bot Rocket.Chat')
    p.add_argument('--rocketchat-webhook-token', help='jeton du webhook !projet enregistré dans Gestion de projets')
    p.add_argument('--webmail-account')
    p.add_argument('--widget')
    p.add_argument('--widget-token')
    p.add_argument('--occ', help='commande occ (tâches de fond des automatisations), ex. « php /srv/nextcloud/occ »')
    p.add_argument('--ui', action='store_true')
    p.add_argument('--only', help='vérifications à lancer seules (noms des méthodes séparés par des virgules, ex. c_timesheets)')
    p.add_argument('--json')
    p.add_argument('-v', '--verbose', action='store_true')
    return p.parse_args()


if __name__ == '__main__':
    sys.exit(Verifier(parse()).main())
