import importlib.util
import os
from pathlib import Path
import subprocess
import tempfile
import unittest


def load():
    path = Path(__file__).resolve().parents[1] / 'reader.py'
    spec = importlib.util.spec_from_file_location('repository_reader', path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


class ReaderTest(unittest.TestCase):
    def setUp(self):
        self.module = load()
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.repo = Path(self.temp.name) / 'repository.git'
        self.env = {'PATH': '/usr/bin:/bin', 'LANG': 'C.UTF-8', 'HOME': self.temp.name,
                    'GIT_CONFIG_NOSYSTEM': '1', 'GIT_CONFIG_GLOBAL': '/dev/null',
                    'GIT_AUTHOR_NAME': 'Synthetic', 'GIT_AUTHOR_EMAIL': 'fixture@invalid.test',
                    'GIT_COMMITTER_NAME': 'Synthetic', 'GIT_COMMITTER_EMAIL': 'fixture@invalid.test',
                    'GIT_AUTHOR_DATE': '1700000000 +0000', 'GIT_COMMITTER_DATE': '1700000000 +0000'}
        subprocess.run(['/usr/bin/git', 'init', '--bare', str(self.repo)], env=self.env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, check=True)
        text = self.blob(b'Hello <script>safe rendering</script>\n')
        binary = self.blob(b'\x00\xffprivate binary')
        large = self.blob(b'x' * (1048576 + 1))
        link = self.blob(b'../../outside-secret')
        empty = self.blob(b'')
        self.tree = self.git('mktree', '--missing', data=(f'100644 blob {text}\tREADME.txt\n100644 blob {binary}\tbinary.dat\n100644 blob {large}\tlarge.txt\n120000 blob {link}\tlink\n100644 blob {empty}\tempty.txt\n160000 commit {"a" * 40}\tmodule\n').encode()).strip().decode()
        self.root = self.commit(self.tree, 'Root')
        self.reader = self.module.Reader(self.repo)

    def git(self, *args, data=None):
        return subprocess.run(['/usr/bin/git', '--git-dir=' + str(self.repo), *args], input=data, env=self.env, stdout=subprocess.PIPE, stderr=subprocess.PIPE, check=True).stdout

    def blob(self, content):
        return self.git('hash-object', '-w', '--stdin', data=content).strip().decode()

    def commit(self, tree, subject, parents=()):
        args = ['commit-tree', tree]
        for parent in parents:
            args += ['-p', parent]
        return self.git(*args, data=(subject + '\n').encode()).strip().decode()

    def read(self, operation='files', revision=None, path='', limit=25, position=None):
        return self.reader.read({'repositoryId': '11111111-1111-4111-8111-111111111138', 'operation': operation, 'revision': revision or self.root,
                                 'path': path, 'limit': limit, 'position': position})

    def test_exact_files_metadata_and_non_dereferenced_entries(self):
        result = self.read()
        self.assertEqual('directory', result['data']['kind'])
        self.assertEqual(sorted(e['path'].encode() for e in result['data']['entries']), [e['path'].encode() for e in result['data']['entries']])
        self.assertTrue(all(e['text'] is None and e['contentState'] == 'metadata_only' for e in result['data']['entries']))
        text = self.read(path='README.txt')['data']['entries'][0]
        self.assertEqual('Hello <script>safe rendering</script>\n', text['text'])
        self.assertEqual('inline', text['contentState'])
        self.assertEqual('binary', self.read(path='binary.dat')['data']['entries'][0]['contentState'])
        self.assertEqual('too_large', self.read(path='large.txt')['data']['entries'][0]['contentState'])
        self.assertEqual('', self.read(path='empty.txt')['data']['entries'][0]['text'])
        for path, kind in [('link', 'symlink'), ('module', 'submodule')]:
            value = self.read(path=path)['data']
            self.assertEqual('file', value['kind'])
            self.assertEqual(kind, value['entries'][0]['kind'])
            self.assertIsNone(value['entries'][0]['text'])

    def test_metadata_only_hundred_one_mib_files_and_complete_pagination(self):
        blob = self.blob(b'x' * 1048576)
        raw = ''.join(f'100644 blob {blob}\tfile-{i:03}.txt\n' for i in range(100))
        tree = self.git('mktree', data=raw.encode()).strip().decode()
        first = self.read(revision=tree, limit=61)
        second = self.read(revision=tree, limit=61, position=first['position'])
        entries = first['data']['entries'] + second['data']['entries']
        self.assertEqual(100, len(entries))
        self.assertEqual(100, len(set(e['path'] for e in entries)))
        self.assertTrue(all(e['sizeBytes'] == 1048576 and e['text'] is None for e in entries))
        self.assertIsNone(second['position'])

    def test_paths_revisions_and_unsupported_git_names_fail_explicitly(self):
        for path in ['/etc/passwd', '../secret', 'a/../secret', 'a\\b', 'C:secret', './README.txt', 'a//b', '\x00', 'x' * 4097]:
            with self.subTest(path=path), self.assertRaises(self.module.Problem) as failure:
                self.read(path=path)
            self.assertEqual(422, failure.exception.status)
        for revision in ['HEAD', 'main', self.root + ':README.txt', '0' * 40]:
            with self.subTest(revision=revision), self.assertRaises(self.module.Problem):
                self.read(revision=revision)
        self.assertEqual(self.root, self.read(revision=self.root.upper())['data']['revision'])
        with self.assertRaises(self.module.Problem) as failure:
            self.read(path='missing')
        self.assertEqual(404, failure.exception.status)
        blob = self.blob(b'safe')
        tree = self.git('mktree', '-z', data=f'100644 blob {blob}\t'.encode() + b'bad-\xff\0').strip().decode()
        with self.assertRaises(self.module.Problem) as failure:
            self.read(revision=tree)
        self.assertEqual('unsupported_path', failure.exception.code)

    def test_history_is_sorted_parent_dfs_once_across_pages(self):
        left = self.commit(self.tree, 'Left', [self.root])
        right = self.commit(self.tree, 'Right', [self.root])
        merge = self.commit(self.tree, 'Merge', [right, left])
        first = self.read('history', merge, limit=2)
        second = self.read('history', merge, limit=2, position=first['position'])
        commits = first['data']['commits'] + second['data']['commits']
        parents = sorted([left, right])
        self.assertEqual([merge, parents[0], self.root, parents[1]], [c['id'] for c in commits])
        self.assertEqual(parents, commits[0]['parentIds'])
        self.assertEqual('2023-11-14T22:13:20Z', commits[0]['authoredAt'])
        self.assertIsNone(second['position'])

    def test_invalid_author_date_is_null_and_tree_is_not_history(self):
        raw = f'tree {self.tree}\nauthor Synthetic <fixture@invalid.test> invalid +0000\ncommitter Synthetic <fixture@invalid.test> 1700000000 +0000\n\nSubject\n'.encode()
        commit = self.git('hash-object', '--literally', '-w', '-t', 'commit', '--stdin', data=raw).strip().decode()
        self.assertIsNone(self.read('history', commit)['data']['commits'][0]['authoredAt'])
        with self.assertRaises(self.module.Problem) as failure:
            self.read('history', self.tree)
        self.assertEqual(404, failure.exception.status)

    def test_sha256_objects_are_supported_without_format_coercion(self):
        other = Path(self.temp.name) / 'sha256.git'
        subprocess.run(['/usr/bin/git', 'init', '--bare', '--object-format=sha256', str(other)], env=self.env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, check=True)
        old = self.repo
        self.repo = other
        blob = self.blob(b'sha256 text')
        tree = self.git('mktree', data=f'100644 blob {blob}\tfile.txt\n'.encode()).strip().decode()
        result = self.module.Reader(other).read({'repositoryId': '11111111-1111-4111-8111-111111111138', 'operation': 'files', 'revision': tree, 'path': 'file.txt', 'limit': 25, 'position': None})
        self.assertEqual(64, len(result['data']['entries'][0]['objectId']))
        self.repo = old


    def refs(self, limit=100):
        return self.reader.read({
            'repositoryId': '11111111-1111-4111-8111-111111111138',
            'operation': 'refs',
            'revision': '',
            'path': '',
            'limit': limit,
            'position': None
        })

    def test_refs_resolve_actual_default_branch(self):
        self.git('symbolic-ref', 'HEAD', 'refs/heads/develop')
        self.git('update-ref', 'refs/heads/develop', self.root)
        self.git('update-ref', 'refs/heads/main', self.root)

        result = self.refs()

        self.assertEqual('develop', result['data']['defaultBranch'])
        self.assertEqual(self.root, result['data']['defaultRevision'])
        self.assertEqual(
            ['develop', 'main'],
            [branch['name'] for branch in result['data']['branches']]
        )
        self.assertIsNone(result['position'])

    def test_refs_support_unborn_default_branch(self):
        self.git('symbolic-ref', 'HEAD', 'refs/heads/main')

        result = self.refs()['data']

        self.assertEqual('main', result['defaultBranch'])
        self.assertIsNone(result['defaultRevision'])
        self.assertEqual([], result['branches'])
        self.assertEqual([], result['tags'])

    def test_refs_support_detached_head(self):
        self.git('update-ref', '--no-deref', 'HEAD', self.root)

        result = self.refs()['data']

        self.assertIsNone(result['defaultBranch'])
        self.assertEqual(self.root, result['defaultRevision'])

    def test_refs_resolve_lightweight_and_annotated_tags(self):
        self.git('tag', 'v1.0.0', self.root)
        self.git('tag', '-a', 'v2.0.0', self.root, '-m', 'Release')

        tags = {
            tag['name']: tag
            for tag in self.refs()['data']['tags']
        }

        self.assertEqual(self.root, tags['v1.0.0']['revision'])
        self.assertEqual(self.root, tags['v2.0.0']['revision'])
        self.assertNotEqual(
            self.root, tags['v2.0.0']['objectId']
        )

    def test_refs_reject_invalid_parameters(self):
        job = {
            'repositoryId': '11111111-1111-4111-8111-111111111138',
            'operation': 'refs',
            'revision': '',
            'path': '',
            'limit': 100,
            'position': None
        }

        for change in [
            {'revision': self.root},
            {'path': 'README.txt'},
            {'position': {'after': 'main'}}
        ]:
            with self.subTest(change=change):
                with self.assertRaises(self.module.Problem) as failure:
                    self.reader.read({**job, **change})

                self.assertEqual(422, failure.exception.status)

    def test_refs_enforce_reference_limit(self):
        self.git('update-ref', 'refs/heads/main', self.root)
        self.git('update-ref', 'refs/heads/develop', self.root)

        with self.assertRaises(self.module.Problem) as failure:
            self.refs(limit=1)

        self.assertEqual(422, failure.exception.status)


if __name__ == '__main__':
    unittest.main()
