# Codex 2026-12-12 01:26 CET: disposable accounts, verified TLS and local message delivery.
import json, socket, secrets, ssl, base64, sys
host = sys.argv[1]
def api(action, user='', password='', confirm=''):
    with socket.socket(socket.AF_UNIX) as s:
        s.settimeout(4)
        s.connect('/run/isp-prosody/accounts.sock')
        s.sendall(json.dumps(dict(action=action,user=user,password=password,confirm=confirm)).encode()+b'\n')
        return json.loads(s.makefile('rb').readline())
def until(s, end):
    data=b''
    while end not in data:
        chunk=s.recv(8192)
        assert chunk and len(data)<65536
        data+=chunk
    return data
def login(u,p,allowed=True):
    s=socket.create_connection(('127.0.0.1',5222),5)
    stream=("<stream:stream to='%s' xmlns='jabber:client' xmlns:stream='http://etherx.jabber.org/streams' version='1.0'>"%host).encode()
    s.sendall(stream)
    f=until(s,b'</stream:features>')
    assert b'required' in f and b'mechanism' not in f
    s.sendall(b"<starttls xmlns='urn:ietf:params:xml:ns:xmpp-tls'/>")
    assert b'proceed' in until(s,b'>')
    s=ssl.create_default_context().wrap_socket(s,server_hostname=host)
    s.sendall(stream)
    f=until(s,b'</stream:features>')
    assert b'PLAIN' in f and b'jabber:iq:register' not in f
    auth=base64.b64encode(('\0'+u+'\0'+p).encode())
    s.sendall(b"<auth xmlns='urn:ietf:params:xml:ns:xmpp-sasl' mechanism='PLAIN'>"+auth+b"</auth>")
    assert (b'success' if allowed else b'failure') in until(s,b'>')
    if not allowed:
        s.close()
        return
    s.sendall(stream)
    until(s,b'</stream:features>')
    s.sendall(b"<iq type='set' id='b'><bind xmlns='urn:ietf:params:xml:ns:xmpp-bind'><resource>qa</resource></bind></iq>")
    assert (u+'@'+host+'/qa').encode() in until(s,b'</iq>')
    s.sendall(b'<presence/>')
    return s
created=[]
try:
    assert api('list')['host']==host
    assert api('create','bad name','x'*18)=='invalid'
    a,b=['qa'+secrets.token_hex(8) for i in range(2)]
    p=secrets.token_urlsafe(27)
    assert api('create',a,'small')=='password'
    for u in (a,b):
        assert api('create',u,p)=='ok'
        created.append(u)
        assert api('create',u,p)=='exists'
    assert api('delete',a,confirm=a+'@'+host)=='invalid'
    print('creation and guards OK')
    x=login(a,p); y=login(b,p)
    x.sendall(("<message to='%s@%s/qa' type='chat'><body>isp-test</body></message>"%(b,host)).encode())
    assert b'isp-test' in until(y,b'</message>')
    print('TLS, login, message OK')
    # Verify device list storage for a disposable identity, without real device keys.
    x.sendall(b"<iq type='set' id='pep'><pubsub xmlns='http://jabber.org/protocol/pubsub'><publish node='urn:xmpp:omemo:2:devices'><item id='current'><devices xmlns='urn:xmpp:omemo:2'><device id='42'/></devices></item></publish></pubsub></iq>")
    assert b'result' in until(x,b'</iq>')
    x.sendall(b"<iq type='get' id='query'><pubsub xmlns='http://jabber.org/protocol/pubsub'><items node='urn:xmpp:omemo:2:devices'/></pubsub></iq>")
    assert b'urn:xmpp:omemo:2:devices' in until(x,b'</iq>')
    print('PEP device list OK')
    assert api('disable',a)=='ok'
    until(x,b'</stream:stream>')
    login(a,p,False)
    assert api('enable',a)=='ok'
    new=secrets.token_urlsafe(25)
    assert api('password',a,new)=='ok'
    login(a,p,False)
    login(a,new).close()
    print('disconnect, disable, enable, reset OK')
finally:
    for u in created:
        api('disable',u)
        assert api('delete',u,confirm=u+'@'+host)=='ok'
    assert not set(created).intersection(row['name'] for row in api('list')['users'])
    print('cleanup OK')
