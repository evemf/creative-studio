import base64, hashlib, hmac, secrets
from fastapi import HTTPException, Request
from studio.config import SECRET

def hash_password(password):
 salt=secrets.token_bytes(16)
 derived=hashlib.scrypt(password.encode(),salt=salt,n=2**14,r=8,p=1)
 return 'scrypt$'+base64.urlsafe_b64encode(salt+derived).decode()

def verify_password(password,encoded):
 try:
  tag,value=encoded.split('$',1)
  if tag!='scrypt':return False
  raw=base64.urlsafe_b64decode(value.encode())
  actual=hashlib.scrypt(password.encode(),salt=raw[:16],n=2**14,r=8,p=1)
  return hmac.compare_digest(actual,raw[16:])
 except (ValueError,TypeError):return False

def require_login(request:Request):
 if not request.session.get('user_id'):raise HTTPException(401,'Inicia sesión')

def csrf_token(request:Request):
 if not request.session.get('csrf'):request.session['csrf']=secrets.token_urlsafe(32)
 return request.session['csrf']

def check_csrf(request:Request,form):
 expected=request.session.get('csrf','')
 received=str(form.get('csrf',''))
 if not expected or not hmac.compare_digest(expected,received):raise HTTPException(403,'CSRF inválido')
