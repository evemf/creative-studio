"""Create local configuration without overwriting existing secrets."""
from pathlib import Path
import secrets, getpass
root=Path(__file__).resolve().parents[1]
path=root/'.env'
if path.exists():
    print('.env ya existe; no se modifica.')
else:
    email=input('Correo administrador: ').strip()
    if '@' not in email or any(c in email for c in '\n\r#$ '): raise SystemExit('Correo inválido')
    password=secrets.token_urlsafe(24)
    config=(root/'.env.example').read_text().replace('REPLACE_WITH_64_RANDOM_HEX',secrets.token_hex(32)).replace('admin@example.com',email).replace('REPLACE_WITH_LONG_RANDOM_PASSWORD',password)
    import os
    with os.fdopen(os.open(path,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600),'w') as f: f.write(config)
    print('Contraseña inicial (guárdala):',password)
print('Ejecuta docker compose up -d --build')
