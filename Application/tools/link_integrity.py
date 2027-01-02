"""Offline exact-case repository Markdown and emitted design-preview link checks.

Checks current tracked paths only; historical Git refs and external/runtime URLs
are not fetched. The preview scope is static HTML href/src/poster references,
including same-document fragments, and repository-owned Pages links in docs.
"""

import argparse
from collections import Counter
from html.parser import HTMLParser
import posixpath
import re
import subprocess
import unicodedata
from pathlib import Path, PurePosixPath
from urllib.parse import unquote, urlsplit

PAGES_HOST = "farhad-v.github.io"
PAGES_PREFIX = "/Web-Resumefolio/"
GITHUB_PREFIX = "/Farhad-V/Web-Resumefolio/"


class HtmlLinks(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.links = []
        self.anchors = set()

    def handle_starttag(self, tag, attrs):
        for key, value in attrs:
            if value and key in ("href", "src", "poster"):
                self.links.append(value)
            if value and (key == "id" or (tag == "a" and key == "name")):
                self.anchors.add(value)


def markdown_text(text, *, strip_inline=True):
    """Remove fenced code and optionally inline code, preserving line order."""
    fence = None
    retained = []
    for line in text.splitlines():
        match = re.match(r"^ {0,3}(`{3,}|~{3,})(.*)$", line)
        if match:
            marker, tail = match.groups()
            if fence is None:
                fence = marker
            elif marker[0] == fence[0] and len(marker) >= len(fence) and not tail.strip():
                fence = None
            continue
        if fence is None:
            retained.append(re.sub(r"(`+)(.*?)\1", "", line) if strip_inline else line)
    return "\n".join(retained)


def destination(text, start):
    """Read an inline/reference destination, including angle or nested parens."""
    index = start
    while index < len(text) and text[index] in " \t":
        index += 1
    if index < len(text) and text[index] == '<':
        end = text.find('>', index + 1)
        return text[index + 1:end] if end >= 0 else None
    begin, depth = index, 0
    while index < len(text):
        char = text[index]
        if char == '\\' and index + 1 < len(text):
            index += 2
            continue
        if char == '(':
            depth += 1
        elif char == ')':
            if depth == 0:
                break
            depth -= 1
        elif char.isspace() and depth == 0:
            break
        index += 1
    return re.sub(r"\\([() ])", r"\1", text[begin:index]) if index > begin else None


def slug(heading):
    heading = re.sub(r"\[([^]]+)\]\([^)]*\)", r"\1", heading)
    heading = re.sub(r"<[^>]+>", "", heading)
    return ''.join(char for char in heading.lower()
                   if char in '_- ' or unicodedata.category(char)[0] in 'LMN').replace(' ', '-')


def markdown_info(text):
    heading_text = markdown_text(text, strip_inline=False)
    text = markdown_text(text)
    html = HtmlLinks()
    html.feed(text)
    links = html.links[:]
    for match in re.finditer(r"\]\(", text):
        value = destination(text, match.end())
        if value:
            links.append(value)
    for match in re.finditer(r"^ {0,3}\[[^\]\n]+\]:[ \t]*", text, re.M):
        value = destination(text, match.end())
        if value:
            links.append(value)
    headings = []
    lines = heading_text.splitlines()
    for index, line in enumerate(lines):
        match = re.match(r"^ {0,3}#{1,6}\s+(.+?)\s*#*\s*$", line)
        if match:
            headings.append(match.group(1))
        elif line.strip() and index + 1 < len(lines) and re.fullmatch(r" {0,3}(?:=+|-+)\s*", lines[index + 1]):
            if not line.lstrip().startswith(("|", "#", "<", "- ", ">")):
                headings.append(line)
    anchors, used, counts = set(html.anchors), set(), Counter()
    for heading in headings:
        key = slug(heading)
        if not key:
            continue
        candidate = key
        while candidate in used:
            counts[key] += 1
            candidate = f"{key}-{counts[key]}"
        used.add(candidate)
        anchors.add(candidate)
    return links, anchors


def preview_info(text, name):
    html = HtmlLinks()
    html.feed(text)
    # The published workspace uses explicit JavaScript route keys instead of
    # element IDs for its J01–J18 deep links; inspect that actual map.
    if name in ("index.html", "layout-alternatives.html"):
        route_map = re.search(r"const journeyDestinations\s*=\s*\{(.*?)\};", text, re.S)
        if route_map:
            html.anchors.update(re.findall(r"\b(J\d{2})\s*:", route_map.group(1)))
    return html.links, html.anchors


def path_set(files):
    return set(files) | {str(parent) for file in files for parent in PurePosixPath(file).parents}


def resolve_target(source, path, *, root_relative=False):
    path = unquote(path)
    if not path:
        return source
    return posixpath.normpath(path.lstrip('/') if root_relative else
                              posixpath.join(posixpath.dirname(source), path))


def check_target(source, value, target, fragment, paths, anchors, *, preview=False):
    if target == '..' or target.startswith('../') or target not in paths:
        return f"{source}: missing exact-case target {value}"
    if preview and target not in anchors:
        index_page = posixpath.normpath(target + '/index.html')
        if index_page in anchors:
            target = index_page
        elif any(path.startswith(target.rstrip('/') + '/') for path in paths):
            return f"{source}: missing directory index {value}"
    if fragment and target in anchors and unquote(fragment) not in anchors[target]:
        return f"{source}: missing fragment {value}"
    return None


def check(repo, tracked, preview=None):
    repo_paths = path_set(tracked)
    docs = {}
    for name in sorted(tracked):
        if name.endswith('.md'):
            docs[name] = markdown_info((repo / name).read_text(encoding='utf-8'))
    anchors = {name: info[1] for name, info in docs.items()}
    # Internal Markdown links can address checked-in HTML anchors too.
    for name in sorted(tracked):
        if name.endswith('.html'):
            html = HtmlLinks()
            html.feed((repo / name).read_text(encoding='utf-8'))
            anchors[name] = html.anchors
    emitted = {}
    preview_paths = set()
    if preview is not None:
        files = [p.relative_to(preview).as_posix() for p in preview.rglob('*') if p.is_file()]
        preview_paths = path_set(files)
        for name in sorted(files):
            if name.endswith('.html'):
                emitted[name] = preview_info((preview / name).read_text(encoding='utf-8'), name)
    preview_anchors = {name: info[1] for name, info in emitted.items()}
    errors = []
    local_count = demo_count = 0
    for source, (links, _) in docs.items():
        for value in links:
            url = urlsplit(value)
            if url.hostname == PAGES_HOST and url.path.startswith(PAGES_PREFIX):
                if preview is None:
                    continue
                target = url.path[len(PAGES_PREFIX):] or 'index.html'
                target = posixpath.normpath(unquote(target))
                error = check_target(source, value, target, url.fragment, preview_paths, preview_anchors, preview=True)
                demo_count += 1
            elif url.hostname == 'github.com' and url.path.startswith(GITHUB_PREFIX):
                # Explicit current-main tree/blob URLs are local; other refs are
                # historical or external and intentionally not reinterpreted.
                match = re.match(r'(?:blob|tree)/main/(.+)', url.path[len(GITHUB_PREFIX):])
                if not match:
                    continue
                target = posixpath.normpath(unquote(match.group(1)))
                error = check_target(source, value, target, url.fragment, repo_paths, anchors)
                local_count += 1
            elif url.scheme or url.netloc or url.path.startswith('/'):
                continue
            else:
                target = resolve_target(source, url.path)
                error = check_target(source, value, target, url.fragment, repo_paths, anchors)
                local_count += 1
            if error:
                errors.append(error)
    for name, (links, _) in emitted.items():
        for value in links:
            url = urlsplit(value)
            if url.scheme or url.netloc:
                continue
            if url.path.startswith('/'):
                errors.append(f"preview/{name}: root-relative target bypasses Pages subpath: {value}")
                continue
            target = resolve_target(name, url.path)
            error = check_target('preview/' + name, value, target, url.fragment, preview_paths, preview_anchors, preview=True)
            demo_count += 1
            if error:
                errors.append(error)
    return sorted(set(errors)), local_count, demo_count


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--repo', type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument('--preview', type=Path, required=True)
    args = parser.parse_args()
    tracked = subprocess.check_output(['git', 'ls-files', '-z'], cwd=args.repo).decode('utf-8').split('\0')
    tracked = [path for path in tracked if path]
    if not (args.preview / 'index.html').is_file():
        parser.error('Preview output must contain a generated index.html')
    errors, local, demo = check(args.repo, tracked, args.preview)
    print(f"Checked {local} repository references and {demo} published preview references.")
    for message in errors[:40]:
        print(message)
    if len(errors) > 40:
        print(f"... {len(errors) - 40} additional errors")
    return int(bool(errors))


if __name__ == '__main__':
    raise SystemExit(main())
