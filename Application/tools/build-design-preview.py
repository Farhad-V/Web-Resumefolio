"""Build only the public, fictional UX review assets; never copy application data."""
from pathlib import Path
import argparse
import shutil
import hashlib
import re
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
        content = content.replace(f'href="{source_link}#J', f'href="{published_link}#J')
        catalogue_source = "../../../Design-System/Catalogue/index.html" if relative.startswith("journeys/") else "../../Design-System/Catalogue/index.html"
        catalogue_link = "../design-system/index.html" if relative.startswith("journeys/") else "design-system/index.html"
        if f'href="{catalogue_source}"' not in content:
            raise ValueError(f"Design system catalogue link missing: {relative}")
        content = content.replace(f'href="{catalogue_source}"', f'href="{catalogue_link}"')
        # Rewrite the interactive Resume Builder links.
        if relative in ("index.html", "journeys/j04.html"):
            builder_source = (
                "../I156-Resume-Builder/index.html"
                if relative == "index.html"
                else "../../I156-Resume-Builder/index.html"
            )
            builder_link = (
                "resume-builder/index.html"
                if relative == "index.html"
                else "../resume-builder/index.html"
            )
            source_href = f'href="{builder_source}"'

            if content.count(source_href) != 1:
                raise ValueError(
                    f"Expected Resume Builder link: {relative}"
                )

            content = content.replace(
                source_href,
                f'href="{builder_link}"'
            )
        if relative in ("journeys/j08.html", "journeys/j09.html", "journeys/j10.html"):
            sharing_href = 'href="../../I156-Publication-Sharing/index.html"'
            if content.count(sharing_href) != 1:
                raise ValueError(f"Expected publication preview link: {relative}")
            content = content.replace(sharing_href, 'href="../publication-sharing/index.html"')
        if relative in ("journeys/j11.html", "journeys/j12.html"):
            tracking_href = 'href="../../I156-Application-Tracking/index.html"'
            if content.count(tracking_href) != 1:
                raise ValueError(f"Expected Application Tracking link: {relative}")
            content = content.replace(
                tracking_href, 'href="../application-tracking/index.html"'
            )
        if relative == "index.html":
            forge_demo = 'href="../I157-Forge-Entry/index.html#demo"'
            if content.count(forge_demo) != 1:
                raise ValueError("Expected direct ProjectForge demo link")
            content = content.replace(forge_demo, 'href="projectforge-entry/index.html#demo"')
        if relative in ("journeys/j15.html", "journeys/j17.html"):
            forge_href = 'href="../../I157-Forge-Entry/index.html"'
            if content.count(forge_href) != 1:
                raise ValueError(f"Expected ProjectForge preview link: {relative}")
            content = content.replace(forge_href, 'href="../projectforge-entry/index.html"')
        destination = output / relative
        destination.parent.mkdir(parents=True, exist_ok=True)
        # Keep generated HTML byte-identical across operating systems.
        destination.write_text(content, encoding="utf-8", newline="\n")
    shutil.copyfile(gallery / ".nojekyll", output / ".nojekyll")
    layout = (PROTOTYPES / "I144/layout-alternatives.html").read_text(encoding="utf-8")
    for source, target in (
        ("I156-Resume-Builder", "resume-builder"),
        ("I156-Application-Tracking", "application-tracking"),
        ("I157-Forge-Entry", "projectforge-entry"),
        ("I156-Publication-Sharing", "publication-sharing"),
    ):
        source_href = f"../{source}/index.html"
        if layout.count(source_href) != 1:
            raise ValueError(f"Expected layout destination: {source}")
        layout = layout.replace(source_href, f"./{target}/index.html")
    (output / "layout-alternatives.html").write_text(layout, encoding="utf-8", newline="\n")
    workspace_domain = PROTOTYPES / "I144/workspace-domain.js"
    if workspace_domain.is_symlink() or not workspace_domain.is_file():
        raise ValueError("Missing regular workspace preview domain asset")
    shutil.copyfile(workspace_domain, output / "workspace-domain.js")
    catalogue = PROTOTYPES.parent / "Design-System/Catalogue"
    (output / "design-system").mkdir()
    for name in ("index.html", "catalogue.css", "catalogue.js"):
        source = catalogue / name
        if not source.is_file() or source.is_symlink():
            raise ValueError(f"Missing regular catalogue asset: {name}")
        shutil.copyfile(source, output / "design-system" / name)
    # Publish only approved synthetic Resume Builder runtime assets.
    resume_builder = PROTOTYPES / "I156-Resume-Builder"

    if (
        resume_builder.is_symlink()
        or not resume_builder.is_dir()
        or not resume_builder.resolve().is_relative_to(PROTOTYPES.resolve())
    ):
        raise ValueError("Invalid Resume Builder source directory")

    runtime_assets = (
        "index.html",
        "styles.css",
        "fixtures.js",
        "resume-domain.js",
        "app.js",
    )

    # Validate all sources before copying any Resume Builder asset.
    for name in runtime_assets:
        source = resume_builder / name

        if (
            source.is_symlink()
            or not source.is_file()
            or not source.resolve().is_relative_to(resume_builder.resolve())
        ):
            raise ValueError(f"Missing regular Resume Builder asset: {name}")

    destination = output / "resume-builder"
    destination.mkdir()

    for name in runtime_assets:
        source = resume_builder / name
        if name == "index.html":
            content = source.read_text(encoding="utf-8")
            sharing_href = 'href="../I156-Publication-Sharing/index.html"'
            if content.count(sharing_href) != 1:
                raise ValueError("Expected Resume Builder publication link")
            (destination / name).write_text(content.replace(
                sharing_href, 'href="../publication-sharing/index.html"'
            ), encoding="utf-8", newline="\n")
        else:
            shutil.copyfile(source, destination / name)

    def copy_interactive_preview(source_dir, target_dir, journey, script, extra_assets=()):
        directory = PROTOTYPES / source_dir
        if (
            directory.is_symlink()
            or not directory.is_dir()
            or not directory.resolve().is_relative_to(PROTOTYPES.resolve())
        ):
            raise ValueError(f"Invalid interactive preview source: {source_dir}")

        assets = ("index.html", "styles.css", script, *extra_assets)
        for name in assets:
            source = directory / name
            if source.is_symlink() or not source.is_file():
                raise ValueError(f"Missing regular preview asset: {source_dir}/{name}")

        target = output / target_dir
        target.mkdir()
        for name in assets:
            if name == "index.html":
                content = (directory / name).read_text(encoding="utf-8")
                backlink = f'href="../UX01/journeys/{journey}.html"'
                if content.count(backlink) != 1:
                    raise ValueError(f"Expected return link: {source_dir}")
                (target / name).write_text(
                    content.replace(backlink, f'href="../journeys/{journey}.html"'),
                    encoding="utf-8", newline="\n"
                )
            else:
                shutil.copyfile(directory / name, target / name)

    copy_interactive_preview(
        "I156-Application-Tracking", "application-tracking", "j11", "application.js"
    )
    copy_interactive_preview(
        "I157-Forge-Entry", "projectforge-entry", "j15", "forge.js", ("collaboration.js",)
    )

    copy_interactive_preview(
        "I156-Publication-Sharing", "publication-sharing", "j08", "publication.js"
    )

    # Changed runtime assets get new URLs without widening the published allowlist.
    # A normal page refresh can therefore replace a previously cached prototype.
    for page in output.rglob("*.html"):
        def version_asset(match):
            value = match.group(2)
            link = urlsplit(value)
            if link.scheme or link.netloc or not link.path.endswith((".js", ".css")):
                return match.group(0)
            asset = (page.parent / unquote(link.path)).resolve()
            if not asset.is_relative_to(output) or not asset.is_file():
                raise ValueError(f"Invalid preview asset: {value}")
            version = hashlib.sha256(asset.read_bytes()).hexdigest()[:12]
            return match.group(1) + link.path + "?v=" + version + match.group(3)
        content = page.read_text(encoding="utf-8")
        content = re.sub(r'''((?:src|href)=["'])([^"']+)(["'])''', version_asset, content)
        page.write_text(content, encoding="utf-8", newline="\n")

    # Version iframe entry documents as well as assets. Otherwise a cached child
    # index.html can point at an older stylesheet even after the host updates.
    preview_entries = {
        directory: hashlib.sha256((output / directory / "index.html").read_bytes()).hexdigest()[:12]
        for directory in ("resume-builder", "application-tracking", "publication-sharing", "projectforge-entry")
    }
    for page in output.rglob("*.html"):
        def version_entry(match):
            value = match.group(1)
            link = urlsplit(value)
            target = (page.parent / unquote(link.path)).resolve()
            for directory, version in preview_entries.items():
                if target == output / directory / "index.html":
                    return link.path + "?v=" + version + ("#" + link.fragment if link.fragment else "")
            return value
        content = page.read_text(encoding="utf-8")
        # Match only the allowlisted relative entry documents in links and destination literals.
        content = re.sub(r"""((?:\./|\.\./)?(?:resume-builder|application-tracking|publication-sharing|projectforge-entry)/index\.html(?:#[A-Za-z0-9_-]+)?)""", version_entry, content)
        page.write_text(content, encoding="utf-8", newline="\n")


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
    print("Built gallery, 18 journey pages, interactive layout prototype, design system catalogue, Resume Builder, Application Tracking and ProjectForge Entry.")

if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--output", required=True)
    build(parser.parse_args().output)
