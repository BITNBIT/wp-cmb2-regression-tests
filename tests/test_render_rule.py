import shutil
import subprocess
import unittest
from run import candidate_source
from checks import SAMPLE

PHP = shutil.which('php')
CASES = [
    ('nuovo salvataggio', SAMPLE, SAMPLE),
    ('legacy con slash in più', SAMPLE.replace('\\', '\\\\').replace('"', '\\"').replace("'", "\\'"), SAMPLE),
    ('solo percorso', r'<p>C:\Documenti\Scuola</p>', r'<p>C:\Documenti\Scuola</p>'),
    ('nessun backslash', '<b>"ciao"</b>', '<b>"ciao"</b>'),
]

@unittest.skipUnless(PHP, 'php non disponibile')
class RenderRuleTests(unittest.TestCase):
    def run_rule(self, value):
        source = candidate_source("$field->escaped_value( 'stripslashes' )")
        closure = source[len('$field->escaped_value( '):-len(' )')]
        code = '$f = ' + closure + '; echo $f(stream_get_contents(STDIN));'
        return subprocess.run([PHP, '-r', code], input=value.encode(), stdout=subprocess.PIPE,
                              check=True, timeout=30).stdout.decode()

    def test_cases(self):
        for name, stored, shown in CASES:
            with self.subTest(name):
                self.assertEqual(self.run_rule(stored), shown)

    def test_large_value(self):
        value = 'a\\"b' * 1300000
        self.assertEqual(self.run_rule(value), 'a"b' * 1300000)
