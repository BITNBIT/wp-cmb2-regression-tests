"""Compare the vendored CMB2 at a fixed PR commit and its direct parent."""
import argparse
import base64
import html
import json
import os
from pathlib import Path
import re
import secrets
import subprocess
import sys
import tempfile
import time
from urllib.parse import urlsplit
from urllib.request import build_opener, ProxyHandler, HTTPRedirectHandler
from urllib.error import HTTPError, URLError

from checks import SAMPLE, analyze, classify

ROOT = Path(__file__).resolve().parent
TARGETS = {
    'comuni': (515, '8f25350917d3246574b6dbc1abf343569a7bb8f3', 'inc/lib/CMB2'),
    'scuole': (815, '15382a51a1613ea5eb84499ddc4b002615d51ee8', 'inc/vendor/CMB2'),
}

def cmd(*args, cwd=ROOT, env=None, timeout=360):
    return subprocess.run(args, cwd=cwd, env=env, text=True, encoding='utf8',
                          errors='replace', stdout=subprocess.PIPE,
                          check=True, timeout=timeout).stdout.strip()

def fetch(folder, target):
    number, sha, path = TARGETS[target]
    url = f'https://github.com/italia/design-{target}-wordpress-theme.git'
    def git(*args):
        return cmd('git', *args, cwd=folder)
    git('init', '-q')
    git('config', 'core.autocrlf', 'false')
    try:
        git('fetch', '-q', '--depth=2', '--no-tags', url, sha)
    except subprocess.CalledProcessError:
        git('fetch', '-q', '--depth=2', '--no-tags', url, f'refs/pull/{number}/head')
    if git('rev-parse', 'FETCH_HEAD') != sha:
        raise RuntimeError('Commit non corrispondente')
    parent = git('rev-parse', sha+'^')
    diff = git('diff', '--name-only', parent, sha).splitlines()
    if diff != [path+'/includes/CMB2_Sanitize.php']:
        raise RuntimeError('Controllare il diff del commit fissato')
    return parent, sha, path

class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None

def ready(url):
    op = build_opener(ProxyHandler({}), NoRedirect())
    for _ in range(75):
        try:
            with op.open(url+'/wp-admin/install.php?step=1&language=en_US', timeout=3) as r:
                if r.status == 200 and b'weblog_title' in r.read():
                    return
        except (HTTPError, URLError, TimeoutError, ConnectionError):
            pass
        time.sleep(1)
    raise RuntimeError('Installazione WordPress non pronta')

