import os
from pathlib import Path
from pydantic import BaseModel

ROOT = Path(__file__).resolve().parents[1]
DATA_DIR = Path(os.getenv("DATA_DIR", "/data" if Path('/data').exists() else str(ROOT / 'runtime')))
DATA_DIR.mkdir(parents=True, exist_ok=True)
MEDIA_DIR = DATA_DIR / 'media'
MEDIA_DIR.mkdir(parents=True, exist_ok=True)
DB_URL = os.getenv('DATABASE_URL', f'sqlite:///{DATA_DIR / "studio.db"}')
SECRET = os.getenv('APP_SECRET', '')
ADMIN_EMAIL = os.getenv('ADMIN_EMAIL', '')
ADMIN_PASSWORD = os.getenv('ADMIN_PASSWORD', '')
PUBLIC_BASE_URL = os.getenv('PUBLIC_BASE_URL','http://localhost:8095').rstrip('/')
SESSION_HTTPS_ONLY = os.getenv('SESSION_HTTPS_ONLY','false').lower() == 'true'
OLLAMA_URL = os.getenv('OLLAMA_URL','http://localhost:11434').rstrip('/')
OLLAMA_MODEL = os.getenv('OLLAMA_MODEL','qwen2.5:3b')
