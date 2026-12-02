import importlib.util
from pathlib import Path
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('peer_worker', ROOT / 'native_worker.py')
worker = importlib.util.module_from_spec(spec)
spec.loader.exec_module(worker)


class PeerPolicyTests(unittest.TestCase):
    def test_worker_denies_missing_complain_unconfined_and_wrong_profile(self):
        for value in ('unconfined', 'projectforge-native-peer-isolation (complain)', 'other (enforce)', ''):
            with self.subTest(value=value), patch.object(Path, 'read_text', return_value=value):
                with self.assertRaisesRegex(ValueError, 'peer-process policy missing'):
                    worker.verify_peer_policy()
        with patch.object(Path, 'read_text', side_effect=FileNotFoundError):
            with self.assertRaises(FileNotFoundError):
                worker.verify_peer_policy()

    def test_worker_accepts_only_expected_enforced_profile(self):
        with patch.object(Path, 'read_text', return_value='projectforge-native-peer-isolation (enforce)\n'):
            worker.verify_peer_policy()


if __name__ == '__main__':
    unittest.main()
