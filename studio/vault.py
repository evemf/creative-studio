import os,json,base64,hashlib
from cryptography.fernet import Fernet
from studio.config import SECRET
from studio.db import SessionLocal,SecretCredential

def cipher():
    key=os.getenv('VAULT_KEY') or base64.urlsafe_b64encode(hashlib.sha256(('vault-v1:'+SECRET).encode()).digest()).decode()
    return Fernet(key.encode())

def save(db,brand_id,uid,token):
    if not uid.isdigit() or not token or len(token)>4096: raise ValueError('Credenciales inválidas')
    row=db.get(SecretCredential,brand_id) or SecretCredential(brand_id=brand_id)
    row.encrypted=cipher().encrypt(json.dumps([uid,token]).encode()).decode();db.add(row);db.commit()

def load(brand_id):
    with SessionLocal() as db:
        row=db.get(SecretCredential,brand_id)
        return tuple(json.loads(cipher().decrypt(row.encrypted.encode()))) if row else None
