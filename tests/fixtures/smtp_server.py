"""Minimal SMTP server for tests: implicit TLS or STARTTLS, AUTH PLAIN/LOGIN, writes each DATA to a file."""
import base64, socket, ssl, sys, threading
mode, port, cert, key, user, password, out = sys.argv[1], int(sys.argv[2]), sys.argv[3], sys.argv[4], sys.argv[5], sys.argv[6], sys.argv[7]
auth_methods = sys.argv[8] if len(sys.argv) > 8 else "PLAIN LOGIN"
ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER); ctx.load_cert_chain(cert, key)
srv = socket.socket(); srv.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1); srv.bind(("127.0.0.1", port)); srv.listen(5)
print("ready", flush=True)

def serve(conn):
    try:
        if mode == "tls": conn = ctx.wrap_socket(conn, server_side=True)
        f = conn.makefile("rb"); w = lambda s: conn.sendall((s + "\r\n").encode())
        w("220 test ESMTP"); tls = mode == "tls"; authed = False
        while True:
            line = f.readline()
            if not line: return
            cmd = line.decode().rstrip("\r\n"); up = cmd.upper()
            if up.startswith("EHLO"):
                w("250-test"); 
                if not tls: w("250-STARTTLS")
                w("250 AUTH " + auth_methods)
            elif up == "STARTTLS":
                w("220 go"); conn = ctx.wrap_socket(conn, server_side=True); f = conn.makefile("rb"); tls = True
                w = lambda s, c=conn: c.sendall((s + "\r\n").encode())
            elif up.startswith("AUTH PLAIN "):
                _, u, p = base64.b64decode(cmd[11:]).split(b"\0")
                authed = (u.decode(), p.decode()) == (user, password); w("235 ok" if authed else "535 bad")
            elif up == "AUTH LOGIN":
                w("334 VXNlcm5hbWU6"); u = base64.b64decode(f.readline().strip()).decode()
                w("334 UGFzc3dvcmQ6"); p = base64.b64decode(f.readline().strip()).decode()
                authed = (u, p) == (user, password); w("235 ok" if authed else "535 bad")
            elif up.startswith("MAIL FROM"): w("250 ok" if authed and tls else "530 auth required")
            elif up.startswith("RCPT TO"): w("250 ok")
            elif up == "DATA":
                w("354 end with ."); data = b""
                while True:
                    l = f.readline()
                    if l in (b".\r\n", b""): break
                    data += l
                open(out, "ab").write(data + b"\n=====\n"); w("250 queued")
            elif up == "QUIT": w("221 bye"); return
            else: w("500 ?")
    except Exception as e:
        print("server error", e, flush=True)
    finally:
        conn.close()

while True:
    c, _ = srv.accept(); threading.Thread(target=serve, args=(c,), daemon=True).start()
