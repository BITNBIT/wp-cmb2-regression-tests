"""Prova la toppa nel tema completo, scrivendo negli editor veri con Chrome.

Uso: python toppa/verifica_tema.py <cartella WordPress> <tipo di contenuto> <chrome>
WordPress deve essere gia' installato (utente lab, password lab) con il tema attivo.
Riempie tutti gli editor visuali CMB2 della scheda, salva due volte e rilegge gli editor.
"""
import json
import subprocess
import sys
import time

from playwright.sync_api import sync_playwright

HTML = ('<p class="avviso">Vai al <a title="Sede" href="https://example.org/?a=1&amp;b=2">sito</a>, '
        'perché l\'ufficio è qui</p><p style="text-align: center;">Centrato</p>'
        '<table><tbody><tr><td colspan="2">cella</td></tr></tbody></table>')
LEGGI = """() => (window.tinymce ? tinymce.editors : []).filter(e => e.getElement().closest('.cmb2-wrap')).map(e => {
  const d = new DOMParser().parseFromString(e.getContent(), 'text/html'), a = d.querySelector('a');
  return {id: e.id, ok: !!(d.querySelector('p.avviso') && a && a.getAttribute('href') === 'https://example.org/?a=1&b=2'
    && a.title === 'Sede' && d.querySelector('td[colspan="2"]') && d.querySelector('p[style*="center"]')
    && d.body.textContent.includes("perché l'ufficio è qui")), html: e.getContent().slice(0, 160)}; })"""


def main():
    wp, tipo, chrome = sys.argv[1:4]
    base = 'http://127.0.0.1:8899'
    srv = subprocess.Popen(['php', '-d', 'max_input_vars=20000', '-S', '127.0.0.1:8899', '-t', wp],
                           stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        time.sleep(2)
        with sync_playwright() as p:
            b = p.chromium.launch(executable_path=chrome, args=['--no-sandbox'])
            pg = b.new_page()
            pg.set_default_timeout(40000)
            pg.route('**/*', lambda r: r.continue_() if r.request.url.startswith((base, 'data:', 'blob:')) else r.abort())
            pg.goto(base + '/wp-login.php')
            pg.fill('#user_login', 'lab')
            pg.fill('#user_pass', 'lab')
            pg.click('#wp-submit')
            pg.wait_for_url(lambda u: '/wp-admin' in u and 'wp-login' not in u)
            pg.goto(base + '/wp-admin/post-new.php?post_type=' + tipo)
            pg.wait_for_function("window.tinymce && tinymce.editors.some(e => e.initialized && e.getElement().closest('.cmb2-wrap'))")
            pg.wait_for_timeout(1500)
            pg.fill('#title', 'Prova ' + tipo)
            n = pg.evaluate("""h => { const l = tinymce.editors.filter(e => e.getElement().closest('.cmb2-wrap'));
              l.forEach(e => { e.setContent(h); e.save(); }); return l.length; }""", HTML)
            giri = []
            for _ in range(2):
                with pg.expect_navigation(url='**/post.php?*action=edit*'):
                    # Bozza: evita i controlli obbligatori del tema, il salvataggio CMB2 e' lo stesso.
                    pg.evaluate("tinymce.triggerSave(); document.querySelector('#post').noValidate = true; window.onbeforeunload = null; window.jQuery && jQuery(window).off('beforeunload'); (document.querySelector('#save-post') || document.querySelector('#publish')).click()")
                pg.wait_for_function("n => window.tinymce && tinymce.editors.filter(e => e.initialized && e.getElement().closest('.cmb2-wrap')).length >= n", arg=n)
                giri.append(pg.evaluate(LEGGI))
            b.close()
        print(json.dumps({'tipo': tipo, 'editor': n,
                          'integri': [sum(e['ok'] for e in g) for g in giri],
                          'esempio': next((e['html'] for e in giri[-1] if not e['ok']), None)}, ensure_ascii=False))
    finally:
        srv.terminate()


if __name__ == '__main__':
    main()
