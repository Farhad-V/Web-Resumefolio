"""Regression checks for the synthetic GitHub Pages design preview."""

import importlib.util
import tempfile
import unittest
from html.parser import HTMLParser
from pathlib import Path
from unittest.mock import patch
from urllib.parse import unquote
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
    def test_generated_gallery_uses_lf_with_windows_write_defaults(self):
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

            pages = [Path("index.html")] + [
                Path(f"journeys/j{number:02}.html") for number in range(1, 19)
            ]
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
