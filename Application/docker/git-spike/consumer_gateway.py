"""Fixed HTTPS adapter for the synthetic Core consumer journey only."""
import os
import urllib.error
import urllib.request

MAX_BYTES = 8 * 1024**2


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *_):
        return None


def execute(handler):
    if os.environ.get('GIT_AUTHORITY_URL') != 'http://identity-forge:8000/api/git/authorize':
        return handler.fail(404)
    signatures = handler.headers.get_all('Authorization', [])
    if len(signatures) != 1 or len(signatures[0]) > 8192 or not signatures[0].startswith('Bearer '):
        return handler.fail(401)
    if handler.headers.get('Transfer-Encoding') or handler.headers.get('Content-Length') not in (None, '0'):
        return handler.fail(400)
    try:
        # The destination and path are fixed; only the query is forwarded.
        request = urllib.request.Request(
            'http://identity-forge:8000' + handler.path,
            headers={'Authorization': signatures[0], 'Accept': 'application/json'},
        )
        opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), NoRedirect())
        try:
            response = opener.open(request, timeout=4)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            status = response.code
            body = response.read(MAX_BYTES + 1)
            media = response.headers.get('Content-Type', '')
        if len(body) > MAX_BYTES or status not in (200, 401, 403, 404, 409, 422, 429, 503):
            return handler.fail(503)
        handler.send_response(status)
        handler.send_header('Content-Type', media)
        handler.send_header('Content-Length', str(len(body)))
        handler.send_header('Cache-Control', 'no-store')
        handler.end_headers()
        handler.wfile.write(body)
    except Exception:
        handler.fail(503)