def editor(driver, base, password, read, seed):
    from playwright.sync_api import expect
    page = driver.new_page()
    page.set_default_timeout(20000)
    def route(req):
        if urlsplit(req.request.url).netloc == urlsplit(base).netloc:
            return req.continue_()
        return req.abort()
    page.route('**/*', route)
    install = page.request.post(base+'/wp-admin/install.php?step=2', form={
        'weblog_title':'BITNBIT Lab', 'user_name':'labadmin',
        'admin_password':password, 'admin_password2':password,
        'admin_email':'lab@example.org', 'language':'en_US',
    }, max_redirects=0)
    if not install.ok or 'wp-login.php' not in install.text():
        raise RuntimeError('Installazione WordPress non completata')
    page.goto(base+'/wp-login.php')
    page.locator('#user_login').fill('labadmin')
    page.locator('#user_pass').fill(password)
    page.locator('#wp-submit').click()
    page.wait_for_url('**/wp-admin/**')
    page.goto(base+'/wp-admin/post-new.php')
    draft_id = page.locator('#post_ID').input_value()
    if not draft_id.isdigit():
        raise ValueError('ID non valido')
    seed(draft_id)
    page.goto(base+'/wp-admin/post.php?post='+draft_id+'&action=edit')
    page.locator('#title').fill('Avviso dimostrativo')
    page.locator('#lab_plain').fill(SAMPLE)
    fields = ['lab_html', 'lab_control']
    def wait_editors():
        page.wait_for_function('ids => window.tinymce && ids.every(id => tinymce.get(id)?.initialized)', arg=fields)
    def contents(key):
        return page.evaluate('id => tinymce.get(id).getContent()', key)
    wait_editors()
    page.wait_for_function("() => tinymce.get('lab_legacy')?.initialized")
    legacy = {}
    for source, value in [('textarea', page.locator('#lab_legacy').evaluate('e => e.defaultValue')),
                          ('editor', contents('lab_legacy'))]:
        for check, ok in analyze(value).items():
            legacy[f'legacy/{source}/{check}'] = ok
    for key in fields:
        page.evaluate('([id,s]) => {const e=tinymce.get(id); e.setContent(s); e.save()}', [key,SAMPLE])
    trace = []
    post_id = page.locator('#post_ID').input_value()
    if not post_id.isdigit():
        raise ValueError('ID non valido')
    result = {}
    meta = {}
    for step in (1,2):
        sent = {key:analyze(contents(key))['backslash'] for key in fields}
        with page.expect_navigation(wait_until='domcontentloaded'):
            page.locator('#save-post').click()
        expect(page.locator('#post_ID')).to_have_value(post_id)
        wait_editors()
        meta = read(post_id)
        seen = json.loads(page.locator('#bitnbit-observed').get_attribute('data-trace'))
        for key in fields:
            measure = seen.get(key,{}) if isinstance(seen,dict) else {}
            trace.append(dict(step=step, field=key, before_click=sent[key],
                database=analyze(meta[key])['backslash'],
                cmb2_input=measure.get('incoming'), simulation=measure.get('simulation'),
                textarea=analyze(page.locator('#'+key).evaluate('e => e.defaultValue'))['backslash'],
                visual=analyze(contents(key))['backslash']))
        for key in ('lab_plain','lab_html'):
            if not meta[key]:
                raise RuntimeError('Campo assente, controllare il laboratorio: '+key)
            visible = (page.locator('#lab_plain').input_value() if key=='lab_plain' else
                       page.evaluate("() => tinymce.get('lab_html').getContent()"))
            for source, value in [('db',meta[key]),('editor',visible)]:
                for check, ok in analyze(value).items():
                    result[f'{step}/{key}/{source}/{check}'] = ok
    return dict(wordpress=meta['wp'], php=meta['php'], checks=result, trace=trace, legacy=legacy)

# Toglie gli slash solo se il valore può essere un output di addslashes():
# identico a stripslashes per i contenuti legacy, conserva i backslash reali.
RENDER_RULE = (
    "static function ( $value ) { "
    "if ( ! is_string( $value ) || false === strpos( $value, '\\\\' ) ) { return $value; } "
    "$rest = preg_replace( '/\\\\\\\\[\\'\"\\\\\\\\0]/', '', $value ); "
    "return ( null !== $rest && false === strpos( $rest, '\\\\' ) ) ? stripslashes( $value ) : $value; }"
)

def candidate_source(source):
    old = "$field->escaped_value( 'stripslashes' )"
    if source.count(old) != 1:
        raise ValueError('Renderer WYSIWYG inatteso')
    return source.replace(old, '$field->escaped_value( ' + RENDER_RULE + ' )')

def candidate_ok(base, trial):
    return len(base) == 40 and base.keys() == trial.keys() and all(v is True for v in trial.values())

def verdict(base, trial, legacy=None):
    if len(base) != 40 or base.keys() != trial.keys():
        return 2
    if legacy is not None and (len(legacy) != 10 or not all(v is True for v in legacy.values())):
        return 1
    return 0 if candidate_ok(base, trial) else 1

