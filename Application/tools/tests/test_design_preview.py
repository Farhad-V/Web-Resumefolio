"""Regression checks for the synthetic GitHub Pages design preview."""

import importlib.util
import hashlib
import tempfile
import re
import subprocess
import unittest
from html.parser import HTMLParser
from pathlib import Path
from unittest.mock import patch
from urllib.parse import unquote, urlsplit
from xml.etree import ElementTree

SOURCE = Path(__file__).resolve().parents[1] / "build-design-preview.py"
SPEC = importlib.util.spec_from_file_location("build_design_preview", SOURCE)
PREVIEW = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(PREVIEW)


class HeadIcon(HTMLParser):
    def __init__(self):
        super().__init__()
        self.icons = []

    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        if tag == "link" and values.get("rel") == "icon":
            self.icons.append(values.get("href", ""))


class DesignPreviewTest(unittest.TestCase):
    def test_published_runtime_links_are_versioned_and_prototype_is_connected(self):
        class RuntimeLinks(HTMLParser):
            def __init__(self):
                super().__init__()
                self.refs = []
            def handle_starttag(self, tag, attrs):
                self.refs.extend(value for key,value in attrs if key in ("href","src") and value)
        with tempfile.TemporaryDirectory() as work:
            output = Path(work) / "preview"
            PREVIEW.build(output)
            count = 0
            for page in output.rglob("*.html"):
                links = RuntimeLinks()
                links.feed(page.read_text(encoding="utf-8"))
                for value in links.refs:
                    link = urlsplit(value)
                    if not link.scheme and link.path.endswith((".js",".css")):
                        self.assertTrue(link.query.startswith("v="), f"Unversioned runtime: {value}")
                        count += 1
            self.assertGreater(count, 5)
            self.assertFalse((output / "journeys").exists())
            root = (output / "index.html").read_bytes()
            layout = (output / "layout-alternatives.html").read_bytes()
            self.assertEqual(root, layout)
            html = root.decode("utf-8")
            self.assertIn('id="dashboard-applications"', html)
            self.assertNotIn("Essential journey mockups", html)
            for number in range(1, 19):
                self.assertRegex(html, rf"J{number:02}:")
            for directory in (
                "application-tracking",
                "projectforge-entry",
                "publication-sharing",
            ):
                child = (output / directory / "index.html").read_text(encoding="utf-8")
                if directory == "projectforge-entry":
                    self.assertNotIn('href="../layout-alternatives.html"', child)
                    self.assertNotIn("Review sheet", child)
                    self.assertIn('data-core', child)
                else:
                    self.assertIn('href="../layout-alternatives.html"', child)
                self.assertNotIn("../journeys/", child)
                self.assertNotIn("../UX01/journeys/", child)

    def test_projectforge_redesign_is_reachable_and_publishes_all_runtime_assets(self):
        with tempfile.TemporaryDirectory() as work:
            output = Path(work) / "preview"
            PREVIEW.build(output)
            entry = output / "projectforge-entry"
            self.assertEqual({p.name for p in entry.iterdir()},
                             {"index.html", "styles.css", "forge.js", "collaboration.js"})
            html = (entry / "index.html").read_text(encoding="utf-8")
            version = hashlib.sha256((entry / "index.html").read_bytes()).hexdigest()[:12]
            self.assertIn(f"ProjectForge: './projectforge-entry/index.html?v={version}#demo'",
                          (output / "index.html").read_text(encoding="utf-8"))
            self.assertIn(f"ProjectForge: './projectforge-entry/index.html?v={version}#demo'",
                          (output / "layout-alternatives.html").read_text(encoding="utf-8"))
            self.assertIn('data-theme="light"', html)
            self.assertLess(html.index('src="./collaboration.js?v='),
                            html.index('src="./forge.js?v='))
            for panel in ("code", "issues", "pulls", "projects", "collaboration", "releases", "access"):
                self.assertIn(f'data-panel="{panel}"', html)

    def test_published_javascript_parses_including_inline_prototypes(self):
        with tempfile.TemporaryDirectory() as work:
            output = Path(work) / "preview"
            PREVIEW.build(output)
            self.assertTrue((output / "workspace-domain.js").is_file())
            for path in output.rglob("*.js"):
                result = subprocess.run(["node", "--check", str(path)], capture_output=True, text=True)
                self.assertEqual(result.returncode, 0, f"{path.name}: {result.stderr}")
            for path in output.rglob("*.html"):
                for script in re.findall(r"<script\s*>(.*?)</script>", path.read_text(encoding="utf-8"), re.S):
                    result = subprocess.run(["node", "--check"], input=script, capture_output=True, text=True)
                    self.assertEqual(result.returncode, 0, f"{path.name}: {result.stderr}")

    def test_generated_preview_uses_lf_with_windows_write_defaults(self):
        write_text = Path.write_text

        def windows_write_text(path, data, encoding=None, errors=None, newline=None):
            if newline is None:
                newline = "\r\n"
            return write_text(path, data, encoding=encoding, errors=errors, newline=newline)

        with tempfile.TemporaryDirectory() as work:
            root = Path(work)
            expected = root / "expected"
            windows = root / "windows"
            PREVIEW.build(expected)
            with patch.object(Path, "write_text", windows_write_text):
                PREVIEW.build(windows)

            pages = sorted(
                page.relative_to(expected)
                for page in expected.rglob("*.html")
            )
            for name in pages:
                with self.subTest(page=str(name)):
                    actual = (windows / name).read_bytes()
                    self.assertNotIn(b"\r", actual)
                    self.assertEqual(actual, (expected / name).read_bytes())


    def test_resume_builder_initializes_light_without_os_override(self):
        with tempfile.TemporaryDirectory() as work:
            output = Path(work) / "preview"
            PREVIEW.build(output)
            resume = output / "resume-builder"
            self.assertIn('data-theme="light"', (resume / "index.html").read_text(encoding="utf-8"))
            script = (resume / "app.js").read_text(encoding="utf-8")
            self.assertIn('setTheme("light");', script)
            self.assertNotIn("prefers-color-scheme", script)

    def test_resume_builder_icon_does_not_add_a_published_asset(self):
        with tempfile.TemporaryDirectory() as work:
            output = Path(work) / "preview"
            PREVIEW.build(output)
            resume = output / "resume-builder"
            self.assertEqual(
                {p.name for p in resume.iterdir()},
                {"index.html", "styles.css", "fixtures.js", "resume-domain.js", "app.js"},
            )
            html = HeadIcon()
            html.feed((resume / "index.html").read_text(encoding="utf-8"))
            self.assertEqual(len(html.icons), 1)
            prefix = "data:image/svg+xml,"
            self.assertTrue(html.icons[0].startswith(prefix))
            icon = ElementTree.fromstring(unquote(html.icons[0][len(prefix):]))
            self.assertEqual(icon.tag, "{http://www.w3.org/2000/svg}svg")


if __name__ == "__main__":
    unittest.main()
