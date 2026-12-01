#!/usr/bin/env python3
"""
Faux serveurs de messagerie pour les tests d'intégration (sans chiffrement) :

  IMAP : sert les fichiers .eml d'un dossier comme boîte de réception (UID stables, drapeau \\Seen en mémoire) ;
  SMTP : accepte tous les messages et les ajoute à un journal.

  python3 fake_mail.py --imap-port 1143 --smtp-port 2525 --maildir /tmp/boite --smtp-log /tmp/smtp.log --user boite --password secret
"""
import argparse
import os
import re
import socketserver
import threading

ARGS = None
LOCK = threading.Lock()
UIDS = {}      # nom de fichier → UID
SEEN = set()   # UID lus


def messages():
    """UID → chemin, dans l'ordre d'arrivée (nom de fichier)."""
    with LOCK:
        for name in sorted(os.listdir(ARGS.maildir)):
            if name.endswith('.eml') and name not in UIDS:
                UIDS[name] = len(UIDS) + 1
        return {uid: os.path.join(ARGS.maildir, name) for name, uid in UIDS.items() if os.path.exists(os.path.join(ARGS.maildir, name))}


class Imap(socketserver.StreamRequestHandler):
    def send(self, line):
        self.wfile.write(line.encode() + b'\r\n')

    def handle(self):
        self.send('* OK fake IMAP ready')
        while True:
            raw = self.rfile.readline()
            if not raw:
                return
            line = raw.decode('utf-8', 'replace').rstrip('\r\n')
            parts = line.split(' ', 2)
            if len(parts) < 2:
                continue
            tag, cmd = parts[0], parts[1].upper()
            rest = parts[2] if len(parts) > 2 else ''
            if cmd == 'LOGIN':
                creds = re.findall(r'"((?:[^"\\]|\\.)*)"|(\S+)', rest)
                vals = [a or b for a, b in creds]
                if vals[:2] == [ARGS.user, ARGS.password]:
                    self.send(tag + ' OK LOGIN completed')
                else:
                    self.send(tag + ' NO [AUTHENTICATIONFAILED] Invalid credentials')
            elif cmd == 'CAPABILITY':
                self.send('* CAPABILITY IMAP4rev1')
                self.send(tag + ' OK')
            elif cmd in ('SELECT', 'EXAMINE'):
                msgs = messages()
                self.send('* %d EXISTS' % len(msgs))
                self.send('* OK [UIDVALIDITY 1] UIDs valid')
                self.send(tag + ' OK [READ-WRITE] SELECT completed')
            elif cmd == 'UID':
                sub = rest.split(' ', 2)
                op = sub[0].upper()
                if op == 'SEARCH':
                    unseen = [str(u) for u in sorted(messages()) if u not in SEEN]
                    self.send('* SEARCH' + ('' if not unseen else ' ' + ' '.join(unseen)))
                    self.send(tag + ' OK SEARCH completed')
                elif op == 'FETCH':
                    uid = int(sub[1])
                    path = messages().get(uid)
                    if path:
                        data = open(path, 'rb').read()
                        self.wfile.write(('* %d FETCH (UID %d BODY[] {%d}\r\n' % (uid, uid, len(data))).encode() + data + b')\r\n')
                    self.send(tag + ' OK FETCH completed')
                elif op == 'STORE':
                    SEEN.add(int(sub[1]))
                    self.send('* %s FETCH (FLAGS (\\Seen))' % sub[1])
                    self.send(tag + ' OK STORE completed')
                else:
                    self.send(tag + ' BAD unknown UID command')
            elif cmd == 'NOOP':
                self.send(tag + ' OK')
            elif cmd == 'LOGOUT':
                self.send('* BYE')
                self.send(tag + ' OK LOGOUT completed')
                return
            else:
                self.send(tag + ' BAD unknown command')


class Smtp(socketserver.StreamRequestHandler):
    def send(self, line):
        self.wfile.write(line.encode() + b'\r\n')

    def handle(self):
        self.send('220 fake SMTP ready')
        while True:
            raw = self.rfile.readline()
            if not raw:
                return
            cmd = raw.decode('utf-8', 'replace').strip().upper()
            if cmd.startswith('EHLO'):
                self.send('250-fake')
                self.send('250 8BITMIME')
            elif cmd.startswith('HELO') or cmd.startswith('MAIL') or cmd.startswith('RCPT') or cmd.startswith('RSET') or cmd.startswith('NOOP'):
                self.send('250 OK')
            elif cmd == 'DATA':
                self.send('354 End data with <CR><LF>.<CR><LF>')
                lines = []
                while True:
                    l = self.rfile.readline()
                    if not l or l in (b'.\r\n', b'.\n'):
                        break
                    lines.append(l[1:] if l.startswith(b'..') else l)
                with LOCK, open(ARGS.smtp_log, 'ab') as f:
                    f.write(b''.join(lines) + b'\n----- fin du message -----\n')
                self.send('250 OK queued')
            elif cmd == 'QUIT':
                self.send('221 Bye')
                return
            else:
                self.send('250 OK')


class Server(socketserver.ThreadingTCPServer):
    allow_reuse_address = True
    daemon_threads = True


def main():
    global ARGS
    p = argparse.ArgumentParser()
    p.add_argument('--imap-port', type=int, default=1143)
    p.add_argument('--smtp-port', type=int, default=2525)
    p.add_argument('--maildir', required=True)
    p.add_argument('--smtp-log', required=True)
    p.add_argument('--user', default='boite')
    p.add_argument('--password', default='secret')
    ARGS = p.parse_args()
    os.makedirs(ARGS.maildir, exist_ok=True)
    imap = Server(('127.0.0.1', ARGS.imap_port), Imap)
    smtp = Server(('127.0.0.1', ARGS.smtp_port), Smtp)
    threading.Thread(target=smtp.serve_forever, daemon=True).start()
    imap.serve_forever()


if __name__ == '__main__':
    main()