def run_one(folder, ref, path, args, browser, candidate=False):
    cmd('git','checkout','-q',ref,'--',path,cwd=folder)
    vendor = folder/path
    if not (vendor/'init.php').is_file() or any(p.is_symlink() for p in vendor.rglob('*')):
        raise RuntimeError('Copia CMB2 assente o con link')
    if candidate:
        renderer = vendor/'includes/types/CMB2_Type_Wysiwyg.php'
        renderer.write_bytes(candidate_source(renderer.read_bytes().decode()).encode())
    name = 'bitnbit-'+secrets.token_hex(6)
    pw = secrets.token_urlsafe(34)+'!9aZ'
    env = dict(os.environ,LAB_WP=args.wp,LAB_PHP=args.php,LAB_PASSWORD=pw)
    def compose(*a):
        return cmd('docker','compose','-f','compose.yaml','-p',name,*a,env=env)
    try:
        compose('up','-d','--wait','--wait-timeout','160')
        address = compose('port','wp','80')
        if not re.fullmatch(r'127\.0\.0\.1:\d+',address):
            raise RuntimeError('Il laboratorio deve essere locale')
        base = 'http://'+address
        ready(base)
        root = '/var/www/html/wp-content'
        compose('exec','-T','wp','mkdir','-p',root+'/mu-plugins')
        compose('cp',str(vendor),'wp:'+root+'/plugins/cmb2-lab')
        compose('cp','lab/fixture.php','wp:'+root+'/mu-plugins/fixture.php')
        compose('cp','lab/read.php','wp:/tmp/lab-read.php')
        compose('cp','lab/seed.php','wp:/tmp/lab-seed.php')
        def seed(post_id):
            encoded = base64.b64encode(SAMPLE.encode()).decode()
            if not compose('exec','-T','wp','php','/tmp/lab-seed.php',post_id,encoded).endswith('LABSEED:ok'):
                raise RuntimeError('Valore legacy non preparato')
        def read(post_id):
            s = compose('exec','-T','wp','php','/tmp/lab-read.php',post_id)
            return json.loads(s.split('LABRESULT:')[-1])
        return editor(browser,base,pw,read,seed)
    finally:
        compose('down','--volumes','--remove-orphans')

