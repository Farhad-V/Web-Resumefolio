"""Build only the public, fictional UX review assets; never copy application data."""
from pathlib import Path
import argparse
import shutil
from html.parser import HTMLParser
from urllib.parse import urlsplit, unquote

REPOSITORY = Path(__file__).resolve().parents[2]
PROTOTYPES = REPOSITORY / "Docs/SDLC/04-System-Design/02-UI-UX-Design/Prototypes"

def build(output):
    output = Path(output).resolve()
    # Refuse writing into maintained source trees or an existing nonempty directory.
    if output == REPOSITORY or output in REPOSITORY.parents or output.is_symlink():
        raise ValueError("Invalid preview output directory")
    if output.exists() and any(output.iterdir()):
        raise ValueError("Preview output directory must be empty")
    output.mkdir(parents=True, exist_ok=True)
    gallery = PROTOTYPES / "UX01"
    for relative in ["index.html"] + [f"journeys/j{n:02}.html" for n in range(1, 19)]:
        source = gallery / relative
        if source.is_symlink():
            raise ValueError("Preview sources must be regular files")
        content = source.read_text(encoding="utf-8")
        source_link = "../../I144/layout-alternatives.html" if relative.startswith("journeys/") else "../I144/layout-alternatives.html"
        published_link = "../layout-alternatives.html" if relative.startswith("journeys/") else "layout-alternatives.html"
        if f'href="{source_link}"' not in content:
            raise ValueError(f"Interactive prototype link missing: {relative}")
        content = content.replace(f'href="{source_link}"', f'href="{published_link}"')
        catalogue_source = "../../../Design-System/Catalogue/index.html" if relative.startswith("journeys/") else "../../Design-System/Catalogue/index.html"
        catalogue_link = "../design-system/" if relative.startswith("journeys/") else "design-system/"
        if f'href="{catalogue_source}"' not in content:
            raise ValueError(f"Design system catalogue link missing: {relative}")
        content = content.replace(f'href="{catalogue_source}"', f'href="{catalogue_link}"')
        destination = output / relative
        destination.parent.mkdir(parents=True, exist_ok=True)
        destination.write_text(content, encoding="utf-8")
    shutil.copyfile(gallery / ".nojekyll", output / ".nojekyll")
    shutil.copyfile(PROTOTYPES / "I144/layout-alternatives.html", output / "layout-alternatives.html")
    catalogue = PROTOTYPES.parent / "Design-System/Catalogue"
    (output / "design-system").mkdir()
    for name in ("index.html", "catalogue.css", "catalogue.js"):
        source = catalogue / name
        if not source.is_file() or source.is_symlink():
            raise ValueError(f"Missing regular catalogue asset: {name}")
        shutil.copyfile(source, output / "design-system" / name)
    class Links(HTMLParser):
        def handle_starttag(self, tag, attrs):
            for key, value in attrs:
                if key not in ("href", "src") or not value:
                    continue
                link = urlsplit(value)
                if link.scheme or link.netloc or not link.path:
                    continue
                target = (self.page.parent / unquote(link.path)).resolve()
                if not target.is_relative_to(output) or not target.exists():
                    raise ValueError(f"Broken preview link: {self.page.name}: {value}")
    for page in output.rglob("*.html"):
        parser = Links()
        parser.page = page
        parser.feed(page.read_text(encoding="utf-8"))
    print("Built gallery, 18 journey pages, interactive prototype and design system catalogue.")

if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--output", required=True)
    build(parser.parse_args().output)
