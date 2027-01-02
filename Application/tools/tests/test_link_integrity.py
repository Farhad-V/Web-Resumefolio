import importlib.util
from pathlib import Path
import tempfile
import unittest

SPEC = importlib.util.spec_from_file_location('link_integrity', Path(__file__).parents[1] / 'link_integrity.py')
CHECK = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(CHECK)


class LinkIntegrityTest(unittest.TestCase):
    def fixture(self, root, files):
        for name, text in files.items():
            target = root / name
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_text(text, encoding='utf-8')

    def test_valid_paths_fragments_html_references_and_pages_routes(self):
        with tempfile.TemporaryDirectory() as work:
            repo, preview = Path(work) / 'repo', Path(work) / 'preview'
            files = {'README.md': '''[ordinary](docs/Review.md#release-notes)
[duplicate](docs/Review.md#release-notes-1)
[explicit](docs/Review.md#stable-id)
[escaped path](<docs/Example (A).md>)
[reference]: docs/Review.md#release-notes
<a href="docs/Review.md#release-notes"><img src="docs/picture.svg"></a>
[Pages](https://farhad-v.github.io/Web-Resumefolio/#J15)
[historical](https://github.com/Farhad-V/Web-Resumefolio/blob/deadbeef/missing.md)
[local runtime](http://127.0.0.1:8180/not-a-file)
`[code](missing.md)`
```text
[code](missing.md)
```
''', 'docs/Review.md': '# Release `notes`\n\n## Release notes\n<a id="stable-id"></a>\n',
                     'docs/Example (A).md': '# Example', 'docs/picture.svg': '<svg></svg>'}
            self.fixture(repo, files)
            self.fixture(preview, {'index.html': '<script>const journeyDestinations = {J15: "Forge"};</script><a href="sub/#target">demo</a>',
                                   'sub/index.html': '<h1 id="target">Demo</h1><a href="../index.html#J15">return</a><script src="app.js?v=1"></script>',
                                   'sub/app.js': 'void 0;'})
            errors, links, demo = CHECK.check(repo, files, preview)
            self.assertEqual(errors, [])
            self.assertEqual(links, 7)
            self.assertEqual(demo, 4)

    def test_wrong_case_missing_untracked_anchor_and_preview_escape_fail(self):
        with tempfile.TemporaryDirectory() as work:
            repo, preview = Path(work) / 'repo', Path(work) / 'preview'
            files = {'README.md': '''[wrong case](docs/review.md)
[missing anchor](docs/Review.md#unknown)
[untracked file](generated.md)
[broken reference]: docs/missing.md
[bad Pages route](https://farhad-v.github.io/Web-Resumefolio/#J99)
[bad Pages file](https://farhad-v.github.io/Web-Resumefolio/nope.html)
[main](https://github.com/Farhad-V/Web-Resumefolio/blob/main/nope.md)
''', 'docs/Review.md': '# Known'}
            self.fixture(repo, {**files, 'generated.md': '# Untracked'})
            self.fixture(preview, {'index.html': '<script>const journeyDestinations = {J15: "Forge"};</script><a href="#absent">x</a><img src="../outside.png"><a href="/projectforge-entry/index.html">root</a><a href="dir/">bad directory</a>',
                                   'dir/asset.js': 'void 0;'})
            errors, _, _ = CHECK.check(repo, files, preview)
            self.assertEqual(len(errors), 11)
            self.assertTrue(any('docs/review.md' in e for e in errors))
            self.assertTrue(any('missing fragment' in e and '#J99' in e for e in errors))
            self.assertTrue(any('root-relative' in e for e in errors))
            self.assertTrue(any('missing directory index' in e for e in errors))


if __name__ == '__main__':
    unittest.main()