def publish(data, output):
    output.mkdir(exist_ok=True,parents=True)
    (output/'result.json').write_text(json.dumps(data,indent=2),encoding='utf8')
    lines=['# CMB2 / '+data['target'], '', 'WordPress '+data['wp']+' · PHP '+data['php'], '']
    if 'candidate_comparison' in data:
        lines.extend(['| Prima | PR | Candidato (esito del job) |','|---|---|---|',
                      '| ' + ' | '.join(str(sum(data[k]['checks'].values()))+'/40' for k in ('before','after','candidate')) + ' |',''])
    for label in ('before','after','candidate'):
        if label in data:
            x=data[label]
            lines.append(f"- {label} · {x['ref']} · WP {x['wordpress']} · PHP {x['php']}")
    for side in ('before','after','candidate'):
        rows=data.get(side,{}).get('trace',[])
        if not rows:
            continue
        lines.extend(['','## Percorso Windows / '+side,'',
            '| Salvataggio | Campo | Pre-click | DB | Ingresso CMB2 | Textarea | TinyMCE | Simulazione stripslashes |',
            '|---|---|---|---|---|---|---|---|'])
        for row in rows:
            cols=['before_click','database','cmb2_input','textarea','visual','simulation']
            vals=[{True:'OK',False:'KO',None:'n.d.'}[row[k]] for k in cols]
            lines.append('| '+str(row['step'])+' | '+row['field']+' | '+' | '.join(vals)+' |')
        lines.extend(['','lab_control è una prova separata sul solo testo sintetico. La simulazione è un calcolo parallelo.'])
    if 'error' in data:
        lines.extend(['','**Confronto non completato.** '+data['error']])
    if 'comparison' in data:
        n=sum(data['after']['checks'].values())
        lines.extend(['',f"**PR di riferimento: {n}/{len(data['comparison'])}.**"])
        lines.extend(['','| Verifica | Prima | Dopo | Valutazione |','|---|---|---|---|'])
        for k,v in data['comparison'].items():
            flags=['OK' if data[l]['checks'][k] else 'KO' for l in ('before','after')]
            lines.append(f'| {k} | {flags[0]} | {flags[1]} | {v} |')
        if 'corretto' not in data['comparison'].values():
            lines.extend(['','Nessun miglioramento dimostrato in questa esecuzione.'])
    if 'candidate_comparison' in data:
        trial=data['candidate']['checks']
        lines.extend(['','### Candidato locale con renderer modificato',f"**{sum(trial.values())}/40**. Il commit di partenza è quello di after."])
        for k,v in data['after']['checks'].items():
            if trial.get(k) != v:
                lines.append(f"- {k} · {v} → {trial.get(k)}")
    if any('legacy' in data.get(k,{}) for k in ('before','after','candidate')):
        lines.extend(['','## Contenuti preesistenti salvati con slash in più (campo lab_legacy)','',
                      '| Revisione | Textarea | TinyMCE |','|---|---|---|'])
        for side in ('before','after','candidate'):
            legacy=data.get(side,{}).get('legacy')
            if legacy:
                cols=[sum(v for k,v in legacy.items() if k.startswith(f'legacy/{s}/')) for s in ('textarea','editor')]
                lines.append(f'| {side} | {cols[0]}/5 | {cols[1]}/5 |')
        lines.extend(['','Misura separata dai 40 controlli. Il candidato deve ottenere 10/10.'])
    lines.extend(['','Solo fixture CMB2 in editor classico. Temi completi e REST non collaudati.'])
    md='\n'.join(lines)+'\n'
    (output/'report.md').write_text(md,encoding='utf8')
    (output/'report.html').write_text('<!doctype html><meta charset="utf-8"><title>CMB2</title>'
        '<style>body{margin:4%;font:16px monospace}pre{white-space:pre-wrap}</style><pre>'+html.escape(md)+'</pre>',encoding='utf8')

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument('target',choices=TARGETS)
    parser.add_argument('--wp',choices=['7.1','7.2'],default='7.2')
    parser.add_argument('--php',choices=['8.2','8.3','8.4'],default='8.4')
    args=parser.parse_args()
    output=ROOT/'reports'/f'{args.target}-{args.wp}-{args.php}-{secrets.token_hex(3)}'
    data=vars(args).copy()
    try:
        from playwright.sync_api import sync_playwright
        with tempfile.TemporaryDirectory() as tmp,sync_playwright() as pw:
            folder=Path(tmp)
            parent,head,path=fetch(folder,args.target)
            with pw.chromium.launch() as browser:
                for label,ref in [('before',parent),('after',head),('candidate',head)]:
                    print(label,ref,flush=True)
                    data[label]=dict(ref=ref,**run_one(folder,ref,path,args,browser,candidate=label=='candidate'))
                    if not all(data[label][key].startswith(args.__dict__[short]+'.') or data[label][key]==args.__dict__[short]
                               for key,short in [('wordpress','wp'),('php','php')]):
                        raise RuntimeError('Versione runtime diversa da quella richiesta')
            data['comparison']=classify(data['before']['checks'],data['after']['checks'])
            baseline = data['after']['checks']
            trial = data['candidate']['checks']
            if verdict(baseline, trial) == 2:
                raise ValueError('Confronto incompleto')
            data['candidate_comparison'] = classify(baseline, trial)
            print(f"PR {sum(baseline.values())}/40 | Candidato {sum(trial.values())}/40")
            legacy = data['candidate'].get('legacy')
            print('Contenuti preesistenti: '+' | '.join(f"{k} {sum(data[k]['legacy'].values())}/10" for k in ('before','after','candidate')))
            return verdict(baseline, trial, legacy)
    except Exception as exc:
        data['error']=type(exc).__name__+' · verificare il log locale'
        import traceback
        traceback.print_exc(limit=5)
        return 2
    finally:
        publish(data,output)
        print(output)

if __name__=='__main__':
    sys.exit(main())
