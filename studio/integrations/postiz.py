"""Postiz Public API adapter. Posts are only sent after explicit user approval.

Official specs: https://docs.postiz.com/public-api/introduction
No social OAuth tokens are stored in Creative Studio.
"""
from datetime import datetime, timezone
from pathlib import Path
import mimetypes
import httpx


class PostizError(Exception):
    pass


PLATFORMS = {'instagram', 'instagram-standalone', 'facebook', 'tiktok'}


class PostizClient:
    def __init__(self, base_url: str, api_key: str, client: httpx.Client | None = None):
        if not api_key:
            raise PostizError('Falta la clave API de Postiz')
        self.base_url = base_url.rstrip('/')
        if not (self.base_url.startswith('http://') or self.base_url.startswith('https://')):
            raise PostizError('URL del proveedor no válida')
        self.client = client or httpx.Client(timeout=90, headers={'Authorization': api_key})
        self.owns_client = client is None

    def close(self):
        if self.owns_client:
            self.client.close()

    def __enter__(self):
        return self

    def __exit__(self, *args):
        self.close()

    def _json(self, response):
        try:
            response.raise_for_status()
            return response.json()
        except (httpx.HTTPError, ValueError) as exc:
            raise PostizError(f'La API de Postiz devolvió un error: {str(exc)[:160]}') from exc

    def integrations(self):
        result = self._json(self.client.get(self.base_url + '/integrations'))
        if not isinstance(result, list):
            raise PostizError('Respuesta de integraciones inesperada')
        return [v for v in result if isinstance(v, dict) and v.get('identifier') in PLATFORMS and not v.get('disabled')]

    def verify_integration(self, integration_id: str, platform: str):
        integration = next((x for x in self.integrations() if x.get('id') == integration_id), None)
        if not integration:
            raise PostizError('La integración no está autorizada en tu instancia Postiz')
        if platform == 'instagram' and integration['identifier'] in ('instagram', 'instagram-standalone'):
            return integration
        if platform != integration.get('identifier'):
            raise PostizError('La integración pertenece a otra red social')
        return integration

    def upload(self, path: Path):
        if not path.is_file():
            raise PostizError('No se encuentra el archivo de la publicación')
        mime = mimetypes.guess_type(path.name)[0] or 'application/octet-stream'
        with path.open('rb') as file:
            result = self._json(self.client.post(
                self.base_url + '/upload',
                files={'file': (path.name, file, mime)},
                data={'adjust': 'false'},
            ))
        if not isinstance(result, dict) or not result.get('id') or not result.get('path'):
            raise PostizError('Postiz no confirmó el archivo subido')
        return {'id': result['id'], 'path': result['path']}

    @staticmethod
    def settings(platform: str, kind: str, title: str, ai_generated: bool = True):
        if platform == 'instagram':
            return {'__type': 'instagram', 'post_type': 'story' if kind == 'story' else 'post', 'made_with_ai': ai_generated}
        if platform == 'instagram-standalone':
            return {'__type': 'instagram-standalone', 'post_type': 'story' if kind == 'story' else 'post', 'made_with_ai': ai_generated}
        if platform == 'facebook':
            return {'__type': 'facebook'}
        if platform == 'tiktok':
            if kind != 'reel':
                raise PostizError('Las stories no se publican como stories en TikTok')
            # Always choose manual TikTok inbox upload until direct-post audit, explicit consent,
            # and product-specific requirements have been independently verified.
            return {
                '__type': 'tiktok', 'title': title[:90],
                'privacy_level': 'SELF_ONLY', 'duet': False, 'stitch': False,
                'comment': True, 'autoAddMusic': 'no',
                'brand_content_toggle': False, 'brand_organic_toggle': False,
                'video_made_with_ai': ai_generated,
                'content_posting_method': 'UPLOAD',
            }
        raise PostizError('Red social no compatible')

    def schedule(self, integration: dict, media: dict, caption: str, title: str, kind: str, when: datetime):
        platform = integration['identifier']
        if platform not in PLATFORMS:
            raise PostizError('Red social no compatible')
        if when.tzinfo is None:
            # Local times must be resolved at the application boundary.
            raise PostizError('La fecha de publicación necesita una zona horaria')
        date = when.astimezone(timezone.utc).isoformat(timespec='milliseconds').replace('+00:00', 'Z')
        payload = {
            'type': 'schedule', 'date': date, 'shortLink': False, 'tags': [],
            'posts': [{
                'integration': {'id': integration['id']},
                'value': [{'content': caption if kind != 'story' else '', 'image': media if isinstance(media,list) else [media]}],
                'settings': self.settings(platform, kind, title),
            }],
        }
        result = self._json(self.client.post(self.base_url + '/posts', json=payload))
        return result
