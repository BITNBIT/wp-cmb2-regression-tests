from pathlib import Path
from tempfile import TemporaryDirectory
import unittest
from run import publish
from checks import classify

class TraceTests(unittest.TestCase):
    def test_control_does_not_change_verdict(self):
        a={'path': False}
        b={'path': False}
        row=dict(step=1,field='lab_control',before_click=True,database=True,
                 cmb2_input=None,textarea=True,visual=True,simulation=False)
        def side(checks):
            return dict(ref='fixture',wordpress='7.2',php='8.4',checks=checks,trace=[row])
        data=dict(target='demo',wp='7.2',php='8.4',before=side(a),after=side(b),comparison=classify(a,b))
        with TemporaryDirectory() as d:
            publish(data,Path(d))
            report=Path(d,'report.md').read_text(encoding='utf8')
            self.assertIn('lab_control | OK | OK | n.d. | OK | OK | KO',report)
            self.assertIn('0/1',report)
            self.assertIn('irrisolto',report)
