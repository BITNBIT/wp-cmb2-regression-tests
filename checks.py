"""Semantic checks on synthetic content. No external dependencies."""
from html.parser import HTMLParser
import re

URL = 'https://example.org/servizi?a=1&b=2'
LABEL = "L'ufficio e la città"
PATH = r'C:\Documenti\Scuola'
SAMPLE = (
    '<p><a class="avviso" href="https://example.org/servizi?a=1&amp;b=2">'
    + LABEL + '</a></p><p>' + PATH + '</p>'
    + '<table><tbody><tr><td>Sezione A</td><td>2026</td></tr></tbody></table>'
)

class View(HTMLParser):
    def __init__(self):
        super().__init__()
        self.links, self.cells, self.parts = [], [], []
        self.cell = None

    def handle_starttag(self, tag, attrs):
        if tag == 'a':
            self.links.append(dict(attrs))
        if tag == 'td':
            self.cell = []

    def handle_data(self, data):
        self.parts.append(data)
        if self.cell is not None:
            self.cell.append(data)

    def handle_endtag(self, tag):
        if tag == 'td' and self.cell is not None:
            self.cells.append(''.join(self.cell).strip())
            self.cell = None

def analyze(value):
    view = View()
    view.feed(value)
    view.close()
    link = view.links[0] if len(view.links) == 1 else {}
    text = re.sub(r'\s+', ' ', ' '.join(view.parts))
    return {
        'https_query': link.get('href') == URL,
        'class': 'avviso' in (link.get('class') or '').split(),
        'italiano': LABEL in text,
        'backslash': PATH in text,
        'tabella': view.cells == ['Sezione A', '2026'],
    }

def classify(before, after):
    if not before or before.keys() != after.keys():
        raise ValueError('Confronto incompleto')
    return {k: ('stabile' if before[k] else 'corretto') if after[k]
            else ('regressione' if before[k] else 'irrisolto') for k in before}
