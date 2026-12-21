import unittest
from run import candidate_source, candidate_ok

class CandidateTests(unittest.TestCase):
    def test_scoped(self):
        old = "$field->escaped_value( 'stripslashes' )"
        self.assertIn("stripslashes( $value )", candidate_source(old))
        for source in ("", old + old):
            with self.assertRaises(ValueError):
                candidate_source(source)

    def test_same_checks_required(self):
        base = {str(i): i > 2 for i in range(40)}
        good = dict.fromkeys(base, True)
        self.assertTrue(candidate_ok(base, good))
        self.assertFalse(candidate_ok(base, base))
        good.pop('0')
        self.assertFalse(candidate_ok(base, good))

    def test_candidate_gate(self):
        from run import verdict
        base = {str(i): i > 2 for i in range(40)}
        good = dict.fromkeys(base, True)
        self.assertEqual(verdict(base, good), 0)
        self.assertEqual(verdict(base, base), 1)
        self.assertEqual(verdict(base, {}), 2)

    def test_legacy_gate(self):
        from run import verdict
        base = {str(i): i > 2 for i in range(40)}
        good = dict.fromkeys(base, True)
        legacy = {f'legacy/{s}/{c}': True for s in ('textarea', 'editor')
                  for c in ('https_query', 'class', 'italiano', 'backslash', 'tabella')}
        self.assertEqual(verdict(base, good, legacy), 0)
        legacy['legacy/editor/class'] = False
        self.assertEqual(verdict(base, good, legacy), 1)
        self.assertEqual(verdict(base, good, {}), 1)
