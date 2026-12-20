import os
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
import subprocess
from checks import SAMPLE, analyze, classify
from run import fetch, publish, TARGETS

class SemanticTests(unittest.TestCase):
    def test_reference(self):
        self.assertTrue(all(analyze(SAMPLE).values()))

    def test_reformatting(self):
        text = SAMPLE.replace('"',"'").replace('<tbody>','').replace('</tbody>','')
        self.assertTrue(all(analyze(text).values()))

    def test_missing_protocol(self):
        result = analyze(SAMPLE.replace('https:', ''))
        self.assertEqual([k for k in result if not result[k]], ['https_query'])

    def test_apostrophe(self):
        self.assertTrue(analyze(SAMPLE.replace("'",'&#039;'))['italiano'])

    def test_path(self):
        self.assertFalse(analyze(SAMPLE.replace(chr(92),''))['backslash'])

    def test_table(self):
        self.assertFalse(analyze(SAMPLE.replace('2026','2025'))['tabella'])

    def test_class(self):
        self.assertFalse(analyze(SAMPLE.replace('avviso','altro'))['class'])

    def test_matrix(self):
        states=classify(dict(a=True,b=False,c=True,d=False),dict(a=True,b=True,c=False,d=False))
        self.assertEqual(list(states.values()),['stabile','corretto','regressione','irrisolto'])
        with self.assertRaises(ValueError):
            classify({'a':True},{'b':True})

    def test_report(self):
        with tempfile.TemporaryDirectory() as root:
            out=Path(root)
            data={'wp':'7.2','php':'8.4','target':'comuni','error':'<errore>'}
            publish(data,out)
            self.assertIn('&lt;errore&gt;',(out/'report.html').read_text())
            self.assertEqual(json.loads((out/'result.json').read_text()),data)
            del data['error']
            for side,value in [('before',False),('after',True)]:
                data[side]=dict(wordpress='7.2',php='8.4',ref=side,checks={'link':value})
            data['comparison']={'link':'corretto'}
            publish(data,out)
            self.assertIn('KO | OK | corretto',(out/'report.md').read_text())

    def test_pins(self):
        for _,sha,_ in TARGETS.values():
            self.assertRegex(sha,'^[a-f0-9]{40}$')
        with patch('run.cmd',return_value='other'),self.assertRaises(RuntimeError):
            fetch(Path('.'),'scuole')

    def test_local_git_pair(self):
        with tempfile.TemporaryDirectory() as t:
            repo=Path(t)/'fixture'
            repo.mkdir()
            path=repo/'lib'/'includes'/'CMB2_Sanitize.php'
            path.parent.mkdir(parents=True)
            def git(*args):
                return subprocess.check_output(['git','-c','user.name=Fixture','-c','user.email=test@example.org',*args],cwd=repo,text=True).strip()
            git('init','-q')
            ids=[]
            for text in ['prima','dopo']:
                path.write_text(text)
                git('add','lib')
                git('commit','-qm',text)
                ids.append(git('rev-parse','HEAD'))
            dest=Path(t)/'dest'
            dest.mkdir()
            env=dict(os.environ,GIT_CONFIG_COUNT='1',GIT_CONFIG_KEY_0='url.'+repo.as_uri()+'.insteadOf',
                     GIT_CONFIG_VALUE_0='https://github.com/italia/design-demo-wordpress-theme.git',
                     GIT_ALLOW_PROTOCOL='file')
            with patch.dict(os.environ,env),patch.dict(TARGETS,{'demo':(1,ids[1],'lib')}):
                self.assertEqual(fetch(dest,'demo'),(*ids,'lib'))

if __name__=='__main__':
    unittest.main()
